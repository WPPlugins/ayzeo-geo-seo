<?php
/**
 * has_og_type_match: a Product root type with an og:type other than "product" fails
 * (unless a SaaS context: Service / SoftwareApplication / WebApplication types).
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
 * Port of htmlChecker ogTypeConflict.
 */
final class OgTypeMatch implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_og_type_match';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$parsed   = $doc->jsonLdParsed();
		$types    = JsonLd::typesOf( $parsed );
		$ogType   = $doc->ogType();
		$primary  = JsonLd::primaryIsProduct( $parsed );
		$saas     = in_array( 'Service', $types, true ) || in_array( 'SoftwareApplication', $types, true ) || in_array( 'WebApplication', $types, true );
		$conflict = $primary && ! $saas && null !== $ogType && 'product' !== $ogType;
		$evidence = array(
			'ogType'           => $ogType,
			'primaryIsProduct' => $primary,
			'isSaaSContext'    => $saas,
			'ogTypeConflict'   => $conflict,
		);
		return Result::of( ! $conflict, $evidence, $evidence );
	}
}
