<?php
/**
 * has_complete_product_schema: null without a Product entity; else completeness >= productSchemaMinPercent.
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
 * Port of htmlChecker checkProductCompleteness + analyzerService has_complete_product_schema.
 */
final class CompleteProductSchema implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_complete_product_schema';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$rules        = $ctx->rules();
		$completeness = JsonLd::productCompleteness( $doc->jsonLdParsed(), (int) $rules->threshold( 'productCompletenessChecks' ) );
		if ( null === $completeness ) {
			return Result::na( array( 'hasProduct' => false ), array( 'productCompleteness' => null ) );
		}
		$min                                 = (int) $rules->threshold( 'productSchemaMinPercent' );
		$evidence                            = $completeness;
		$evidence['productSchemaMinPercent'] = $min;
		return Result::of( $completeness['completenessPercent'] >= $min, $evidence, array( 'productCompleteness' => $completeness ) );
	}
}
