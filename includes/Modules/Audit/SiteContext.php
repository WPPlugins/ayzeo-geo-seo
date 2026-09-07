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
 * Collects robots.txt, the sitemap, llms.txt, the https probe, the home
 * response headers, the redirect chains of the four host variants and,
 * optionally, the status of internal links once per run (guide 8.4) and
 * shapes them as SiteAnalyzer inputs. Every network call goes through
 * Fetcher with an explicit timeout; the engine never sees WordPress.
 */
final class SiteContext {

	const LINK_BATCH       = 10;
	const LINK_TIME_BUDGET = 60;
	const LINK_TIMEOUT     = 8;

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
	 * Constructor.
	 *
	 * @param Fetcher                $fetcher Fetcher.
	 * @param Rules|null             $rules   Rules.
	 * @param DateTimeImmutable|null $now     Reference time.
	 */
	public function __construct( Fetcher $fetcher, $rules = null, $now = null ) {
		$this->fetcher = $fetcher;
		$this->rules   = $rules instanceof Rules ? $rules : Rules::load();
		$this->now     = $now instanceof DateTimeImmutable ? $now : new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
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
			'robotsTxt'    => $robots_txt,
			'sitemap'      => $this->sitemap( $domain, $home, $analysis['sitemapUrls'] ),
			'httpsProbe'   => $this->https_probe( $domain, $home ),
			'homeHeaders'  => '' === $home_fetch['error'] ? $home_fetch['headers'] : null,
			'redirects'    => $this->redirects( $domain ),
			'llmsTxt'      => $this->llms_txt( $home ),
			'linkStatuses' => null,
			'linkTotal'    => null,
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
