<?php
/**
 * Gathers the site-level inputs of an audit run.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;
use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\AiInstructionsPageCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\BrokenLinksCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\CleanRedirectsCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\SitemapCheck;
use Ayzeo\WP\Modules\Audit\Engine\Url;
use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects robots.txt, the sitemap, llms.txt, the AI instructions page probe,
 * the https probe, the home response headers, the redirect chains of the
 * four host variants and, optionally, the status of internal links once per
 * run (guide 8.4) and shapes them as SiteAnalyzer inputs. Every network call
 * goes through Fetcher with an explicit timeout; the engine never sees
 * WordPress.
 */
final class SiteContext {

	const LINK_BATCH       = 10;
	const LINK_TIME_BUDGET = 60;
	const LINK_TIMEOUT     = 8;

	/**
	 * Redirect hops followed for the AI instructions page probe (platform: maxRedirects 5).
	 */
	const AI_PAGE_REDIRECTS = 5;

	/**
	 * Post slugs that name an AI instructions page (aiInstructionsChecker SLUG_RANK).
	 */
	const AI_PAGE_SLUGS = array( 'ai-instructions', 'ai-info', 'llm-info', 'ai-facts' );

	/**
	 * Candidate pages looked up at most.
	 */
	const AI_PAGE_CANDIDATE_LIMIT = 20;

	/**
	 * Wall-clock budget in seconds shared by the whole redirect chain of the
	 * AI instructions page probe. It is checked before every follow-up hop,
	 * so the real bound is the budget plus one in-flight request
	 * (AI_PAGE_TIME_BUDGET + Fetcher::SMALL_TIMEOUT, about 23 s): a chain of
	 * slow hops gets two or three requests, a fast chain still gets all
	 * five redirects.
	 */
	const AI_PAGE_TIME_BUDGET = 15;

	/**
	 * Fetcher.
	 *
	 * @var Fetcher
	 */
	private $fetcher;

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Reference time.
	 *
	 * @var DateTimeImmutable
	 */
	private $now;

	/**
	 * Monotonic clock in seconds (microtime( true ) unless injected for tests).
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param Fetcher                $fetcher Fetcher.
	 * @param Rules|null             $rules   Rules.
	 * @param DateTimeImmutable|null $now     Reference time.
	 * @param callable|null          $clock   Clock returning seconds as float (tests); default microtime( true ).
	 */
	public function __construct( Fetcher $fetcher, $rules = null, $now = null, $clock = null ) {
		$this->fetcher = $fetcher;
		$this->rules   = $rules instanceof Rules ? $rules : Rules::load();
		$this->now     = $now instanceof DateTimeImmutable ? $now : new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->clock   = is_callable( $clock ) ? $clock : static function () {
			return microtime( true );
		};
	}

	/**
	 * Gathers every input.
	 *
	 * @param array $options { @type bool $broken_links Check internal links. @type string $home Home URL override. }
	 * @return array SiteAnalyzer inputs plus meta: domain, home_url, home_fetch, gathered_at, errors
	 */
	public function gather( array $options = array() ) {
		$home   = isset( $options['home'] ) && '' !== $options['home'] ? (string) $options['home'] : home_url( '/' );
		$domain = Url::extractDomain( $home );
		$errors = array();

		$home_fetch = $this->fetcher->fetch( $home );
		if ( '' !== $home_fetch['error'] ) {
			$errors['home'] = $home_fetch['error'];
		}

		$robots_txt = $this->robots_text();
		$robots     = new RobotsTxt( $robots_txt, $this->rules );
		$analysis   = $robots->analyze();

		$inputs = array(
			'robotsTxt'          => $robots_txt,
			'sitemap'            => $this->sitemap( $domain, $home, $analysis['sitemapUrls'] ),
			'httpsProbe'         => $this->https_probe( $domain, $home ),
			'homeHeaders'        => '' === $home_fetch['error'] ? $home_fetch['headers'] : null,
			'redirects'          => $this->redirects( $domain ),
			'llmsTxt'            => $this->llms_txt( $home ),
			'aiInstructionsPage' => $this->ai_instructions_page( $home ),
			'linkStatuses'       => null,
			'linkTotal'          => null,
		);

		if ( ! empty( $options['broken_links'] ) && '' === Fetcher::failure_reason( $home_fetch ) ) {
			$links                  = $this->broken_links( $home_fetch['body'], $home );
			$inputs['linkStatuses'] = $links['statuses'];
			$inputs['linkTotal']    = $links['total'];
		}

		$inputs['domain']      = $domain;
		$inputs['home_url']    = $home;
		$inputs['home_fetch']  = $home_fetch;
		$inputs['gathered_at'] = $this->now->format( 'Y-m-d H:i:s' );
		$inputs['errors']      = $errors;
		return $inputs;
	}

