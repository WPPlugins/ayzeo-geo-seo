<?php
/**
 * has_valid_og_meta_attrs: a non-empty og:description is present (informational).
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
 * Port of analyzerService has_valid_og_meta_attrs.
 */
final class ValidOgMetaAttrs implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_og_meta_attrs';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$flags = MetaFlags::of( $doc );
		return Result::of(
			$flags['hasOGDescription'],
			array( 'ogDescription' => null === $flags['ogDescription'] ? null : Str::truncate( $flags['ogDescription'], 300 ) )
		);
	}
}
