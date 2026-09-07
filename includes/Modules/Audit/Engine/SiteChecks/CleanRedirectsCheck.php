<?php
/**
 * has_clean_redirects: none of the four host variants needs more than maxRedirectHops hops.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of httpChecker.checkRedirectChains (HEAD requests injected as a callable).
 */
final class CleanRedirectsCheck {

	/**
	 * Maximum hops followed per chain.
	 */
	const MAX_FOLLOW = 10;

	/**
	 * The four homepage variants (SSRF-filtered).
	 *
	 * @param string $domain Domain (www optional).
	 * @return array
	 */
	public static function variants( string $domain ): array {
		$clean = Url::stripWww( strtolower( $domain ) );
		return array_values(
			array_filter(
				array(
					'http://' . $clean,
					'http://www.' . $clean,
					'https://' . $clean,
					'https://www.' . $clean,
				),
				array( Url::class, 'isAllowedUrl' )
			)
		);
	}

	/**
	 * Follow one chain without following redirects automatically.
	 *
	 * @param string   $startUrl Start URL.
	 * @param callable $head     function(string $url): array { statusCode: int, redirectUrl: string|null, error: string|null }.
	 * @return array { start, hops, path, finalUrl }
	 */
	public static function followChain( string $startUrl, callable $head ): array {
		$path     = array( $startUrl );
		$current  = $startUrl;
		$hops     = 0;
		$finalUrl = null;
		for ( $i = 0; $i < self::MAX_FOLLOW; $i++ ) {
			$result = call_user_func( $head, $current );
			$status = is_array( $result ) && isset( $result['statusCode'] ) ? (int) $result['statusCode'] : 0;
			$loc    = is_array( $result ) && isset( $result['redirectUrl'] ) && is_string( $result['redirectUrl'] ) && '' !== $result['redirectUrl'] ? $result['redirectUrl'] : null;
			if ( $status >= 300 && $status < 400 && null !== $loc ) {
				++$hops;
				$next = Url::resolve( $loc, $current );
				if ( null === $next ) {
					break;
				}
				$current = $next;
				if ( ! Url::isAllowedUrl( $current ) ) {
					break;
				}
				$path[] = $current;
			} else {
				if ( $status >= 200 && $status < 300 ) {
					$finalUrl = $current;
				}
				break;
			}
		}
		return array(
			'start'    => $startUrl,
			'hops'     => $hops,
			'path'     => $path,
			'finalUrl' => $finalUrl,
		);
	}

	/**
	 * checkRedirectChains over the four variants.
	 *
	 * @param string   $domain Domain.
	 * @param callable $head   HEAD function (see followChain).
	 * @param Rules    $rules  Rules (maxRedirectHops).
	 * @return array { canonical, chains, hasExcessiveRedirects }
	 */
	public static function analyze( string $domain, callable $head, Rules $rules ): array {
		$chains = array();
		foreach ( self::variants( $domain ) as $variant ) {
			$chains[] = self::followChain( $variant, $head );
		}
		return self::summarize( $chains, $rules );
	}

	/**
	 * Summarise chains.
	 *
	 * @param array $chains Chains (from followChain) or hop counts.
	 * @param Rules $rules  Rules.
	 * @return array
	 */
	public static function summarize( array $chains, Rules $rules ): array {
		$max       = (int) $rules->threshold( 'maxRedirectHops' );
		$canonical = null;
		$excessive = false;
		$norm      = array();
		foreach ( $chains as $chain ) {
			if ( is_int( $chain ) ) {
				$chain = array( 'hops' => $chain );
			}
			if ( ! is_array( $chain ) ) {
				continue;
			}
			$hops = isset( $chain['hops'] ) ? (int) $chain['hops'] : 0;
			if ( $hops > $max ) {
				$excessive = true;
			}
			if ( null === $canonical && ! empty( $chain['finalUrl'] ) ) {
				$canonical = (string) $chain['finalUrl'];
			}
			$norm[] = array(
				'start'    => isset( $chain['start'] ) ? $chain['start'] : null,
				'hops'     => $hops,
				'path'     => isset( $chain['path'] ) && is_array( $chain['path'] ) ? $chain['path'] : array(),
				'finalUrl' => isset( $chain['finalUrl'] ) ? $chain['finalUrl'] : null,
			);
		}
		return array(
			'canonical'             => $canonical,
			'chains'                => $norm,
			'hasExcessiveRedirects' => $excessive,
		);
	}

	/**
	 * Fields from an analysis (or a raw list of chains / hop counts).
	 *
	 * @param array|null $analysis Result of analyze(), or list of chains, or list of ints; null = not run.
	 * @param Rules      $rules    Rules.
	 * @return array { checks: { has_clean_redirects }, evidence: array, details: array }
	 */
	public static function evaluate( $analysis, Rules $rules ): array {
		if ( ! is_array( $analysis ) ) {
			return array(
				'checks'   => array( 'has_clean_redirects' => null ),
				'evidence' => array(),
				'details'  => array( 'redirectChains' => null ),
			);
		}
		$summary = isset( $analysis['chains'] ) && is_array( $analysis['chains'] ) && array_key_exists( 'hasExcessiveRedirects', $analysis )
			? self::summarize( $analysis['chains'], $rules )
			: self::summarize( $analysis, $rules );
		$maxHops = 0;
		foreach ( $summary['chains'] as $chain ) {
			$maxHops = max( $maxHops, $chain['hops'] );
		}
		return array(
			'checks'   => array( 'has_clean_redirects' => ! $summary['hasExcessiveRedirects'] ),
			'evidence' => array(
				'maxHops'         => $maxHops,
				'maxRedirectHops' => (int) $rules->threshold( 'maxRedirectHops' ),
				'canonical'       => $summary['canonical'],
				'chainCount'      => count( $summary['chains'] ),
			),
			'details'  => array( 'redirectChains' => $summary ),
		);
	}
}
