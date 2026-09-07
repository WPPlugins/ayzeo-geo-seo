<?php
/**
 * Install and upgrade routine.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs when the stored plugin version differs from the code version and on
 * activation: creates tables through dbDelta, schedules cron events, flushes
 * rewrite rules once and records the version.
 *
 * Existing options (ayzeo_api_token, ayzeo_project_info, ayzeo_llms_txt_content)
 * and the three original tables are never touched beyond dbDelta's additive
 * column checks.
 */
final class Upgrade {

	/**
	 * Transient holding the hash of the table list that was last verified.
	 */
	const SCHEMA_TRANSIENT = 'ayzeo_schema_ok';

	/**
	 * Tables still missing after the last ensure_tables() run: table => module id.
	 *
	 * @var array<string,string>
	 */
	private static $missing = array();

	/**
	 * Runs the routine.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @param bool   $force  Run even when the version matches (activation).
	 * @return void
	 */
	public static function run( Plugin $plugin, $force = false ) {
		$from = (string) get_option( Plugin::OPTION_VERSION, '' );
		if ( ! $force && AYZEO_PLUGIN_VERSION === $from ) {
			return;
		}

		self::install_tables( $plugin );
		delete_transient( self::SCHEMA_TRANSIENT );
		self::schedule_cron( $plugin );

		// Rewrite rules are registered on init by modules; flush once after they exist.
		if ( did_action( 'init' ) ) {
			flush_rewrite_rules();
		} else {
			add_action( 'init', 'flush_rewrite_rules', 99 );
		}

		update_option( Plugin::OPTION_VERSION, AYZEO_PLUGIN_VERSION );

		// Existing installs keep the old project shape until refreshed; do it off the request path.
		if ( '' !== (string) get_option( Api\ProjectInfo::OPTION_TOKEN, '' ) && ! wp_next_scheduled( Plugin::CRON_REFRESH_PROJECT ) ) {
			wp_schedule_single_event( time() + 10, Plugin::CRON_REFRESH_PROJECT );
		}

		/**
		 * Fires after the plugin upgraded from one version to another.
		 *
		 * @param string $from Previous version, empty on first install.
		 * @param string $to   Current version.
		 */
		do_action( 'ayzeo_upgraded', $from, AYZEO_PLUGIN_VERSION );
	}

	/**
	 * Verifies that every table a module declares in table_names() exists and
	 * creates the missing ones through dbDelta. Cheap: the verified table list
	 * is remembered in a transient for an hour, keyed by its hash so a newly
	 * added module is checked on the next admin request. Tables that still
	 * cannot be created are surfaced as an admin notice.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @return array<string,string> Tables still missing, table => module id.
	 */
	public static function ensure_tables( Plugin $plugin ) {
		$expected = self::expected_tables( $plugin );
		if ( empty( $expected ) ) {
			return array();
		}

		$hash = md5( implode( ',', array_keys( $expected ) ) );
		if ( get_transient( self::SCHEMA_TRANSIENT ) === $hash ) {
			return array();
		}

		$missing = self::missing_tables( array_keys( $expected ) );
		if ( ! empty( $missing ) ) {
			self::install_tables( $plugin );
			$missing = self::missing_tables( array_keys( $expected ) );
		}

		if ( empty( $missing ) ) {
			set_transient( self::SCHEMA_TRANSIENT, $hash, HOUR_IN_SECONDS );
			return array();
		}

		self::$missing = array();
		foreach ( $missing as $table ) {
			self::$missing[ $table ] = $expected[ $table ];
		}
		add_action( 'admin_notices', array( __CLASS__, 'render_missing_tables_notice' ) );
		return self::$missing;
	}

	/**
	 * Prints a persistent error notice listing tables the plugin could not create.
	 *
	 * @return void
	 */
	public static function render_missing_tables_notice() {
		if ( empty( self::$missing ) || ! current_user_can( Admin\Ajax::capability() ) ) {
			return;
		}
		$items = array();
		foreach ( self::$missing as $table => $module ) {
			$items[] = '<code>' . esc_html( $table ) . '</code> (' . esc_html( $module ) . ')';
		}
		wp_admin_notice(
			'<strong>' . esc_html__( 'Ayzeo GEO + SEO: database tables are missing.', 'ayzeo-geo-seo' ) . '</strong> '
			. esc_html__( 'The plugin tried to create them and failed. Check that the database user may create tables, then reload this page. Missing:', 'ayzeo-geo-seo' )
			. ' ' . implode( ', ', $items ),
			array(
				'type'        => 'error',
				'dismissible' => false,
				'paragraph_wrap' => true,
			)
		);
	}

	/**
	 * Full table names every module declares, mapped to the module id.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @return array<string,string>
	 */
	private static function expected_tables( Plugin $plugin ) {
		global $wpdb;
		$expected = array();
		foreach ( $plugin->modules() as $module ) {
			foreach ( $module->table_names() as $name ) {
				$expected[ $wpdb->prefix . $name ] = $module->id();
			}
		}
		return $expected;
	}

	/**
	 * Subset of the given full table names that do not exist.
	 *
	 * @param string[] $tables Full table names.
	 * @return string[]
	 */
	private static function missing_tables( array $tables ) {
		global $wpdb;
		$missing = array();
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	/**
	 * Creates or updates tables from every module.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @return void
	 */
	private static function install_tables( Plugin $plugin ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( $plugin->modules() as $module ) {
			foreach ( $module->install_tables() as $sql ) {
				dbDelta( $sql );
			}
		}
	}

	/**
	 * Schedules recurring events declared by modules.
	 *
	 * @param Plugin $plugin Plugin container.
	 * @return void
	 */
	private static function schedule_cron( Plugin $plugin ) {
		foreach ( $plugin->modules() as $module ) {
			foreach ( $module->cron_events() as $hook => $recurrence ) {
				if ( ! wp_next_scheduled( $hook ) ) {
					wp_schedule_event( time() + MINUTE_IN_SECONDS, $recurrence, $hook );
				}
			}
		}
	}
}
