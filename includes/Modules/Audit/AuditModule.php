<?php
/**
 * Site Audit module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\ListColumns;
use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Module;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local audit of the most important pages (guide section 8): page selection,
 * loopback fetch with content-only fallback, the pure-PHP engine, scoring,
 * storage in {prefix}ayzeo_audit_pages, chained cron batches and every surface
 * (Site Audit screen, Overview card, list column, row action, meta box).
 *
 * AJAX: ayzeo_audit_run, ayzeo_audit_progress, ayzeo_audit_page,
 * ayzeo_audit_report, ayzeo_audit_cancel, ayzeo_audit_settings,
 * ayzeo_audit_deep_scan.
 * Cron: ayzeo_audit_weekly (recurring, only while the weekly setting is on),
 * ayzeo_audit_tick (single events chained by the Runner).
 * Options: ayzeo_audit_progress, ayzeo_audit_lock (batch mutex); transient ayzeo_audit_site_<run>.
 * Capability: the plugin capability (manage_options) for every surface and
 * action, plus edit_post on the post for single-page audits and reports.
 * Actions offered to other modules: ayzeo_audit_request_run (start a run),
 * ayzeo_audit_page_analyzed (after each page), ayzeo_audit_run_started,
 * ayzeo_audit_run_finished. Filter ayzeo_audit_fix_for_check lets the Fixes
 * module attach fixes to failing checks.
 */
final class AuditModule extends Module {

	const PROGRESS_INTERVAL_MS = 5000;
	const STYLE_HANDLE         = 'ayzeo-audit';
	const SCREEN_SLUG          = 'ayzeo-audit';

	/**
	 * Store.
	 *
	 * @var Store|null
	 */
	private $store = null;

	/**
	 * Runner.
	 *
	 * @var Runner|null
	 */
	private $runner = null;

	/**
	 * Report builder.
	 *
	 * @var Report|null
	 */
	private $report = null;

