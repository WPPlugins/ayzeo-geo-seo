<?php
/**
 * Informational (unscored) WordPress extras: word count, link counts, viewport, lang, noindex.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\JsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Str;
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Not a Check (no single boolean); returns a flat array of scalars.
 */
final class WordPressExtras {

	/**
	 * Compute the extras.
	 *
	 * @param HtmlDocument $doc Document.
	 * @param Context      $ctx Context.
	 * @return array
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): array {
		$pageDomain = Url::stripWww( strtolower( $ctx->domain() ) );
		$internal   = 0;
		$outbound   = 0;
		foreach ( $doc->links() as $link ) {
			$href = $link['href'];
			if ( null === $href || '' === Str::trim( $href ) ) {
				continue;
			}
			$trimmed = Str::trim( $href );
			if ( preg_match( '/^(#|mailto:|tel:|javascript:|data:)/i', $trimmed ) ) {
				continue;
			}
			$resolved = Url::resolve( $trimmed, $ctx->url() );
			$parsed   = null === $resolved ? null : Url::parse( $resolved );
			if ( null === $parsed || ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) ) {
				continue;
			}
			$host = Url::stripWww( $parsed['hostname'] );
			if ( $host === $pageDomain ) {
				++$internal;
			} else {
				++$outbound;
			}
		}

		$noindexSource = null;
		foreach ( array( 'robots', 'googlebot' ) as $metaName ) {
			foreach ( $doc->metaByName( $metaName ) as $content ) {
				if ( null !== $content && false !== stripos( $content, 'noindex' ) ) {
					$noindexSource = 'meta';
					break 2;
				}
			}
		}
		if ( null === $noindexSource ) {
			$header = $ctx->responseHeader( 'x-robots-tag' );
			if ( null !== $header && false !== stripos( $header, 'noindex' ) ) {
				$noindexSource = 'header';
			}
		}

		$lang = $doc->lang();
		return array(
			'wordCount'         => $doc->wordCount(),
			'internalLinks'     => $internal,
			'outboundLinks'     => $outbound,
			'hasViewport'       => null !== $doc->viewport(),
			'hasLang'           => null !== $lang,
			'lang'              => $lang,
			'noindex'           => null !== $noindexSource,
			'noindexSource'     => $noindexSource,
			'imageCount'        => count( $doc->images() ),
			'headingCount'      => count( $doc->headings() ),
			'inlineScriptCount' => $doc->inlineScriptCount(),
			'jsonLdTypes'       => array_slice( JsonLd::typesOf( $doc->jsonLdParsed() ), 0, 30 ),
			'jsonLdErrorCount'  => count( $doc->jsonLdErrors() ),
			'reducedParser'     => $doc->isReduced(),
		);
	}
}
