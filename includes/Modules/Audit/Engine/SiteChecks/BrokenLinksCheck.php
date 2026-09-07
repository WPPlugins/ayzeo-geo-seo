<?php
/**
 * has_no_broken_links: no checked internal link answered 4xx/5xx or errored.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\Str;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of analyzerService internalUrls extraction + httpChecker.checkBrokenLinks (statuses injected).
 */
final class BrokenLinksCheck {

	/**
	 * Internal link candidates of a page, as the platform selects them: anchors whose text has
	 * 3 to 199 characters, deduplicated by raw href, resolved against the page URL, same hostname,
	 * http(s), SSRF-filtered, capped.
	 *
	 * @param HtmlDocument $doc Document.
	 * @param Context      $ctx Context.
	 * @param int|null     $max Cap (default: maxBrokenLinkCandidates threshold).
	 * @return array
	 */
	public static function candidates( HtmlDocument $doc, Context $ctx, $max = null ): array {
		$max  = null === $max ? (int) $ctx->rules()->threshold( 'maxBrokenLinkCandidates' ) : (int) $max;
		$seen = array();
		$urls = array();
		foreach ( $doc->links() as $link ) {
			$text = $link['text'];
			$len  = Str::length( $text );
			if ( '' === $text || $len <= 2 || $len >= 200 ) {
				continue;
			}
			$href = null === $link['href'] ? '' : $link['href'];
			if ( '' === $href || isset( $seen[ $href ] ) ) {
				continue;
			}
			$seen[ $href ] = true;
			$resolved      = Url::resolve( $href, $ctx->url() );
			$parsed        = null === $resolved ? null : Url::parse( $resolved );
			if ( null === $parsed ) {
				continue;
			}
			if ( strtolower( $ctx->domain() ) !== $parsed['hostname'] || ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) ) {
				continue;
			}
			$urls[] = $parsed['href'];
		}
		$urls = array_values( array_filter( $urls, array( Url::class, 'isAllowedUrl' ) ) );
		return array_slice( $urls, 0, $max );
	}

	/**
	 * Evaluate per-link statuses.
	 *
	 * @param array|null $statuses List of { url, statusCode: int|null, error: string|null }; null = not run.
	 * @param Rules      $rules    Rules (brokenLinksMax).
	 * @param int|null   $total    Total internal links found (defaults to count of statuses).
	 * @return array { checks: { has_no_broken_links }, evidence: array, details: array }
	 */
	public static function evaluate( $statuses, Rules $rules, $total = null ): array {
		if ( ! is_array( $statuses ) ) {
			return array(
				'checks'   => array( 'has_no_broken_links' => null ),
				'evidence' => array(),
				'details'  => array( 'brokenLinks' => null ),
			);
		}
		$broken = array();
		foreach ( $statuses as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$status = isset( $row['statusCode'] ) && null !== $row['statusCode'] ? (int) $row['statusCode'] : 0;
			$error  = isset( $row['error'] ) && '' !== (string) $row['error'] ? (string) $row['error'] : null;
			if ( $status >= 400 || null !== $error ) {
				$broken[] = array(
					'url'    => isset( $row['url'] ) ? (string) $row['url'] : '',
					'status' => $status,
					'error'  => $error,
				);
			}
		}
		$max   = (int) $rules->threshold( 'brokenLinksMax' );
		$block = array(
			'total'       => null === $total ? count( $statuses ) : (int) $total,
			'checked'     => count( $statuses ),
			'broken'      => $broken,
			'brokenCount' => count( $broken ),
		);
		return array(
			'checks'   => array( 'has_no_broken_links' => count( $broken ) <= $max ),
			'evidence' => array(
				'checked'     => $block['checked'],
				'brokenCount' => $block['brokenCount'],
				'broken'      => array_slice( $broken, 0, 20 ),
			),
			'details'  => array( 'brokenLinks' => $block ),
		);
	}
}
