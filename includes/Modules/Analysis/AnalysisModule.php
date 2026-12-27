<?php
/**
 * Platform analysis module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Analysis;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Api\ErrorMapper;
use Ayzeo\WP\Api\RequestBudget;
use Ayzeo\WP\Api\Response;
use Ayzeo\WP\Api\UrlNormalizer;
use Ayzeo\WP\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deep scans on the Ayzeo platform: asynchronous run, job polling, stored
 * results and the in-plugin results view (drawer) that the Overview, the
 * list tables and the Site Audit module share.
 *
 * AJAX (nonce ayzeo_nonce, plugin capability):
 * - ayzeo_analysis_start (url or post_id): starts an async scan, answers the job.
 * - ayzeo_analysis_poll (job_id): advances the job, answers status plus the
 *   rendered results when completed.
 * - ayzeo_analysis_get (analysis_id or url): stored or fetched analysis plus HTML.
 * - ayzeo_analysis_screenshot_url (analysis_id): proxied screenshot URL.
 * - ayzeo_analysis_screenshot (GET, analysis_id): streams the PNG with the token.
 * - ayzeo_analysis_apply (analysis_id, fix_id): hands a snippet to the Fixes
 *   module through do_action( 'ayzeo_fix_request', $fix_id, $context ).
 * - ayzeo_job_status (job_id): generic job proxy, registered only when no other
 *   module did.
 * - ayzeo_run_analysis, ayzeo_scan_post, ayzeo_fetch_result: the synchronous
 *   1.x actions, kept for compatibility.
 *
 * Hooks for other modules: do_action( 'ayzeo_analysis_request_scan', $url,
 * $post_id ) starts a scan; apply_filters( 'ayzeo_analysis_start_scan', null,
 * $url, $post_id ) starts one and returns the result array; render_results()
 * prints the results partial for an analysis array.
 */
final class AnalysisModule extends Module {

	const ACTION_REQUEST_SCAN = 'ayzeo_analysis_request_scan';
	const FILTER_START_SCAN   = 'ayzeo_analysis_start_scan';
	const ACTION_FIX_REQUEST  = 'ayzeo_fix_request';
	const FILTER_FIX_RESULT   = 'ayzeo_fix_request_result';
	const SCRIPT              = 'analysis';
	const STYLE_HANDLE        = 'ayzeo-analysis';

	/**
	 * Store.
	 *
	 * @var Store|null
	 */
	private $store = null;

