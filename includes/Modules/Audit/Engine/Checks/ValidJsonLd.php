<?php
/**
 * has_valid_json_ld: the first parsed JSON-LD block has @context and @type (or a typed @graph).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\JsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of htmlChecker jsonLd.isValid.
 */
final class ValidJsonLd implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_json_ld';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$first  = $doc->jsonLdFirstParsed();
		$valid  = null !== $first && JsonLd::isValid( $first );
		$parsed = $doc->jsonLdParsed();
		$types  = JsonLd::typesOf( $parsed );
		return Result::of(
			$valid,
			array(
				'blockCount'  => count( $doc->jsonLdBlocks() ),
				'parsedCount' => count( $parsed ),
				'errorCount'  => count( $doc->jsonLdErrors() ),
				'types'       => array_slice( $types, 0, 20 ),
				'exists'      => null !== $doc->jsonLdFirstRaw(),
			),
			array(
				'isValid'     => $valid,
				'jsonLdCount' => count( $parsed ),
				'jsonLdTypes' => $types,
				'errors'      => $doc->jsonLdErrors(),
			)
		);
	}
}
