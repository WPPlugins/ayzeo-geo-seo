<?php
/**
 * has_valid_meta_lengths: title within [titleMin, titleMax], description at most descriptionMax.
 *
 * A missing title or description is NOT a length failure (lengths are null), as on the platform.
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
 * Port of htmlChecker technicalSeo.metaLengths.
 */
final class ValidMetaLengths implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_meta_lengths';
	}

	/**
	 * Compute the metaLengths block.
	 *
	 * @param HtmlDocument $doc Document.
	 * @param Context      $ctx Context.
	 * @return array
	 */
	public static function block( HtmlDocument $doc, Context $ctx ): array {
		$rules       = $ctx->rules();
		$titleMin    = (int) $rules->threshold( 'titleMin' );
		$titleMax    = (int) $rules->threshold( 'titleMax' );
		$descMax     = (int) $rules->threshold( 'descriptionMax' );
		$title       = $doc->title();
		$description = $doc->description();
		$titleLength = null === $title ? null : Str::length( $title );
		$descLength  = null === $description ? null : Str::length( Str::trim( $description ) );
		return array(
			'titleLength'        => $titleLength,
			'titleTooShort'      => null !== $titleLength && $titleLength < $titleMin,
			'titleTooLong'       => null !== $titleLength && $titleLength > $titleMax,
			'descriptionLength'  => $descLength,
			'descriptionTooLong' => null !== $descLength && $descLength > $descMax,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$block                      = self::block( $doc, $ctx );
		$rules                      = $ctx->rules();
		$value                      = ! $block['titleTooShort'] && ! $block['titleTooLong'] && ! $block['descriptionTooLong'];
		$evidence                   = $block;
		$evidence['titleMin']       = (int) $rules->threshold( 'titleMin' );
		$evidence['titleMax']       = (int) $rules->threshold( 'titleMax' );
		$evidence['descriptionMax'] = (int) $rules->threshold( 'descriptionMax' );
		return Result::of( $value, $evidence, $block );
	}
}
