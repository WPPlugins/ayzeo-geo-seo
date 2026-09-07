<?php
/**
 * has_content_freshness: null on a homepage without article types; else modified within freshnessDays.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\Freshness;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\JsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of htmlChecker freshness + analyzerService has_content_freshness.
 */
final class ContentFreshness implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_content_freshness';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$days                      = (int) $ctx->rules()->threshold( 'freshnessDays' );
		$block                     = Freshness::compute( $doc, $ctx->now(), $days );
		$types                     = JsonLd::typesOf( $doc->jsonLdParsed() );
		$isArticle                 = count( array_intersect( $types, JsonLd::ARTICLE_TYPES ) ) > 0;
		$value                     = ( ! $isArticle && $ctx->isHomepage() ) ? null : $block['isFresh'];
		$evidence                  = $block;
		$evidence['isArticle']     = $isArticle;
		$evidence['isHomepage']    = $ctx->isHomepage();
		$evidence['freshnessDays'] = $days;
		unset( $block['source'] );
		return Result::of( $value, $evidence, $block );
	}
}
