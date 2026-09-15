<?php
/**
 * has_ai_instructions_page: the site publishes one public, indexable page that states the brand facts for AI assistants.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;
use Ayzeo\WP\Modules\Audit\Engine\Str;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of utils/aiInstructionsChecker.js checkAiInstructionsPage (AYZEO-1133 / AYZEO-1144), data in, no network.
 *
 * The WordPress layer (SiteContext::ai_instructions_page) picks the candidate
 * and performs exactly one bounded loopback GET; this class judges the FINAL
 * response with the platform's pass rule and the platform's reason strings:
 *
 *   exists === true   2xx HTML on the same site whose path still names an AI
 *                     instructions page, not shut to assistant fetchers by
 *                     robots.txt, no noindex (X-Robots-Tag or meta robots /
 *                     googlebot, bot scopes honoured), non-empty body, no
 *                     not-found title.
 *   exists === false  checked, no page; `details` carries the reason verbatim
 *                     ('HTTP 404', 'not publicly readable', 'redirects to /',
 *                     'redirects off the site to <host>', 'blocked by
 *                     robots.txt', 'marked noindex', 'answers with a
 *                     not-found page', 'empty response', 'not an HTML page
 *                     (<type>)', 'too many redirects', 'redirect could not be
 *                     followed' for a missing or non-http(s) Location).
 *   exists === null   not measured: transport failure ('unreachable: <reason>',
 *                     which includes a redirect hop the WordPress URL guard
 *                     refused, as the platform's connect-time guard would) or
 *                     a 5xx ('unreachable: HTTP 503'). Scorer skips it.
 *
 * The reason strings are the platform's, untranslated on purpose: Report.php
 * interpolates them verbatim into its translated evidence sentence so both
 * reports read the same (a documented exception to the "every user-facing
 * string is translatable" rule, like the has_ai_llmstxt reason).
 *
 * Deliberate contract deviations from the platform: candidates come from the
 * published posts of this WordPress site rather than from a sitemap walk, so
 * `source` is 'page' | 'default' (platform: 'sitemap' | 'default') and the
 * pass detail says 'Published page found and reachable' instead of 'Listed in
 * the sitemap and reachable'; and the default candidate lives under the
 * WordPress home URL (https://example.com/blog/ai-instructions on a
 * subdirectory install) while the platform always probes the apex
 * https://{domain}/ai-instructions. The pass rule and the failure reason
 * strings are the platform's, so on a root install the verdicts agree; a
 * subdirectory install can legitimately differ from the platform verdict.
 */
final class AiInstructionsPageCheck {

	/**
	 * Default probe path.
	 */
	const PROBE_PATH = '/ai-instructions';

	/**
	 * Slug preference (lower is better) when several candidates exist.
	 */
	const SLUG_RANK = array(
		'ai-instructions' => 0,
		'ai-info'         => 1,
		'llm-info'        => 2,
		'ai-facts'        => 3,
	);

	/**
	 * sitemapChecker.AI_INSTRUCTIONS_PATH_RE: the path names an AI instructions page.
	 */
	const PATH_RE = '#(^|/)(ai-instructions|ai-info|llm-info|ai-facts)(/(index\.[a-z0-9]+)?|\.[a-z0-9]+)?$#i';

	/**
	 * The fetchers assistants use when they browse.
	 */
	const ASSISTANT_FETCHERS = array( 'gptbot', 'chatgpt-user', 'claudebot', 'claude-user', 'perplexitybot', 'perplexity-user' );

	/**
	 * Only the head of the page is inspected.
	 */
	const HEAD_SLICE_BYTES = 32768;

	/**
	 * A 200 without a Content-Type is judged on its bytes.
	 */
	const LOOKS_LIKE_HTML_RE = '/<(?:!doctype\s+html|html|head|body|title|meta)\b/i';

	/**
	 * A title that says the page does not exist (soft 404).
	 */
	const NOT_FOUND_TEXT_RE = '/\b404\b|not found|page not found|seite nicht gefunden|page introuvable|p[aá]gina no encontrada|pagina non trovata/iu';

	/**
	 * X-Robots-Tag tokens that are directive names, never a bot scope.
	 */
	const KNOWN_DIRECTIVE_RE = '/^(?:all|none|noindex|index|nofollow|follow|noarchive|nosnippet|notranslate|noimageindex|indexifembedded|max-snippet|max-image-preview|max-video-preview|unavailable_after)$/i';

