<?php
/**
 * String helpers that mirror the JavaScript semantics the platform scanner relies on.
 *
 * The platform (utils/htmlChecker.js) measures lengths with String.prototype.length
 * (UTF-16 code units) and trims with String.prototype.trim (Unicode whitespace), so
 * the port needs the same behaviour to hit the same thresholds.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Pure string utilities (no WordPress dependencies).
 */
final class Str {

	/**
	 * JS-style trim: strips Unicode whitespace, line terminators and the BOM.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function trim( string $value ): string {
		$trimmed = preg_replace( '/^[\s\x{FEFF}\x{00A0}]+|[\s\x{FEFF}\x{00A0}]+$/u', '', $value );
		if ( null === $trimmed ) {
			// Invalid UTF-8: fall back to the byte-wise trim.
			return trim( $value );
		}
		return $trimmed;
	}

	/**
	 * String length as JavaScript counts it (UTF-16 code units).
	 *
	 * @param string $value Input (UTF-8).
	 * @return int
	 */
	public static function length( string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		if ( ! self::isUtf8( $value ) ) {
			return strlen( $value );
		}
		$codePoints = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : (int) preg_match_all( '/./us', $value );
		$astral     = (int) preg_match_all( '/[\x{10000}-\x{10FFFF}]/u', $value );
		return $codePoints + $astral;
	}

	/**
	 * Lowercase (multibyte aware when possible).
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function lower( string $value ): string {
		if ( function_exists( 'mb_strtolower' ) && self::isUtf8( $value ) ) {
			return mb_strtolower( $value, 'UTF-8' );
		}
		return strtolower( $value );
	}

	/**
	 * First $max characters (code points) of a string.
	 *
	 * @param string $value Input.
	 * @param int    $max   Maximum length.
	 * @return string
	 */
	public static function truncate( string $value, int $max ): string {
		if ( function_exists( 'mb_substr' ) && self::isUtf8( $value ) ) {
			return mb_substr( $value, 0, $max, 'UTF-8' );
		}
		return substr( $value, 0, $max );
	}

	/**
	 * Whether $haystack starts with $needle (byte-wise, case-sensitive).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function startsWith( string $haystack, string $needle ): bool {
		return '' === $needle || 0 === strpos( $haystack, $needle );
	}

	/**
	 * Whether $haystack ends with $needle (byte-wise, case-sensitive).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function endsWith( string $haystack, string $needle ): bool {
		if ( '' === $needle ) {
			return true;
		}
		$len = strlen( $needle );
		return strlen( $haystack ) >= $len && substr( $haystack, -$len ) === $needle;
	}

	/**
	 * Whether $haystack contains $needle (byte-wise, case-sensitive).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool
	 */
	public static function contains( string $haystack, string $needle ): bool {
		return '' === $needle || false !== strpos( $haystack, $needle );
	}

	/**
	 * Collapse runs of whitespace to a single space and trim (platform bodyText rule).
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function collapseWhitespace( string $value ): string {
		$collapsed = preg_replace( '/\s+/u', ' ', $value );
		if ( null === $collapsed ) {
			$collapsed = preg_replace( '/\s+/', ' ', $value );
		}
		return self::trim( (string) $collapsed );
	}

	/**
	 * Word count of a text (whitespace separated tokens).
	 *
	 * @param string $value Input.
	 * @return int
	 */
	public static function wordCount( string $value ): int {
		$clean = self::collapseWhitespace( $value );
		if ( '' === $clean ) {
			return 0;
		}
		$parts = preg_split( '/\s+/u', $clean );
		if ( false === $parts ) {
			$parts = preg_split( '/\s+/', $clean );
		}
		return count( (array) $parts );
	}

	/**
	 * Whether the string is valid UTF-8.
	 *
	 * @param string $value Input.
	 * @return bool
	 */
	public static function isUtf8( string $value ): bool {
		return 1 === preg_match( '//u', $value );
	}

	/**
	 * Truthiness as JavaScript sees a decoded JSON value.
	 *
	 * null, false, 0, 0.0, '' are falsy; every array/object (even empty) is truthy.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function truthy( $value ): bool {
		if ( null === $value || false === $value ) {
			return false;
		}
		if ( is_string( $value ) ) {
			return '' !== $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 0.0 !== (float) $value;
		}
		return true;
	}
}
