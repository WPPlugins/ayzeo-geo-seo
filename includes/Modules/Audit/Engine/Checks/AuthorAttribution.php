<?php
/**
 * has_author_attribution: Person schema, meta author, byline markup or ProfilePage.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\JsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Result;
use Ayzeo\WP\Modules\Audit\Engine\Str;

/**
 * Port of htmlChecker checkAuthorAttribution.
 */
final class AuthorAttribution implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_author_attribution';
	}

	/**
	 * Compute the authorAttribution block.
	 *
	 * @param HtmlDocument $doc Document.
	 * @return array
	 */
	public static function block( HtmlDocument $doc ): array {
		$parsed           = $doc->jsonLdParsed();
		$hasPersonSchema  = count( JsonLd::findEntitiesByType( $parsed, 'Person' ) ) > 0;
		$authorMeta       = $doc->metaByName( 'author' );
		$hasAuthorMeta    = count( $authorMeta ) > 0 && null !== $authorMeta[0] && '' !== $authorMeta[0];
		$hasVisibleByline = $doc->hasBylineMarkup();
		$profilePages     = JsonLd::findEntitiesByType( $parsed, 'ProfilePage' );
		$hasProfilePage   = count( $profilePages ) > 0;
		$hasAlternateName = false;
		$hasInteraction   = false;
		foreach ( $profilePages as $pp ) {
			$main = JsonLd::prop( $pp, 'mainEntity' );
			$main = Str::truthy( $main ) ? $main : $pp;
			if ( Str::truthy( JsonLd::prop( $main, 'alternateName' ) ) ) {
				$hasAlternateName = true;
			}
			if ( Str::truthy( JsonLd::prop( $main, 'interactionStatistic' ) ) || Str::truthy( JsonLd::prop( $main, 'agentInteractionStatistic' ) ) ) {
				$hasInteraction = true;
			}
		}
		return array(
			'hasPersonSchema'       => $hasPersonSchema,
			'hasAuthorMeta'         => $hasAuthorMeta,
			'hasVisibleByline'      => $hasVisibleByline,
			'hasProfilePage'        => $hasProfilePage,
			'hasAlternateName'      => $hasAlternateName,
			'hasInteractionCounter' => $hasInteraction,
			'hasAttribution'        => $hasPersonSchema || $hasAuthorMeta || $hasVisibleByline || $hasProfilePage,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$block = self::block( $doc );
		return Result::of( $block['hasAttribution'], $block, $block );
	}
}