	/**
	 * robots.txt text: the physical file when one exists in the web root,
	 * otherwise the virtual output WordPress serves (default rules through
	 * the robots_txt filter), captured without sending headers.
	 *
	 * @return string
	 */
	public function robots_text() {
		$file = ABSPATH . 'robots.txt';
		if ( is_readable( $file ) ) {
			$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in the web root.
			if ( is_string( $content ) ) {
				return $content;
			}
		}
		return self::virtual_robots();
	}

	/**
	 * Recreates do_robots() output without headers or echo.
	 *
	 * @return string
	 */
	public static function virtual_robots() {
		$output = "User-agent: *\n";
		$public = get_option( 'blog_public' );
		if ( '0' === (string) $public ) {
			$output .= "Disallow: /\n";
		} else {
			$site_url = wp_parse_url( site_url() );
			$path     = ! empty( $site_url['path'] ) ? $site_url['path'] : '';
			$output  .= "Disallow: $path/wp-admin/\n";
			$output  .= "Allow: $path/wp-admin/admin-ajax.php\n";
		}
		$filtered = apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		return is_string( $filtered ) ? $filtered : $output;
	}

	/**
	 * Sitemap discovery and validation.
	 *
	 * @param string $domain            Host.
	 * @param string $home              Home URL.
	 * @param array  $robots_sitemaps   Sitemap: URLs from robots.txt.
	 * @return array SitemapCheck::analyze() result.
	 */
	private function sitemap( $domain, $home, array $robots_sitemaps ) {
		$fetcher = $this->fetcher;
		$fetch   = static function ( $url ) use ( $fetcher ) {
			$result = $fetcher->get_text( $url );
			return array(
				'status' => $result['status'],
				'body'   => $result['body'],
			);
		};
		$base    = untrailingslashit( $home );
		$extra   = array( $base . '/wp-sitemap.xml', $base . '/sitemap_index.xml', $base . '/sitemap.xml' );
		return SitemapCheck::analyze( $domain, $robots_sitemaps, $fetch, $this->now, $this->rules, $extra );
	}

	/**
	 * HEAD http://host/ without following redirects.
	 *
	 * @param string $domain Host.
	 * @param string $home   Home URL (its port is kept for non-standard setups).
	 * @return array statusCode, location, error
	 */
	private function https_probe( $domain, $home ) {
		$port = wp_parse_url( $home, PHP_URL_PORT );
		$url  = 'http://' . $domain . ( $port ? ':' . (int) $port : '' ) . '/';
		$head = $this->fetcher->head( $url, Fetcher::SMALL_TIMEOUT, 0 );
		return array(
			'statusCode' => $head['statusCode'],
			'location'   => $head['location'],
			'error'      => $head['error'],
		);
	}

	/**
	 * Redirect chains of the four host variants.
	 *
	 * @param string $domain Host.
	 * @return array CleanRedirectsCheck::analyze() result.
	 */
	private function redirects( $domain ) {
		$fetcher = $this->fetcher;
		$head    = static function ( $url ) use ( $fetcher ) {
			$result = $fetcher->head( $url, Fetcher::SMALL_TIMEOUT, 0 );
			return array(
				'statusCode'  => $result['statusCode'],
				'redirectUrl' => $result['redirectUrl'],
			);
		};
		return CleanRedirectsCheck::analyze( $domain, $head, $this->rules );
	}

	/**
	 * GET /llms.txt.
	 *
	 * @param string $home Home URL.
	 * @return array statusCode, body
	 */
	private function llms_txt( $home ) {
		$result = $this->fetcher->get_text( untrailingslashit( $home ) . '/llms.txt' );
		$type   = isset( $result['headers']['content-type'] ) ? strtolower( (string) $result['headers']['content-type'] ) : '';
		$body   = (string) $result['body'];
		if ( false !== strpos( $type, 'text/html' ) && '' !== $body && ! preg_match( '/^\s*<(!doctype|html)/i', $body ) ) {
			// A theme 404 served as text/html with a bare body: mark it so the check does not mistake it for a file.
			$body = '<html>' . $body;
		}
		return array(
			'statusCode' => $result['statusCode'],
			'body'       => $body,
		);
	}

