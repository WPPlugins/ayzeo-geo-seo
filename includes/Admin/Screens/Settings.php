<?php
/**
 * Settings screen.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Notices;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\Screen;
use Ayzeo\WP\Api\ErrorMapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connection card, token form, preferences and diagnostics.
 *
 * AJAX: ayzeo_test_token, ayzeo_save_token, ayzeo_disconnect,
 * ayzeo_refresh_project, ayzeo_loopback_test. Preferences post to
 * admin-post.php?action=ayzeo_save_settings.
 */
final class Settings extends Screen {

	const LOOPBACK_TRANSIENT = 'ayzeo_loopback_result';

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-settings';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Settings', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Connection to your Ayzeo project, plugin preferences and diagnostics.', 'ayzeo-geo-seo' );
	}

	/**
	 * Script.
	 *
	 * @return string
	 */
	public function script() {
		return 'settings';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Ajax::register( 'ayzeo_test_token', array( $this, 'ajax_test_token' ) );
		Ajax::register( 'ayzeo_save_token', array( $this, 'ajax_save_token' ) );
		Ajax::register( 'ayzeo_disconnect', array( $this, 'ajax_disconnect' ) );
		Ajax::register( 'ayzeo_refresh_project', array( $this, 'ajax_refresh_project' ) );
		Ajax::register( 'ayzeo_loopback_test', array( $this, 'ajax_loopback_test' ) );
		add_action( 'admin_post_ayzeo_save_settings', array( $this, 'handle_save' ) );
	}

	/**
	 * Header actions.
	 *
	 * @return array
	 */
	public function header_actions() {
		$project = $this->project();
		if ( ! $project->is_connected() ) {
			return array(
				array(
					'label'    => __( 'Start free trial', 'ayzeo-geo-seo' ),
					'href'     => $project->deep_link( 'trial' ),
					'external' => true,
				),
			);
		}
		return array(
			array(
				'label'    => __( 'Project settings on Ayzeo', 'ayzeo-geo-seo' ),
				'href'     => $project->deep_link( 'settings' ),
				'external' => true,
			),
		);
	}

	/**
	 * Tests a token without storing it.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_test_token( Request $request ) {
		$token = $request->text( 'token' );
		if ( '' === $token ) {
			throw new AjaxError( esc_html__( 'Enter a token to test.', 'ayzeo-geo-seo' ) );
		}
		$response = $this->api()->with_token( $token )->project_info( false );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$this->require_project( $response );
		return array(
			'message' => __( 'Token is valid.', 'ayzeo-geo-seo' ),
			'project' => $this->project_summary( (array) $response->get( 'project', array() ) ),
		);
	}

	/**
	 * Validates and stores a token.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_save_token( Request $request ) {
		$token = $request->text( 'token' );
		if ( '' === $token ) {
			throw new AjaxError( esc_html__( 'Enter a token to save.', 'ayzeo-geo-seo' ) );
		}
		$response = $this->api()->with_token( $token )->project_info( false );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$this->require_project( $response );
		$project = $this->project();
		$project->set_token( $token );
		$project->store( (array) $response->get( 'project', array() ), (int) $response->get( 'apiVersion', 1 ) );
		$this->api()->cache()->flush();

		return array(
			'message' => __( 'Connected. Project information saved.', 'ayzeo-geo-seo' ),
			'project' => $this->project_summary( $project->get() ),
			'reload'  => true,
		);
	}

	/**
	 * Removes the token and the project.
	 *
	 * @return array
	 */
	public function ajax_disconnect() {
		$this->project()->set_token( '' );
		$this->api()->cache()->flush();
		return array(
			'message' => __( 'Disconnected. The token was removed from this site.', 'ayzeo-geo-seo' ),
			'reload'  => true,
		);
	}

	/**
	 * Refreshes the stored project information.
	 *
	 * @return array
	 */
	public function ajax_refresh_project() {
		$response = $this->api()->refresh_project_info();
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		return array(
			'message' => __( 'Project information refreshed.', 'ayzeo-geo-seo' ),
			'project' => $this->project_summary( $this->project()->get() ),
			'reload'  => true,
		);
	}

	/**
	 * Fetches the home URL from the server itself.
	 *
	 * @return array
	 */
	public function ajax_loopback_test() {
		$result = $this->run_loopback();
		return array(
			'message'  => $result['ok']
				? __( 'Loopback request succeeded.', 'ayzeo-geo-seo' )
				: __( 'Loopback request failed. Local audits fall back to content-only mode.', 'ayzeo-geo-seo' ),
			'loopback' => $result,
		);
	}

	/**
	 * Saves preferences posted to admin-post.php.
	 *
	 * @return void
	 */
	public function handle_save() {
		check_admin_referer( $this->nonce_action( 'save' ) );
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ayzeo-geo-seo' ), 403 );
		}

		$raw = array();
		if ( isset( $_POST['ayzeo'] ) && is_array( $_POST['ayzeo'] ) ) {
			$raw = map_deep( wp_unslash( $_POST['ayzeo'] ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by map_deep.
		}

		$this->settings()->update( $raw );
		Notices::add( __( 'Settings saved.', 'ayzeo-geo-seo' ) );
		wp_safe_redirect( $this->url( array( 'updated' => '1' ) ) );
		exit;
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		$project = $this->project();
		$info    = $project->get();
		$token   = $project->token();

		$diagnostics = $this->diagnostics();

		return array(
			'connected'    => $project->is_connected(),
			'has_token'    => $project->has_token(),
			'project'      => $info,
			'plan_label'   => $project->plan_label(),
			'is_pro'       => $project->is_pro(),
			'deep_links'   => $project->deep_links(),
			'token_hint'   => '' !== $token ? substr( $token, -4 ) : '',
			'limits'       => array(
				'ai_queries' => $project->limit_summary( 'aiQueriesPerDay', 'aiQueriesUsedToday' ),
				'scans'      => $project->limit_summary( 'advancedScansPerDay', 'advancedScansUsedToday' ),
				'drafts'     => $project->limit_summary( 'aiInstructionsDraftsPerDay', 'aiInstructionsDraftsUsedToday' ),
			),
			'models'       => array(
				'enabled'  => $project->enabled_models(),
				'runnable' => $project->runnable_models(),
			),
			'connected_at' => $this->format_gmt( $info['connected_at'] ),
			'updated_at'   => $this->format_gmt( $info['updated_at'] ),
			'last_call'    => $this->format_last_call( $project->last_call() ),
			'settings'     => $this->settings()->all(),
			'has_sections' => has_action( 'ayzeo_settings_sections' ),
			'save_action'  => admin_url( 'admin-post.php' ),
			'nonce_action' => $this->nonce_action( 'save' ),
			'diagnostics'  => $diagnostics,
			'debug_text'   => $this->debug_text( $diagnostics ),
			'screen'       => $this,
		);
	}

	/**
	 * Fails when the envelope carries no project object.
	 *
	 * @param \Ayzeo\WP\Api\Response $response Successful response.
	 * @return void
	 */
	private function require_project( \Ayzeo\WP\Api\Response $response ) {
		$project = $response->get( 'project' );
		if ( ! is_array( $project ) || empty( $project['id'] ) ) {
			$code = ErrorMapper::INVALID_RESPONSE;
			throw new AjaxError( esc_html( ErrorMapper::message_for_code( $code ) ), $code, 502 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message is escaped; $code is a constant used as JSON key.
		}
	}

	/**
	 * Subset of the project safe to send to the browser.
	 *
	 * @param array $project Project array.
	 * @return array
	 */
	private function project_summary( array $project ) {
		$plan = isset( $project['plan'] ) ? sanitize_text_field( (string) $project['plan'] ) : '';
		return array(
			'name'   => isset( $project['name'] ) ? sanitize_text_field( (string) $project['name'] ) : '',
			'domain' => isset( $project['domain'] ) ? sanitize_text_field( (string) $project['domain'] ) : '',
			'plan'   => $plan,
		);
	}

	/**
	 * Runs and stores the loopback test.
	 *
	 * @return array
	 */
	private function run_loopback() {
		$started  = microtime( true );
		$verify   = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'   => 10,
				'sslverify' => $verify,
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$elapsed  = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$result = array(
				'ok'      => false,
				'status'  => 0,
				'message' => $response->get_error_message(),
				'ms'      => $elapsed,
			);
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$result = array(
				'ok'      => $status >= 200 && $status < 400,
				'status'  => $status,
				'message' => '',
				'ms'      => $elapsed,
			);
		}
		$result['at'] = current_time( 'mysql', true );
		set_transient( self::LOOPBACK_TRANSIENT, $result, HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Environment facts for the diagnostics card.
	 *
	 * @return array
	 */
	private function diagnostics() {
		global $wp_version;

		$extensions = array();
		foreach ( array( 'dom', 'mbstring', 'json', 'curl' ) as $extension ) {
			$extensions[ $extension ] = extension_loaded( $extension );
		}

		$events = array();
		foreach ( $this->plugin->modules() as $module ) {
			foreach ( $module->cron_events() as $hook => $recurrence ) {
				$next            = wp_next_scheduled( $hook );
				$events[ $hook ] = array(
					'recurrence' => $recurrence,
					'next'       => $next ? $this->format_timestamp( $next ) : '',
				);
			}
		}

		$loopback = get_transient( self::LOOPBACK_TRANSIENT );

		return array(
			'plugin_version' => AYZEO_PLUGIN_VERSION,
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'multisite'      => is_multisite(),
			'extensions'     => $extensions,
			'loopback'       => is_array( $loopback ) ? $loopback : null,
			'cron_disabled'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'cron_alternate' => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'cron_events'    => $events,
			'api_base'       => AYZEO_API_BASE_URL,
		);
	}

	/**
	 * Plain text block for the "Copy debug info" box.
	 *
	 * @param array $d Diagnostics.
	 * @return string
	 */
	private function debug_text( array $d ) {
		$project = $this->project();
		$lines   = array(
			'Ayzeo GEO ' . $d['plugin_version'],
			'WordPress ' . $d['wp_version'] . ( $d['multisite'] ? ' (multisite)' : '' ),
			'PHP ' . $d['php_version'],
			'Home URL: ' . home_url( '/' ),
			'API base: ' . $d['api_base'],
		);
		$loaded  = array();
		foreach ( $d['extensions'] as $name => $ok ) {
			$loaded[] = $name . ( $ok ? ': yes' : ': missing' );
		}
		$lines[] = 'Extensions: ' . implode( ', ', $loaded );
		if ( $d['loopback'] ) {
			$lines[] = 'Loopback: ' . ( $d['loopback']['ok'] ? 'ok' : 'failed' ) . ' (HTTP ' . $d['loopback']['status'] . ', ' . $d['loopback']['ms'] . ' ms' . ( '' !== $d['loopback']['message'] ? ', ' . $d['loopback']['message'] : '' ) . ')';
		} else {
			$lines[] = 'Loopback: not tested';
		}
		$lines[] = 'WP-Cron: ' . ( $d['cron_disabled'] ? 'disabled (DISABLE_WP_CRON)' : 'enabled' ) . ( $d['cron_alternate'] ? ', alternate' : '' );
		foreach ( $d['cron_events'] as $hook => $event ) {
			$lines[] = 'Event ' . $hook . ': ' . $event['recurrence'] . ', next ' . ( '' !== $event['next'] ? $event['next'] : 'not scheduled' );
		}
		$lines[] = 'Connected: ' . ( $project->is_connected() ? 'yes (' . $project->domain() . ', ' . $project->plan_label() . ')' : 'no' );
		$call    = $project->last_call();
		if ( $call ) {
			$lines[] = 'Last API call: ' . $call['path'] . ' HTTP ' . $call['status'] . ( '' !== $call['code'] ? ' ' . $call['code'] : '' ) . ' at ' . $call['at'] . ' UTC';
		}
		$lines[] = 'Theme: ' . wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' );

		$plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $plugin ) {
			if ( is_plugin_active( $file ) ) {
				$plugins[] = $plugin['Name'] . ' ' . $plugin['Version'];
			}
		}
		$lines[] = 'Active plugins: ' . implode( '; ', $plugins );

		return implode( "\n", $lines );
	}

	/**
	 * Formats a GMT MySQL datetime in the site's timezone and format.
	 *
	 * @param string $mysql Datetime.
	 * @return string
	 */
	private function format_gmt( $mysql ) {
		if ( '' === (string) $mysql ) {
			return '';
		}
		$timestamp = strtotime( $mysql . ' UTC' );
		return $timestamp ? $this->format_timestamp( $timestamp ) : '';
	}

	/**
	 * Formats a Unix timestamp in the site's timezone and format.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	private function format_timestamp( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}

	/**
	 * Human readable last API call.
	 *
	 * @param array|null $call Stored call.
	 * @return string
	 */
	private function format_last_call( $call ) {
		if ( ! $call ) {
			return '';
		}
		$when   = $this->format_gmt( $call['at'] );
		$status = (int) $call['status'];
		if ( $status >= 200 && $status < 300 ) {
			/* translators: 1: date and time, 2: API path */
			return sprintf( __( '%1$s, %2$s, succeeded', 'ayzeo-geo-seo' ), $when, $call['path'] );
		}
		$reason = '' !== $call['code'] ? ErrorMapper::message_for_code( $call['code'] ) : '';
		/* translators: 1: date and time, 2: API path, 3: HTTP status */
		return sprintf( __( '%1$s, %2$s, failed with HTTP %3$d.', 'ayzeo-geo-seo' ), $when, $call['path'], $status ) . ( '' !== $reason ? ' ' . $reason : '' );
	}
}
