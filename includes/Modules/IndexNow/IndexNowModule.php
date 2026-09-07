<?php
/**
 * IndexNow module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\ListColumns;
use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Notices;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatic IndexNow submission of published, updated and removed URLs.
 *
 * Option ayzeo_indexnow (Settings), table {prefix}ayzeo_indexnow_log (Queue),
 * cron ayzeo_indexnow_dispatch (hourly), ayzeo_indexnow_dispatch_now (single,
 * debounced) and ayzeo_indexnow_cleanup (daily, 30 day retention).
 *
 * AJAX: ayzeo_indexnow_save, ayzeo_indexnow_verify_key, ayzeo_indexnow_rotate_key,
 * ayzeo_indexnow_resume, ayzeo_indexnow_submit_now, ayzeo_indexnow_bulk,
 * ayzeo_indexnow_log, ayzeo_indexnow_dispatch.
 *
 * Surfaces: "IndexNow" tab on Indexing and Crawlers (priority 5), section on
 * the Settings screen, Overview card (priority 30), WP Dashboard widget
 * "Ayzeo" (other modules add rows through ayzeo_dashboard_widget_rows),
 * list column "IndexNow" and row action "Submit to IndexNow now".
 */
final class IndexNowModule extends Module {

	const TAB_ID         = 'indexnow';
	const WIDGET_ID      = 'ayzeo';
	const STYLE_HANDLE   = 'ayzeo-indexnow';
	const BING_WEBMASTER = 'https://www.bing.com/webmasters/';

	/**
	 * Settings.
	 *
	 * @var Settings|null
	 */
	private $settings = null;

	/**
	 * Key.
	 *
	 * @var Key|null
	 */
	private $key = null;

	/**
	 * Eligibility.
	 *
	 * @var Eligibility|null
	 */
	private $eligibility = null;

	/**
	 * Queue.
	 *
	 * @var Queue|null
	 */
	private $queue = null;

	/**
	 * Dispatcher.
	 *
	 * @var Dispatcher|null
	 */
	private $dispatcher = null;

	/**
	 * Latest log rows for the current list table, keyed by URL hash.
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
		return 'indexnow';
	}

	/**
	 * Tables.
	 *
	 * @return string[]
	 */
	public function install_tables() {
		return array( Queue::schema() );
	}

	/**
	 * Table names.
	 *
	 * @return string[]
	 */
	public function table_names() {
		return array( Queue::TABLE );
	}

