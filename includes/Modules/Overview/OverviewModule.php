<?php
/**
 * GEO Overview module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Api\ErrorMapper;
use Ayzeo\WP\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Pro GEO section of the Overview (KPIs, sentiment, trend, competitors,
 * prompt snapshot) and the WordPress Dashboard widget rows.
 *
 * AJAX (nonce ayzeo_nonce, plugin capability), all proxied through Api\Client
 * with its 5 minute transients: ayzeo_overview_summary (range, fresh),
 * ayzeo_overview_history (range, fresh), ayzeo_overview_prompts (fresh),
 * ayzeo_overview_run_all (queues POST /ai-visibility/calculate-citations and
 * answers the job id; the browser polls ayzeo_job_status). A plan_required
 * failure is relayed with its code so the script renders the upgrade state.
 */
final class OverviewModule extends Module {

	const STYLE_HANDLE          = 'ayzeo-overview';
	const CHART_HANDLE          = 'ayzeo-chart';
	const CHART_DEFAULTS_HANDLE = 'ayzeo-chart-defaults';
	const CHART_VERSION         = '4.5.1';
	const DEFAULT_RANGE         = '30d';

	/**
	 * Supported ranges.
	 *
	 * @var string[]
	 */
	private static $ranges = array( '7d', '30d', '90d' );

	/**
	 * Dashboard widget.
	 *
	 * @var DashboardWidget|null
	 */
	private $widget = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'overview';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Ajax::register( 'ayzeo_overview_summary', array( $this, 'ajax_summary' ) );
		Ajax::register( 'ayzeo_overview_history', array( $this, 'ajax_history' ) );
		Ajax::register( 'ayzeo_overview_prompts', array( $this, 'ajax_prompts' ) );
		Ajax::register( 'ayzeo_overview_run_all', array( $this, 'ajax_run_all' ) );
		Ajax::register( 'ayzeo_brand_favicon', array( $this, 'ajax_brand_favicon' ) );

		add_action( 'ayzeo_overview_geo', array( $this, 'render_geo_section' ) );
		add_action( 'ayzeo_screen_enqueue', array( $this, 'enqueue' ), 10, 3 );
		add_filter( 'ayzeo_script_config', array( $this, 'script_config' ), 10, 2 );
		add_filter( 'ayzeo_load_assets', array( $this, 'load_assets' ), 10, 2 );

