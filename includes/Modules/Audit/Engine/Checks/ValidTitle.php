<?php
/**
 * has_valid_title: the page has a non-empty <title>.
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
 * Port of htmlChecker title.hasTitle.
 */
final class ValidTitle implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_title';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$title = $doc->title();
		return Result::of(
			null !== $title,
			array(
				'title'       => null === $title ? null : Str::truncate( $title, 200 ),
				'titleLength' => null === $title ? null : Str::length( $title ),
			),
			array(
				'title'    => $title,
				'hasTitle' => null !== $title,
			)
		);
	}
}