	/**
	 * Recurring cron events.
	 *
	 * @return array<string,string>
	 */
	public function cron_events() {
		return array(
			Dispatcher::HOOK         => 'hourly',
			Dispatcher::HOOK_CLEANUP => 'daily',
		);
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'on_init' ) );
		add_action( 'template_redirect', array( $this->key(), 'maybe_serve_rewrite' ), 1 );

		$this->hooks()->register();

		add_action( Dispatcher::HOOK, array( $this->dispatcher(), 'run' ) );
		add_action( Dispatcher::HOOK_NOW, array( $this->dispatcher(), 'run' ) );
		add_action( Dispatcher::HOOK_CLEANUP, array( $this, 'cleanup' ) );

		Ajax::register( 'ayzeo_indexnow_save', array( $this, 'ajax_save' ) );
		Ajax::register( 'ayzeo_indexnow_verify_key', array( $this, 'ajax_verify_key' ) );
		Ajax::register( 'ayzeo_indexnow_rotate_key', array( $this, 'ajax_rotate_key' ) );
		Ajax::register( 'ayzeo_indexnow_resume', array( $this, 'ajax_resume' ) );
		Ajax::register( 'ayzeo_indexnow_submit_now', array( $this, 'ajax_submit_now' ) );
		Ajax::register( 'ayzeo_indexnow_bulk', array( $this, 'ajax_bulk' ) );
		Ajax::register( 'ayzeo_indexnow_log', array( $this, 'ajax_log' ) );
		Ajax::register( 'ayzeo_indexnow_dispatch', array( $this, 'ajax_dispatch' ) );

		add_filter( 'ayzeo_indexing_tabs', array( $this, 'add_tab' ) );
		add_action( 'ayzeo_overview_cards', array( $this, 'render_overview_card' ), 30 );
		add_action( 'ayzeo_settings_sections', array( $this, 'render_settings_section' ), 10, 2 );
		add_filter( 'ayzeo_settings_sanitize', array( $this, 'sanitize_settings' ), 10, 3 );
		add_action( 'ayzeo_screen_enqueue', array( $this, 'enqueue_assets' ), 10, 3 );
		add_filter( 'ayzeo_load_assets', array( $this, 'load_assets' ), 10, 2 );
		add_filter( 'ayzeo_script_config', array( $this, 'script_config' ), 10, 2 );
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );
		add_action( 'admin_notices', array( $this, 'paused_notice' ) );

		ListColumns::register(
			'indexnow',
			function () {
				return __( 'IndexNow', 'ayzeo-geo-seo' );
			},
			array( $this, 'render_column' )
		);
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 10, 2 );
	}

	/**
	 * Registers the key rewrite rule before Plugin::activate() flushes.
	 *
	 * @return void
	 */
	public function activate() {
		$this->key()->add_rewrite_rule();
	}

	/**
	 * Clears single events and transients.
	 *
	 * @return void
	 */
	public function deactivate() {
		Dispatcher::unschedule_single();
		Dispatcher::clear_deferral();
		delete_transient( Dispatcher::TRANSIENT_LOCK );
	}

	/**
	 * init: rewrite rule and the query-string key variant.
	 *
	 * @return void
	 */
	public function on_init() {
		$this->key()->add_rewrite_rule();
		if ( ! is_admin() ) {
			$this->key()->maybe_serve_query();
		}
	}

	/**
	 * Daily cleanup (30 day retention).
	 *
	 * @return void
	 */
	public function cleanup() {
		$this->queue()->cleanup( 30 );
	}

	/* ---------- Services ---------- */

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}

	/**
	 * Key.
	 *
	 * @return Key
	 */
	public function key() {
		if ( null === $this->key ) {
			$this->key = new Key( $this->settings() );
		}
		return $this->key;
	}

	/**
	 * Eligibility.
	 *
	 * @return Eligibility
	 */
	public function eligibility() {
		if ( null === $this->eligibility ) {
			$this->eligibility = new Eligibility( $this->settings() );
		}
		return $this->eligibility;
	}

	/**
	 * Queue.
	 *
	 * @return Queue
	 */
	public function queue() {
		if ( null === $this->queue ) {
			$this->queue = new Queue( $this->settings(), $this->eligibility() );
		}
		return $this->queue;
	}

	/**
	 * Dispatcher.
	 *
	 * @return Dispatcher
	 */
	public function dispatcher() {
		if ( null === $this->dispatcher ) {
			$this->dispatcher = new Dispatcher( $this->settings(), $this->key(), $this->queue() );
		}
		return $this->dispatcher;
	}

	/**
	 * Post hooks.
	 *
	 * @return Hooks
	 */
	private function hooks() {
		return new Hooks( $this->settings(), $this->eligibility(), $this->queue() );
	}

	/* ---------- Enable and disable ---------- */

	/**
	 * Switches submissions on: detects other integrations, generates and
	 * hosts the key.
	 *
	 * @param bool $override Enable although another integration was detected.
	 * @return array { enabled: bool, conflicts: array[] }
	 */
	public function enable( $override = false ) {
		$settings  = $this->settings();
		$conflicts = Coexistence::detect();
		$override  = (bool) $override || ! empty( $settings->get( 'coexist_override' ) );

		if ( ! empty( $conflicts ) && ! $override ) {
			return array(
				'enabled'   => false,
				'conflicts' => $conflicts,
			);
		}

		$this->key()->ensure();
		$settings->update(
			array(
				'enabled'          => true,
				'coexist_override' => ! empty( $conflicts ) && $override,
			)
		);
		if ( $this->queue()->has_pending() ) {
			Dispatcher::schedule_soon();
		}
		return array(
			'enabled'   => true,
			'conflicts' => $conflicts,
		);
	}

	/**
	 * Switches submissions off. The key stays so re-enabling keeps it.
	 *
	 * @return void
	 */
	public function disable() {
		$this->settings()->update( array( 'enabled' => false ) );
		Dispatcher::unschedule_single();
	}

	/* ---------- AJAX ---------- */

	/**
	 * Saves the tab form.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_save( Request $request ) {
		// The tab form sends form_sent=1: unchecked boxes are then "off". The
		// Overview quick-enable sends only "enabled" and keeps every preference.
		$values = array();
		if ( $request->bool( 'form_sent' ) ) {
			$values['submit_on_update']    = $request->bool( 'submit_on_update' );
			$values['submit_on_unpublish'] = $request->bool( 'submit_on_unpublish' );
			$values['post_types']          = $request->has( 'post_types' ) ? Settings::sanitize_post_types( $request->text_list( 'post_types' ) ) : array();
		}
		if ( ! empty( $values ) ) {
			$this->settings()->update( $values );
		}

		if ( $request->bool( 'enabled' ) ) {
			$result = $this->enable( $request->bool( 'override' ) );
			if ( ! $result['enabled'] ) {
				$error = new AjaxError(
					esc_html__( 'Another plugin already submits to IndexNow on this site. Tick "Enable anyway" to run both.', 'ayzeo-geo-seo' ),
					'conflict',
					409,
					array(
						'conflicts' => $result['conflicts'],
						'state'     => $this->state(),
					)
				);
				throw $error;
			}
			$message = __( 'IndexNow is on. New and updated pages are submitted within about a minute of publishing.', 'ayzeo-geo-seo' );
		} else {
			$this->disable();
			$message = __( 'IndexNow is off. Nothing is submitted until you enable it again.', 'ayzeo-geo-seo' );
		}

		return array(
			'message' => $message,
			'state'   => $this->state(),
		);
	}

	/**
	 * Verifies that the key file resolves.
	 *
	 * @return array
	 */
	public function ajax_verify_key() {
		$result = $this->key()->verify();
		return array(
			'message'  => $result['message'],
			'ok'       => $result['ok'],
			'status'   => $result['status'],
			'location' => $result['location'],
		);
	}

	/**
	 * Generates a new key.
	 *
	 * @return array
	 */
	public function ajax_rotate_key() {
		$this->key()->rotate();
		Dispatcher::clear_deferral();
		return array(
			'message' => __( 'A new key was generated and hosted. Verify it, then submissions continue with the new key.', 'ayzeo-geo-seo' ),
			'state'   => $this->state(),
		);
	}

	/**
	 * Resumes after a 403: verifies the key, releases paused rows.
	 *
	 * @return array
	 */
	public function ajax_resume() {
		$result = $this->key()->verify();
		if ( ! $result['ok'] ) {
			$error = new AjaxError( esc_html( $result['message'] ), 'validation', 400, array( 'status' => (int) $result['status'] ) );
			throw $error;
		}
		$this->settings()->update( array( 'paused_reason' => '' ) );
		$released = $this->queue()->resume_paused();
		Dispatcher::clear_deferral();
		if ( $released > 0 || $this->queue()->has_pending() ) {
			Dispatcher::schedule_soon();
		}
		return array(
			/* translators: %s: number of URLs */
			'message'  => sprintf( _n( 'Key verified. %s URL goes out with the next dispatch.', 'Key verified. %s URLs go out with the next dispatch.', $released, 'ayzeo-geo-seo' ), number_format_i18n( $released ) ),
			'released' => $released,
			'state'    => $this->state(),
		);
	}

	/**
	 * Queues one post from the list table.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_submit_now( Request $request ) {
		$this->require_enabled();
		$post = get_post( $request->int( 'post_id' ) );
		if ( ! $post instanceof \WP_Post ) {
			throw new AjaxError( esc_html__( 'The post could not be found.', 'ayzeo-geo-seo' ), 'not_found', 404 );
		}
		$verdict = $this->eligibility()->evaluate( $post );
		if ( ! $verdict['eligible'] ) {
			$this->queue()->skip( $verdict['url'], Queue::ACTION_ADD, $verdict['reason'] );
			return array(
				'queued'  => false,
				'reason'  => $verdict['reason'],
				'message' => Eligibility::explain( $verdict['reason'] ),
			);
		}
		$this->queue()->enqueue( $verdict['url'], Queue::ACTION_ADD );
		Dispatcher::schedule_soon();
		return array(
			'queued'  => true,
			'url'     => $verdict['url'],
			'message' => __( 'Queued. The URL is sent with the next dispatch, within about a minute.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Queues every published, eligible URL.
	 *
	 * @return array
	 */
	public function ajax_bulk() {
		$this->require_enabled();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best effort on hosts that forbid it.
		}
		$result = $this->queue()->bulk_enqueue_published();
		if ( $result['queued'] > 0 ) {
			Dispatcher::schedule_soon();
		}
		return array(
			'message' => sprintf(
				/* translators: 1: queued URLs, 2: scanned posts, 3: skipped posts */
				__( '%1$s URLs queued from %2$s published posts (%3$s not eligible or already queued). They are sent in batches of up to 10,000 with the next dispatch.', 'ayzeo-geo-seo' ),
				number_format_i18n( $result['queued'] ),
				number_format_i18n( $result['scanned'] ),
				number_format_i18n( $result['scanned'] - $result['queued'] )
			),
			'queued'  => $result['queued'],
			'scanned' => $result['scanned'],
			'skipped' => $result['skipped'],
			'state'   => $this->state(),
		);
	}

	/**
	 * Log rows for the tab table.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_log( Request $request ) {
		$filters = array(
			'status' => $request->key( 'status' ),
			'action' => $request->key( 'filter_action' ),
		);
		$limit   = $request->int( 'limit', 50 );
		$rows    = $this->queue()->recent( $limit, $filters );
		return array(
			'html'  => View::capture( 'log-rows', array( 'rows' => $this->format_rows( $rows ) ), __DIR__ . '/views' ),
			'count' => count( $rows ),
			'state' => $this->state(),
		);
	}

	/**
	 * Runs the dispatcher now.
	 *
	 * @return array
	 */
	public function ajax_dispatch() {
		$this->require_enabled();
		if ( $this->settings()->is_paused() ) {
			throw new AjaxError( esc_html__( 'Submissions are paused. Verify the key and resume first.', 'ayzeo-geo-seo' ), 'validation', 400 );
		}
		Dispatcher::clear_deferral();
		$summary = $this->dispatcher()->run();
		switch ( $summary['status'] ) {
			case 'locked':
				$message = __( 'A dispatch is already running. Refresh the log in a moment.', 'ayzeo-geo-seo' );
				break;
			case 'idle':
				$message = __( 'Nothing is pending.', 'ayzeo-geo-seo' );
				break;
			case 'sent':
				/* translators: %s: number of URLs */
				$message = sprintf( _n( '%s URL sent.', '%s URLs sent.', $summary['sent'], 'ayzeo-geo-seo' ), number_format_i18n( $summary['sent'] ) );
				break;
			default:
				$message = Dispatcher::explain_http( $summary['http'] );
		}
		return array(
			'message' => $message,
			'summary' => $summary,
			'state'   => $this->state(),
		);
	}

	/**
	 * Fails when the module is off.
	 *
	 * @return void
	 */
	private function require_enabled() {
		if ( ! $this->settings()->is_enabled() ) {
			throw new AjaxError( esc_html__( 'IndexNow is switched off. Enable it on the Indexing and Crawlers screen first.', 'ayzeo-geo-seo' ), 'validation', 400 );
		}
	}

	/* ---------- Settings screen section ---------- */

	/**
	 * Section inside the preferences form.
	 *
	 * @param array                  $settings Core settings.
	 * @param \Ayzeo\WP\Admin\Screen $screen   Settings screen.
	 * @return void
	 */
	public function render_settings_section( $settings, $screen ) {
		View::render(
			'settings-section',
			array(
				'state'      => $this->state( false ),
				'post_types' => Settings::selectable_post_types(),
				'tab_url'    => $this->tab_url(),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Reads the section fields from the preferences form. The values are
	 * stored in the module option, never in ayzeo_settings.
	 *
	 * @param array $clean   Sanitised core settings.
	 * @param array $raw     Raw form values.
	 * @param array $current Core settings before the update.
	 * @return array
	 */
	public function sanitize_settings( $clean, $raw, $current ) {
		if ( ! is_array( $raw ) || empty( $raw['indexnow_form'] ) ) {
			return $clean;
		}
		$this->settings()->update(
			array(
				'submit_on_update'    => ! empty( $raw['indexnow_submit_on_update'] ),
				'submit_on_unpublish' => ! empty( $raw['indexnow_submit_on_unpublish'] ),
				'post_types'          => Settings::sanitize_post_types( isset( $raw['indexnow_post_types'] ) ? $raw['indexnow_post_types'] : array() ),
			)
		);
		if ( ! empty( $raw['indexnow_enabled'] ) ) {
			$result = $this->enable( ! empty( $raw['indexnow_override'] ) );
			if ( ! $result['enabled'] ) {
				Notices::add(
					sprintf(
						/* translators: 1: plugin names, 2: link to the IndexNow tab */
						__( 'IndexNow stays off: %1$s already submits to IndexNow on this site. Enable it anyway on the <a href="%2$s">IndexNow tab</a>.', 'ayzeo-geo-seo' ),
						esc_html( implode( ', ', array_column( $result['conflicts'], 'label' ) ) ),
						esc_url( $this->tab_url() )
					),
					'warning'
				);
			}
		} else {
			$this->disable();
		}
		return $clean;
	}

	/* ---------- Indexing tab ---------- */

	/**
	 * Adds the IndexNow tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[] = array(
			'id'          => self::TAB_ID,
			'label'       => __( 'IndexNow', 'ayzeo-geo-seo' ),
			'description' => __( 'Tell Bing and every IndexNow engine about new, updated and removed pages within minutes.', 'ayzeo-geo-seo' ),
			'priority'    => 5,
			'script'      => 'indexnow',
			'enqueue'     => array( $this, 'enqueue_style' ),
			'render'      => array( $this, 'render_tab' ),
		);
		return $tabs;
	}

	/**
	 * Renders the tab panel.
	 *
	 * @return void
	 */
	public function render_tab() {
		$state = $this->state();
		View::render(
			'indexnow-tab',
			array(
				'state'      => $state,
				'post_types' => Settings::selectable_post_types(),
				'rows'       => $this->format_rows( $this->queue()->recent( 50 ) ),
				'statuses'   => $this->status_labels(),
				'bing_url'   => self::BING_WEBMASTER,
				'cron_off'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * URL of the tab.
	 *
	 * @return string
	 */
	public function tab_url() {
		return Menu::url( 'ayzeo-indexing', array( 'tab' => self::TAB_ID ) );
	}

	/* ---------- Overview card and dashboard widget ---------- */

	/**
	 * Overview card.
	 *
	 * @param array $context connected, pro, screen.
	 * @return void
	 */
	public function render_overview_card( $context ) {
		View::render(
			'overview-card',
			array(
				'state'    => $this->state(),
				'tab_url'  => $this->tab_url(),
				'bing_url' => self::BING_WEBMASTER,
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Registers the "Ayzeo" dashboard widget.
	 *
	 * @return void
	 */
	public function add_dashboard_widget() {
		if ( ! current_user_can( Ajax::capability() ) ) {
			return;
		}
		wp_add_dashboard_widget( self::WIDGET_ID, __( 'Ayzeo', 'ayzeo-geo-seo' ), array( $this, 'render_widget' ) );
	}

	/**
	 * Dashboard widget body.
	 *
	 * @return void
	 */
	public function render_widget() {
		View::render(
			'widget',
			array(
				'state'        => $this->state(),
				'tab_url'      => $this->tab_url(),
				'overview_url' => Menu::url( 'ayzeo-overview' ),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Loads the plugin assets on the WordPress dashboard for the widget.
	 *
	 * @param bool   $load        Current decision.
	 * @param string $hook_suffix Page hook.
	 * @return bool
	 */
	public function load_assets( $load, $hook_suffix ) {
		return $load || 'index.php' === $hook_suffix;
	}

	/**
	 * Admin-wide notice while submissions are paused after a 403.
	 *
	 * @return void
	 */
	public function paused_notice() {
		if ( ! $this->settings()->is_enabled() || ! $this->settings()->is_paused() || ! current_user_can( Ajax::capability() ) ) {
			return;
		}
		wp_admin_notice(
			wp_kses(
				sprintf(
					/* translators: %s: link to the IndexNow tab */
					__( 'Ayzeo IndexNow is paused: the IndexNow endpoint could not verify your key file (HTTP 403). <a href="%s">Check the key and resume submissions</a>.', 'ayzeo-geo-seo' ),
					esc_url( $this->tab_url() )
				),
				array( 'a' => array( 'href' => true ) )
			),
			array(
				'type'               => 'error',
				'dismissible'        => false,
				'additional_classes' => array( 'ayzeo-admin-notice' ),
			)
		);
	}

	/* ---------- Assets ---------- */

	/**
	 * Module stylesheet.
	 *
	 * @return void
	 */
	public function enqueue_style() {
		wp_enqueue_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/indexnow.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
	}

	/**
	 * Script and style on the Overview, the list tables and the dashboard.
	 *
	 * @param string                      $slug   Screen slug or hook suffix.
	 * @param \Ayzeo\WP\Admin\Screen|null $screen Screen.
	 * @param Assets                      $assets Assets.
	 * @return void
	 */
	public function enqueue_assets( $slug, $screen, Assets $assets ) {
		if ( in_array( $slug, array( 'ayzeo-overview', 'edit.php' ), true ) ) {
			$assets->enqueue_screen_script( 'indexnow' );
			$this->enqueue_style();
		} elseif ( 'index.php' === $slug ) {
			$this->enqueue_style();
		}
	}

	/**
	 * Keys for window.ayzeoConfig.indexnow.
	 *
	 * @param array  $config Configuration.
	 * @param string $slug   Screen slug or hook suffix.
	 * @return array
	 */
	public function script_config( $config, $slug ) {
		if ( ! in_array( $slug, array( 'ayzeo-overview', 'ayzeo-indexing', 'edit.php' ), true ) ) {
			return $config;
		}
		$config['indexnow'] = array(
			'enabled' => $this->settings()->is_enabled(),
			'paused'  => $this->settings()->is_paused(),
			'tabUrl'  => $this->tab_url(),
		);
		return $config;
	}

	/* ---------- List table ---------- */

	/**
	 * "IndexNow" column: last submission and status.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Column key.
	 * @return void
	 */
	public function render_column( $post_id, $key ) {
		if ( ! $this->settings()->is_enabled() ) {
			echo '<span class="ayzeo-text-muted">' . esc_html__( 'Off', 'ayzeo-geo-seo' ) . '</span>';
			return;
		}
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			echo '<span class="ayzeo-text-muted">' . esc_html__( 'No public URL', 'ayzeo-geo-seo' ) . '</span>';
			return;
		}
		$row = $this->column_row( $url );
		if ( ! $row ) {
			echo '<span class="ayzeo-text-muted">' . esc_html__( 'Not submitted yet', 'ayzeo-geo-seo' ) . '</span>';
			return;
		}
		$view = $this->format_row( $row );
		echo '<span class="ayzeo-badge ayzeo-badge--' . esc_attr( $view['badge'] ) . '" title="' . esc_attr( $view['explanation'] ) . '">' . esc_html( $view['status_label'] ) . '</span>';
		echo ' <span class="ayzeo-text-muted" title="' . esc_attr( $view['when'] ) . '">' . esc_html( $view['when_relative'] ) . '</span>';
		if ( Queue::ACTION_REMOVE === $view['action'] ) {
			echo ' <span class="ayzeo-text-muted">(' . esc_html( $view['action_label'] ) . ')</span>';
		}
	}

	/**
	 * Latest row for a URL, primed for every post in the current list table.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private function column_row( $url ) {
		global $wp_query;
		if ( null === $this->column_cache ) {
			$this->column_cache = array();
			$urls               = array();
			if ( $wp_query instanceof \WP_Query && is_array( $wp_query->posts ) ) {
				foreach ( $wp_query->posts as $listed ) {
					$permalink = $listed instanceof \WP_Post ? get_permalink( $listed ) : '';
					if ( $permalink ) {
						$urls[] = $permalink;
					}
				}
			}
			if ( ! empty( $urls ) ) {
				$this->column_cache = $this->queue()->latest_for_urls( $urls );
			}
		}
		$hash = Queue::hash( $url );
		if ( ! array_key_exists( $hash, $this->column_cache ) ) {
			$found                       = $this->queue()->latest_for_urls( array( $url ) );
			$this->column_cache[ $hash ] = isset( $found[ $hash ] ) ? $found[ $hash ] : null;
		}
		return $this->column_cache[ $hash ];
	}

	/**
	 * "Submit to IndexNow now" row action.
	 *
	 * @param array    $actions Row actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( ! $post instanceof \WP_Post || ! $this->settings()->is_enabled() || ! current_user_can( Ajax::capability() ) ) {
			return $actions;
		}
		if ( 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) || ! $this->settings()->includes_post_type( $post->post_type ) ) {
			return $actions;
		}
		$actions['ayzeo_indexnow'] = sprintf(
			'<a href="#" class="ayzeo-indexnow-link" data-ayzeo-action="indexnow-submit" data-post-id="%1$d">%2$s</a>',
			(int) $post->ID,
			esc_html__( 'Submit to IndexNow now', 'ayzeo-geo-seo' )
		);
		return $actions;
	}

	/* ---------- View models ---------- */

	/**
	 * Everything the templates and scripts need about the module.
	 *
	 * @param bool $with_stats Include queue statistics (one aggregate query).
	 * @return array
	 */
	public function state( $with_stats = true ) {
		$settings = $this->settings();
		$key      = $this->key();
		$mode     = $key->mode();
		$created  = (string) $settings->get( 'key_created_at', '' );
		$next     = Dispatcher::next_run();

		$state = array(
			'enabled'             => $settings->is_enabled(),
			'paused'              => $settings->is_paused(),
			'paused_reason'       => (string) $settings->get( 'paused_reason', '' ),
			'key'                 => $key->value(),
			'key_location'        => $key->key_location(),
			'key_mode'            => $mode,
			'key_mode_label'      => $this->mode_label( $mode ),
			'key_created'         => '' !== $created ? $this->format_time( $created ) : '',
			'post_types'          => $settings->post_types(),
			'submit_on_update'    => $settings->submit_on_update(),
			'submit_on_unpublish' => $settings->submit_on_unpublish(),
			'coexist_override'    => ! empty( $settings->get( 'coexist_override' ) ),
			'conflicts'           => is_admin() ? Coexistence::detect() : array(),
			'site_public'         => $this->eligibility()->site_is_public(),
			'cron_disabled'       => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'next_run'            => $next ? $this->format_time_ts( $next ) : '',
			'next_run_relative'   => $next ? $this->relative_ts( $next ) : '',
			'deferred_until'      => Dispatcher::deferred_until(),
			'stats'               => null,
			'last'                => null,
		);

		if ( $with_stats ) {
			$stats          = $this->queue()->stats( 7 );
			$state['stats'] = array(
				'sent'    => (int) $stats['sent'],
				'failed'  => (int) $stats['failed'],
				'pending' => (int) $stats['pending'],
				'skipped' => (int) $stats['skipped'],
				'paused'  => (int) $stats['paused'],
			);
			$state['last']  = $stats['last'] ? $this->format_row( $stats['last'] ) : null;
		}
		return $state;
	}

	/**
	 * Formats log rows for templates.
	 *
	 * @param array[] $rows Rows.
	 * @return array[]
	 */
	public function format_rows( array $rows ) {
		return array_map( array( $this, 'format_row' ), $rows );
	}

	/**
	 * Formats one log row.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	public function format_row( array $row ) {
		$status  = isset( $row['status'] ) ? (string) $row['status'] : '';
		$action  = isset( $row['action'] ) ? (string) $row['action'] : Queue::ACTION_ADD;
		$http    = isset( $row['http_status'] ) && null !== $row['http_status'] && '' !== $row['http_status'] ? (int) $row['http_status'] : null;
		$message = isset( $row['message'] ) ? (string) $row['message'] : '';
		$when    = isset( $row['sent_at'] ) && $row['sent_at'] ? (string) $row['sent_at'] : ( isset( $row['created_at'] ) ? (string) $row['created_at'] : '' );
		$labels  = $this->status_labels();

		if ( Queue::STATUS_SKIPPED === $status ) {
			$explanation = Eligibility::explain( $message );
		} elseif ( null !== $http ) {
			$explanation = Dispatcher::explain_http( $http );
		} elseif ( Queue::STATUS_PENDING === $status && '' !== $message ) {
			$explanation = Dispatcher::explain_http( 0 );
		} else {
			$explanation = Dispatcher::explain_status( $status );
		}
		if ( 0 === strpos( $message, 'gave_up' ) ) {
			$explanation = __( 'Gave up after repeated failures.', 'ayzeo-geo-seo' ) . ' ' . $explanation;
		}

		$badges = array(
			Queue::STATUS_SENT    => 'good',
			Queue::STATUS_FAILED  => 'bad',
			Queue::STATUS_PAUSED  => 'warn',
			Queue::STATUS_PENDING => 'accent',
			Queue::STATUS_SKIPPED => 'neutral',
		);

		return array(
			'id'            => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'url'           => isset( $row['url'] ) ? (string) $row['url'] : '',
			'action'        => $action,
			'action_label'  => Queue::ACTION_REMOVE === $action ? __( 'Remove', 'ayzeo-geo-seo' ) : __( 'Add', 'ayzeo-geo-seo' ),
			'status'        => $status,
			'status_label'  => isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status ),
			'badge'         => isset( $badges[ $status ] ) ? $badges[ $status ] : 'neutral',
			'http'          => $http,
			'attempts'      => isset( $row['attempts'] ) ? (int) $row['attempts'] : 0,
			'explanation'   => $explanation,
			'detail'        => Queue::STATUS_SKIPPED === $status || 0 === strpos( $message, 'gave_up' ) ? '' : $message,
			'when'          => '' !== $when ? $this->format_time( $when ) : '',
			'when_relative' => '' !== $when ? $this->relative( $when ) : '',
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public function status_labels() {
		return array(
			Queue::STATUS_PENDING => __( 'Pending', 'ayzeo-geo-seo' ),
			Queue::STATUS_SENT    => __( 'Sent', 'ayzeo-geo-seo' ),
			Queue::STATUS_FAILED  => __( 'Failed', 'ayzeo-geo-seo' ),
			Queue::STATUS_SKIPPED => __( 'Skipped', 'ayzeo-geo-seo' ),
			Queue::STATUS_PAUSED  => __( 'Paused', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Label for a key hosting mode.
	 *
	 * @param string $mode Mode.
	 * @return string
	 */
	private function mode_label( $mode ) {
		switch ( $mode ) {
			case Key::MODE_PHYSICAL:
				return __( 'Physical file in the web root', 'ayzeo-geo-seo' );
			case Key::MODE_REWRITE:
				return __( 'Served by WordPress through a rewrite rule', 'ayzeo-geo-seo' );
			case Key::MODE_QUERY:
				return __( 'Served by WordPress through a query parameter (pretty permalinks are off)', 'ayzeo-geo-seo' );
		}
		return __( 'Not generated yet', 'ayzeo-geo-seo' );
	}

	/**
	 * Formats a GMT MySQL datetime in the site's timezone and format.
	 *
	 * @param string $mysql Datetime (GMT).
	 * @return string
	 */
	private function format_time( $mysql ) {
		$timestamp = strtotime( $mysql . ' UTC' );
		return $timestamp ? $this->format_time_ts( $timestamp ) : '';
	}

	/**
	 * Formats a timestamp in the site's timezone and format.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private function format_time_ts( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}

	/**
	 * Relative time for a GMT MySQL datetime.
	 *
	 * @param string $mysql Datetime (GMT).
	 * @return string
	 */
	private function relative( $mysql ) {
		$timestamp = strtotime( $mysql . ' UTC' );
		return $timestamp ? $this->relative_ts( $timestamp ) : '';
	}

	/**
	 * Relative time for a timestamp ("5 minutes ago" or "in 5 minutes").
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private function relative_ts( $timestamp ) {
		$timestamp = (int) $timestamp;
		$now       = time();
		if ( $timestamp > $now ) {
			/* translators: %s: human readable time difference */
			return sprintf( __( 'in %s', 'ayzeo-geo-seo' ), human_time_diff( $now, $timestamp ) );
		}
		/* translators: %s: human readable time difference */
		return sprintf( __( '%s ago', 'ayzeo-geo-seo' ), human_time_diff( $timestamp, $now ) );
	}
}
