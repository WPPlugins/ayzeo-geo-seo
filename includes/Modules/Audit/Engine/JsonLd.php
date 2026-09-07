<?php
/**
 * JSON-LD helpers ported from utils/htmlChecker.js.
 *
 * Blocks are decoded with json_decode($raw, false) so JSON objects become stdClass
 * and JSON arrays become PHP arrays: the platform distinguishes Array.isArray from
 * plain objects (e.g. Product.image "should be array", @graph handling), and an
 * associative decode would blur `{}` and `[]`.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use stdClass;

/**
 * Static JSON-LD analysis helpers.
 */
final class JsonLd {

	/**
	 * Keys whose values are URLs (extractJsonLdUrls).
	 */
	const URL_KEYS = array( 'url', 'item', '@id', 'logo', 'image', 'sameAs', 'mainEntityOfPage', 'contentUrl', 'thumbnailUrl' );

	/**
	 * Keys whose URLs are expected to be external.
	 */
	const EXTERNAL_KEYS = array( 'sameAs', '@id' );

	/**
	 * Parent keys whose children are external entities.
	 */
	const EXTERNAL_PARENT_KEYS = array( 'review', 'publisher', 'author', 'reviewedBy', 'provider' );

	/**
	 * Entity types that have their own external URLs.
	 */
	const EXTERNAL_ENTITY_TYPES = array( 'Organization', 'Person', 'Corporation', 'LocalBusiness' );

	/**
	 * Types that mark a SaaS/software context (product completeness skip).
	 */
	const SAAS_INDICATORS = array( 'SaaS', 'Software', 'SoftwareApplication', 'WebApplication', 'Service' );