	/**
	 * Evaluate a probe.
	 *
	 * @param array|null     $probe  {
	 *     domain: string, candidateUrl: string, source: 'page'|'default', statusCode: int (0 = transport failure),
	 *     finalUrl: string, headers: array (lowercase name => string), headersMulti: array (lowercase name => string[]),
	 *     body: string, error: string ('' when none), redirect: null|'too_many'|'unfollowable'|'off_site'
	 * }; null = not probed.
	 * @param RobotsTxt|null $robots Site robots.txt (null when not gathered: no robots objection).
	 * @return array { checks: { has_ai_instructions_page }, evidence: array, details: array }
	 */
	public static function evaluate( $probe, $robots = null ): array {
		if ( ! is_array( $probe ) ) {
			return array(
				'checks'   => array( 'has_ai_instructions_page' => null ),
				'evidence' => array(),
				'details'  => array( 'aiInstructionsPage' => null ),
			);
		}
		$block = self::verdict( $probe, $robots instanceof RobotsTxt ? $robots : null );
		return array(
			'checks'   => array( 'has_ai_instructions_page' => $block['exists'] ),
			'evidence' => $block,
			'details'  => array( 'aiInstructionsPage' => $block ),
		);
	}

	/**
	 * The platform result block { exists, source, candidateUrl, finalUrl, statusCode, details }.
	 *
	 * @param array          $probe  Probe (see evaluate()).
	 * @param RobotsTxt|null $robots Robots.
	 * @return array
	 */
	public static function verdict( array $probe, $robots ): array {
		$domain    = isset( $probe['domain'] ) ? strtolower( (string) $probe['domain'] ) : '';
		$candidate = isset( $probe['candidateUrl'] ) ? (string) $probe['candidateUrl'] : '';
		$source    = isset( $probe['source'] ) && 'page' === $probe['source'] ? 'page' : 'default';
		$status    = isset( $probe['statusCode'] ) && is_numeric( $probe['statusCode'] ) ? (int) $probe['statusCode'] : 0;
		$finalUrl  = isset( $probe['finalUrl'] ) && is_string( $probe['finalUrl'] ) && '' !== $probe['finalUrl'] ? $probe['finalUrl'] : $candidate;
		$error     = isset( $probe['error'] ) ? (string) $probe['error'] : '';
		$redirect  = isset( $probe['redirect'] ) && is_string( $probe['redirect'] ) ? $probe['redirect'] : null;
		$body      = isset( $probe['body'] ) && is_string( $probe['body'] ) ? $probe['body'] : '';
		$headers   = isset( $probe['headers'] ) && is_array( $probe['headers'] ) ? $probe['headers'] : array();
		$multi     = isset( $probe['headersMulti'] ) && is_array( $probe['headersMulti'] ) ? $probe['headersMulti'] : array();

		$result = static function ( $exists, string $details ) use ( $source, $candidate, $finalUrl, $status ): array {
			return array(
				'exists'       => $exists,
				'source'       => $source,
				'candidateUrl' => $candidate,
				'finalUrl'     => $finalUrl,
				'statusCode'   => $status,
				'details'      => $details,
			);
		};

		// Redirect outcomes are measurements (the page is not there), never transport failures.
		if ( 'too_many' === $redirect ) {
			return $result( false, 'too many redirects' );
		}
		if ( 'unfollowable' === $redirect ) {
			return $result( false, 'redirect could not be followed' );
		}
		if ( 'off_site' === $redirect ) {
			$host = Url::hostname( $finalUrl );
			return $result( false, 'redirects off the site to ' . ( null === $host ? $finalUrl : $host ) );
		}
		if ( '' !== $error ) {
			return $result( null, 'unreachable: ' . $error );
		}
		if ( 0 === $status ) {
			return $result( null, 'unreachable: no response' );
		}
		$final = Url::parse( $finalUrl );
		if ( null === $final ) {
			return $result( false, 'final URL is not valid' );
		}
		if ( $status >= 500 ) {
			// The host answered that IT failed: nothing about the page is known.
			return $result( null, 'unreachable: HTTP ' . $status );
		}
		if ( 401 === $status || 403 === $status ) {
			return $result( false, 'not publicly readable' );
		}
		if ( $status < 200 || $status >= 300 ) {
			return $result( false, 'HTTP ' . $status );
		}
		if ( ! self::sameSite( $final['hostname'], $domain ) ) {
			return $result( false, 'redirects off the site to ' . $final['hostname'] );
		}
		if ( ! self::isAiInstructionsPath( $final['pathname'] ) ) {
			return $result( false, 'redirects to ' . ( '' === $final['pathname'] ? '/' : $final['pathname'] ) );
		}
		$pathWithQuery = $final['pathname'] . ( null !== $final['query'] ? '?' . $final['query'] : '' );
		if ( self::robotsBlocksPath( $robots, $pathWithQuery ) ) {
			return $result( false, 'blocked by robots.txt' );
		}
		if ( 204 === $status || '' === Str::trim( $body ) ) {
			return $result( false, 'empty response' );
		}
		$contentType = isset( $headers['content-type'] ) ? strtolower( (string) $headers['content-type'] ) : '';
		if ( '' !== $contentType && ! Str::contains( $contentType, 'text/html' ) && ! Str::contains( $contentType, 'application/xhtml' ) ) {
			$parts = explode( ';', $contentType );
			return $result( false, 'not an HTML page (' . trim( $parts[0] ) . ')' );
		}
		if ( '' === $contentType && 1 !== preg_match( self::LOOKS_LIKE_HTML_RE, substr( $body, 0, self::HEAD_SLICE_BYTES ) ) ) {
			return $result( false, 'not an HTML page (unknown type)' );
		}
		$slice = self::headSlice( $body );
		$head  = new HtmlDocument( $slice );
		if ( self::hasNoindex( $headers, $multi, $head ) ) {
			return $result( false, 'marked noindex' );
		}
		if ( self::looksLikeNotFound( $head, $slice ) ) {
			return $result( false, 'answers with a not-found page' );
		}
		return $result( true, 'page' === $source ? 'Published page found and reachable' : 'Reachable at /ai-instructions' );
	}

