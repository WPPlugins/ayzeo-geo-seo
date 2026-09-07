<?php
/**
 * has_sameas_consistency: every social profile link's host appears in a JSON-LD sameAs value.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\JsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Result;
use Ayzeo\WP\Modules\Audit\Engine\Str;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of htmlChecker sameAsMissingFromJsonLd.
 */
final class SameAsConsistency implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_sameas_consistency';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$sameAs      = JsonLd::extractSameAs( $doc->jsonLdParsed() );
		$sameAsLower = array_map( array( Str::class, 'lower' ), $sameAs );
		$social      = $doc->socialProfileLinks();
		$missing     = array();
		foreach ( $social as $link ) {
			$host  = (string) Url::hostname( $link['url'] );
			$found = false;
			foreach ( $sameAsLower as $sa ) {
				if ( Str::contains( $sa, $host ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$missing[] = $link['url'];
			}
		}
		return Result::of(
			0 === count( $missing ),
			array(
				'socialLinkCount'         => count( $social ),
				'sameAsCount'             => count( $sameAs ),
				'missingCount'            => count( $missing ),
				'sameAsMissingFromJsonLd' => array_slice( $missing, 0, 20 ),
			),
			array(
				'sameAsUrls'              => $sameAs,
				'socialLinks'             => $social,
				'sameAsMissingFromJsonLd' => $missing,
			)
		);
	}
}
