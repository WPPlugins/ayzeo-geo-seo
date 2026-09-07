<?php
/**
 * has_no_render_blocking: no blocking script or stylesheet in <head>.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of htmlChecker renderBlocking.
 */
final class NoRenderBlocking implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_no_render_blocking';
	}

	/**
	 * Compute the renderBlocking block.
	 *
	 * @param HtmlDocument $doc Document.
	 * @return array
	 */
	public static function block( HtmlDocument $doc ): array {
		$scripts = 0;
		$sheets  = 0;
		$urls    = array();
		foreach ( $doc->headScripts() as $script ) {
			if ( ! $script['async'] && ! $script['defer'] && 'module' !== $script['type'] ) {
				++$scripts;
				$urls[] = $script['src'];
			}
		}
		foreach ( $doc->headStylesheets() as $sheet ) {
			$media = $sheet['media'];
			if ( null === $media || '' === $media || ( 'print' !== $media && 'none' !== $media ) ) {
				++$sheets;
				$urls[] = (string) $sheet['href'];
			}
		}
		return array(
			'blockingScripts'     => $scripts,
			'blockingStylesheets' => $sheets,
			'inlineScriptCount'   => $doc->inlineScriptCount(),
			'blockingUrls'        => $urls,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$block                    = self::block( $doc );
		$evidence                 = $block;
		$evidence['blockingUrls'] = array_slice( $block['blockingUrls'], 0, 20 );
		unset( $block['blockingUrls'] );
		return Result::of( 0 === $block['blockingScripts'] && 0 === $block['blockingStylesheets'], $evidence, $block );
	}
}
