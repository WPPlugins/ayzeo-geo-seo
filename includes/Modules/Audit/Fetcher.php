<?php
/**
 * HTTP fetching for the local audit and the content-only fallback.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loopback requests with the audit user agent, explicit timeouts, no cookies
 * and no caching (guide section 8.2). When the page cannot be fetched the
 * runner falls back to content_only() which builds a minimal document from
 * the stored post so the content checks still run.
 */
final class Fetcher {

	const USER_AGENT     = 'AyzeoAudit/2.0 (+https://ayzeo.com)';
	const PAGE_TIMEOUT   = 15;
	const PAGE_REDIRECTS = 2;
	const SMALL_TIMEOUT  = 8;
	const MAX_BODY_BYTES = 3145728;

	/**
	 * Check ids that need the real document head; null in content_only mode.
	 */
	const CONTENT_ONLY_NULL = array(
		'has_valid_title',
		'has_valid_meta_attrs',
		'meta_partial',
		'has_valid_meta_robots_attrs',
		'has_valid_og_meta_attrs',
		'has_valid_meta_lengths',
		'has_no_duplicate_meta',
		'has_valid_canonical',
		'has_valid_json_ld',
		'json_ld_exists',
		'has_valid_jsonld_urls',
		'has_complete_product_schema',
		'has_og_type_match',
		'has_sameas_consistency',
		'has_author_attribution',
		'has_content_freshness',
		'has_no_render_blocking',
	);

	/**
	 * Origins (scheme://host[:port]) that timed out or refused a connection in
	 * this request; later calls to them fail immediately so one dead host
	 * variant cannot burn the whole batch budget.
	 *
	 * @var array<string,string>
	 */
	private $dead_origins = array();

	/**
	 * GET a page.
	 *
	 * @param string $url  URL.
	 * @param array  $args Overrides: timeout, redirection, method.
	 * @return array status (int), final_url, headers (lowercase name => value), headers_multi (lowercase name => string[]), body, error (string), duration_ms, is_html
	 */
	public function fetch( $url, array $args = array() ) {
		$started = microtime( true );
		$dead    = $this->dead_error( $url );
		if ( null !== $dead ) {
			return $this->shape( $url, $dead, $started );
		}
		$response = wp_remote_get( $url, $this->request_args( $args ) );
		$this->remember_dead( $url, $response );
		return $this->shape( $url, $response, $started );
	}

	/**
	 * HEAD a URL. Redirects are not followed by default so the Location
	 * header of the first hop is visible.
	 *
	 * @param string $url         URL.
	 * @param int    $timeout     Timeout in seconds.
	 * @param int    $redirection Redirects to follow.
	 * @return array statusCode, redirectUrl, location, headers, error, url
	 */
	public function head( $url, $timeout = self::SMALL_TIMEOUT, $redirection = 0 ) {
		$started  = microtime( true );
		$response = $this->dead_error( $url );
		if ( null === $response ) {
			$response = wp_remote_head(
				$url,
				$this->request_args(
					array(
						'timeout'     => $timeout,
						'redirection' => $redirection,
					)
				)
			);
			$this->remember_dead( $url, $response );
		}
		$shaped   = $this->shape( $url, $response, $started );
		$location = isset( $shaped['headers']['location'] ) ? $shaped['headers']['location'] : null;
		if ( is_array( $location ) ) {
			$location = reset( $location );
		}
		return array(
			'url'         => $url,
			'statusCode'  => $shaped['status'],
			'redirectUrl' => is_string( $location ) && '' !== $location ? $location : null,
			'location'    => is_string( $location ) && '' !== $location ? $location : null,
			'headers'     => $shaped['headers'],
			'error'       => $shaped['error'],
			'duration_ms' => $shaped['duration_ms'],
		);
	}

