<?php
/**
 * HTTP client for the Ayzeo platform API.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One request() plus a typed method per endpoint. Every call sends the Bearer
 * token and the X-Ayzeo-Plugin-Version header, decodes JSON, goes through the
 * RequestBudget and maps failures with ErrorMapper. Nothing is sent to
 * ayzeo.com while no token is stored.
 */
final class Client {

	const HEADER_VERSION = 'X-Ayzeo-Plugin-Version';

	/**
	 * Default request timeout in seconds.
	 */
	const DEFAULT_TIMEOUT = 30;

	/**
	 * Timeout for reading the project info again, which pages do in the background.
	 */
	const REFRESH_TIMEOUT = 10;

	/**
	 * Timeout for the synchronous platform scan (LLM plus Browserless).
	 */
	const SCAN_TIMEOUT = 300;

	/**
	 * Timeout for the AI instructions page draft (page read plus model call).
	 */
	const DRAFT_TIMEOUT = 240;

	/**
	 * Transient cache.
	 *
	 * @var Cache
	 */
	private $cache;

	/**
	 * Request budget.
	 *
	 * @var RequestBudget
	 */
	private $budget;

	/**
	 * Project info store.
	 *
	 * @var ProjectInfo
	 */
	private $project;

	/**
	 * Token to use instead of the stored one (token test).
	 *
	 * @var string|null
	 */
	private $token_override = null;

	/**
	 * Constructor.
	 *
	 * @param Cache         $cache   Transient cache.
	 * @param RequestBudget $budget  Request budget.
	 * @param ProjectInfo   $project Project info store.
	 */
	public function __construct( Cache $cache, RequestBudget $budget, ProjectInfo $project ) {
		$this->cache   = $cache;
		$this->budget  = $budget;
		$this->project = $project;
	}

	/**
	 * Returns a copy of the client that authenticates with the given token
	 * and never touches the cache. Used to test a token before saving it.
	 *
	 * @param string $token Token to test.
	 * @return Client
	 */
	public function with_token( $token ) {
		$clone                 = clone $this;
		$clone->token_override = sanitize_text_field( (string) $token );
		return $clone;
	}

	/**
	 * Whether a token is available for requests.
	 *
	 * @return bool
	 */
	public function has_token() {
		return '' !== $this->token();
	}

	/**
	 * Cache instance, for modules that store derived data.
	 *
	 * @return Cache
	 */
	public function cache() {
		return $this->cache;
	}

	/**
	 * Project info store.
	 *
	 * @return ProjectInfo
	 */
	public function project() {
		return $this->project;
	}

	/**
	 * Performs a request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path relative to the API base, starting with "/".
	 * @param array|object|null $body JSON body for POST/PUT/PATCH.
	 * @param array      $opts   Options: timeout (int), query (array), budget (bool, default true),
	 *                           raw (bool: a 2xx non-JSON body is returned as data.body with data.content_type).
	 * @return Response
	 */
	public function request( $method, $path, $body = null, $opts = array() ) {
		$token = $this->token();
		if ( '' === $token ) {
			return Response::failure( 0, ErrorMapper::NO_TOKEN );
		}

		$use_budget = ! isset( $opts['budget'] ) || $opts['budget'];
		if ( $use_budget && ! $this->budget->allow() ) {
			return Response::failure( 0, ErrorMapper::BUDGET_EXHAUSTED );
		}

		$url    = $this->url( $path, isset( $opts['query'] ) && is_array( $opts['query'] ) ? $opts['query'] : array() );
		$binary = ! empty( $opts['raw'] );

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => isset( $opts['timeout'] ) ? (int) $opts['timeout'] : self::DEFAULT_TIMEOUT,
			'redirection' => 2,
			'headers'     => array(
				'Authorization'      => 'Bearer ' . $token,
				'Accept'             => $binary ? 'image/png, application/json;q=0.9, */*;q=0.8' : 'application/json',
				'Content-Type'       => 'application/json',
				self::HEADER_VERSION => AYZEO_PLUGIN_VERSION,
				'User-Agent'         => 'AyzeoWordPress/' . AYZEO_PLUGIN_VERSION . ' (+' . home_url( '/' ) . ')',
			),
		);

		if ( null !== $body && 'GET' !== $args['method'] ) {
			$args['body'] = wp_json_encode( $body );
		}

		$raw = wp_remote_request( $url, $args );

