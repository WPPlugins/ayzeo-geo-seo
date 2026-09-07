<?php
/**
 * has_valid_heading_hierarchy: exactly one H1 and no skipped level in document order.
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
 * Port of htmlChecker technicalSeo.headings.
 */
final class ValidHeadingHierarchy implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_heading_hierarchy';
	}

	/**
	 * Compute the headings block.
	 *
	 * @param HtmlDocument $doc Document.
	 * @return array
	 */
	public static function block( HtmlDocument $doc ): array {
		$levels  = array();
		$h1Texts = array();
		foreach ( $doc->headings() as $heading ) {
			$levels[] = $heading[0];
			if ( 1 === $heading[0] ) {
				$h1Texts[] = Str::truncate( $heading[1], 200 );
			}
		}
		$skipped = array();
		$count   = count( $levels );
		for ( $i = 1; $i < $count; $i++ ) {
			if ( $levels[ $i ] > $levels[ $i - 1 ] + 1 ) {
				$skipped[] = 'H' . $levels[ $i - 1 ] . "\u{2192}H" . $levels[ $i ];
			}
		}
		$h1Count = count( $h1Texts );
		return array(
			'h1Count'          => $h1Count,
			'h1Texts'          => $h1Texts,
			'hasH1'            => $h1Count > 0,
			'hasMultipleH1'    => $h1Count > 1,
			'hasSkippedLevels' => count( $skipped ) > 0,
			'skippedLevels'    => $skipped,
			'headingCount'     => $count,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$block                     = self::block( $doc );
		$value                     = $block['hasH1'] && ! $block['hasMultipleH1'] && ! $block['hasSkippedLevels'];
		$evidence                  = $block;
		$evidence['h1Texts']       = array_slice( $block['h1Texts'], 0, 20 );
		$evidence['skippedLevels'] = array_slice( $block['skippedLevels'], 0, 20 );
		unset( $block['headingCount'] );
		return Result::of( $value, $evidence, $block );
	}
}