	/**
	 * Whether a URL path names an AI instructions page.
	 *
	 * @param string $pathname Path.
	 * @return bool
	 */
	public static function isAiInstructionsPath( string $pathname ): bool {
		return 1 === preg_match( self::PATH_RE, $pathname );
	}

	/**
	 * Hostname lowercased, without a trailing dot or a leading www.
	 *
	 * @param string $hostname Host.
	 * @return string
	 */
	private static function normalizeHost( string $hostname ): string {
		$host = rtrim( strtolower( $hostname ), '.' );
		return (string) preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Whether two hostnames belong to the same site: equal after stripping www, or one a subdomain of the other.
	 *
	 * @param string $hostname Host.
	 * @param string $domain   Site domain.
	 * @return bool
	 */
	public static function sameSite( string $hostname, string $domain ): bool {
		$h = self::normalizeHost( $hostname );
		$d = self::normalizeHost( $domain );
		if ( '' === $h || '' === $d ) {
			return false;
		}
		return $h === $d || Str::endsWith( $h, '.' . $d ) || Str::endsWith( $d, '.' . $h );
	}

	/**
	 * Lower is better: preferred slug first, then the shallower path.
	 *
	 * @param string $url URL.
	 * @return int
	 */
	public static function candidateRank( string $url ): int {
		$parsed = Url::parse( $url );
		if ( null === $parsed ) {
			return PHP_INT_MAX;
		}
		$path = strtolower( (string) preg_replace( '#/+$#', '', (string) preg_replace( '#/index\.[a-z0-9]+$#i', '', $parsed['pathname'] ) ) );
		$segs = explode( '/', $path );
		$slug = (string) preg_replace( '/\.[a-z0-9]+$/', '', (string) end( $segs ) );
		$rank = isset( self::SLUG_RANK[ $slug ] ) ? self::SLUG_RANK[ $slug ] : 9;
		return $rank * 100 + count( $segs );
	}

	/**
	 * Candidates in the order they should be tried (rank, then document order).
	 *
	 * @param array $urls URLs.
	 * @return array
	 */
	public static function rankCandidates( array $urls ): array {
		$rows = array();
		foreach ( array_values( $urls ) as $index => $url ) {
			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}
			$rows[] = array(
				'u' => $url,
				'i' => $index,
				'r' => self::candidateRank( $url ),
			);
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				if ( $a['r'] !== $b['r'] ) {
					return $a['r'] <=> $b['r'];
				}
				return $a['i'] <=> $b['i'];
			}
		);
		return array_map(
			static function ( array $row ): string {
				return $row['u'];
			},
			$rows
		);
	}

	/**
	 * Whether robots.txt leaves no assistant fetcher that may read the path.
	 *
	 * Each fetcher is judged through its own group when it has one, otherwise
	 * through the wildcard group. The wildcard group is never judged on its own:
	 * "User-agent: *" / "Disallow: /" next to "User-agent: GPTBot" / "Allow: /"
	 * is a site that shuts out generic crawlers and welcomes assistants, which is
	 * exactly the audience of this check (same rule as the platform).
	 *
	 * @param RobotsTxt|null $robots        Robots (null: no objection).
	 * @param string         $pathWithQuery Final path plus query.
	 * @return bool
	 */
	public static function robotsBlocksPath( $robots, string $pathWithQuery ): bool {
		if ( ! $robots instanceof RobotsTxt ) {
			return false;
		}
		foreach ( self::ASSISTANT_FETCHERS as $bot ) {
			if ( $robots->isPathAllowed( $pathWithQuery, $bot ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The head slice of a body: cut at </head> first, then at HEAD_SLICE_BYTES.
	 *
	 * @param string $body Body.
	 * @return string
	 */
	public static function headSlice( string $body ): string {
		if ( 1 === preg_match( '#</head\s*>#i', $body, $m, PREG_OFFSET_CAPTURE ) ) {
			$body = substr( $body, 0, (int) $m[0][1] + strlen( $m[0][0] ) );
		}
		return substr( $body, 0, self::HEAD_SLICE_BYTES );
	}

	/**
	 * Document over the head slice.
	 *
	 * @param string $body Body.
	 * @return HtmlDocument
	 */
	public static function loadHead( string $body ): HtmlDocument {
		return new HtmlDocument( self::headSlice( $body ) );
	}

	/**
	 * Whether a comma-separated directive list contains noindex (or the "none" shorthand) as a token of its own.
	 *
	 * @param string|null $directives Directives.
	 * @return bool
	 */
	public static function directivesSayNoindex( $directives ): bool {
		foreach ( explode( ',', (string) $directives ) as $token ) {
			$t = strtolower( Str::trim( $token ) );
			if ( 'noindex' === $t || 'none' === $t ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * noindex in an X-Robots-Tag header (each value parsed as a unit, bot scopes honoured) or a robots/googlebot meta tag.
	 *
	 * @param array        $headers Lowercase name => joined value.
	 * @param array        $multi   Lowercase name => list of raw values (repeated headers kept apart).
	 * @param HtmlDocument $head    Head document.
	 * @return bool
	 */
	public static function hasNoindex( array $headers, array $multi, HtmlDocument $head ): bool {
		$values = array();
		if ( isset( $multi['x-robots-tag'] ) && is_array( $multi['x-robots-tag'] ) ) {
			$values = array_map( 'strval', $multi['x-robots-tag'] );
		} elseif ( isset( $headers['x-robots-tag'] ) ) {
			$values = is_array( $headers['x-robots-tag'] ) ? array_map( 'strval', $headers['x-robots-tag'] ) : array( (string) $headers['x-robots-tag'] );
		}
		foreach ( $values as $value ) {
			$directives = $value;
			$bot        = null;
			if ( 1 === preg_match( '/^\s*([a-z0-9_*.-]+)\s*:\s*([\s\S]*)$/i', $value, $m ) && 1 !== preg_match( self::KNOWN_DIRECTIVE_RE, $m[1] ) ) {
				$bot        = strtolower( $m[1] );
				$directives = $m[2];
			}
			if ( null !== $bot && 'robots' !== $bot && 'googlebot' !== $bot && '*' !== $bot ) {
				continue;
			}
			if ( self::directivesSayNoindex( $directives ) ) {
				return true;
			}
		}
		foreach ( $head->select( array( 'meta' ) ) as $node ) {
			$name = strtolower( Str::trim( (string) $node->attr( 'name' ) ) );
			if ( 'robots' !== $name && 'googlebot' !== $name ) {
				continue;
			}
			if ( self::directivesSayNoindex( $node->attr( 'content' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the page title says the page does not exist (platform: `head > title`).
	 *
	 * Only a <title> inside <head> counts, so an inline SVG <title> in the body
	 * is never the page title. A document without head tags is read the way an
	 * HTML parser builds its implicit head: the first <title> before <body>.
	 *
	 * @param HtmlDocument $head  Head document.
	 * @param string       $slice The HTML the document was built from (for the no-head fallback).
	 * @return bool
	 */
	public static function looksLikeNotFound( HtmlDocument $head, string $slice = '' ): bool {
		$title = null;
		foreach ( $head->select( array( 'title' ) ) as $node ) {
			if ( $node->inHead ) {
				$title = $node->text();
				break;
			}
		}
		if ( null === $title && '' !== $slice && 1 !== preg_match( '/<head[\s>]/i', $slice ) ) {
			$parts  = preg_split( '/<body\b/i', $slice, 2 );
			$titles = ( new HtmlDocument( (string) $parts[0] ) )->select( array( 'title' ) );
			if ( count( $titles ) > 0 ) {
				$title = $titles[0]->text();
			}
		}
		if ( null === $title ) {
			return false;
		}
		$title = Str::trim( $title );
		return '' !== $title && 1 === preg_match( self::NOT_FOUND_TEXT_RE, $title );
	}
}
