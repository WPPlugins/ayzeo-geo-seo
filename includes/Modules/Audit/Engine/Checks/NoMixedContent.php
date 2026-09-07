<?php
/**
 * has_no_mixed_content: no http:// resource URL on an https page.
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
 * Port of httpChecker.checkMixedContent.
 */
final class NoMixedContent implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_no_mixed_content';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$max   = (int) $ctx->rules()->threshold( 'mixedContentMaxUrls' );
		$mixed = array();
		if ( 'https' === $ctx->scheme() ) {
			foreach ( $doc->resourceUrls() as $resource ) {
				if ( Str::startsWith( $resource['url'], 'http://' ) && ! in_array( $resource['url'], $mixed, true ) ) {
					$mixed[] = $resource['url'];
				}
			}
			$mixed = array_slice( $mixed, 0, $max );
		}
		$block = array(
			'hasMixedContent' => count( $mixed ) > 0,
			'mixedUrls'       => $mixed,
			'count'           => count( $mixed ),
		);
		return Result::of( ! $block['hasMixedContent'], $block, $block );
	}
}
