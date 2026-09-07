<?php
/**
 * json_ld_exists: a non-empty JSON-LD script exists, even when it does not parse (partial credit flag).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of analyzerService json_ld_exists (`!!htmlData.jsonLd.rawContent`).
 */
final class JsonLdExists implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'json_ld_exists';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		return Result::of( null !== $doc->jsonLdFirstRaw(), array( 'blockCount' => count( $doc->jsonLdBlocks() ) ) );
	}
}