	/**
	 * The AI instructions page probe (AYZEO-1144): the candidate is the best
	 * ranked published post whose slug names an AI instructions page (any
	 * depth, so /pages/ai-instructions/ counts), otherwise /ai-instructions
	 * under the home URL. One bounded GET; redirects are followed by hand
	 * (see fetch_on_site() for the guard every hop passes) so that no hop
	 * leaves the site: an off-site Location is reported, never requested.
	 * The verdict is AiInstructionsPageCheck's.
	 *
	 * @param string $home Home URL.
	 * @return array AiInstructionsPageCheck probe: domain, candidateUrl, source, statusCode, finalUrl, headers, headersMulti, body, error, redirect
	 */
	public function ai_instructions_page( $home ) {
		$domain     = Url::extractDomain( $home );
		$candidates = array();
		foreach ( $this->published_slug_permalinks() as $permalink ) {
			$candidate = self::candidate_from_permalink( $permalink, $domain );
			if ( null !== $candidate ) {
				$candidates[] = $candidate;
			}
		}
		$ranked = AiInstructionsPageCheck::rankCandidates( $candidates );
		if ( ! empty( $ranked ) ) {
			$url    = $ranked[0];
			$source = 'page';
		} else {
			$url    = untrailingslashit( $home ) . AiInstructionsPageCheck::PROBE_PATH;
			$source = 'default';
		}
		$probe                 = $this->fetch_on_site( $url, $domain );
		$probe['domain']       = $domain;
		$probe['candidateUrl'] = $url;
		$probe['source']       = $source;
		return $probe;
	}