		$this->widget = new DashboardWidget( $this->plugin );
		$this->widget->register();
	}

	/**
	 * Supported ranges.
	 *
	 * @return string[]
	 */
	public static function ranges() {
		return self::$ranges;
	}

	/**
	 * Range labels for the tabs.
	 *
	 * @return array<string,string>
	 */
	public static function range_labels() {
		return array(
			'7d'  => __( '7 days', 'ayzeo-geo-seo' ),
			'30d' => __( '30 days', 'ayzeo-geo-seo' ),
			'90d' => __( '90 days', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Registers the vendored Chart.js and chart-defaults handles once.
	 *
	 * @return void
	 */
	public static function register_chart_assets() {
		if ( ! wp_script_is( self::CHART_HANDLE, 'registered' ) ) {
			wp_register_script( self::CHART_HANDLE, AYZEO_PLUGIN_URL . 'assets/js/vendor/chart.umd.js', array(), self::CHART_VERSION, true );
		}
		if ( ! wp_script_is( self::CHART_DEFAULTS_HANDLE, 'registered' ) ) {
			wp_register_script( self::CHART_DEFAULTS_HANDLE, AYZEO_PLUGIN_URL . 'assets/js/vendor/chart-defaults.js', array( self::CHART_HANDLE ), AYZEO_PLUGIN_VERSION, true );
		}
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/overview.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
		}
	}

	/* ---------- AJAX ---------- */

	/**
	 * KPIs, sentiment, technical score, prompt counts and competitors.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_summary( Request $request ) {
		$this->require_connection();
		$range = $this->range( $request );
		if ( $request->bool( 'fresh' ) ) {
			$this->api()->cache()->forget_prefix( 'summary' );
		}
		$response = $this->api()->dashboard_summary( $range );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$data = $response->get( 'data' );
		if ( ! is_array( $data ) ) {
			throw new AjaxError( esc_html( ErrorMapper::message_for_code( ErrorMapper::INVALID_RESPONSE ) ), ErrorMapper::INVALID_RESPONSE, 502 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}
		$model              = Summary::from_payload( $data, array( 'deep_links' => $this->project()->deep_links() ) );
		$model['fromCache'] = (bool) $response->from_cache;
		return $model;
	}

	/**
	 * Daily series for the trend chart.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_history( Request $request ) {
		$this->require_connection();
		$range = $this->range( $request );
		if ( $request->bool( 'fresh' ) ) {
			$this->api()->cache()->forget_prefix( 'history' );
		}
		$response = $this->api()->citation_history( $range );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$data = $response->get( 'data' );
		if ( ! is_array( $data ) ) {
			throw new AjaxError( esc_html( ErrorMapper::message_for_code( ErrorMapper::INVALID_RESPONSE ) ), ErrorMapper::INVALID_RESPONSE, 502 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}
		$model              = History::from_payload( $data );
		$model['fromCache'] = (bool) $response->from_cache;
		return $model;
	}

	/**
	 * Prompt snapshot (top 10 by visibility).
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_prompts( Request $request ) {
		$this->require_connection();
		if ( $request->bool( 'fresh' ) ) {
			$this->api()->cache()->forget_prefix( 'prompts' );
		}
		$response = $this->api()->prompts_summary();
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$prompts            = $response->get( 'prompts' );
		$model              = Prompts::snapshot( is_array( $prompts ) ? $prompts : array(), Prompts::DEFAULT_LIMIT );
		$model['fromCache'] = (bool) $response->from_cache;
		return $model;
	}

	/**
	 * Queues a run of all prompts on the platform.
	 *
	 * @return array
	 */
	public function ajax_run_all() {
		$this->require_connection();
		$response = $this->api()->trigger_citation_calculation();
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$job_id = $response->get( 'jobId' );
		if ( ! is_string( $job_id ) || '' === $job_id ) {
			$job_id = (string) $response->get( 'data.jobId', '' );
		}
		return array(
			'jobId'   => sanitize_text_field( $job_id ),
			'message' => __( 'All prompts are queued on Ayzeo. This takes a few minutes.', 'ayzeo-geo-seo' ),
		);
	}

	/* ---------- Screen integration ---------- */

	/**
	 * Streams a brand favicon from the platform.
	 *
	 * The summary hands us absolute favicon URLs on the platform host. Loading
	 * them straight from the browser makes a cross-origin request per row from
	 * inside wp-admin, which fails whenever the platform host is unreachable
	 * from the browser (or blocked by a policy) even though the server can
	 * reach it. Proxying keeps it same-origin, sends the Bearer token so the
	 * route may become authenticated later without breaking the plugin, and
	 * lets the browser cache the bytes.
	 *
	 * @return void
	 */
	public function ajax_brand_favicon() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Ajax::dispatch() verified the nonce.
		$brand_id = isset( $_GET['brand_id'] ) ? sanitize_text_field( wp_unslash( $_GET['brand_id'] ) ) : '';
		// Only a brand id crosses the wire. The URL is built here from the
		// configured platform base, so this endpoint can never be aimed at
		// another host and the platform's own APP_URL never has to match ours.
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $brand_id ) ) {
			status_header( 404 );
			exit;
		}
		$base = preg_replace( '#/api/?$#', '', AYZEO_API_BASE_URL );
		$url  = $base . '/brands/' . $brand_id . '/favicon';
		// wp_remote_get, not wp_safe_remote_get: the latter refuses private and
		// loopback hosts, which breaks staging and self-hosted platforms. The
		// address is ours by construction, so there is nothing to guard against.
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array( 'Authorization' => 'Bearer ' . $this->project()->token() ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			status_header( 404 );
			exit;
		}
		$body = wp_remote_retrieve_body( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( '' === $body || 0 !== strpos( $type, 'image/' ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . strlen( $body ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=86400' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary image body from the platform.
		exit;
	}


	/**
	 * Renders the Pro GEO section above the Overview grid.
	 *
	 * @param array $context connected, pro, screen.
	 * @return void
	 */
	public function render_geo_section( $context ) {
		if ( empty( $context['connected'] ) || empty( $context['pro'] ) ) {
			return;
		}
		$project = $this->project();
		View::render(
			'geo-section',
			array(
				'ranges'        => self::range_labels(),
				'default_range' => self::DEFAULT_RANGE,
				'deep_links'    => $project->deep_links(),
				'prompt_count'  => $project->prompt_count(),
				'kpis'          => array(
					'visibility' => __( 'Visibility share', 'ayzeo-geo-seo' ),
					'mention'    => __( 'Mention rate', 'ayzeo-geo-seo' ),
					'citation'   => __( 'Citation rate', 'ayzeo-geo-seo' ),
					'position'   => __( 'Avg. position', 'ayzeo-geo-seo' ),
				),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Enqueues the module assets on the Overview and the WordPress Dashboard.
	 *
	 * @param string      $slug   Screen slug or hook suffix.
	 * @param object|null $screen Screen.
	 * @param Assets      $assets Assets.
	 * @return void
	 */
	public function enqueue( $slug, $screen, Assets $assets ) {
		if ( ! in_array( $slug, array( 'ayzeo-overview', 'index.php' ), true ) ) {
			return;
		}
		self::register_chart_assets();
		wp_enqueue_style( self::STYLE_HANDLE );
		if ( 'index.php' === $slug && $this->project()->is_connected() && $this->project()->is_pro() ) {
			$assets->enqueue_screen_script( 'overview' );
		}
	}

	/**
	 * Adds the overview keys to window.ayzeoConfig.
	 *
	 * @param array  $config Configuration.
	 * @param string $slug   Screen slug or hook suffix.
	 * @return array
	 */
	public function script_config( $config, $slug ) {
		if ( ! in_array( $slug, array( 'ayzeo-overview', 'index.php' ), true ) ) {
			return $config;
		}
		$config['overview'] = array(
			'ranges'       => self::$ranges,
			'defaultRange' => self::DEFAULT_RANGE,
			'promptLimit'  => Prompts::DEFAULT_LIMIT,
			'context'      => 'index.php' === $slug ? 'dashboard' : 'overview',
		);
		return $config;
	}

	/**
	 * Loads the plugin assets on the WordPress Dashboard for the widget rows.
	 *
	 * @param bool   $load        Current decision.
	 * @param string $hook_suffix Hook suffix.
	 * @return bool
	 */
	public function load_assets( $load, $hook_suffix ) {
		return $load || 'index.php' === $hook_suffix;
	}

	/* ---------- Helpers ---------- */

	/**
	 * Range from the request, restricted to the presets.
	 *
	 * @param Request $request Request.
	 * @return string
	 */
	private function range( Request $request ) {
		$range = strtolower( $request->key( 'range', self::DEFAULT_RANGE ) );
		return in_array( $range, self::$ranges, true ) ? $range : self::DEFAULT_RANGE;
	}

	/**
	 * Throws when no project is connected.
	 *
	 * @return void
	 */
	private function require_connection() {
		if ( ! $this->project()->is_connected() ) {
			throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), ErrorMapper::NO_TOKEN, 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}
	}
}
