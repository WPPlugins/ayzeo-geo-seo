<?php
/**
 * has_valid_canonical: absolute and self-referencing after normalisation.
 *
 * Normalisation (analyzerService.computeHtmlDerivedChecks): protocol + host lowercased
 * without "www." + path without trailing slashes; query and fragment ignored.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of htmlChecker canonical + analyzerService canonicalValid.
 */
final class ValidCanonical implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_canonical';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$href       = $doc->canonical();
		$exists     = null !== $href;
		$isAbsolute = $exists && 1 === preg_match( '#^https?://#i', $href );
		$valid      = $exists && $isAbsolute;
		$selfRef    = null;
		$expected   = null;
		$actual     = null;

		if ( $valid ) {
			$resolved = Url::resolve( $href, $ctx->url() );
			$canon    = null === $resolved ? null : Url::parse( $resolved );
			$page     = Url::parse( $ctx->url() );
			if ( null !== $canon && null !== $page ) {
				$expected = Url::normKey( $page );
				$actual   = Url::normKey( $canon );
				$selfRef  = $expected === $actual;
				if ( ! $selfRef ) {
					$valid = false;
				}
			}
		}

		$block = array(
			'href'       => $href,
			'exists'     => $exists,
			'isAbsolute' => $isAbsolute,
		);
		return Result::of(
			$valid,
			array(
				'href'            => $href,
				'exists'          => $exists,
				'isAbsolute'      => $isAbsolute,
				'selfReferencing' => $selfRef,
				'expectedKey'     => $expected,
				'canonicalKey'    => $actual,
			),
			$block
		);
	}
}