	/**
	 * Jobs.
	 *
	 * @var Jobs|null
	 */
	private $jobs = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'analysis';
	}

	/**
	 * Store instance.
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
	 * Jobs instance.
	 *
	 * @return Jobs
	 */
	public function jobs() {
		if ( null === $this->jobs ) {
			$this->jobs = new Jobs( $this->api(), $this->store() );
		}
		return $this->jobs;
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
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Ajax::register( 'ayzeo_run_analysis', array( $this, 'ajax_run_analysis' ) );
		Ajax::register( 'ayzeo_scan_post', array( $this, 'ajax_scan_post' ) );
		Ajax::register( 'ayzeo_fetch_result', array( $this, 'ajax_fetch_result' ) );

		Ajax::register( 'ayzeo_analysis_start', array( $this, 'ajax_start' ) );
		Ajax::register( 'ayzeo_analysis_poll', array( $this, 'ajax_poll' ) );
		Ajax::register( 'ayzeo_analysis_get', array( $this, 'ajax_get' ) );
		Ajax::register( 'ayzeo_analysis_screenshot_url', array( $this, 'ajax_screenshot_url' ) );
		Ajax::register( 'ayzeo_analysis_screenshot', array( $this, 'ajax_screenshot' ) );
		Ajax::register( 'ayzeo_analysis_apply', array( $this, 'ajax_apply' ) );
		add_action( 'init', array( $this, 'register_job_status' ), 20 );

		add_action( 'ayzeo_overview_cards', array( $this, 'render_overview_card' ), 20 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 10, 2 );

		add_action( self::ACTION_REQUEST_SCAN, array( $this, 'on_request_scan' ), 10, 2 );
		add_filter( self::FILTER_START_SCAN, array( $this, 'filter_start_scan' ), 10, 3 );

		add_action( 'ayzeo_screen_enqueue', array( $this, 'enqueue' ), 10, 3 );
		add_filter( 'ayzeo_script_config', array( $this, 'script_config' ), 10, 2 );
		add_action( 'admin_footer', array( $this, 'print_drawer' ) );
	}

	/**
	 * Registers the generic job status proxy unless another module already did.
	 *
	 * @return void
	 */
	public function register_job_status() {
		if ( ! has_action( 'wp_ajax_ayzeo_job_status' ) ) {
			Ajax::register( 'ayzeo_job_status', array( $this, 'ajax_job_status' ) );
		}
	}

	/* ---------- Asynchronous flow ---------- */

	/**
	 * Starts an asynchronous scan.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_start( Request $request ) {
		$url     = $request->url( 'url' );
		$post_id = $request->int( 'post_id' );
		if ( '' === $url && $post_id > 0 ) {
			$permalink = get_permalink( $post_id );
			$url       = $permalink ? $permalink : '';
		}
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$result = $this->start_scan( $url, $post_id );
		if ( empty( $result['ok'] ) ) {
			$this->fail_from_result( $result );
		}

		return $this->job_payload( $result, __( 'Deep scan started. This takes one to a few minutes.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Advances a job.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_poll( Request $request ) {
		$job_id = $request->text( 'job_id' );
		if ( '' === $job_id ) {
			throw new AjaxError( esc_html__( 'The job id is missing.', 'ayzeo-geo-seo' ) );
		}
		$this->require_connection();

		$result = $this->jobs()->poll( $job_id );
		if ( empty( $result['ok'] ) ) {
			throw new AjaxError( esc_html__( 'This scan is no longer tracked. Start a new one.', 'ayzeo-geo-seo' ), ErrorMapper::NOT_FOUND, 404 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}
		return $this->job_payload( $result, '' );
	}

	/**
	 * Stored (or fetched) analysis with its rendered results.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_get( Request $request ) {
		$analysis_id = $request->text( 'analysis_id' );
		$url         = $request->url( 'url' );
		$analysis    = null;

		if ( '' !== $analysis_id ) {
			$row = $this->store()->find( $analysis_id );
			if ( null !== $row ) {
				$analysis = $this->store()->to_analysis( $row );
			} else {
				$this->require_connection();
				$response = $this->api()->get_analysis( $analysis_id );
				if ( ! $response->ok ) {
					Ajax::fail_with( $response );
				}
				$analysis = (array) $response->get( 'analysis', array() );
				$this->store()->save( $analysis );
			}
		} elseif ( '' !== $url ) {
			$row = $this->store()->latest_for_url( $url );
			if ( null !== $row ) {
				$analysis = $this->store()->to_analysis( $row );
			} else {
				$this->require_connection();
				$response = $this->api()->get_latest_analysis( UrlNormalizer::to_project_domain( $url, $this->project()->domain() ) );
				if ( ! $response->ok ) {
					Ajax::fail_with( $response );
				}
				$analysis = (array) $response->get( 'analysis', array() );
				$this->store()->save( $analysis );
			}
		} else {
			throw new AjaxError( esc_html__( 'Pass an analysis id or a URL.', 'ayzeo-geo-seo' ) );
		}

		if ( empty( $analysis['id'] ) ) {
			throw new AjaxError( esc_html( ErrorMapper::message_for_code( ErrorMapper::NOT_FOUND ) ), ErrorMapper::NOT_FOUND, 404 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}

		return array(
			'analysis' => $this->analysis_for_browser( $analysis ),
			'html'     => $this->results_html( $analysis ),
		);
	}

	/**
	 * Proxied screenshot URL of an analysis; the token never reaches the browser.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_screenshot_url( Request $request ) {
		$analysis_id = $request->text( 'analysis_id' );
		if ( '' === $analysis_id ) {
			throw new AjaxError( esc_html__( 'The analysis id is missing.', 'ayzeo-geo-seo' ) );
		}
		$available = $this->project()->is_connected() && method_exists( $this->api(), 'get_analysis_screenshot' );
		return array(
			'available' => $available,
			'url'       => $available ? $this->screenshot_url( $analysis_id ) : '',
		);
	}

	/**
	 * Streams the screenshot PNG of an analysis (GET, nonce and capability
	 * checked by the Ajax dispatcher).
	 *
	 * @return array
	 */
	public function ajax_screenshot() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Ajax::dispatch() verified the nonce.
		$analysis_id = isset( $_GET['analysis_id'] ) ? sanitize_text_field( wp_unslash( $_GET['analysis_id'] ) ) : '';
		if ( '' === $analysis_id || ! $this->project()->is_connected() || ! method_exists( $this->api(), 'get_analysis_screenshot' ) ) {
			status_header( 404 );
			exit;
		}
		$response = $this->api()->get_analysis_screenshot( $analysis_id );
		$body     = $response instanceof Response && $response->ok ? $response->get( 'body' ) : null;
		if ( ! is_string( $body ) || '' === $body ) {
			status_header( $response instanceof Response && $response->status >= 400 ? $response->status : 404 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . strlen( $body ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=86400' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PNG body from the platform.
		exit;
	}

	/**
	 * Hands a suggested snippet to the Fixes module.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_apply( Request $request ) {
		$analysis_id = $request->text( 'analysis_id' );
		$fix_id      = $request->key( 'fix_id' );
		$post_id     = $request->int( 'post_id' );
		$url         = $request->url( 'url' );

		if ( '' === $analysis_id || ! in_array( $fix_id, Results::fix_ids(), true ) ) {
			throw new AjaxError( esc_html__( 'Unknown fix request.', 'ayzeo-geo-seo' ) );
		}
		if ( ! has_action( self::ACTION_FIX_REQUEST ) ) {
			throw new AjaxError( esc_html__( 'One-click fixes are not available in this installation yet. Copy the snippet instead.', 'ayzeo-geo-seo' ), ErrorMapper::VALIDATION, 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}

		$row = $this->store()->find( $analysis_id );
		if ( null === $row ) {
			$this->require_connection();
			$response = $this->api()->get_analysis( $analysis_id );
			if ( ! $response->ok ) {
				Ajax::fail_with( $response );
			}
			$analysis = (array) $response->get( 'analysis', array() );
			$this->store()->save( $analysis );
		} else {
			$analysis = $this->store()->to_analysis( $row );
		}

		$snippet = Results::snippet_for_fix( $analysis, $fix_id );
		if ( null === $snippet ) {
			throw new AjaxError( esc_html__( 'This scan has no suggestion for that fix.', 'ayzeo-geo-seo' ), ErrorMapper::NOT_FOUND, 404 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}

		$payload = Results::payload( $analysis );
		$context = array(
			'analysis_id' => sanitize_text_field( (string) $analysis['id'] ),
			'url'         => '' !== $url ? $url : ( isset( $analysis['url'] ) ? esc_url_raw( (string) $analysis['url'] ) : '' ),
			'post_id'     => max( 0, $post_id ),
			'snippet'     => $snippet,
			'snippets'    => $payload['suggestedSnippets'],
		);

		/**
		 * Fires when the user applies a suggested snippet from a deep scan.
		 * The Fixes module hooks this; it may throw Ayzeo\WP\Admin\AjaxError.
		 *
		 * @param string $fix_id  apply_meta_tags, apply_json_ld or apply_llms_txt.
		 * @param array  $context analysis_id, url, post_id, snippet, snippets.
		 */
		do_action( 'ayzeo_fix_request', $fix_id, $context );

		/**
		 * Filters the answer of a fix request.
		 *
		 * @param array  $result  message (string), plus anything the Fixes module adds.
		 * @param string $fix_id  Fix id.
		 * @param array  $context Context passed to the action.
		 */
		$result = apply_filters( 'ayzeo_fix_request_result', array( 'message' => __( 'Fix request sent.', 'ayzeo-geo-seo' ) ), $fix_id, $context );
		return is_array( $result ) ? $result : array( 'message' => __( 'Fix request sent.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Generic job status proxy for GET /jobs/:id.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_job_status( Request $request ) {
		$job_id = $request->text( 'job_id' );
		if ( '' === $job_id ) {
			throw new AjaxError( esc_html__( 'The job id is missing.', 'ayzeo-geo-seo' ) );
		}
		$this->require_connection();
		$response = $this->api()->get_job( $job_id );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$job    = (array) $response->get( 'job', array() );
		$status = isset( $job['status'] ) ? sanitize_key( (string) $job['status'] ) : '';
		return array(
			'job'             => array(
				'id'       => isset( $job['id'] ) ? sanitize_text_field( (string) $job['id'] ) : $job_id,
				'type'     => isset( $job['type'] ) ? sanitize_text_field( (string) $job['type'] ) : '',
				'status'   => $status,
				'progress' => isset( $job['progress'] ) && is_array( $job['progress'] ) ? $job['progress'] : array(),
				'result'   => isset( $job['result'] ) && is_array( $job['result'] ) ? $job['result'] : null,
				'error'    => isset( $job['error'] ) && is_scalar( $job['error'] ) ? sanitize_text_field( (string) $job['error'] ) : '',
			),
			'terminal'        => in_array( $status, array( 'completed', 'failed' ), true ),
			'budgetRemaining' => $this->budget_remaining(),
		);
	}

	/**
	 * Starts a scan for a URL (also the target of ayzeo_analysis_request_scan).
	 *
	 * @param string $url     URL, rewritten to the project domain.
	 * @param int    $post_id Post id, 0 for none.
	 * @return array Jobs::start() result, or ok:false with an error code.
	 */
	public function start_scan( $url, $post_id = 0 ) {
		$project = $this->project();
		if ( ! $project->is_connected() ) {
			return array(
				'ok'       => false,
				'status'   => 'failed',
				'terminal' => true,
				'error'    => ErrorMapper::NO_TOKEN,
				'response' => Response::failure( 0, ErrorMapper::NO_TOKEN ),
				'job'      => null,
				'analysis' => null,
			);
		}
		$url = UrlNormalizer::to_project_domain( esc_url_raw( (string) $url ), $project->domain() );
		if ( '' === $url ) {
			return array(
				'ok'       => false,
				'status'   => 'failed',
				'terminal' => true,
				'error'    => ErrorMapper::VALIDATION,
				'response' => Response::failure( 400, ErrorMapper::VALIDATION ),
				'job'      => null,
				'analysis' => null,
			);
		}
		$this->jobs()->prune();
		return $this->jobs()->start( $url, (int) $post_id );
	}

	/**
	 * Action target: starts a scan requested by another module.
	 *
	 * @param string $url     URL.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public function on_request_scan( $url, $post_id = 0 ) {
		$result = $this->start_scan( $url, $post_id );
		if ( empty( $result['ok'] ) && wp_doing_ajax() ) {
			// Inside another module's AJAX handler: answer with the mapped copy (daily cap, plan, domain) instead of a silent success.
			$this->fail_from_result( $result );
		}
	}

	/**
	 * Filter target: starts a scan and returns the result.
	 *
	 * @param mixed  $result  Ignored.
	 * @param string $url     URL.
	 * @param int    $post_id Post id.
	 * @return array
	 */
	public function filter_start_scan( $result, $url, $post_id = 0 ) {
		$started = $this->start_scan( $url, $post_id );
		unset( $started['response'] );
		return $started;
	}

	/* ---------- Results view ---------- */

	/**
	 * Prints the results partial for an analysis object.
	 *
	 * @param array $analysis Analysis object (platform shape or Store::to_analysis()).
	 * @param array $opts     Options: can_apply (bool, defaults to whether a Fixes module listens), post_id.
	 * @return void
	 */
	public function render_results( array $analysis, array $opts = array() ) {
		if ( ! array_key_exists( 'can_apply', $opts ) ) {
			$opts['can_apply'] = has_action( self::ACTION_FIX_REQUEST );
		}
		$data            = Results::build( $analysis, $opts );
		$data['post_id'] = isset( $opts['post_id'] ) ? (int) $opts['post_id'] : 0;
		View::render( 'analysis-results', $data, __DIR__ . '/views' );
	}

	/**
	 * Rendered results partial as a string.
	 *
	 * @param array $analysis Analysis object.
	 * @param array $opts     Options, see render_results().
	 * @return string
	 */
	public function results_html( array $analysis, array $opts = array() ) {
		ob_start();
		$this->render_results( $analysis, $opts );
		return (string) ob_get_clean();
	}

	/**
	 * Prints the results drawer once on screens that load the analysis script.
	 *
	 * @return void
	 */
	public function print_drawer() {
		if ( ! wp_script_is( 'ayzeo-' . self::SCRIPT, 'enqueued' ) ) {
			return;
		}
		View::render( 'analysis-drawer', array(), __DIR__ . '/views' );
	}

	/**
	 * Enqueues the analysis script and stylesheet where deep scans are offered.
	 *
	 * @param string      $slug   Screen slug or hook suffix.
	 * @param object|null $screen Screen.
	 * @param Assets      $assets Assets.
	 * @return void
	 */
	public function enqueue( $slug, $screen, Assets $assets ) {
		if ( ! in_array( $slug, array( 'ayzeo-overview', 'ayzeo-audit', 'edit.php' ), true ) || ! $this->project()->is_connected() ) {
			return;
		}
		$assets->enqueue_screen_script( self::SCRIPT );
		wp_enqueue_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/analysis.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
	}

	/**
	 * Adds the analysis keys to window.ayzeoConfig.
	 *
	 * @param array  $config Configuration.
	 * @param string $slug   Screen slug or hook suffix.
	 * @return array
	 */
	public function script_config( $config, $slug ) {
		if ( ! $this->project()->is_connected() ) {
			return $config;
		}
		$jobs = array();
		// The platform does not answer for jobs of a free project, so none is resumed.
		foreach ( $this->project()->is_free() ? array() : $this->jobs()->pending() as $job ) {
			$jobs[] = Jobs::for_browser( $job );
		}
		$config['analysis'] = array(
			'jobs'     => $jobs,
			'homeUrl'  => home_url( '/' ),
			'maxMs'    => Jobs::MAX_AGE * 1000,
			'canApply' => has_action( self::ACTION_FIX_REQUEST ),
			'limits'   => $this->scan_limits(),
			'screen'   => (string) $slug,
		);
		return $config;
	}

	/* ---------- Overview card and row action ---------- */

	/**
	 * Technical score card on the Overview.
	 *
	 * @param array $context connected, pro, screen.
	 * @return void
	 */
	public function render_overview_card( $context ) {
		if ( empty( $context['connected'] ) ) {
			return;
		}
		$home = home_url( '/' );
		$free = $this->project()->is_free();
		View::render(
			'technical-score-card',
			array(
				'latest'      => $this->store()->latest(),
				'recent'      => $this->store()->recent( 5 ),
				'home'        => $home,
				'link'        => $this->project()->deep_link( 'analyses' ),
				'pending_job' => $free ? null : Jobs::for_browser( $this->jobs()->pending_for_url( UrlNormalizer::to_project_domain( $home, $this->project()->domain() ) ) ),
				'limits'      => $this->scan_limits(),
				'free'        => $free,
				'billing_url' => $this->project()->deep_link( 'billing' ),
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Adds "Deep scan with Ayzeo" to list table rows when the plan includes it.
	 *
	 * @param array    $actions Row actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( ! current_user_can( Ajax::capability() ) || ! $this->project()->is_connected() || $this->project()->is_free() ) {
			return $actions;
		}
		if ( 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return $actions;
		}
		$url = get_permalink( $post->ID );
		if ( ! $url ) {
			return $actions;
		}
		$actions['ayzeo_deep_scan'] = sprintf(
			'<a href="#" class="ayzeo-deep-scan-link" data-ayzeo-action="deep-scan" data-post-id="%1$d" data-url="%2$s">%3$s</a>',
			(int) $post->ID,
			esc_url( $url ),
			esc_html__( 'Deep scan with Ayzeo', 'ayzeo-geo-seo' )
		);
		return $actions;
	}

	/* ---------- Synchronous 1.x actions ---------- */

	/**
	 * Runs a synchronous platform scan.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_run_analysis( Request $request ) {
		$url = $request->url( 'url', home_url( '/' ) );
		return $this->scan( $url );
	}

	/**
	 * Scans one post or page synchronously.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_scan_post( Request $request ) {
		$url     = $request->url( 'url' );
		$post_id = $request->int( 'post_id' );
		if ( '' === $url && $post_id > 0 ) {
			$permalink = get_permalink( $post_id );
			$url       = $permalink ? $permalink : '';
		}
		if ( '' === $url ) {
			throw new AjaxError( esc_html__( 'The URL to scan is missing.', 'ayzeo-geo-seo' ) );
		}
		return $this->scan( $url );
	}

	/**
	 * Fetches an analysis from the platform.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_fetch_result( Request $request ) {
		$id = $request->text( 'result_id' );
		if ( '' === $id ) {
			throw new AjaxError( esc_html__( 'The analysis id is missing.', 'ayzeo-geo-seo' ) );
		}
		$this->require_connection();
		$response = $this->api()->get_analysis( $id );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}
		$analysis = (array) $response->get( 'analysis', array() );
		if ( empty( $analysis['id'] ) ) {
			throw new AjaxError( esc_html( ErrorMapper::message_for_code( ErrorMapper::NOT_FOUND ) ), ErrorMapper::NOT_FOUND, 404 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the message is escaped.
		}
		$this->store()->save( $analysis );
		return array(
			'message' => __( 'Analysis loaded.', 'ayzeo-geo-seo' ),
			'data'    => Store::strip_blobs( $analysis ),
			'html'    => $this->results_html( $analysis ),
		);
	}

	/**
	 * Runs the synchronous scan, stores the result and shapes the answer.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function scan( $url ) {
		$this->require_connection();
		$url      = UrlNormalizer::to_project_domain( $url, $this->project()->domain() );
		$response = $this->api()->run_advanced_analysis( $url );
		if ( ! $response->ok ) {
			$this->fail_from_result(
				array(
					'error'    => $response->code,
					'response' => $response,
				)
			);
		}
		$analysis = (array) $response->get( 'analysis', array() );
		$this->store()->save( $analysis );
		return array(
			'message' => __( 'Scan complete.', 'ayzeo-geo-seo' ),
			'data'    => $this->analysis_for_browser( $analysis ),
			'html'    => $this->results_html( $analysis ),
		);
	}

	/* ---------- Helpers ---------- */

	/**
	 * Answer for the start and poll actions.
	 *
	 * @param array  $result  Jobs result.
	 * @param string $message Message for the toast, empty for none.
	 * @return array
	 */
	private function job_payload( array $result, $message ) {
		$analysis = isset( $result['analysis'] ) && is_array( $result['analysis'] ) ? $result['analysis'] : null;
		$error    = isset( $result['error'] ) ? (string) $result['error'] : '';
		$payload  = array(
			'status'          => (string) $result['status'],
			'terminal'        => ! empty( $result['terminal'] ),
			'retrying'        => ! empty( $result['retrying'] ),
			'transient'       => ! empty( $result['transient'] ),
			'resumed'         => ! empty( $result['resumed'] ),
			'job'             => Jobs::for_browser( isset( $result['job'] ) ? $result['job'] : null ),
			'analysis'        => $analysis ? $this->analysis_for_browser( $analysis ) : null,
			'html'            => $analysis ? $this->results_html( $analysis ) : '',
			'error'           => $error,
			'message'         => $message,
			'budgetRemaining' => $this->budget_remaining(),
		);
		if ( 'timeout' === $payload['status'] ) {
			$payload['message'] = __( 'The scan is taking longer than ten minutes. Check the analyses on Ayzeo later.', 'ayzeo-geo-seo' );
		} elseif ( 'skipped' === $payload['status'] ) {
			$payload['message'] = __( 'Ayzeo skipped this scan. Try again later.', 'ayzeo-geo-seo' );
		} elseif ( ErrorMapper::PLAN_REQUIRED === $error ) {
			$payload['message'] = ErrorMapper::message_for_code( $error );
		} elseif ( 'failed' === $payload['status'] && $payload['terminal'] ) {
			$payload['message'] = __( 'The deep scan failed on Ayzeo. Try again in a few minutes.', 'ayzeo-geo-seo' );
		} elseif ( '' !== $error && '' === $message ) {
			$payload['message'] = ErrorMapper::message_for_code( $error );
		} elseif ( 'completed' === $payload['status'] && $payload['terminal'] ) {
			$score = $analysis && isset( $analysis['scorePercent'] ) && is_numeric( $analysis['scorePercent'] ) ? (int) $analysis['scorePercent'] : null;
			/* translators: %s: score in percent */
			$payload['message'] = null === $score ? __( 'Deep scan complete.', 'ayzeo-geo-seo' ) : sprintf( __( 'Deep scan complete. Score: %s%%', 'ayzeo-geo-seo' ), number_format_i18n( $score ) );
		}
		return $payload;
	}

	/**
	 * Fields the browser needs from an analysis.
	 *
	 * @param array $analysis Analysis object.
	 * @return array
	 */
	private function analysis_for_browser( array $analysis ) {
		$dashboard = isset( $analysis['dashboardUrl'] ) && is_string( $analysis['dashboardUrl'] ) ? $analysis['dashboardUrl'] : '';
		if ( '' === $dashboard && isset( $analysis['iframeUrl'] ) && is_string( $analysis['iframeUrl'] ) ) {
			$dashboard = preg_replace( '/\?api=1$/', '', $analysis['iframeUrl'] );
		}
		return array(
			'id'           => isset( $analysis['id'] ) ? sanitize_text_field( (string) $analysis['id'] ) : '',
			'url'          => isset( $analysis['url'] ) ? esc_url_raw( (string) $analysis['url'] ) : '',
			'scorePercent' => isset( $analysis['scorePercent'] ) && is_numeric( $analysis['scorePercent'] ) ? (int) $analysis['scorePercent'] : null,
			'status'       => isset( $analysis['status'] ) ? sanitize_text_field( (string) $analysis['status'] ) : '',
			'iframeUrl'    => isset( $analysis['iframeUrl'] ) ? esc_url_raw( (string) $analysis['iframeUrl'] ) : '',
			'dashboardUrl' => esc_url_raw( $dashboard ),
			'createdAt'    => isset( $analysis['createdAt'] ) ? sanitize_text_field( (string) $analysis['createdAt'] ) : '',
		);
	}

	/**
	 * Proxied screenshot URL.
	 *
	 * @param string $analysis_id Analysis id.
	 * @return string
	 */
	private function screenshot_url( $analysis_id ) {
		return add_query_arg(
			array(
				'action'      => 'ayzeo_analysis_screenshot',
				'analysis_id' => rawurlencode( sanitize_text_field( $analysis_id ) ),
				'nonce'       => Ajax::nonce(),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Daily deep scan limits from the stored project info.
	 *
	 * @return array perDay, usedToday (int|null each).
	 */
	private function scan_limits() {
		$project = $this->project();
		return array(
			'perDay'    => $project->limit( 'advancedScansPerDay' ),
			'usedToday' => $project->limit( 'advancedScansUsedToday' ),
		);
	}

	/**
	 * Requests left in the API budget window.
	 *
	 * @return int
	 */
	private function budget_remaining() {
		return $this->plugin->get( RequestBudget::class )->remaining();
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

	/**
	 * Answers a failed start with the mapped copy; daily limits name the cap.
	 *
	 * @param array $result Result with error and response.
	 * @return void
	 */
	private function fail_from_result( array $result ) {
		$response = isset( $result['response'] ) && $result['response'] instanceof Response ? $result['response'] : Response::failure( 0, isset( $result['error'] ) ? $result['error'] : ErrorMapper::INVALID_RESPONSE );
		if ( ErrorMapper::NO_TOKEN === $response->code ) {
			$this->require_connection();
		}
		if ( ErrorMapper::DAILY_LIMIT === $response->code ) {
			$limits = $this->scan_limits();
			$limit  = is_numeric( $response->get( 'limit' ) ) ? (int) $response->get( 'limit' ) : $limits['perDay'];
			if ( null !== $limit ) {
				$used = is_numeric( $response->get( 'used' ) ) ? (int) $response->get( 'used' ) : ( null !== $limits['usedToday'] ? (int) $limits['usedToday'] : (int) $limit );
				/* translators: 1: scans used today, 2: daily scan limit */
				$message = sprintf( __( 'Daily deep scan limit reached: %1$s of %2$s scans used today. It resets at midnight UTC.', 'ayzeo-geo-seo' ), number_format_i18n( $used ), number_format_i18n( (int) $limit ) );
				$extra   = array(
					'limit' => (int) $limit,
					'used'  => (int) $used,
				);
				throw new AjaxError( esc_html( $message ), ErrorMapper::DAILY_LIMIT, 429, $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the code argument is an ErrorMapper constant, the extra array holds integers.
			}
		}
		Ajax::fail_with( $response );
	}
}
