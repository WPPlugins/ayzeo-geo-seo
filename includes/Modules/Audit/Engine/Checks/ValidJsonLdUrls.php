<?php
/**
 * has_valid_jsonld_urls: no non-external JSON-LD URL points to another host.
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
use Ayzeo\WP\Modules\Audit\Engine\Url;

/**
 * Port of analyzerService domainMismatches.
 */
final class ValidJsonLdUrls implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_jsonld_urls';
	}

	/**
	 * Domain mismatches for a document.
	 *
	 * @param HtmlDocument $doc    Document.
	 * @param string       $domain Expected domain.
	 * @return array { urls: array, mismatches: array }
	 */
	public static function mismatches( HtmlDocument $doc, string $domain ): array {
		$urls = array();
		foreach ( $doc->jsonLdParsed() as $block ) {
			JsonLd::extractUrls( $block, '', $urls );
		}
		$mismatches = array();
		$expected   = Url::stripWww( strtolower( $domain ) );
		foreach ( $urls as $entry ) {
			if ( $entry['external'] ) {
				continue;
			}
			$host = Url::hostname( $entry['url'] );
			if ( null === $host ) {
				continue;
			}
			$host = Url::stripWww( $host );
			if ( $host !== $expected && ! Str::endsWith( $host, '.' . $expected ) ) {
				$mismatches[] = array(
					'path'           => $entry['path'],
					'url'            => $entry['url'],
					'expectedDomain' => $domain,
				);
			}
		}
		return array(
			'urls'       => $urls,
			'mismatches' => $mismatches,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$data = self::mismatches( $doc, $ctx->domain() );
		return Result::of(
			0 === count( $data['mismatches'] ),
			array(
				'urlCount'      => count( $data['urls'] ),
				'mismatchCount' => count( $data['mismatches'] ),
				'mismatches'    => array_slice( $data['mismatches'], 0, 20 ),
			),
			array( 'jsonLdDomainMismatches' => $data['mismatches'] )
		);
	}
}
