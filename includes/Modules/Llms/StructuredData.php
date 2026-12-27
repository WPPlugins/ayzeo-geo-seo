<?php
/**
 * What the structured data of a page says about access.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks for isAccessibleForFree = false in the JSON-LD of a page. Events and
 * museums use the same property for their entry fee, and a home page can list
 * paid articles, so it only counts on what the page itself is: an article or
 * a web page, and the parts of it. What cannot be read counts as paid.
 */
final class StructuredData {

	const PROPERTY = 'isAccessibleForFree';

	/**
	 * Types that describe a text to read.
	 */
	const READABLE = '/(?:Article|BlogPosting|SocialMediaPosting|DiscussionForumPosting|Page|^WebPageElement|^WebContent|^CreativeWork|^Report|^Blog|^HowTo|^Recipe|^Review)$/';

	/**
	 * Types of pages that list others.
	 */
	const LISTS = array( 'CollectionPage', 'SearchResultsPage', 'Blog' );

	/**
	 * The property with a negative value, in JSON that cannot be decoded. The
	 * json_encode() function of PHP writes a slash as "\/".
	 */
	const PATTERN = '#isAccessibleForFree"\s*:\s*[\[{\s]*(?:"@(?:value|id)"\s*:\s*)?"?(?:(?:https?:)?(?:\\\\?/){2}schema\.org\\\\?/|schema:)?(?:false|no|0)\b#i';

	/**
	 * Bytes from which a script that cannot be decoded is not searched any more.
	 */
	const OVERSIZED = 1000000;

	/**
	 * Whether the page says that reading it is not free.
	 *
	 * @param string $html HTML of the whole page.
	 * @return bool
	 */
	public static function is_paid( $html ) {
		foreach ( self::scripts( $html ) as $json ) {
			if ( false === stripos( $json, self::PROPERTY ) ) {
				continue;
			}
			$data = json_decode( trim( $json ), true );
			if ( is_array( $data ) ? self::node_is_paid( $data ) : ( strlen( $json ) > self::OVERSIZED || 0 !== preg_match( self::PATTERN, $json ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Contents of the JSON-LD scripts. Without regular expressions, which
	 * give up on a large script.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	private static function scripts( $html ) {
		$out   = array();
		$lower = strtolower( $html );
		$start = strpos( $lower, '<script' );
		while ( false !== $start ) {
			$open = strpos( $lower, '>', $start );
			if ( false === $open ) {
				break;
			}
			$end  = strpos( $lower, '</script', $open );
			$end  = false === $end ? strlen( $html ) : $end;
			$type = html_entity_decode( substr( $lower, $start, $open - $start ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( false !== strpos( $type, 'ld+json' ) ) {
				$out[] = substr( $html, $open + 1, $end - $open - 1 );
			}
			$start = strpos( $lower, '<script', $end );
		}
		return $out;
	}

	/**
	 * Whether a node, or one of a list of nodes, is a text that is not free.
	 *
	 * @param mixed $node Decoded JSON.
	 * @return bool
	 */
	private static function node_is_paid( $node ) {
		if ( ! is_array( $node ) ) {
			return false;
		}
		if ( self::is_list( $node ) ) {
			foreach ( $node as $item ) {
				if ( self::node_is_paid( $item ) ) {
					return true;
				}
			}
			return false;
		}
		if ( self::node_is_paid( self::value( $node, '@graph' ) ) ) {
			return true;
		}
		$types = array_map( array( __CLASS__, 'name' ), array_filter( (array) self::value( $node, '@type' ), 'is_string' ) );
		if ( ! empty( $types ) && ! preg_grep( self::READABLE, $types ) ) {
			return false;
		}
		if ( self::is_false( self::value( $node, self::PROPERTY ) ) ) {
			return true;
		}
		foreach ( array_intersect( $types, self::LISTS ) ? array() : array( 'hasPart', 'mainEntity', 'mainEntityOfPage' ) as $name ) {
			if ( self::node_is_paid( self::value( $node, $name ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a value means no.
	 *
	 * @param mixed $value false, "False", "https://schema.org/False", or one of these inside a list or an object with @value or @id.
	 * @return bool
	 */
	private static function is_false( $value ) {
		if ( is_array( $value ) ) {
			return (bool) array_filter( $value, array( __CLASS__, 'is_false' ) );
		}
		return false === $value || 0 === $value || ( is_string( $value ) && in_array( strtolower( self::name( trim( $value ) ) ), array( 'false', 'no', '0' ), true ) );
	}

	/**
	 * Value of a property, whatever prefix its name has.
	 *
	 * @param array  $node Node.
	 * @param string $name Name.
	 * @return mixed Null when missing.
	 */
	private static function value( array $node, $name ) {
		foreach ( $node as $key => $value ) {
			if ( self::name( (string) $key ) === $name ) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * Name without the address or prefix of schema.org.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function name( $name ) {
		return (string) preg_replace( '#^(?:schema:|(?:https?:)?//schema\.org/)#i', '', $name );
	}

	/**
	 * Whether an array is a list.
	 *
	 * @param array $data Decoded JSON.
	 * @return bool
	 */
	private static function is_list( array $data ) {
		return array_keys( $data ) === array_keys( array_keys( $data ) );
	}
}
