<?php
/**
 * Sitemap discovery and validation (port of utils/sitemapChecker.js + browserlessClient.fetchSitemap).
 *
 * Network access is injected as a callable so the engine stays pure.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Freshness;
use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\Str;
use Ayzeo\WP\Modules\Audit\Engine\Url;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure sitemap evaluator.
 */
final class SitemapCheck {

	/**
	 * Maximum sub-sitemap URLs collected from an index.
	 */
	const MAX_SUB_SITEMAPS = 5;

	/**
	 * Classify a fetched response like browserlessClient.fetchSitemap.
	 *
	 * @param int|null    $status HTTP status (null on transport error).
	 * @param string|null $body   Response body.
	 * @return array { exists: bool, content: string|null }
	 */
	public static function classifyResponse( $status, $body ): array {
		if ( 200 === $status && is_string( $body ) && '' !== $body ) {
			$trimmed = Str::trim( $body );
			if ( '' === $trimmed ) {
				return array(
					'exists'  => false,
					'content' => null,
				);
			}
			if ( ! Str::contains( $trimmed, '<urlset' ) && ! Str::contains( $trimmed, '<sitemapindex' ) ) {
				return array(
					'exists'  => false,
					'content' => null,
				);
			}
			return array(
				'exists'  => true,
				'content' => $trimmed,
			);
		}
		if ( 403 === $status ) {
			return array(
				'exists'  => true,
				'content' => null,
			);
		}
		return array(
			'exists'  => false,
			'content' => null,
		);
	}