		if ( is_wp_error( $raw ) ) {
			$this->record_call( $path, 0, ErrorMapper::NETWORK );
			return Response::failure( 0, ErrorMapper::NETWORK, $raw->get_error_message() );
		}

		$status    = (int) wp_remote_retrieve_response_code( $raw );
		$body_text = (string) wp_remote_retrieve_body( $raw );
		$decoded   = json_decode( $body_text, true );
		$is_json   = is_array( $decoded );
		if ( ! $is_json ) {
			$decoded = array();
		}

		if ( $status >= 200 && $status < 300 ) {
			if ( $binary && ! $is_json ) {
				$this->record_call( $path, $status );
				return Response::success(
					$status,
					array(
						'body'         => $body_text,
						'content_type' => (string) wp_remote_retrieve_header( $raw, 'content-type' ),
					)
				);
			}
			if ( ! $is_json ) {
				$this->record_call( $path, $status, ErrorMapper::INVALID_RESPONSE );
				return Response::failure( $status, ErrorMapper::INVALID_RESPONSE );
			}
			if ( ! isset( $decoded['success'] ) || false !== $decoded['success'] ) {
				$this->record_call( $path, $status );
				return Response::success( $status, $decoded );
			}
		}

		$code  = ErrorMapper::infer_code( $status, $decoded );
		$error = isset( $decoded['error'] ) && is_string( $decoded['error'] ) ? $decoded['error'] : '';
		if ( '' === $error && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
			$error = $decoded['message'];
		}
		if ( ErrorMapper::PLAN_REQUIRED === $code ) {
			$this->recheck_plan( $path );
		}
		$this->record_call( $path, $status, $code );
		return Response::failure( $status, $code, $error, $decoded );
	}

	/**
	 * A call answered plan_required although the stored plan is a paid one (a
	 * trial that ended): reads the project info again, at most once an hour.
	 *
	 * @param string $path Path of the refused call.
	 * @return void
	 */
	private function recheck_plan( $path ) {
		if ( null !== $this->token_override || '/project-info' === $path || ! $this->project->is_connected() || $this->project->is_free() || get_transient( ProjectInfo::PLAN_RECHECK ) ) {
			return;
		}
		set_transient( ProjectInfo::PLAN_RECHECK, 1, HOUR_IN_SECONDS );
		$this->refresh_project_info();
	}

	/**
	 * Records the call for diagnostics, except when testing a candidate token.
	 *
	 * @param string $path   Path.
	 * @param int    $status HTTP status.
	 * @param string $code   Error code.
	 * @return void
	 */
	private function record_call( $path, $status, $code = '' ) {
		if ( null === $this->token_override ) {
			$this->project->record_call( $path, $status, $code );
		}
	}

	/**
	 * GET /project-info. Does not store the result; see refresh_project_info().
	 *
	 * @param bool $use_cache Read through the 15 minute cache.
	 * @param int  $timeout   Timeout in seconds of an uncached call.
	 * @return Response
	 */
	public function project_info( $use_cache = true, $timeout = self::DEFAULT_TIMEOUT ) {
		if ( ! $use_cache || null !== $this->token_override ) {
			return $this->request( 'GET', '/project-info', null, array( 'timeout' => $timeout ) );
		}
		return $this->cached( 'project_info:self', Cache::TTL_PROJECT_INFO, 'GET', '/project-info' );
	}

	/**
	 * Fetches project info from the platform and stores it. The five minute
	 * wait starts before the call: while the platform does not answer, every
	 * page opened meanwhile would hold another PHP worker.
	 *
	 * @return Response
	 */
	public function refresh_project_info() {
		if ( null === $this->token_override ) {
			set_transient( ProjectInfo::RETRY_WAIT, 1, 5 * MINUTE_IN_SECONDS );
		}
		$response = $this->project_info( false, self::REFRESH_TIMEOUT );
		if ( $response->ok && is_array( $response->get( 'project' ) ) ) {
			$this->project->store( $response->get( 'project' ), (int) $response->get( 'apiVersion', 1 ) );
			$this->cache->set( 'project_info:self', $response->data, Cache::TTL_PROJECT_INFO );
			delete_transient( ProjectInfo::RETRY_WAIT );
		}
		return $response;
	}

	/**
	 * POST /advanced-analysis.
	 *
	 * @param string $url   Absolute URL on the project domain.
	 * @param bool   $async Ask for a job id (202) instead of waiting.
	 * @return Response
	 */
	public function run_advanced_analysis( $url, $async = false ) {
		$body = array( 'url' => esc_url_raw( $url ) );
		if ( $async ) {
			$body['async'] = true;
		}
		$response = $this->request( 'POST', '/advanced-analysis', $body, array( 'timeout' => $async ? self::DEFAULT_TIMEOUT : self::SCAN_TIMEOUT ) );
		if ( $response->ok ) {
			$this->cache->forget_prefix( 'analysis_latest' );
			$id = $response->get( 'analysis.id' );
			if ( is_string( $id ) && '' !== $id ) {
				$cached = $response->data;
				unset( $cached['analysis']['results']['screenshot'], $cached['analysis']['results']['screenshotBase64'] );
				$this->cache->set( 'analysis:' . $id, $cached, Cache::TTL_ANALYSIS );
			}
		}
		return $response;
	}

	/**
	 * GET /analyses/:id.
	 *
	 * @param string $id Analysis id.
	 * @return Response
	 */
	public function get_analysis( $id ) {
		$id = sanitize_text_field( (string) $id );
		return $this->cached( 'analysis:' . $id, Cache::TTL_ANALYSIS, 'GET', '/analyses/' . rawurlencode( $id ) );
	}

	/**
	 * GET /analyses/:id/screenshot. Answers the PNG bytes as data.body with
	 * data.content_type; a missing screenshot is a not_found failure. The bytes
	 * are never cached (size); a not_found answer is remembered for 24 hours so
	 * repeated renders do not spend the request budget.
	 *
	 * @param string $id Analysis id.
	 * @return Response
	 */
	public function get_analysis_screenshot( $id ) {
		$id  = sanitize_text_field( (string) $id );
		$key = 'screenshot_missing:' . $id;
		if ( null === $this->token_override && $this->cache->get( $key ) ) {
			$response             = Response::failure( 404, ErrorMapper::NOT_FOUND );
			$response->from_cache = true;
			return $response;
		}
		$response = $this->request( 'GET', '/analyses/' . rawurlencode( $id ) . '/screenshot', null, array( 'raw' => true ) );
		if ( $response->is( ErrorMapper::NOT_FOUND ) && null === $this->token_override ) {
			$this->cache->set( $key, 1, Cache::TTL_ANALYSIS );
		}
		return $response;
	}

	/**
	 * GET /analyses/latest?url=.
	 *
	 * @param string|null $url URL, null for the project home.
	 * @return Response
	 */
	public function get_latest_analysis( $url = null ) {
		$query = array();
		if ( null !== $url && '' !== $url ) {
			$query['url'] = esc_url_raw( $url );
		}
		$key = 'analysis_latest:' . md5( isset( $query['url'] ) ? $query['url'] : '' );
		return $this->cached( $key, Cache::TTL_SUMMARY, 'GET', '/analyses/latest', array( 'query' => $query ) );
	}

	/**
	 * GET /jobs/:id. Never cached.
	 *
	 * @param string $id Job id.
	 * @return Response
	 */
	public function get_job( $id ) {
		return $this->request( 'GET', '/jobs/' . rawurlencode( sanitize_text_field( (string) $id ) ) );
	}

	/**
	 * POST /ai-query.
	 *
	 * @param string      $query Question for the AI model.
	 * @param string|null $model Model key, null for the platform default.
	 * @return Response
	 */
	public function run_ai_query( $query, $model = null ) {
		$body = array( 'query' => sanitize_text_field( (string) $query ) );
		if ( null !== $model && '' !== $model ) {
			$body['model'] = sanitize_key( $model );
		}
		return $this->request( 'POST', '/ai-query', $body, array( 'timeout' => 180 ) );
	}

	/**
	 * POST /content-page.
	 *
	 * @param string $query Topic or keywords.
	 * @return Response
	 */
	public function create_content_page( $query ) {
		return $this->request( 'POST', '/content-page', array( 'query' => sanitize_text_field( (string) $query ) ), array( 'timeout' => self::SCAN_TIMEOUT ) );
	}

	/**
	 * POST /ai-instructions-draft: a first draft of the AI instructions page,
	 * written from a page of the project's site. Also answers for the project
	 * of a free Ayzeo account. The platform keeps a finished draft for 24
	 * hours, so a call that timed out can be repeated.
	 *
	 * @param string $url Page to read, '' for the home page of the project.
	 * @return Response draft (markdown, language, url, cached, generatedAt) and limits.
	 */
	public function create_ai_instructions_draft( $url = '' ) {
		// An object, so that a request without an address is {} and not [].
		$body = new \stdClass();
		$url  = esc_url_raw( (string) $url );
		if ( '' !== $url ) {
			$body->url = $url;
		}
		return $this->request( 'POST', '/ai-instructions-draft', $body, array( 'timeout' => self::DRAFT_TIMEOUT ) );
	}

	/**
	 * GET /content-pages/:id.
	 *
	 * @param string $id Content page id.
	 * @return Response
	 */
	public function get_content_page( $id ) {
		$id = sanitize_text_field( (string) $id );
		return $this->cached( 'content_page:' . $id, Cache::TTL_ANALYSIS, 'GET', '/content-pages/' . rawurlencode( $id ) );
	}

	/**
	 * GET /prompts.
	 *
	 * @return Response
	 */
	public function get_prompts() {
		return $this->cached( 'prompts:list', Cache::TTL_PROMPTS, 'GET', '/prompts' );
	}

	/**
	 * GET /dashboard-summary?range=.
	 *
	 * @param string $range 7d, 30d or 90d.
	 * @return Response
	 */
	public function dashboard_summary( $range = '30d' ) {
		$range = $this->range( $range );
		return $this->cached( 'summary:' . $range, Cache::TTL_SUMMARY, 'GET', '/dashboard-summary', array( 'query' => array( 'range' => $range ) ) );
	}

	/**
	 * GET /citation-history?range=.
	 *
	 * @param string $range 7d, 30d or 90d.
	 * @return Response
	 */
	public function citation_history( $range = '30d' ) {
		$range = $this->range( $range );
		return $this->cached( 'history:' . $range, Cache::TTL_HISTORY, 'GET', '/citation-history', array( 'query' => array( 'range' => $range ) ) );
	}

	/**
	 * GET /prompts/summary.
	 *
	 * @return Response
	 */
	public function prompts_summary() {
		return $this->cached( 'prompts:summary', Cache::TTL_PROMPTS, 'GET', '/prompts/summary' );
	}

	/**
	 * GET /top-pages?limit=.
	 *
	 * @param int $limit Number of pages.
	 * @return Response
	 */
	public function top_pages( $limit = 20 ) {
		$limit = max( 1, min( 100, (int) $limit ) );
		return $this->cached( 'top_pages:' . $limit, Cache::TTL_TOP_PAGES, 'GET', '/top-pages', array( 'query' => array( 'limit' => $limit ) ) );
	}

	/**
	 * GET /ai-crawlers.
	 *
	 * @return Response
	 */
	public function ai_crawlers() {
		return $this->cached( 'ai_crawlers:list', Cache::TTL_AI_CRAWLERS, 'GET', '/ai-crawlers' );
	}

	/**
	 * Runs a GET through the cache.
	 *
	 * @param string $key  Cache key.
	 * @param int    $ttl  Seconds.
	 * @param string $method HTTP method.
	 * @param string $path Path.
	 * @param array  $opts Request options.
	 * @return Response
	 */
	private function cached( $key, $ttl, $method, $path, $opts = array() ) {
		if ( null === $this->token_override ) {
			$hit = $this->cache->get( $key );
			if ( is_array( $hit ) ) {
				$response             = Response::success( 200, $hit );
				$response->from_cache = true;
				return $response;
			}
		}
		$response = $this->request( $method, $path, null, $opts );
		if ( $response->ok && null === $this->token_override ) {
			$this->cache->set( $key, $response->data, $ttl );
		}
		return $response;
	}

	/**
	 * Active token.
	 *
	 * @return string
	 */
	private function token() {
		if ( null !== $this->token_override ) {
			return $this->token_override;
		}
		return trim( $this->project->token() );
	}

	/**
	 * Builds the absolute request URL.
	 *
	 * @param string $path  Path starting with "/".
	 * @param array  $query Query parameters.
	 * @return string
	 */
	private function url( $path, array $query ) {
		$base = rtrim( AYZEO_API_BASE_URL, '/' );
		$url  = $base . '/' . ltrim( $path, '/' );
		if ( ! empty( $query ) ) {
			// add_query_arg() does not encode new values (build_query() runs without urlencode).
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), $url );
		}
		return $url;
	}

	/**
	 * Restricts a range to the supported presets.
	 *
	 * @param string $range Range.
	 * @return string
	 */
	private function range( $range ) {
		$range = strtolower( (string) $range );
		return in_array( $range, array( '7d', '30d', '90d' ), true ) ? $range : '30d';
	}
}
