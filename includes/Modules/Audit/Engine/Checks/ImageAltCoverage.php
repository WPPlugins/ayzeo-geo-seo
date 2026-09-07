<?php
/**
 * has_image_alt_coverage: no images, or at least altCoverageMinPercent of images carry an alt attribute (empty counts).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;
use Ayzeo\WP\Modules\Audit\Engine\Str;

/**
 * Port of htmlChecker technicalSeo.images.
 */
final class ImageAltCoverage implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_image_alt_coverage';
	}

	/**
	 * Compute the images block.
	 *
	 * @param HtmlDocument $doc Document.
	 * @return array
	 */
	public static function block( HtmlDocument $doc ): array {
		$missing = 0;
		$empty   = 0;
		$with    = 0;
		foreach ( $doc->images() as $img ) {
			if ( ! $img['hasAlt'] ) {
				++$missing;
			} elseif ( '' === Str::trim( (string) $img['alt'] ) ) {
				++$empty;
			} else {
				++$with;
			}
		}
		$total = $missing + $empty + $with;
		return array(
			'totalCount'         => $total,
			'missingAltCount'    => $missing,
			'emptyAltCount'      => $empty,
			'withAltCount'       => $with,
			'altCoveragePercent' => $total > 0 ? (int) round( ( ( $with + $empty ) / $total ) * 100 ) : 100,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$block                             = self::block( $doc );
		$min                               = (int) $ctx->rules()->threshold( 'altCoverageMinPercent' );
		$value                             = 0 === $block['totalCount'] || $block['altCoveragePercent'] >= $min;
		$evidence                          = $block;
		$evidence['altCoverageMinPercent'] = $min;
		return Result::of( $value, $evidence, $block );
	}
}