	/**
	 * A permalink as probe candidate: absolute http(s), on this site (host or
	 * subdomain) and with a path that names an AI instructions page; null
	 * otherwise (a permalink filter can return anything).
	 *
	 * @param mixed  $permalink Permalink (get_permalink() result).
	 * @param string $domain    Site host.
	 * @return string|null
	 */
	public static function candidate_from_permalink( $permalink, $domain ) {
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return null;
		}
		$parsed = Url::parse( $permalink );
		if ( null === $parsed || ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) ) {
			return null;
		}
		if ( ! AiInstructionsPageCheck::sameSite( $parsed['hostname'], $domain ) || ! AiInstructionsPageCheck::isAiInstructionsPath( $parsed['pathname'] ) ) {
			return null;
		}
		return $permalink;
	}

	/**
	 * Permalinks of the published, password-free posts of public viewable
	 * post types whose slug is one of AI_PAGE_SLUGS (one query, the posts
	 * hydrated so get_permalink() needs no further lookup).
	 *
	 * @return string[]
	 */
	private function published_slug_permalinks() {
		$types = array();
		foreach ( (array) get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' !== $type && is_post_type_viewable( $type ) ) {
				$types[] = (string) $type;
			}
		}
		if ( empty( $types ) ) {
			return array();
		}
		$posts      = get_posts(
			array(
				'post_name__in'       => self::AI_PAGE_SLUGS,
				'post_type'           => $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => self::AI_PAGE_CANDIDATE_LIMIT,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);
		$permalinks = array();
		foreach ( (array) $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$permalink = get_permalink( $post );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$permalinks[] = $permalink;
			}
		}
		return $permalinks;
	}

	/**
	 * GET a URL and follow up to AI_PAGE_REDIRECTS redirects by hand. Every
	 * hop passes two guards before it is requested: it must stay on the site
	 * (AiInstructionsPageCheck::sameSite(), host or subdomain of the home
	 * host; a foreign host is reported as 'off_site' and never fetched) and
	 * it must satisfy wp_http_validate_url(), the guard WordPress core applies
	 * to every redirect it follows itself (http(s) only, no user:pass, ports
	 * 80/443/8080 or the home host's own port, no hostname that resolves to a
	 * loopback or private address unless it is the home host). A hop the
	 * guard refuses is a transport failure (statusCode 0, so the engine reads
	 * null / 'unreachable: ...'), the way the platform's connect-time guard
	 * turns such a hop into ERR_BLOCKED_ADDRESS; 'unfollowable' is reserved
	 * for a missing or non-http(s) Location, the platform's 'redirect could
	 * not be followed'. The whole chain shares one wall-clock budget
	 * (AI_PAGE_TIME_BUDGET, checked before every follow-up hop, so at most
	 * budget + one in-flight SMALL_TIMEOUT elapses); when it runs out the
	 * probe is a transport failure too, never a verdict about the page.
	 * Redirect outcomes are explicit so the engine never has to read them
	 * out of an error message.
	 *
	 * @param string $url    Start URL.
	 * @param string $domain Site host.
	 * @return array statusCode (0 = transport failure), finalUrl, headers, headersMulti, body, error, redirect (null|too_many|unfollowable|off_site)
	 */
	private function fetch_on_site( $url, $domain ) {
		$started = call_user_func( $this->clock );
		$current = $url;
		$probe   = array(
			'statusCode'   => 0,
			'finalUrl'     => $url,
			'headers'      => array(),
			'headersMulti' => array(),
			'body'         => '',
			'error'        => '',
			'redirect'     => null,
		);
		for ( $hop = 0; $hop <= self::AI_PAGE_REDIRECTS; $hop++ ) {
			if ( $hop > 0 && call_user_func( $this->clock ) - $started > self::AI_PAGE_TIME_BUDGET ) {
				$probe['finalUrl']   = $current;
				$probe['statusCode'] = 0;
				$probe['error']      = sprintf( 'redirect chain exceeded the %d s budget after %d hops', self::AI_PAGE_TIME_BUDGET, $hop );
				return $probe;
			}
			$fetched           = $this->fetcher->fetch(
				$current,
				array(
					'timeout'     => Fetcher::SMALL_TIMEOUT,
					'redirection' => 0,
				)
			);
			$probe['finalUrl'] = $current;
			if ( '' !== (string) $fetched['error'] ) {
				$probe['error'] = (string) $fetched['error'];
				return $probe;
			}
			$status              = (int) $fetched['status'];
			$probe['statusCode'] = $status;
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				if ( self::AI_PAGE_REDIRECTS === $hop ) {
					$probe['redirect'] = 'too_many';
					return $probe;
				}
				$location = trim( isset( $fetched['headers_multi']['location'][0] ) ? (string) $fetched['headers_multi']['location'][0] : ( isset( $fetched['headers']['location'] ) ? (string) $fetched['headers']['location'] : '' ) );
				$next     = '' !== $location ? Url::resolve( $location, $current ) : null;
				$parsed   = null === $next ? null : Url::parse( $next );
				if ( null === $parsed || ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) ) {
					$probe['redirect'] = 'unfollowable';
					return $probe;
				}
				if ( ! AiInstructionsPageCheck::sameSite( $parsed['hostname'], $domain ) ) {
					// Reported, not requested: the probe never leaves the site.
					$probe['finalUrl'] = $next;
					$probe['redirect'] = 'off_site';
					return $probe;
				}
				// Core's own redirect guard: foreign port, credentials or a name that resolves to a private
				// address. Judged on the Location as sent when it is absolute: Url::resolve() normalises
				// credentials away, and a credentialed hop must be refused, not silently cleaned.
				$guarded = 1 === preg_match( '#^[a-z][a-z0-9+.-]*:#i', $location ) ? $location : $next;
				if ( false === wp_http_validate_url( $guarded ) ) {
					// Not measured, like the platform when its connect guard blocks the address.
					$probe['finalUrl']   = $next;
					$probe['statusCode'] = 0;
					$probe['error']      = 'redirect target refused by the URL guard';
					return $probe;
				}
				$current = $next;
				continue;
			}
			$probe['headers']      = $fetched['headers'];
			$probe['headersMulti'] = isset( $fetched['headers_multi'] ) && is_array( $fetched['headers_multi'] ) ? $fetched['headers_multi'] : array();
			$probe['body']         = (string) $fetched['body'];
			return $probe;
		}
		return $probe;
	}

	/**
	 * HEAD requests for the same-host links of the home page, in batches of
	 * ten, within a time budget.
	 *
	 * @param string $html Home page HTML.
	 * @param string $home Home URL.
	 * @return array statuses (list of url, statusCode, error), total
	 */
	private function broken_links( $html, $home ) {
		$doc        = new HtmlDocument( $html );
		$ctx        = new Context( $home, array( 'rules' => $this->rules ) );
		$candidates = BrokenLinksCheck::candidates( $doc, $ctx );
		$statuses   = array();
		$started    = microtime( true );
		foreach ( array_chunk( $candidates, self::LINK_BATCH ) as $batch ) {
			foreach ( $batch as $url ) {
				$head       = $this->fetcher->head( $url, self::LINK_TIMEOUT, 2 );
				$statuses[] = array(
					'url'        => $url,
					'statusCode' => $head['statusCode'],
					'error'      => '' !== $head['error'] ? $head['error'] : null,
				);
			}
			if ( microtime( true ) - $started > self::LINK_TIME_BUDGET ) {
				break;
			}
		}
		return array(
			'statuses' => $statuses,
			'total'    => count( $candidates ),
		);
	}
}