	/**
	 * GET a small text resource (robots, sitemap, llms.txt).
	 *
	 * @param string $url     URL.
	 * @param int    $timeout Timeout in seconds.
	 * @return array statusCode, status, body, headers, error
	 */
	public function get_text( $url, $timeout = self::SMALL_TIMEOUT ) {
		$shaped = $this->fetch(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 2,
			)
		);
		return array(
			'statusCode' => $shaped['status'],
			'status'     => $shaped['status'],
			'body'       => $shaped['body'],
			'headers'    => $shaped['headers'],
			'error'      => $shaped['error'],
		);
	}

	/**
	 * Builds the content-only document for a post.
	 *
	 * @param int    $post_id Post id.
	 * @param string $reason  Why the loopback failed (stored with the row).
	 * @return array status 0, final_url, headers, body, error, duration_ms, mode, reason, is_html
	 */
	public function content_only( $post_id, $reason = '' ) {
		$post = get_post( (int) $post_id );
		$body = '';
		if ( $post ) {
			$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, renders the stored content like the theme would.
			$body    = self::build_content_html(
				get_the_title( $post ),
				(string) $content,
				has_excerpt( $post ) ? (string) $post->post_excerpt : '',
				(string) get_bloginfo( 'language' ),
				(string) get_permalink( $post ),
				(string) $post->post_modified_gmt
			);
		}
		return array(
			'status'      => 0,
			'final_url'   => $post ? (string) get_permalink( $post ) : '',
			'headers'     => array(),
			'body'        => $body,
			'error'       => '',
			'duration_ms' => 0,
			'mode'        => 'content_only',
			'reason'      => (string) $reason,
			'is_html'     => '' !== $body,
			'truncated'   => false,
			'too_large'   => false,
		);
	}

	/**
	 * Minimal HTML document from stored post data. No head tags are invented:
	 * the checks that need them stay null (CONTENT_ONLY_NULL).
	 *
	 * @param string $title        Title.
	 * @param string $content      Rendered content HTML.
	 * @param string $excerpt      Excerpt.
	 * @param string $lang         Language code.
	 * @param string $url          Permalink.
	 * @param string $modified_gmt Modified date (MySQL, GMT).
	 * @return string
	 */
	public static function build_content_html( $title, $content, $excerpt, $lang, $url, $modified_gmt ) {
		$lang_attr = '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
		$time      = '';
		$stamp     = '' !== $modified_gmt ? strtotime( $modified_gmt . ' UTC' ) : false;
		if ( $stamp ) {
			$time = '<time datetime="' . esc_attr( gmdate( 'c', $stamp ) ) . '">' . esc_html( gmdate( 'Y-m-d', $stamp ) ) . '</time>';
		}
		$excerpt_html = '' !== trim( $excerpt ) ? '<p class="excerpt">' . esc_html( wp_strip_all_tags( $excerpt ) ) . '</p>' : '';
		return '<!DOCTYPE html><html' . $lang_attr . '><head><meta charset="utf-8"><meta name="generator" content="ayzeo-content-only"></head>'
			. '<body data-ayzeo-url="' . esc_attr( $url ) . '"><main><article><h1>' . esc_html( $title ) . '</h1>' . $time . $excerpt_html . $content . '</article></main></body></html>';
	}

	/**
	 * Whether a fetch result can be analysed as the rendered page.
	 *
	 * @param array $fetched fetch() result.
	 * @return string '' when usable, else the reason code.
	 */
	public static function failure_reason( array $fetched ) {
		if ( '' !== (string) $fetched['error'] ) {
			return 'error';
		}
		if ( ! empty( $fetched['too_large'] ) ) {
			return 'too_large';
		}
		$status = (int) $fetched['status'];
		if ( 401 === $status || 403 === $status ) {
			return 'auth';
		}
		if ( $status >= 500 ) {
			return 'server_error';
		}
		if ( $status >= 400 || 0 === $status ) {
			return 'http_' . $status;
		}
		if ( '' === trim( (string) $fetched['body'] ) ) {
			return 'empty';
		}
		if ( empty( $fetched['is_html'] ) ) {
			return 'not_html';
		}
		return '';
	}

	/**
	 * Origin key of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function origin( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		return strtolower( ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'http' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) );
	}

	/**
	 * A stored connection error for a dead origin, or null.
	 *
	 * @param string $url URL.
	 * @return \WP_Error|null
	 */
	private function dead_error( $url ) {
		$origin = self::origin( $url );
		if ( '' === $origin || ! isset( $this->dead_origins[ $origin ] ) ) {
			return null;
		}
		return new \WP_Error( 'http_request_failed', $this->dead_origins[ $origin ] );
	}

	/**
	 * Marks the origin dead after a connection failure (refused, unresolvable,
	 * unreachable). Timeouts do not count: one slow page must not make the
	 * site's own origin fail for the rest of the batch.
	 *
	 * @param string          $url      URL.
	 * @param array|\WP_Error $response Response.
	 * @return void
	 */
	private function remember_dead( $url, $response ) {
		if ( ! is_wp_error( $response ) ) {
			return;
		}
		$message = strtolower( $response->get_error_message() );
		if ( preg_match( '/failed to connect|could not resolve|connection refused|name or service not known|unable to connect|no route to host|network is unreachable/i', $message ) ) {
			$origin = self::origin( $url );
			if ( '' !== $origin ) {
				$this->dead_origins[ $origin ] = $response->get_error_message();
			}
		}
	}

	/**
	 * Request arguments.
	 *
	 * @param array $overrides timeout, redirection, headers.
	 * @return array
	 */
	private function request_args( array $overrides ) {
		$verify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		$args   = array(
			'timeout'             => self::PAGE_TIMEOUT,
			'redirection'         => self::PAGE_REDIRECTS,
			'user-agent'          => self::USER_AGENT,
			'cookies'             => array(),
			'sslverify'           => (bool) $verify,
			'limit_response_size' => self::MAX_BODY_BYTES,
			'headers'             => array(
				'Cache-Control' => 'no-cache',
				'Accept'        => 'text/html,application/xhtml+xml,application/xml;q=0.9,text/plain;q=0.8,*/*;q=0.5',
			),
		);
		foreach ( array( 'timeout', 'redirection' ) as $key ) {
			if ( isset( $overrides[ $key ] ) ) {
				$args[ $key ] = (int) $overrides[ $key ];
			}
		}
		if ( isset( $overrides['headers'] ) && is_array( $overrides['headers'] ) ) {
			$args['headers'] = array_merge( $args['headers'], $overrides['headers'] );
		}
		return $args;
	}

	/**
	 * Normalises a WP HTTP response.
	 *
	 * @param string         $url      Requested URL.
	 * @param array|\WP_Error $response Response.
	 * @param float          $started  microtime(true) at start.
	 * @return array
	 */
	private function shape( $url, $response, $started ) {
		$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );
		if ( is_wp_error( $response ) ) {
			return array(
				'status'        => 0,
				'final_url'     => $url,
				'headers'       => array(),
				'headers_multi' => array(),
				'body'          => '',
				'error'         => $response->get_error_message(),
				'duration_ms'   => $elapsed,
				'is_html'       => false,
				'truncated'     => false,
				'too_large'     => false,
			);
		}
		$headers = array();
		$multi   = array();
		$raw     = wp_remote_retrieve_headers( $response );
		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			// Core's WP_HTTP_Requests_Response::get_headers() hands back a
			// WpOrg\Requests\Utility\CaseInsensitiveDictionary (legacy Requests_Utility_CaseInsensitiveDictionary):
			// a single header is a string, a repeated one an array of its values. getAll() returns that map;
			// the loop below keeps both shapes (string or list) as a list in headers_multi.
			$raw = $raw->getAll();
		}
		foreach ( (array) $raw as $name => $value ) {
			$key             = strtolower( (string) $name );
			$values          = array_map( 'strval', is_array( $value ) ? array_values( $value ) : array( $value ) );
			$headers[ $key ] = implode( ', ', $values );
			$multi[ $key ]   = $values;
		}
		$final = $url;
		if ( isset( $response['http_response'] ) && is_object( $response['http_response'] ) && method_exists( $response['http_response'], 'get_response_object' ) ) {
			$object = $response['http_response']->get_response_object();
			if ( is_object( $object ) && isset( $object->url ) && is_string( $object->url ) && '' !== $object->url ) {
				$final = $object->url;
			}
		}
		$body      = (string) wp_remote_retrieve_body( $response );
		$truncated = strlen( $body ) >= self::MAX_BODY_BYTES;
		if ( $truncated ) {
			$body = substr( $body, 0, self::MAX_BODY_BYTES );
		}
		$content_type = isset( $headers['content-type'] ) ? strtolower( $headers['content-type'] ) : '';
		$is_html      = '' === $content_type || false !== strpos( $content_type, 'html' ) || false !== strpos( $content_type, 'xml' );
		if ( '' === $content_type && '' !== $body ) {
			$is_html = (bool) preg_match( '/<(!doctype|html|head|body)\b/i', substr( $body, 0, 2048 ) );
		}
		$length = isset( $headers['content-length'] ) && is_numeric( $headers['content-length'] ) ? (int) $headers['content-length'] : 0;
		return array(
			'status'        => (int) wp_remote_retrieve_response_code( $response ),
			'final_url'     => $final,
			'headers'       => $headers,
			'headers_multi' => $multi,
			'body'          => $body,
			'error'         => '',
			'duration_ms'   => $elapsed,
			'is_html'       => $is_html,
			'truncated'     => $truncated,
			'too_large'     => $length > self::MAX_BODY_BYTES,
		);
	}
}