	/**
	 * Column cache: post id => latest summary.
	 *
	 * @var array|null
	 */
	private $column_cache = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'audit';
	}

	/**
	 * Tables.
	 *
	 * @return string[]
	 */
	public function install_tables() {
		return array( Store::schema() );
	}

	/**
	 * Table names.
	 *
	 * @return string[]
	 */
	public function table_names() {
		return array( Store::TABLE );
	}

	/**
	 * Recurring events: the weekly run only while the setting is on. The tick
	 * event is a chain of single events owned by the Runner.
	 *
	 * @return array<string,string>
	 */
	public function cron_events() {
		if ( $this->settings()->get( 'weekly_audit', false ) ) {
			return array( Runner::HOOK_WEEKLY => 'weekly' );
		}
		return array();
	}

	/**
	 * Clears every event of the module, whatever the setting says.
	 *
	 * @return void
	 */
	public function deactivate() {
		wp_clear_scheduled_hook( Runner::HOOK_WEEKLY );
		wp_unschedule_hook( Runner::HOOK_TICK );
		delete_option( Runner::LOCK_OPTION );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'ayzeo_audit_screen', array( $this, 'render_screen' ) );
		add_action( 'ayzeo_screen_enqueue', array( $this, 'enqueue' ), 10, 3 );
		add_filter( 'ayzeo_load_assets', array( $this, 'load_assets' ), 10, 2 );
		add_filter( 'ayzeo_script_config', array( $this, 'script_config' ), 10, 2 );
		add_action( 'ayzeo_overview_cards', array( $this, 'render_overview_card' ), 30 );

		Ajax::register( 'ayzeo_audit_run', array( $this, 'ajax_run' ) );
		Ajax::register( 'ayzeo_audit_progress', array( $this, 'ajax_progress' ) );
		Ajax::register( 'ayzeo_audit_page', array( $this, 'ajax_page' ) );
		Ajax::register( 'ayzeo_audit_report', array( $this, 'ajax_report' ) );
		Ajax::register( 'ayzeo_audit_cancel', array( $this, 'ajax_cancel' ) );
		Ajax::register( 'ayzeo_audit_settings', array( $this, 'ajax_settings' ) );
		Ajax::register( 'ayzeo_audit_deep_scan', array( $this, 'ajax_deep_scan' ) );

		add_action( Runner::HOOK_TICK, array( $this, 'cron_tick' ) );
		add_action( Runner::HOOK_WEEKLY, array( $this, 'cron_weekly' ) );
		add_action( 'ayzeo_audit_request_run', array( $this, 'request_run' ) );

		ListColumns::register(
			'audit',
			static function () {
				return __( 'Ayzeo', 'ayzeo-geo-seo' );
			},
			array( $this, 'render_column' )
		);
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );

		add_filter( 'ayzeo_settings_defaults', array( $this, 'settings_defaults' ) );
		add_filter( 'ayzeo_settings_sanitize', array( $this, 'settings_sanitize' ), 10, 3 );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'sync_schedule' ), 10, 2 );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'sync_schedule_added' ), 10, 2 );
	}

	/* ---------- Services ---------- */

	/**
	 * Store.
	 *
	 * @return Store
	 */
	public function store() {
		if ( null === $this->store ) {
			$this->store = new Store();
		}
		return $this->store;
	}

	/**
	 * Runner.
	 *
	 * @return Runner
	 */
	public function runner() {
		if ( null === $this->runner ) {
			$fetcher      = new Fetcher();
			$api          = $this->project()->is_connected() ? $this->api() : null;
			$this->runner = new Runner(
				$this->store(),
				new PageSelector( $this->settings(), $api, $this->project() ),
				$fetcher,
				new SiteContext( $fetcher ),
				$this->settings()
			);
		}
		return $this->runner;
	}

	/**
	 * Report builder.
	 *
	 * @return Report
	 */
	public function report() {
		if ( null === $this->report ) {
			$this->report = new Report( $this->store(), new PlatformResults() );
		}
		return $this->report;
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	private function settings() {
		return $this->plugin->get( Settings::class );
	}

	/* ---------- Settings ---------- */

	/**
	 * Module settings defaults.
	 *
	 * @param array $defaults Defaults.
	 * @return array
	 */
	public function settings_defaults( $defaults ) {
		$defaults['audit_broken_links'] = false;
		$defaults['audit_pins']         = array();
		$defaults['audit_excludes']     = array();
		return $defaults;
	}

	/**
	 * Sanitises the module keys from the preferences form.
	 *
	 * @param array $clean   Sanitised settings so far.
	 * @param array $raw     Raw form values.
	 * @param array $current Settings before the update.
	 * @return array
	 */
	public function settings_sanitize( $clean, $raw, $current ) {
		if ( array_key_exists( 'audit_broken_links', $raw ) ) {
			$clean['audit_broken_links'] = ! empty( $raw['audit_broken_links'] );
		}
		foreach ( array( 'audit_pins', 'audit_excludes' ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = self::id_list( $raw[ $key ] );
			} elseif ( isset( $current[ $key ] ) ) {
				$clean[ $key ] = self::id_list( $current[ $key ] );
			}
		}
		return $clean;
	}

	/**
	 * Keeps the weekly event in step with the setting.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $value     New option value.
	 * @return void
	 */
	public function sync_schedule( $old_value = null, $value = null ) {
		$on = is_array( $value ) ? ! empty( $value['weekly_audit'] ) : (bool) $this->settings()->get( 'weekly_audit', false );
		if ( $on ) {
			if ( ! wp_next_scheduled( Runner::HOOK_WEEKLY ) ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', Runner::HOOK_WEEKLY );
			}
		} else {
			wp_clear_scheduled_hook( Runner::HOOK_WEEKLY );
		}
	}

	/**
	 * add_option_{option} target: the first save of the preferences creates
	 * the option, which fires add_option_* instead of update_option_*.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Stored value.
	 * @return void
	 */
	public function sync_schedule_added( $option, $value ) {
		$this->sync_schedule( null, $value );
	}

	/**
	 * Integer list from mixed input (array, comma separated string).
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	private static function id_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array();
		foreach ( $value as $item ) {
			$id = (int) $item;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/* ---------- Cron and cross-module entry points ---------- */

	/**
	 * Cron: next batch.
	 *
	 * @param string $run_id Run id.
	 * @return void
	 */
	public function cron_tick( $run_id = '' ) {
		$this->runner()->tick( (string) $run_id );
	}

	/**
	 * Cron: weekly run.
	 *
	 * @return void
	 */
	public function cron_weekly() {
		if ( ! $this->settings()->get( 'weekly_audit', false ) ) {
			wp_clear_scheduled_hook( Runner::HOOK_WEEKLY );
			return;
		}
		// An upgrade since the last visit: the run may use Search Console data then.
		if ( $this->project()->is_free() && $this->project()->needs_refresh() ) {
			$this->api()->refresh_project_info();
		}
		$progress = $this->runner()->start( 'weekly' );
		if ( ! empty( $progress['already_running'] ) ) {
			// A manual run is active: retry in an hour instead of skipping the week.
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, Runner::HOOK_WEEKLY );
		}
	}

	/**
	 * Action target for other modules (IndexNow, AI crawlers helper): starts a run.
	 *
	 * @return void
	 */
	public function request_run() {
		$this->runner()->start( 'request' );
	}

	/* ---------- Assets ---------- */

	/**
	 * Loads the plugin assets on the post edit screen (meta box).
	 *
	 * @param bool   $load        Current decision.
	 * @param string $hook_suffix Hook suffix.
	 * @return bool
	 */
	public function load_assets( $load, $hook_suffix ) {
		return $load || 'post.php' === $hook_suffix;
	}

	/**
	 * Enqueues the audit script and styles where the surfaces live.
	 *
	 * @param string                    $slug   Screen slug or hook suffix.
	 * @param \Ayzeo\WP\Admin\Screen|null $screen Screen.
	 * @param Assets                    $assets Assets.
	 * @return void
	 */
	public function enqueue( $slug, $screen, $assets ) {
		if ( ! in_array( $slug, array( self::SCREEN_SLUG, 'edit.php', 'post.php', 'ayzeo-overview' ), true ) ) {
			return;
		}
		wp_register_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/audit.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
		wp_enqueue_style( self::STYLE_HANDLE );
		if ( 'ayzeo-overview' !== $slug && $assets instanceof Assets ) {
			$assets->enqueue_screen_script( 'audit' );
		}
	}

	/**
	 * Adds the audit keys to window.ayzeoConfig.
	 *
	 * @param array  $config Config.
	 * @param string $slug   Screen slug or hook suffix.
	 * @return array
	 */
	public function script_config( $config, $slug ) {
		if ( ! in_array( $slug, array( self::SCREEN_SLUG, 'edit.php', 'post.php' ), true ) ) {
			return $config;
		}
		$progress        = $this->runner()->progress();
		$config['audit'] = array(
			'progressIntervalMs' => self::PROGRESS_INTERVAL_MS,
			'screenUrl'          => Menu::url( self::SCREEN_SLUG ),
			'isRunning'          => $progress['is_running'],
			'runId'              => $progress['run_id'],
			'connected'          => $this->project()->is_connected(),
			'deepScanAvailable'  => $this->can_deep_scan(),
		);
		return $config;
	}

	/* ---------- AJAX ---------- */

	/**
	 * Starts a run.
	 *
	 * @return array
	 */
	public function ajax_run() {
		$progress = $this->runner()->start( 'manual' );
		if ( ! empty( $progress['already_running'] ) ) {
			return array(
				'message'  => __( 'An audit is already running.', 'ayzeo-geo-seo' ),
				'progress' => $progress,
			);
		}
		if ( Runner::STATUS_FAILED === $progress['status'] && in_array( 'no_pages', $progress['errors'], true ) ) {
			throw new AjaxError( esc_html__( 'No published pages were found to audit.', 'ayzeo-geo-seo' ), 'validation', 400 );
		}
		return array(
			'message'  => $progress['is_running'] ? __( 'Audit started. The first pages are done; the rest run in the background.', 'ayzeo-geo-seo' ) : __( 'Audit finished.', 'ayzeo-geo-seo' ),
			'progress' => $progress,
		);
	}

	/**
	 * Progress for polling.
	 *
	 * @return array
	 */
	public function ajax_progress() {
		return array( 'progress' => $this->runner()->progress() );
	}

	/**
	 * Cancels the run.
	 *
	 * @return array
	 */
	public function ajax_cancel() {
		return array(
			'message'  => __( 'Audit cancelled. Pages already scanned are kept.', 'ayzeo-geo-seo' ),
			'progress' => $this->runner()->cancel(),
		);
	}

	/**
	 * Audits one page now (row action, meta box, rescan).
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_page( Request $request ) {
		$post_id = $request->int( 'post_id' );
		$url     = $request->url( 'url' );
		if ( $post_id > 0 ) {
			$this->require_post_access( $post_id );
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || '' !== (string) $post->post_password ) {
				throw new AjaxError( esc_html__( 'Only published, public pages without a password can be audited.', 'ayzeo-geo-seo' ) );
			}
			$url = '';
		} else {
			if ( '' === $url ) {
				$url = home_url( '/' );
			}
			if ( ! $this->is_local_url( $url ) ) {
				throw new AjaxError( esc_html__( 'Only URLs of this site can be audited.', 'ayzeo-geo-seo' ) );
			}
		}
		$throttle = 'ayzeo_audit_single_' . ( $post_id > 0 ? $post_id : Store::url_hash( $url ) );
		if ( get_transient( $throttle ) ) {
			throw new AjaxError( esc_html__( 'This page was audited a moment ago. Wait a few seconds before running it again.', 'ayzeo-geo-seo' ), 'rate_limited', 429 );
		}
		set_transient( $throttle, 1, 15 );
		$row = $this->runner()->audit_post( $post_id, $url );
		if ( empty( $row['id'] ) ) {
			throw new AjaxError( esc_html__( 'The audit result could not be stored.', 'ayzeo-geo-seo' ), 'server_error', 500 );
		}
		$stored = $this->store()->get( (int) $row['id'] );
		$report = $this->report()->build( $stored ? $stored : $this->store()->decode( $row ) );
		return array(
			/* translators: %s: page title */
			'message' => sprintf( __( 'Audited "%s".', 'ayzeo-geo-seo' ), self::plain_title( $report['title'] ) ),
			'report'  => $this->report_payload( $report ),
		);
	}

	/**
	 * Report of a page (drawer).
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_report( Request $request ) {
		$row_id  = $request->int( 'row_id' );
		$post_id = $request->int( 'post_id' );
		$row     = null;
		if ( $row_id > 0 ) {
			$row = $this->store()->get( $row_id );
		} elseif ( $post_id > 0 ) {
			$row = $this->store()->latest_for_post( $post_id );
		} else {
			$url = $request->url( 'url', home_url( '/' ) );
			$row = $this->store()->latest_for_url( $url );
		}
		if ( ! $row ) {
			throw new AjaxError( esc_html__( 'This page has not been audited yet.', 'ayzeo-geo-seo' ), 'not_found', 404 );
		}
		if ( (int) $row['post_id'] > 0 ) {
			$this->require_post_access( (int) $row['post_id'] );
		} elseif ( ! current_user_can( Ajax::capability() ) ) {
			throw new AjaxError( esc_html__( 'You are not allowed to do this.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
		}
		return array( 'report' => $this->report_payload( $this->report()->build( $row ) ) );
	}

	/**
	 * Saves audit settings (Audit screen card, meta box pin and exclude toggles).
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_settings( Request $request ) {
		$settings = $this->settings();
		$op       = $request->key( 'op', 'save' );
		$pins     = self::id_list( $settings->get( 'audit_pins', array() ) );
		$excludes = self::id_list( $settings->get( 'audit_excludes', array() ) );

		if ( in_array( $op, array( 'pin', 'unpin', 'exclude', 'include' ), true ) ) {
			$post_id = $request->int( 'post_id' );
			if ( $post_id <= 0 && $request->has( 'ref' ) ) {
				$post_id = $this->resolve_post_ref( $request->text( 'ref' ) );
			}
			$adding = in_array( $op, array( 'pin', 'exclude' ), true );
			if ( $post_id <= 0 || ( $adding && ! get_post( $post_id ) ) ) {
				throw new AjaxError( esc_html__( 'Enter a post ID or a URL of this site.', 'ayzeo-geo-seo' ) );
			}
			$pins     = array_values( array_diff( $pins, array( $post_id ) ) );
			$excludes = array_values( array_diff( $excludes, array( $post_id ) ) );
			if ( 'pin' === $op ) {
				$pins[] = $post_id;
			} elseif ( 'exclude' === $op ) {
				$excludes[] = $post_id;
			}
			$settings->set( 'audit_pins', $pins );
			$settings->set( 'audit_excludes', $excludes );
			return array(
				'message'  => __( 'Audit settings saved.', 'ayzeo-geo-seo' ),
				'pins'     => $this->post_refs( $pins ),
				'excludes' => $this->post_refs( $excludes ),
				'post'     => array(
					'id'       => $post_id,
					'pinned'   => in_array( $post_id, $pins, true ),
					'excluded' => in_array( $post_id, $excludes, true ),
				),
			);
		}

		if ( $request->has( 'audit_page_count' ) ) {
			$settings->set( 'audit_page_count', max( 5, min( 100, $request->int( 'audit_page_count', 20 ) ) ) );
		}
		if ( $request->has( 'weekly_audit' ) ) {
			$settings->set( 'weekly_audit', $request->bool( 'weekly_audit' ) );
		}
		if ( $request->has( 'audit_broken_links' ) ) {
			$settings->set( 'audit_broken_links', $request->bool( 'audit_broken_links' ) );
		}
		$this->sync_schedule( null, $settings->all() );

		return array(
			'message'  => __( 'Audit settings saved.', 'ayzeo-geo-seo' ),
			'settings' => array(
				'audit_page_count'   => (int) $settings->get( 'audit_page_count', 20 ),
				'weekly_audit'       => (bool) $settings->get( 'weekly_audit', false ),
				'audit_broken_links' => (bool) $settings->get( 'audit_broken_links', false ),
			),
			'pins'     => $this->post_refs( $pins ),
			'excludes' => $this->post_refs( $excludes ),
		);
	}

	/**
	 * Asks the Analysis module for a platform deep scan of a page.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_deep_scan( Request $request ) {
		if ( ! $this->project()->is_connected() ) {
			throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), 'no_token', 400 );
		}
		$post_id = $request->int( 'post_id' );
		$url     = $post_id > 0 ? (string) get_permalink( $post_id ) : $request->url( 'url', home_url( '/' ) );
		if ( '' === $url || ! $this->is_local_url( $url ) ) {
			throw new AjaxError( esc_html__( 'Only URLs of this site can be scanned.', 'ayzeo-geo-seo' ) );
		}
		if ( ! has_action( 'ayzeo_analysis_request_scan' ) ) {
			throw new AjaxError( esc_html__( 'Deep scans are not available in this version of the plugin.', 'ayzeo-geo-seo' ), 'not_found', 404 );
		}

		/**
		 * Asks the Analysis module to run a platform scan of a URL.
		 *
		 * @param string $url     URL.
		 * @param int    $post_id Post id (0 for the home page).
		 */
		do_action( 'ayzeo_analysis_request_scan', $url, $post_id );

		return array(
			'message' => __( 'Deep scan requested. The Ayzeo checks appear in this report when the platform has finished.', 'ayzeo-geo-seo' ),
			'url'     => $url,
		);
	}

	/* ---------- Surfaces ---------- */

	/**
	 * Site Audit screen body.
	 *
	 * @param \Ayzeo\WP\Admin\Screen $screen Screen.
	 * @return void
	 */
	public function render_screen( $screen ) {
		$run      = $this->store()->latest_run();
		$rows     = $run ? $this->store()->pages_for_run( $run['run_id'] ) : array();
		$summary  = $this->store()->site_summary( $run ? $run['run_id'] : '', $rows );
		$progress = $this->runner()->progress();
		$settings = $this->settings();
		$pages    = array();
		foreach ( $rows as $row ) {
			$pages[] = $this->page_summary( $row );
		}
		View::render(
			'audit-screen',
			array(
				'summary'       => $summary,
				'severity'      => Catalogue::severity_counts( $summary['issues_by_check'] ),
				'site_items'    => $this->report()->site_items( $summary['site_checks'], $summary['site_evidence'] ),
				'site_issues'   => $this->count_site_issues( $summary['site_checks'] ),
				'pages'         => $pages,
				'progress'      => $progress,
				'has_rows'      => ! empty( $pages ),
				'last_run'      => '' !== $summary['scanned_at'] ? $this->format_gmt( $summary['scanned_at'] ) : '',
				'connected'     => $this->project()->is_connected(),
				'deep_scan'     => $this->can_deep_scan(),
				'settings'      => array(
					'audit_page_count'   => (int) $settings->get( 'audit_page_count', 20 ),
					'weekly_audit'       => (bool) $settings->get( 'weekly_audit', false ),
					'audit_broken_links' => (bool) $settings->get( 'audit_broken_links', false ),
				),
				'pins'          => $this->post_refs( self::id_list( $settings->get( 'audit_pins', array() ) ) ),
				'excludes'      => $this->post_refs( self::id_list( $settings->get( 'audit_excludes', array() ) ) ),
				'next_weekly'   => wp_next_scheduled( Runner::HOOK_WEEKLY ) ? $this->format_timestamp( wp_next_scheduled( Runner::HOOK_WEEKLY ) ) : '',
				'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
				'issue_labels'  => $this->issue_labels( $summary['issues_by_check'], 5 ),
				'screen'        => $screen,
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Overview card.
	 *
	 * @param array $context connected, pro, screen.
	 * @return void
	 */
	public function render_overview_card( $context ) {
		$summary  = $this->store()->site_summary();
		$progress = $this->runner()->progress();
		View::render(
			'audit-overview-card',
			array(
				'summary'     => $summary,
				'severity'    => Catalogue::severity_counts( $summary['issues_by_check'] ),
				'site_issues' => $this->count_site_issues( $summary['site_checks'] ),
				'last_run'    => '' !== $summary['scanned_at'] ? $this->format_gmt( $summary['scanned_at'] ) : '',
				'running'     => $progress['is_running'],
				'audit_url'   => Menu::url( self::SCREEN_SLUG ),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * "Ayzeo" list column: score chip plus issue count.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Column key.
	 * @return void
	 */
	public function render_column( $post_id, $key ) {
		$latest = $this->column_summary( (int) $post_id );
		View::render(
			'audit-column',
			array(
				'post_id' => (int) $post_id,
				'latest'  => $latest,
				'tier'    => $latest ? Report::tier( $latest['score'] ) : 'none',
				'can_run' => current_user_can( Ajax::capability() ) && current_user_can( 'edit_post', (int) $post_id ) && 'publish' === get_post_status( (int) $post_id ),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Row action "Audit this page".
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || '' !== (string) $post->post_password || ! current_user_can( Ajax::capability() ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$actions['ayzeo_audit'] = sprintf(
			'<a href="#" class="ayzeo-audit-link" data-ayzeo-action="audit-page" data-post-id="%1$d">%2$s</a>',
			(int) $post->ID,
			esc_html__( 'Audit this page', 'ayzeo-geo-seo' )
		);
		return $actions;
	}

	/**
	 * Classic meta box on the edit screens of viewable post types.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 * @return void
	 */
	public function add_meta_box( $post_type, $post ) {
		if ( ! is_post_type_viewable( $post_type ) || 'attachment' === $post_type || ! current_user_can( Ajax::capability() ) ) {
			return;
		}
		if ( $post instanceof \WP_Post && 'auto-draft' === $post->post_status ) {
			return;
		}
		add_meta_box( 'ayzeo-audit', __( 'Ayzeo audit', 'ayzeo-geo-seo' ), array( $this, 'render_meta_box' ), $post_type, 'side', 'default' );
	}

	/**
	 * Meta box body.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		$row      = $this->store()->latest_for_post( (int) $post->ID );
		$settings = $this->settings();
		View::render(
			'audit-meta-box',
			array(
				'post_id'   => (int) $post->ID,
				'published' => 'publish' === $post->post_status,
				'row'       => $row,
				'summary'   => $row ? $this->page_summary( $row ) : null,
				'pinned'    => in_array( (int) $post->ID, self::id_list( $settings->get( 'audit_pins', array() ) ), true ),
				'excluded'  => in_array( (int) $post->ID, self::id_list( $settings->get( 'audit_excludes', array() ) ), true ),
				'audit_url' => Menu::url( self::SCREEN_SLUG ),
			),
			__DIR__ . '/views'
		);
	}

	/* ---------- Helpers ---------- */

	/**
	 * Page row summary for tables and boxes.
	 *
	 * @param array $row Decoded row.
	 * @return array
	 */
	private function page_summary( array $row ) {
		$post_id = (int) $row['post_id'];
		$type    = isset( $row['extras']['post_type'] ) ? (string) $row['extras']['post_type'] : '';
		$object  = '' !== $type && 'home' !== $type ? get_post_type_object( $type ) : null;
		return array(
			'id'          => (int) $row['id'],
			'post_id'     => $post_id,
			'url'         => $row['url'],
			'title'       => Report::title_for( $row ),
			'type'        => $object && isset( $object->labels->singular_name ) ? $object->labels->singular_name : ( 'home' === $type ? __( 'Home', 'ayzeo-geo-seo' ) : $type ),
			'score'       => $row['score'],
			'tier'        => Report::tier( $row['score'] ),
			'mode'        => $row['mode'],
			'issues'      => (int) $row['issues_count'],
			'top_issues'  => Report::top_issues( $row, 3 ),
			'scanned_at'  => $this->format_gmt( $row['scanned_at'] ),
			'http_status' => $row['http_status'],
			'edit_url'    => $post_id > 0 ? get_edit_post_link( $post_id, 'raw' ) : '',
			'can_edit'    => $post_id > 0 && current_user_can( 'edit_post', $post_id ),
		);
	}

	/**
	 * Whether the plan and the installed modules allow a platform deep scan.
	 *
	 * @return bool
	 */
	private function can_deep_scan() {
		return $this->project()->is_connected() && ! $this->project()->is_free() && has_action( 'ayzeo_analysis_request_scan' );
	}

	/**
	 * Report payload for the browser: rendered HTML plus the numbers the
	 * caller updates in place.
	 *
	 * @param array $report Report::build() result.
	 * @return array
	 */
	private function report_payload( array $report ) {
		return array(
			'html'       => View::capture(
				'audit-report',
				array(
					'report'      => $report,
					'deep_scan'   => $this->can_deep_scan(),
					'connected'   => $this->project()->is_connected(),
					'free'        => $this->project()->is_free(),
					'billing_url' => $this->project()->deep_link( 'billing' ),
					'scanned'     => $this->format_gmt( $report['scanned_at'] ),
				),
				__DIR__ . '/views'
			),
			'title'      => self::plain_title( $report['title'] ),
			'post_id'    => $report['post_id'],
			'row_id'     => $report['id'],
			'url'        => $report['url'],
			'score'      => $report['score'],
			'tier'       => $report['tier'],
			'issues'     => $report['issues'],
			'scanned_at' => $this->format_gmt( $report['scanned_at'] ),
			'mode'       => $report['mode'],
		);
	}

	/**
	 * Title without the entities the_title filters add, for JSON payloads
	 * that the browser inserts as text.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function plain_title( $title ) {
		return html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Latest summary for a post in the list table (batched per request).
	 *
	 * @param int $post_id Post id.
	 * @return array|null
	 */
	private function column_summary( $post_id ) {
		if ( null === $this->column_cache ) {
			global $wp_query;
			$ids = array();
			if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				foreach ( $wp_query->posts as $post ) {
					if ( isset( $post->ID ) ) {
						$ids[] = (int) $post->ID;
					}
				}
			}
			$this->column_cache = array_fill_keys( $ids, null );
			foreach ( $this->store()->latest_for_posts( $ids ) as $id => $latest ) {
				$this->column_cache[ $id ] = $latest;
			}
		}
		if ( array_key_exists( $post_id, $this->column_cache ) ) {
			return $this->column_cache[ $post_id ];
		}
		$row = $this->store()->latest_for_post( $post_id );
		if ( ! $row ) {
			$this->column_cache[ $post_id ] = null;
			return null;
		}
		$this->column_cache[ $post_id ] = array(
			'id'           => (int) $row['id'],
			'score'        => $row['score'],
			'issues_count' => (int) $row['issues_count'],
			'scanned_at'   => $row['scanned_at'],
			'mode'         => $row['mode'],
		);
		return $this->column_cache[ $post_id ];
	}

	/**
	 * Failing site checks.
	 *
	 * @param array $site_checks id => value.
	 * @return int
	 */
	private function count_site_issues( array $site_checks ) {
		$count = 0;
		foreach ( $site_checks as $value ) {
			if ( false === $value ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Most frequent issues with labels.
	 *
	 * @param array $issues_by_check id => count.
	 * @param int   $limit           Items.
	 * @return array[] id, label, count, severity
	 */
	private function issue_labels( array $issues_by_check, $limit ) {
		$out = array();
		foreach ( array_slice( $issues_by_check, 0, $limit, true ) as $id => $count ) {
			$out[] = array(
				'id'       => $id,
				'label'    => Catalogue::label( $id ),
				'count'    => (int) $count,
				'severity' => Catalogue::severity( $id ),
			);
		}
		return $out;
	}

	/**
	 * Titles and links for a list of post ids.
	 *
	 * @param int[] $ids Post ids.
	 * @return array[] id, title, url, edit_url
	 */
	private function post_refs( array $ids ) {
		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			$out[] = array(
				'id'       => (int) $id,
				'title'    => '' !== $post->post_title ? $post->post_title : '#' . (int) $id,
				'url'      => (string) get_permalink( $post ),
				'edit_url' => (string) get_edit_post_link( $post, 'raw' ),
			);
		}
		return $out;
	}

	/**
	 * Post id from an id or a URL of this site.
	 *
	 * @param string $ref Reference.
	 * @return int
	 */
	private function resolve_post_ref( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return 0;
		}
		if ( ctype_digit( $ref ) ) {
			return (int) $ref;
		}
		if ( ! $this->is_local_url( $ref ) ) {
			return 0;
		}
		return (int) url_to_postid( $ref );
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_local_url( $url ) {
		if ( false === wp_http_validate_url( $url ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' === $host || '' === $home ) {
			return false;
		}
		return preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $home );
	}

	/**
	 * Requires edit rights on a post. Plugin administrators always pass, so
	 * reports of since-deleted posts stay readable.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	private function require_post_access( $post_id ) {
		if ( current_user_can( Ajax::capability() ) && ! get_post( (int) $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', (int) $post_id ) ) {
			throw new AjaxError( esc_html__( 'You are not allowed to do this.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
		}
	}

	/**
	 * Formats a GMT MySQL datetime in the site timezone.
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
	 * Formats a timestamp in the site timezone.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	private function format_timestamp( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}
}