	/**
	 * Article-like types (content freshness applies on a homepage only with these).
	 */
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'HowTo', 'FAQPage' );

	/**
	 * Decode a raw JSON-LD block.
	 *
	 * @param string $raw Raw script content.
	 * @return array { ok: bool, value: mixed, error: string|null }
	 */
	public static function decode( string $raw ): array {
		$value = json_decode( $raw, false, 512 );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return array(
				'ok'    => false,
				'value' => null,
				'error' => json_last_error_msg(),
			);
		}
		return array(
			'ok'    => true,
			'value' => $value,
			'error' => null,
		);
	}

	/**
	 * Read a property of a decoded object (stdClass) or null.
	 *
	 * @param mixed  $obj Decoded value.
	 * @param string $key Property name.
	 * @return mixed
	 */
	public static function prop( $obj, string $key ) {
		if ( $obj instanceof stdClass && property_exists( $obj, $key ) ) {
			return $obj->{$key};
		}
		return null;
	}

	/**
	 * Whether a decoded value is a JSON object.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function isObject( $value ): bool {
		return $value instanceof stdClass;
	}

	/**
	 * Whether a decoded value is a JSON array.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function isList( $value ): bool {
		return is_array( $value );
	}

	/**
	 * isValidJsonLd: has @context and @type, or @context plus a typed @graph.
	 *
	 * @param mixed $jsonLd Decoded value.
	 * @return bool
	 */
	public static function isValid( $jsonLd ): bool {
		if ( ! Str::truthy( $jsonLd ) ) {
			return false;
		}
		if ( is_array( $jsonLd ) ) {
			if ( 0 === count( $jsonLd ) ) {
				return false;
			}
			$first = reset( $jsonLd );
			if ( ! Str::truthy( $first ) || ! self::isObject( $first ) ) {
				return false;
			}
			return property_exists( $first, '@context' ) || property_exists( $first, '@type' );
		}
		if ( ! self::isObject( $jsonLd ) ) {
			return false;
		}
		if ( ! property_exists( $jsonLd, '@context' ) ) {
			return false;
		}
		if ( property_exists( $jsonLd, '@type' ) ) {
			return true;
		}
		$graph = self::prop( $jsonLd, '@graph' );
		if ( is_array( $graph ) && count( $graph ) > 0 ) {
			foreach ( $graph as $item ) {
				if ( Str::truthy( $item ) && self::isObject( $item ) && property_exists( $item, '@type' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * extractJsonLdTypes: every @type value anywhere in the structure (insertion order, unique).
	 *
	 * @param mixed $obj   Decoded value.
	 * @param array $types Accumulator (by reference).
	 * @return array List of type strings.
	 */
	public static function extractTypes( $obj, array &$types = array() ): array {
		if ( is_array( $obj ) ) {
			foreach ( $obj as $item ) {
				self::extractTypes( $item, $types );
			}
			return $types;
		}
		if ( ! self::isObject( $obj ) ) {
			return $types;
		}
		$type = self::prop( $obj, '@type' );
		if ( Str::truthy( $type ) ) {
			if ( is_array( $type ) ) {
				foreach ( $type as $t ) {
					if ( is_string( $t ) && ! in_array( $t, $types, true ) ) {
						$types[] = $t;
					}
				}
			} elseif ( is_string( $type ) && ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
		}
		$graph = self::prop( $obj, '@graph' );
		if ( is_array( $graph ) ) {
			foreach ( $graph as $item ) {
				self::extractTypes( $item, $types );
			}
		}
		foreach ( get_object_vars( $obj ) as $key => $val ) {
			if ( '@graph' !== $key && ( self::isObject( $val ) || is_array( $val ) ) ) {
				self::extractTypes( $val, $types );
			}
		}
		return $types;
	}

	/**
	 * Types across all blocks, mirroring the platform's
	 * `extractJsonLdTypes(allJsonLd.length === 1 ? allJsonLd[0] : allJsonLd)`.
	 *
	 * @param array $allJsonLd Decoded blocks.
	 * @return array
	 */
	public static function typesOf( array $allJsonLd ): array {
		$types = array();
		self::extractTypes( 1 === count( $allJsonLd ) ? reset( $allJsonLd ) : array_values( $allJsonLd ), $types );
		return $types;
	}

	/**
	 * extractJsonLdUrls: every URL-valued property with its path and external flag.
	 *
	 * @param mixed  $obj     Decoded value.
	 * @param string $path    Current path.
	 * @param array  $results Accumulator (by reference).
	 * @return array List of { path, url, external }.
	 */
	public static function extractUrls( $obj, string $path = '', array &$results = array() ): array {
		if ( is_array( $obj ) ) {
			foreach ( array_values( $obj ) as $i => $item ) {
				self::extractUrls( $item, $path . '[' . $i . ']', $results );
			}
			return $results;
		}
		if ( ! self::isObject( $obj ) ) {
			return $results;
		}

		$isExternalContext = false;
		foreach ( self::EXTERNAL_PARENT_KEYS as $pk ) {
			if ( Str::contains( $path, $pk . '.' ) || Str::contains( $path, $pk . '[' ) ) {
				$isExternalContext = true;
				break;
			}
		}
		$type             = self::prop( $obj, '@type' );
		$isExternalEntity = is_string( $type ) && in_array( $type, self::EXTERNAL_ENTITY_TYPES, true );

		foreach ( get_object_vars( $obj ) as $key => $val ) {
			$fullPath   = '' !== $path ? $path . '.' . $key : $key;
			$isUrlKey   = in_array( $key, self::URL_KEYS, true );
			$isExternal = in_array( $key, self::EXTERNAL_KEYS, true ) || $isExternalContext || ( $isExternalEntity && 'url' === $key );

			if ( $isUrlKey ) {
				if ( is_string( $val ) && Url::isHttpString( $val ) ) {
					$results[] = array(
						'path'     => $fullPath,
						'url'      => $val,
						'external' => $isExternal,
					);
				} elseif ( is_array( $val ) ) {
					foreach ( array_values( $val ) as $i => $v ) {
						if ( is_string( $v ) && Url::isHttpString( $v ) ) {
							$results[] = array(
								'path'     => $fullPath . '[' . $i . ']',
								'url'      => $v,
								'external' => $isExternal,
							);
						} elseif ( self::isObject( $v ) || is_array( $v ) ) {
							self::extractUrls( $v, $fullPath . '[' . $i . ']', $results );
						}
					}
				}
			}

			if ( ( self::isObject( $val ) || is_array( $val ) ) && ! $isUrlKey ) {
				self::extractUrls( $val, $fullPath, $results );
			}
		}
		return $results;
	}

	/**
	 * findJsonLdEntitiesByType: entities of a type at the root, in arrays and in @graph
	 * (NOT in other nested properties, as on the platform).
	 *
	 * @param array  $allJsonLd  Decoded blocks.
	 * @param string $targetType Type name.
	 * @return array List of stdClass entities.
	 */
	public static function findEntitiesByType( array $allJsonLd, string $targetType ): array {
		$entities = array();
		$search   = null;
		$search   = function ( $obj ) use ( &$entities, &$search, $targetType ) {
			if ( is_array( $obj ) ) {
				foreach ( $obj as $item ) {
					$search( $item );
				}
				return;
			}
			if ( ! self::isObject( $obj ) ) {
				return;
			}
			$typeVal = self::prop( $obj, '@type' );
			if ( Str::truthy( $typeVal ) ) {
				$types = is_array( $typeVal ) ? $typeVal : array( $typeVal );
				if ( in_array( $targetType, $types, true ) ) {
					$entities[] = $obj;
				}
			}
			$graph = self::prop( $obj, '@graph' );
			if ( is_array( $graph ) ) {
				foreach ( $graph as $item ) {
					$search( $item );
				}
			}
		};
		foreach ( $allJsonLd as $block ) {
			$search( $block );
		}
		return $entities;
	}

	/**
	 * extractSameAsUrls from Person/Organization/ProfilePage entities (and their mainEntity).
	 *
	 * @param array $allJsonLd Decoded blocks.
	 * @return array Unique list of strings.
	 */
	public static function extractSameAs( array $allJsonLd ): array {
		$urls = array();
		foreach ( array( 'Person', 'Organization', 'ProfilePage' ) as $type ) {
			foreach ( self::findEntitiesByType( $allJsonLd, $type ) as $entity ) {
				self::collectSameAs( self::prop( $entity, 'sameAs' ), $urls );
				$main = self::prop( $entity, 'mainEntity' );
				if ( Str::truthy( $main ) && self::isObject( $main ) ) {
					self::collectSameAs( self::prop( $main, 'sameAs' ), $urls );
				}
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Append string sameAs values.
	 *
	 * @param mixed $sameAs Value.
	 * @param array $urls   Accumulator.
	 * @return void
	 */
	private static function collectSameAs( $sameAs, array &$urls ) {
		if ( ! Str::truthy( $sameAs ) ) {
			return;
		}
		$vals = is_array( $sameAs ) ? $sameAs : array( $sameAs );
		foreach ( $vals as $v ) {
			if ( is_string( $v ) ) {
				$urls[] = $v;
			}
		}
	}

	/**
	 * checkProductCompleteness.
	 *
	 * @param array $allJsonLd  Decoded blocks.
	 * @param int   $totalChecks Number of completeness checks (platform: 8).
	 * @return array|null { hasProduct, isSaaS?, missingFields, completenessPercent, invalidPriceAvailability }
	 */
	public static function productCompleteness( array $allJsonLd, int $totalChecks = 8 ) {
		$products = self::findEntitiesByType( $allJsonLd, 'Product' );
		if ( 0 === count( $products ) ) {
			return null;
		}
		$product  = $products[0];
		$allTypes = self::typesOf( $allJsonLd );

		$saas = array(
			'hasProduct'               => true,
			'isSaaS'                   => true,
			'missingFields'            => array(),
			'completenessPercent'      => 100,
			'invalidPriceAvailability' => false,
		);
		foreach ( self::SAAS_INDICATORS as $indicator ) {
			if ( in_array( $indicator, $allTypes, true ) ) {
				return $saas;
			}
		}
		if ( in_array( 'Service', $allTypes, true ) || in_array( 'Organization', $allTypes, true ) ) {
			return $saas;
		}

		$missing = array();
		if ( ! Str::truthy( self::prop( $product, 'sku' ) ) ) {
			$missing[] = 'sku';
		}
		if ( ! Str::truthy( self::prop( $product, 'gtin' ) ) && ! Str::truthy( self::prop( $product, 'gtin13' ) ) && ! Str::truthy( self::prop( $product, 'mpn' ) ) ) {
			$missing[] = 'gtin/mpn';
		}
		if ( ! Str::truthy( self::prop( $product, 'description' ) ) ) {
			$missing[] = 'description';
		}
		if ( ! Str::truthy( self::prop( $product, 'category' ) ) ) {
			$missing[] = 'category';
		}
		$brand = self::prop( $product, 'brand' );
		if ( ! Str::truthy( $brand ) || is_string( $brand ) ) {
			$missing[] = 'brand (should be object)';
		}
		$image = self::prop( $product, 'image' );
		if ( ! Str::truthy( $image ) ) {
			$missing[] = 'image';
		} elseif ( ! is_array( $image ) ) {
			$missing[] = 'image (should be array)';
		}
		if ( ! Str::truthy( self::prop( $product, 'aggregateRating' ) ) ) {
			$missing[] = 'aggregateRating';
		}
		if ( ! Str::truthy( self::prop( $product, 'review' ) ) ) {
			$missing[] = 'review';
		}

		$invalidPriceAvailability = false;
		$offers                   = self::prop( $product, 'offers' );
		if ( Str::truthy( $offers ) && self::isObject( $offers ) ) {
			$price        = self::prop( $offers, 'price' );
			$availability = self::prop( $offers, 'availability' );
			$zeroPrice    = '0' === $price || ( ( is_int( $price ) || is_float( $price ) ) && 0.0 === (float) $price );
			if ( $zeroPrice && Str::truthy( $availability ) ) {
				if ( is_string( $availability ) ) {
					$invalidPriceAvailability = Str::contains( $availability, 'OutOfStock' );
				} elseif ( is_array( $availability ) ) {
					$invalidPriceAvailability = in_array( 'OutOfStock', $availability, true );
				}
			}
		}

		$passing = $totalChecks - count( $missing );
		return array(
			'hasProduct'               => true,
			'missingFields'            => $missing,
			'completenessPercent'      => (int) round( ( $passing / $totalChecks ) * 100 ),
			'invalidPriceAvailability' => $invalidPriceAvailability,
		);
	}

	/**
	 * Whether any block's ROOT @type is Product (og:type conflict rule).
	 *
	 * @param array $allJsonLd Decoded blocks.
	 * @return bool
	 */
	public static function primaryIsProduct( array $allJsonLd ): bool {
		foreach ( $allJsonLd as $block ) {
			if ( ! self::isObject( $block ) ) {
				continue;
			}
			$rootType = self::prop( $block, '@type' );
			if ( 'Product' === $rootType || ( is_array( $rootType ) && in_array( 'Product', $rootType, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * First datePublished / dateModified found at the root, in arrays and @graph
	 * (the platform does not descend into other nested properties).
	 *
	 * @param array $allJsonLd Decoded blocks.
	 * @return array { datePublished: mixed|null, dateModified: mixed|null }
	 */
	public static function dates( array $allJsonLd ): array {
		$published = null;
		$modified  = null;
		$search    = null;
		$search    = function ( $obj ) use ( &$published, &$modified, &$search ) {
			if ( is_array( $obj ) ) {
				foreach ( $obj as $item ) {
					$search( $item );
				}
				return;
			}
			if ( ! self::isObject( $obj ) ) {
				return;
			}
			$p = self::prop( $obj, 'datePublished' );
			if ( Str::truthy( $p ) && null === $published ) {
				$published = $p;
			}
			$m = self::prop( $obj, 'dateModified' );
			if ( Str::truthy( $m ) && null === $modified ) {
				$modified = $m;
			}
			$graph = self::prop( $obj, '@graph' );
			if ( is_array( $graph ) ) {
				foreach ( $graph as $item ) {
					$search( $item );
				}
			}
		};
		foreach ( $allJsonLd as $block ) {
			$search( $block );
		}
		return array(
			'datePublished' => $published,
			'dateModified'  => $modified,
		);
	}

	/**
	 * Convert a decoded value to plain arrays/scalars (for evidence / JSON output).
	 *
	 * @param mixed $value Decoded value.
	 * @return mixed
	 */
	public static function toPlain( $value ) {
		if ( self::isObject( $value ) ) {
			$out = array();
			foreach ( get_object_vars( $value ) as $k => $v ) {
				$out[ $k ] = self::toPlain( $v );
			}
			return $out;
		}
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'toPlain' ), $value );
		}
		return $value;
	}
}
