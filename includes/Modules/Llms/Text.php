<?php
/**
 * Text helpers for the generated files.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns titles, descriptions and content into text that is safe inside a
 * Markdown link line.
 */
final class Text {

	const DESCRIPTION_MAX = 160;

	/**
	 * Words a paragraph needs to be used as a description.
	 */
	const LEAD_WORDS = 5;

	/**
	 * Characters WordPress allows in a shortcode name (add_shortcode()).
	 */
	const SHORTCODE_NAME = '[^<>&\/\[\]\x00-\x20=]+';

	/**
	 * Removes shortcodes together with what they enclose. A shortcode can
	 * restrict its content to members, so none is ever unwrapped, also not
	 * one that no plugin registered in this request and that
	 * strip_shortcodes() therefore does not know. A lone [word] stays unless
	 * it is registered or has attributes.
	 *
	 * @param string $text Text.
	 * @return string '' when the text could not be processed.
	 */
	public static function remove_shortcodes( $text ) {
		if ( false === strpos( (string) $text, '[' ) ) {
			return (string) $text;
		}
		// Odd indexes hold the tags, even indexes the text between them.
		$parts = preg_split( '/(\[\/?' . self::SHORTCODE_NAME . '(?:\s[^\]]*)?\/?\])/', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$open  = array();
		$count = count( $parts );
		for ( $i = 1; $i < $count; $i += 2 ) {
			preg_match( '/^\[(\/?)(' . self::SHORTCODE_NAME . ')/', $parts[ $i ], $tag );
			$name = strtolower( $tag[2] );
			if ( '' === $tag[1] ) {
				$open[] = array( $name, $i );
				continue;
			}
			for ( $level = count( $open ) - 1; $level >= 0; $level-- ) {
				if ( $open[ $level ][0] === $name ) {
					for ( $k = $open[ $level ][1]; $k < $i; $k++ ) {
						$parts[ $k ] = '';
					}
					$open = array_slice( $open, 0, $level );
					break;
				}
			}
			$parts[ $i ] = '';
		}
		foreach ( $open as $tag ) {
			if ( preg_match( '/\s[^\s=\]]+\s*=/', $parts[ $tag[1] ] ) ) {
				$parts[ $tag[1] ] = '';
			}
		}
		return strip_shortcodes( implode( '', $parts ) );
	}

	/**
	 * One line of plain text: no shortcodes, tags, entities or line breaks.
	 * Tags are removed before entities are decoded: "&lt;video&gt;" is a word
	 * of the text, not a tag. Do not send the result through this again.
	 *
	 * @param string $html Text or HTML.
	 * @return string
	 */
	public static function line( $html ) {
		$text = self::remove_shortcodes( wp_check_invalid_utf8( (string) $html ) );
		$text = (string) preg_replace( '#<(/?(?:p|div|li|h[1-6]|br|tr|td|th)\b)#i', ' <$1', $text );
		// "Price <100" is no tag either; strip_tags() would drop the rest of the text.
		$text = (string) preg_replace( '#<(?![a-z/!?])#i', '&lt;', $text );
		return self::collapse( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Removes invalid UTF-8 sequences and null bytes and keeps the rest. The
	 * function wp_check_invalid_utf8() of WordPress answers with an empty text
	 * instead, and one bad byte must not make a whole page disappear.
	 *
	 * @param string $text Text.
	 * @return string '' when the text could not be processed.
	 */
	public static function valid_utf8( $text ) {
		$valid = '[\x01-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';
		return (string) preg_replace( '/((?:' . $valid . '){1,100}+)|./s', '$1', (string) $text );
	}

	/**
	 * Lowercase words of a text, one space around each. Quotes, dashes and
	 * other signs do not count: WordPress prints them differently from how
	 * they are stored. Soft hyphens and zero-width characters are inside a
	 * word, not between two.
	 *
	 * @param string $text Plain text.
	 * @return string '' without a word, or when the text could not be processed.
	 */
	public static function words( $text ) {
		$text  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		$words = preg_replace( array( '/[\x{00AD}\x{200B}-\x{200D}]+/u', '/[^\p{L}\p{M}\p{N}]+/u' ), array( '', ' ' ), $text );
		return null === $words || '' === trim( $words ) ? '' : ' ' . trim( $words ) . ' ';
	}

	/**
	 * Collapses whitespace, line breaks and control characters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function collapse( $text ) {
		return trim( (string) preg_replace( '/[\s\x{00A0}\x{0000}-\x{001F}\x{007F}\x{2028}\x{2029}]+/u', ' ', (string) $text ) );
	}

	/**
	 * Plain text that cannot break or form a Markdown link: brackets become
	 * parentheses (many llms.txt parsers do not read an escaped bracket),
	 * backslashes become slashes and backticks become apostrophes.
	 *
	 * @param string $text Plain text, for HTML the result of line().
	 * @return string
	 */
	public static function link_safe( $text ) {
		return strtr(
			self::collapse( $text ),
			array(
				'['  => '(',
				']'  => ')',
				'\\' => '/',
				'`'  => "'",
			)
		);
	}

	/**
	 * URL that is safe inside the parentheses of a Markdown link.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function link_url( $url ) {
		return strtr(
			self::collapse( $url ),
			array(
				'(' => '%28',
				')' => '%29',
				' ' => '%20',
				'<' => '%3C',
				'>' => '%3E',
			)
		);
	}

	/**
	 * Cuts text on a word boundary.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum length in characters, the dots included.
	 * @return string
	 */
	public static function truncate( $text, $max = self::DESCRIPTION_MAX ) {
		$text = (string) $text;
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut  = mb_substr( $text, 0, $max - 2 );
		$word = (string) preg_replace( '/\s+\S*$/u', '', $cut );
		// Languages without spaces have no word boundary to go back to.
		$cut = $word !== $cut && mb_strlen( $word ) >= (int) ( $max / 2 ) ? $word : mb_substr( $cut, 0, $max - 3 );
		return rtrim( $cut, " \t,;:-" ) . '...';
	}

	/**
	 * First sentence of a text; a very short one takes the next along.
	 *
	 * @param string $text One line of plain text.
	 * @return string
	 */
	public static function first_sentence( $text ) {
		$parts = preg_split( '/(?<=[.!?])\s+|(?<=[。！？])/u', (string) $text, 3, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return '';
		}
		return isset( $parts[1] ) && mb_strlen( $parts[0] ) < 25 ? $parts[0] . ' ' . $parts[1] : $parts[0];
	}

	/**
	 * First sentence of converted page text: the first block that is a
	 * paragraph with some words, not a heading, list, quote, table row or
	 * code, and not the date, author line or breadcrumb a theme prints.
	 *
	 * @param string $markdown HtmlToText output.
	 * @return string '' when there is none.
	 */
	public static function lead( $markdown ) {
		$markdown = (string) preg_replace( '/^```\n.*?^```$/ms', '', (string) $markdown );
		foreach ( explode( "\n\n", $markdown ) as $block ) {
			$block = trim( $block );
			if ( '' === $block || preg_match( '/^(#|-\s|\d+\.\s|>|```)/', $block ) || false !== strpos( $block, ' | ' ) ) {
				continue;
			}
			$block = (string) preg_replace( '/\[([^\]]*)\]\([^)]*\)/', '$1', $block );
			$lines = array_map( array( HtmlToText::class, 'unguard_line' ), explode( "\n", $block ) );
			while ( ! empty( $lines ) && self::is_byline( $lines[0] ) ) {
				array_shift( $lines );
			}
			$text = self::collapse( implode( "\n", $lines ) );
			if ( self::has_words( $text ) ) {
				return self::first_sentence( $text );
			}
		}
		return '';
	}

	/**
	 * Whether a text has enough words for a description.
	 *
	 * @param string $text One line of plain text.
	 * @return bool
	 */
	private static function has_words( $text ) {
		return count( preg_split( '/ /', self::words( $text ), -1, PREG_SPLIT_NO_EMPTY ) ) >= self::LEAD_WORDS
			// Languages that put no space between words.
			|| preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $text ) >= 2 * self::LEAD_WORDS;
	}

	/**
	 * Whether a line is only a date or time, holds a date with month and year,
	 * names the author, or is a breadcrumb. A full sentence ends with a
	 * punctuation mark and is none of the last three. "By" and "Von" begin a
	 * slogan as well: only a name, and a date, may follow them.
	 *
	 * @param string $line Plain text.
	 * @return bool
	 */
	private static function is_byline( $line ) {
		if ( self::is_date( $line ) ) {
			return true;
		}
		if ( preg_match( '/[.!?:。！？]["\x{201D}\x{201C})]?\s*$/u', $line ) ) {
			return false;
		}
		$months = implode( '|', self::month_words() );
		if ( preg_match( '/ (?:1\d|20)\d\d /', self::words( $line ) ) && preg_match( '/ (?:\d+\p{L}{0,2}(?: \p{L}{1,3})? (?:' . $months . ')|(?:' . $months . ')(?: \p{L}{1,3})? \d+\p{L}{0,2}) /u', self::words( $line ) ) ) {
			return true;
		}
		$name = '\p{Lu}[\p{L}\p{M}\'\x{2019}.-]*';
		if ( preg_match( '/^\W*(?i:by|von)\s+' . $name . '(?:\s+' . $name . '){0,3}(?!\p{L})(.*)$/u', $line, $match ) && self::is_date( $match[1] ) ) {
			return true;
		}
		if ( preg_match( '/^\W*(?:author|autor(?:in)?|(?:written|posted|published|updated|reviewed|edited)\s+(?:by|on|in)|(?:geschrieben|verfasst|veröffentlicht|aktualisiert)\s+(?:von|am|in))(?![\p{L}\p{N}])/iu', $line ) ) {
			return true;
		}
		return preg_match_all( '#\s[\x{00BB}\x{203A}\x{2192}]\s#u', $line ) >= 1 || preg_match_all( '#\s[>/](?=\s)#', $line ) >= 2;
	}

	/**
	 * Whether a text has no words but those of a date or reading time.
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	private static function is_date( $text ) {
		$rest = array_filter(
			array_diff( preg_split( '/ /', self::words( $text ), -1, PREG_SPLIT_NO_EMPTY ), self::date_words() ),
			static function ( $word ) {
				return ! preg_match( '/^\d+(?:st|nd|rd|th|am|pm|h|t\d+|z)?$/', $word );
			}
		);
		return empty( $rest );
	}

	/**
	 * Month names: English, German and those of the site language.
	 *
	 * @return string[] Lowercase.
	 */
	private static function month_words() {
		return self::with_locale( 'january february march april may june july august september october november december jan feb mar apr jun jul aug sep sept oct nov dec januar februar märz mai juni juli oktober dezember okt dez', array( 'month', 'month_genitive', 'month_abbrev' ) );
	}

	/**
	 * Words a date or reading time is made of: English, German and the month
	 * and day names of the site language.
	 *
	 * @return string[] Lowercase.
	 */
	private static function date_words() {
		$words = 'monday tuesday wednesday thursday friday saturday sunday mon tue wed thu fri sat sun'
			. ' published posted updated last modified on at the of am pm ago a an min mins minute minutes hour hours day days week weeks month months year years read reading time date just now'
			. ' montag dienstag mittwoch donnerstag freitag samstag sonntag'
			. ' veröffentlicht aktualisiert zuletzt geändert um uhr vor den der minuten stunde stunden tag tage tagen woche wochen monat monate monaten jahr jahre jahren lesezeit lesedauer datum stand';
		return array_merge( self::month_words(), self::with_locale( $words, array( 'weekday', 'weekday_abbrev' ) ) );
	}

	/**
	 * Words together with names of the site language.
	 *
	 * @param string   $words Lowercase words.
	 * @param string[] $lists Properties of WP_Locale.
	 * @return string[]
	 */
	private static function with_locale( $words, array $lists ) {
		global $wp_locale;
		foreach ( $lists as $names ) {
			if ( isset( $wp_locale->$names ) && is_array( $wp_locale->$names ) ) {
				$words .= self::words( implode( ' ', $wp_locale->$names ) );
			}
		}
		return preg_split( '/\s+/', $words, -1, PREG_SPLIT_NO_EMPTY );
	}
}