	/**
	 * isAllowedSitemapUrl: http(s), no IP literal, same domain or a subdomain.
	 *
	 * @param string $sitemapUrl     URL.
	 * @param string $expectedDomain Domain.
	 * @return bool
	 */
	public static function isAllowedSitemapUrl( string $sitemapUrl, string $expectedDomain ): bool {
		$parsed = Url::parse( $sitemapUrl );
		if ( null === $parsed ) {
			return false;
		}
		if ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) {
			return false;
		}
		$host = $parsed['hostname'];
		if ( Url::isIp( $host ) || Str::contains( $host, ':' ) || Str::startsWith( $host, '[' ) ) {
			return false;
		}
		$host     = rtrim( strtolower( $host ), '.' );
		$expected = rtrim( strtolower( $expectedDomain ), '.' );
		return $host === $expected || Str::endsWith( $host, '.' . $expected );
	}

	/**
	 * Candidate URLs in discovery order: robots.txt entries, https://domain/sitemap.xml, then extras.
	 *
	 * @param string $domain           Domain (protocol / trailing slash tolerated).
	 * @param array  $robotsSitemapUrls Sitemap URLs from robots.txt.
	 * @param array  $extraCandidates   Additional URLs (e.g. WordPress core /wp-sitemap.xml).
	 * @return array
	 */
	public static function candidateUrls( string $domain, array $robotsSitemapUrls, array $extraCandidates = array() ): array {
		$clean       = self::cleanDomain( $domain );
		$fallback    = 'https://' . $clean . '/sitemap.xml';
		$urls        = array_values( array_filter( $robotsSitemapUrls, 'is_string' ) );
		$hasFallback = false;
		foreach ( $urls as $u ) {
			if ( rtrim( strtolower( $u ), '/' ) === strtolower( $fallback ) ) {
				$hasFallback = true;
				break;
			}
		}
		if ( ! $hasFallback ) {
			$urls[] = $fallback;
		}
		foreach ( $extraCandidates as $extra ) {
			if ( ! is_string( $extra ) ) {
				continue;
			}
			$known = false;
			foreach ( $urls as $u ) {
				if ( rtrim( strtolower( $u ), '/' ) === rtrim( strtolower( $extra ), '/' ) ) {
					$known = true;
					break;
				}
			}
			if ( ! $known ) {
				$urls[] = $extra;
			}
		}
		return $urls;
	}

	/**
	 * Strip protocol and trailing slash.
	 *
	 * @param string $domain Domain.
	 * @return string
	 */
	public static function cleanDomain( string $domain ): string {
		return (string) preg_replace( '#/$#', '', (string) preg_replace( '#^https?://#', '', $domain ) );
	}

	/**
	 * validateSitemapXml (lenient, tag-scanning like cheerio in xmlMode).
	 *
	 * @param string            $xml           XML.
	 * @param DateTimeImmutable $now           Reference time.
	 * @param int               $freshnessDays Freshness window in days.
	 * @return array
	 */
	public static function validateXml( string $xml, DateTimeImmutable $now, int $freshnessDays ): array {
		$result = array(
			'isValidXml'     => false,
			'isValid'        => false,
			'isSitemapIndex' => false,
			'subSitemapUrls' => array(),
			'hasUrls'        => false,
			'urlCount'       => 0,
			'hasLastmod'     => false,
			'isFresh'        => false,
			'newestLastmod'  => null,
		);
		if ( '' === $xml ) {
			return $result;
		}
		$xml = (string) preg_replace( '/<!--.*?-->/s', '', $xml );

		$hasUrlset       = 1 === preg_match( '/<urlset(?=[\s>\/])/', $xml );
		$hasSitemapIndex = 1 === preg_match( '/<sitemapindex(?=[\s>\/])/', $xml );
		if ( ! $hasUrlset && ! $hasSitemapIndex ) {
			return $result;
		}
		$result['isValidXml'] = true;

		$indexEntries = self::entries( $xml, 'sitemap' );
		if ( count( $indexEntries ) > 0 ) {
			$result['isSitemapIndex'] = true;
			foreach ( $indexEntries as $entry ) {
				if ( count( $result['subSitemapUrls'] ) >= self::MAX_SUB_SITEMAPS ) {
					break;
				}
				$loc = self::childText( $entry, 'loc' );
				if ( '' !== $loc ) {
					$result['subSitemapUrls'][] = $loc;
				}
			}
			self::applyLastmodFreshness( $indexEntries, $result, $now, $freshnessDays );
			$result['isValid'] = true;
			return $result;
		}

		$urlEntries         = self::entries( $xml, 'url' );
		$result['urlCount'] = count( $urlEntries );
		$result['hasUrls']  = count( $urlEntries ) > 0;
		self::applyLastmodFreshness( $urlEntries, $result, $now, $freshnessDays );
		$result['isValid'] = $result['isValidXml'];
		return $result;
	}

	/**
	 * Inner XML of every <tag>...</tag> element.
	 *
	 * @param string $xml XML.
	 * @param string $tag Tag name.
	 * @return array
	 */
	private static function entries( string $xml, string $tag ): array {
		if ( ! preg_match_all( '#<' . $tag . '(?:\s[^>]*)?>(.*?)</' . $tag . '\s*>#s', $xml, $m ) ) {
			return array();
		}
		return $m[1];
	}

	/**
	 * Concatenated, decoded text of every <child> inside an entry (cheerio find().text()).
	 *
	 * @param string $entry Entry XML.
	 * @param string $child Child tag.
	 * @return string
	 */
	private static function childText( string $entry, string $child ): string {
		if ( ! preg_match_all( '#<' . $child . '(?:\s[^>]*)?>(.*?)</' . $child . '\s*>#s', $entry, $m ) ) {
			return '';
		}
		$text = '';
		foreach ( $m[1] as $raw ) {
			$raw   = (string) preg_replace( '/<!\[CDATA\[(.*?)\]\]>/s', '$1', $raw );
			$text .= html_entity_decode( $raw, ENT_QUOTES | ENT_XML1, 'UTF-8' );
		}
		return Str::trim( $text );
	}

	/**
	 * applyLastmodFreshness.
	 *
	 * @param array             $entries       Entry XML strings.
	 * @param array             $result        Result (by reference).
	 * @param DateTimeImmutable $now           Reference time.
	 * @param int               $freshnessDays Window in days.
	 * @return void
	 */
	private static function applyLastmodFreshness( array $entries, array &$result, DateTimeImmutable $now, int $freshnessDays ) {
		$newest = 0;
		foreach ( $entries as $entry ) {
			$lastmod = self::childText( $entry, 'lastmod' );
			if ( '' === $lastmod ) {
				continue;
			}
			$result['hasLastmod'] = true;
			$ts                   = Freshness::parseTimestamp( $lastmod );
			if ( null !== $ts && $ts > $newest ) {
				$newest = $ts;
			}
		}
		if ( $newest > 0 ) {
			$result['newestLastmod'] = ( new DateTimeImmutable( '@' . $newest ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s.000\Z' );
			$result['isFresh']       = ( $now->getTimestamp() - $newest ) < $freshnessDays * 86400;
		}
	}

	/**
	 * analyzeSitemap: discovery over the candidates, index handling, first sub-sitemap validation.
	 *
	 * @param string            $domain           Domain.
	 * @param array             $robotsSitemapUrls Sitemap URLs from robots.txt.
	 * @param callable          $fetch            function(string $url): ?array { statusCode: int, body: string } (null on transport error; 'status' accepted as an alias).
	 * @param DateTimeImmutable $now              Reference time.
	 * @param Rules             $rules            Rules.
	 * @param array             $extraCandidates  Extra URLs tried after https://domain/sitemap.xml.
	 * @return array { exists: bool, valid: bool, details: array }
	 */
	public static function analyze( string $domain, array $robotsSitemapUrls, callable $fetch, DateTimeImmutable $now, Rules $rules, array $extraCandidates = array() ): array {
		$clean = self::cleanDomain( $domain );
		$days  = (int) $rules->threshold( 'sitemapFreshnessDays' );

		foreach ( self::candidateUrls( $clean, $robotsSitemapUrls, $extraCandidates ) as $sitemapUrl ) {
			if ( ! self::isAllowedSitemapUrl( $sitemapUrl, $clean ) ) {
				continue;
			}
			$result = self::fetchClassified( $fetch, $sitemapUrl );
			if ( ! $result['exists'] || null === $result['content'] ) {
				continue;
			}
			$validation = self::validateXml( $result['content'], $now, $days );

			if ( $validation['isSitemapIndex'] && count( $validation['subSitemapUrls'] ) > 0 ) {
				$allowedSub = null;
				foreach ( $validation['subSitemapUrls'] as $sub ) {
					if ( self::isAllowedSitemapUrl( $sub, $clean ) ) {
						$allowedSub = $sub;
						break;
					}
				}
				if ( null === $allowedSub ) {
					return array(
						'exists'  => true,
						'valid'   => false,
						'details' => array(
							'source'             => $sitemapUrl,
							'isSitemapIndex'     => true,
							'isValidXml'         => false,
							'hasUrls'            => false,
							'hasLastmod'         => false,
							'isFresh'            => false,
							'indexNewestLastmod' => $validation['newestLastmod'],
							'indexIsFresh'       => $validation['isFresh'],
						),
					);
				}
				$subResult = self::fetchClassified( $fetch, $allowedSub );
				if ( $subResult['exists'] && null !== $subResult['content'] ) {
					$subValidation                 = self::validateXml( $subResult['content'], $now, $days );
					$details                       = $subValidation;
					$details['source']             = $sitemapUrl;
					$details['resolvedUrl']        = $allowedSub;
					$details['isSitemapIndex']     = true;
					$details['indexNewestLastmod'] = $validation['newestLastmod'];
					$details['indexIsFresh']       = $validation['isFresh'];
					return array(
						'exists'  => true,
						'valid'   => $subValidation['isValid'] && $subValidation['hasUrls'] && ( $subValidation['isFresh'] || $validation['isFresh'] ),
						'details' => $details,
					);
				}
				return array(
					'exists'  => true,
					'valid'   => false,
					'details' => array(
						'source'             => $sitemapUrl,
						'resolvedUrl'        => $allowedSub,
						'isSitemapIndex'     => true,
						'isValidXml'         => false,
						'hasUrls'            => false,
						'hasLastmod'         => false,
						'isFresh'            => false,
						'indexNewestLastmod' => $validation['newestLastmod'],
						'indexIsFresh'       => $validation['isFresh'],
					),
				);
			}

			$details           = $validation;
			$details['source'] = $sitemapUrl;
			return array(
				'exists'  => true,
				'valid'   => $validation['isValid'] && $validation['hasUrls'] && $validation['isFresh'],
				'details' => $details,
			);
		}

		return array(
			'exists'  => false,
			'valid'   => false,
			'details' => array( 'source' => null ),
		);
	}

	/**
	 * Fetch and classify.
	 *
	 * @param callable $fetch Fetcher.
	 * @param string   $url   URL.
	 * @return array
	 */
	private static function fetchClassified( callable $fetch, string $url ): array {
		$response = call_user_func( $fetch, $url );
		if ( ! is_array( $response ) ) {
			return array(
				'exists'  => false,
				'content' => null,
			);
		}
		$status = null;
		if ( isset( $response['statusCode'] ) && is_numeric( $response['statusCode'] ) ) {
			$status = (int) $response['statusCode'];
		} elseif ( isset( $response['status'] ) && is_numeric( $response['status'] ) ) {
			$status = (int) $response['status'];
		}
		$body = isset( $response['body'] ) && is_string( $response['body'] ) ? $response['body'] : null;
		return self::classifyResponse( $status, $body );
	}

	/**
	 * Fields from an analysis: sitemap_exists, has_valid_sitemap, sitemap_declared_in_robots.
	 *
	 * @param array|null $analysis          Result of analyze(); null = not run.
	 * @param array|null $robotsSitemapUrls Sitemap URLs from robots.txt; null = robots not fetched.
	 * @return array { checks: array, evidence: array, details: array }
	 */
	public static function evaluate( $analysis, $robotsSitemapUrls ): array {
		if ( ! is_array( $analysis ) ) {
			return array(
				'checks'   => array(
					'sitemap_exists'             => null,
					'has_valid_sitemap'          => null,
					'sitemap_declared_in_robots' => null,
				),
				'evidence' => array(),
				'details'  => array( 'sitemap' => null ),
			);
		}
		$exists   = ! empty( $analysis['exists'] );
		$valid    = ! empty( $analysis['valid'] );
		$details  = isset( $analysis['details'] ) && is_array( $analysis['details'] ) ? $analysis['details'] : array();
		$declared = null;
		if ( $exists ) {
			$declared = is_array( $robotsSitemapUrls ) ? count( $robotsSitemapUrls ) > 0 : null;
		}
		$evidence = array(
			'exists'         => $exists,
			'valid'          => $valid,
			'source'         => isset( $details['source'] ) ? $details['source'] : null,
			'resolvedUrl'    => isset( $details['resolvedUrl'] ) ? $details['resolvedUrl'] : null,
			'isSitemapIndex' => ! empty( $details['isSitemapIndex'] ),
			'urlCount'       => isset( $details['urlCount'] ) ? (int) $details['urlCount'] : 0,
			'hasLastmod'     => ! empty( $details['hasLastmod'] ),
			'isFresh'        => ! empty( $details['isFresh'] ),
			'newestLastmod'  => isset( $details['newestLastmod'] ) ? $details['newestLastmod'] : null,
			'indexIsFresh'   => isset( $details['indexIsFresh'] ) ? (bool) $details['indexIsFresh'] : null,
			'declaredCount'  => is_array( $robotsSitemapUrls ) ? count( $robotsSitemapUrls ) : null,
		);
		return array(
			'checks'   => array(
				'sitemap_exists'             => $exists,
				'has_valid_sitemap'          => $valid,
				'sitemap_declared_in_robots' => $declared,
			),
			'evidence' => array(
				'sitemap_exists'             => $evidence,
				'has_valid_sitemap'          => $evidence,
				'sitemap_declared_in_robots' => array(
					'exists'        => $exists,
					'declaredCount' => $evidence['declaredCount'],
				),
			),
			'details'  => array(
				'sitemap'                  => array_merge( array( 'exists' => $exists ), $details ),
				'sitemapRobotsConsistency' => array(
					'sitemapDeclaredInRobots' => $declared,
					'details'                 => ! $exists ? 'No sitemap found' : ( $declared ? 'Sitemap declared in robots.txt (' . count( (array) $robotsSitemapUrls ) . ' entry/entries)' : 'Sitemap exists but is not declared in robots.txt' ),
				),
			),
		);
	}
}
