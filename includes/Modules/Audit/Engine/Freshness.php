<?php
/**
 * Content freshness signals (htmlChecker "Content freshness" block).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Date discovery and age computation.
 */
final class Freshness {

	/**
	 * Compute the freshness block for a document.
	 *
	 * Sources, in platform order: JSON-LD datePublished/dateModified (root, arrays, @graph),
	 * article:published_time / article:modified_time, then the first time[datetime].
	 *
	 * @param HtmlDocument      $doc           Document.
	 * @param DateTimeImmutable $now           Reference time.
	 * @param int               $freshnessDays Threshold (fresh when days < threshold).
	 * @return array { datePublished, dateModified, hasDates, daysSinceModified, isFresh, source }
	 */
	public static function compute( HtmlDocument $doc, DateTimeImmutable $now, int $freshnessDays ): array {
		$dates         = JsonLd::dates( $doc->jsonLdParsed() );
		$datePublished = $dates['datePublished'];
		$dateModified  = $dates['dateModified'];
		$source        = ( null !== $datePublished || null !== $dateModified ) ? 'jsonld' : null;

		if ( ! Str::truthy( $datePublished ) ) {
			$meta = $doc->metaByProperty( 'article:published_time' );
			if ( count( $meta ) > 0 && Str::truthy( $meta[0] ) ) {
				$datePublished = $meta[0];
				$source        = null === $source ? 'meta' : $source;
			}
		}
		if ( ! Str::truthy( $dateModified ) ) {
			$meta = $doc->metaByProperty( 'article:modified_time' );
			if ( count( $meta ) > 0 && Str::truthy( $meta[0] ) ) {
				$dateModified = $meta[0];
				$source       = null === $source ? 'meta' : $source;
			}
		}
		if ( ! Str::truthy( $datePublished ) && ! Str::truthy( $dateModified ) ) {
			$times = $doc->timeElements();
			if ( count( $times ) > 0 ) {
				$datePublished = $times[0];
				$source        = 'time';
			}
		}

		$daysSinceModified = null;
		$latest            = Str::truthy( $dateModified ) ? $dateModified : $datePublished;
		if ( Str::truthy( $latest ) && is_string( $latest ) ) {
			$ts = self::parseTimestamp( $latest );
			if ( null !== $ts ) {
				$daysSinceModified = (int) round( ( $now->getTimestamp() - $ts ) / 86400 );
			}
		}

		return array(
			'datePublished'     => is_scalar( $datePublished ) ? $datePublished : null,
			'dateModified'      => is_scalar( $dateModified ) ? $dateModified : null,
			'hasDates'          => Str::truthy( $datePublished ) || Str::truthy( $dateModified ),
			'daysSinceModified' => $daysSinceModified,
			'isFresh'           => null !== $daysSinceModified && $daysSinceModified < $freshnessDays,
			'source'            => $source,
		);
	}

	/**
	 * Parse a date string roughly like `new Date(str)`: ISO 8601 first (date-only = UTC midnight),
	 * then the generic parser. Returns a Unix timestamp or null when invalid.
	 *
	 * @param string $value Date string.
	 * @return int|null
	 */
	public static function parseTimestamp( string $value ) {
		$value = Str::trim( $value );
		if ( '' === $value || is_numeric( $value ) ) {
			return null;
		}
		$utc = new DateTimeZone( 'UTC' );
		try {
			$dt = new DateTimeImmutable( $value, $utc );
		} catch ( Exception $e ) {
			return null;
		}
		// Reject things PHP "parses" but JS would not (e.g. bare words, times without a date).
		if ( ! preg_match( '/\d{4}/', $value ) ) {
			return null;
		}
		return $dt->getTimestamp();
	}
}
