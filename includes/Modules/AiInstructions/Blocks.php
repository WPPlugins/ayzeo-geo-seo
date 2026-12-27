<?php
/**
 * Markdown to block editor content.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\AiInstructions;

use Ayzeo\WP\Modules\Llms\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts the Markdown an AI instructions page needs: headings, paragraphs,
 * flat lists, bold, italic, code and links. The text can be model output, so
 * everything else is escaped text: HTML stays visible as characters, a link
 * needs an allowed address, and a lone address becomes a link instead of an
 * embed. The brackets around a shortcode are removed: the block editor writes
 * an encoded bracket back as "[" when the page is saved there. A shortcode is
 * a registered one, and whatever has attributes or a closing tag, because a
 * plugin may register it later. Other brackets stay readable and are encoded.
 */
final class Blocks {

	/**
	 * Characters a backslash can escape.
	 */
	const ESCAPABLE_RE = '[\\\\`*_{}\[\]()\#+\-.!>]';

	/**
	 * Bare address in a text.
	 */
	const URL_RE = 'https?://[^\s<>\[\]()"*`\\\\]+(?:\([^\s<>\[\]()"*`\\\\]*+\)[^\s<>\[\]()"*`\\\\]*)*(?<![.,;:!?\'])';

	/**
	 * Name of a shortcode (see add_shortcode()).
	 */
	const SHORTCODE_NAME_RE = '[^<>&\/\[\]=\x00-\x20]+';

	/**
	 * Inline Markdown, first match wins: escaped character, code, link, bold,
	 * italic, bare address.
	 */
	const INLINE_RE = '~
		\\\\(?<esc>' . self::ESCAPABLE_RE . ')
		| `(?<code>[^`]+)`
		| !?\[(?<label>(?:[^\[\]\\\\]|\\\\.|\[[^\[\]]*\])*+)\]\(\s*(?<url>[^\s()]*+(?:\([^\s()]*+\)[^\s()]*+)*+)(?:\s+"[^"]*")?\s*\)
		| \*\*(?<bold>(?=\S).+?(?<=\S))\*\*
		| (?<![\w_])__(?<bold2>(?=\S).+?(?<=\S))__(?![\w_])
		| \*(?<em>(?=[^\s*])[^*]*(?<=\S))\*
		| (?<![\w_])_(?<em2>(?=[^\s_])[^_]*(?<=\S))_(?![\w_])
		| (?<bare>' . self::URL_RE . ')
	~xu';

	/**
	 * Takes the first level-one heading off the text: it becomes the title of
	 * the page, which the theme prints as the H1. A title is plain text, so
	 * only escaped characters are resolved: "M*A*S*H" is a name.
	 *
	 * @param string $markdown Markdown.
	 * @return string[] Title ('' without one), a "<" in it as entity because themes print titles unescaped; remaining Markdown.
	 */
	public static function split_title( $markdown ) {
		$lines = explode( "\n", Answers::clean( $markdown ) );
		foreach ( $lines as $index => $line ) {
			if ( ! preg_match( '/^ {0,3}#\s+(\S.*)$/u', $line, $match ) ) {
				continue;
			}
			unset( $lines[ $index ] );
			$title = html_entity_decode( self::unescape( self::heading_text( $match[1] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			// Tags go first: "[gal<b>l</b>ery]" is a shortcode without them.
			$title = Text::collapse( self::remove_shortcode_brackets( Answers::clean( $title ) ) );
			return array( str_replace( '<', '&lt;', $title ), trim( implode( "\n", $lines ) ) );
		}
		return array( '', trim( implode( "\n", $lines ) ) );
	}

	/**
	 * Block editor content.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	public static function from_markdown( $markdown ) {
		$blocks    = array();
		$paragraph = array();
		$items     = array();
		$ordered   = false;

		$flush = static function () use ( &$blocks, &$paragraph, &$items, &$ordered ) {
			if ( $paragraph ) {
				$html = implode( '<br>', array_map( array( __CLASS__, 'inline' ), $paragraph ) );
				if ( '' !== trim( $html ) ) {
					$blocks[] = "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->";
				}
			}
			if ( $items ) {
				$blocks[] = self::list_block( $items, $ordered );
			}
			$paragraph = array();
			$items     = array();
		};

		$blank = false;
		foreach ( explode( "\n", Answers::clean( $markdown ) ) as $line ) {
			$line = rtrim( Answers::replace( '/^(?:\s{0,3}>\s?)+/', '', $line ) );
			if ( '' === trim( $line ) ) {
				$blank = true;
				if ( $paragraph ) {
					$flush();
				}
				continue;
			}
			if ( preg_match( '/^\s*(?:```|~~~)|^\s*(?:(?:-\s*){3,}|(?:\*\s*){3,}|(?:_\s*){3,}|=+)$/', $line ) ) {
				$flush();
			} elseif ( preg_match( '/^ {0,3}(#{1,6})\s+(\S.*)$/u', $line, $match ) ) {
				$flush();
				$blocks[] = self::heading_block( self::heading_text( $match[2] ), strlen( $match[1] ) );
			} elseif ( preg_match( '/^\s*(?:[-*+\x{2022}]|(\d{1,9})[.)])\s+(.+)$/u', $line, $match ) ) {
				$is_ordered = '' !== $match[1];
				if ( $paragraph || ( $items && $is_ordered !== $ordered ) ) {
					$flush();
				}
				$ordered = $is_ordered;
				$items[] = array( trim( $match[2] ) );
			} elseif ( $items && ( ! $blank || preg_match( '/^\s{2,}/', $line ) ) ) {
				$items[ count( $items ) - 1 ][] = trim( $line );
			} else {
				if ( $items ) {
					$flush();
				}
				$paragraph[] = trim( $line );
			}
			$blank = false;
		}
		$flush();
		return self::without_shortcodes( implode( "\n\n", $blocks ) );
	}

	/**
	 * Text of a heading without closing hashes. They need a space before
	 * them: the "#" of "C#" belongs to the text.
	 *
	 * @param string $text Markdown behind the opening hashes.
	 * @return string
	 */
	private static function heading_text( $text ) {
		return rtrim( Answers::replace( '/\s#+$/u', '', rtrim( $text ) ) );
	}

	/**
	 * Resolves backslash escapes.
	 *
	 * @param string $text Markdown.
	 * @return string
	 */
	private static function unescape( $text ) {
		return Answers::replace( '~\\\\(' . self::ESCAPABLE_RE . ')~', '$1', $text );
	}

	/**
	 * Takes the brackets off every shortcode in the finished HTML, because a
	 * shortcode may span formatting and paragraphs. Brackets in it come from
	 * the text only, escape() writes them as entities.
	 *
	 * @param string $html HTML of this converter.
	 * @return string
	 */
	private static function without_shortcodes( $html ) {
		if ( false === strpos( $html, '&#91;' ) ) {
			return $html;
		}
		$html = str_replace( array( '&#91;', '&#93;' ), array( '[', ']' ), $html );
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), self::remove_shortcode_brackets( $html ) );
	}

	/**
	 * Takes the brackets off every shortcode; its name and attributes stay as text.
	 *
	 * @param string $text Text or HTML with real brackets.
	 * @return string
	 */
	private static function remove_shortcode_brackets( $text ) {
		global $shortcode_tags;
		$pattern = empty( $shortcode_tags ) ? '' : '/(?<!\[)\[*' . get_shortcode_regex() . '\]*/';
		// Shortcodes inside a shortcode appear in the next pass.
		for ( $pass = 0; $pass < 5; $pass++ ) {
			$result = '' === $pattern ? $text : preg_replace_callback(
				$pattern,
				static function ( $match ) {
					$content = isset( $match[5] ) ? $match[5] : '';
					return $match[2] . $match[3] . ( '' === $content ? '' : ' ' . $content );
				},
				$text
			);
			$result = self::remove_unknown_shortcode_brackets( is_string( $result ) ? $result : $text );
			if ( $result === $text ) {
				break;
			}
			$text = $result;
		}
		if ( '' === $pattern ) {
			return $text;
		}
		// Whatever is left (deep nesting, a missing closing bracket) loses the opening one.
		$names = implode( '|', array_map( 'preg_quote', array_keys( $shortcode_tags ) ) );
		return Answers::replace( '/(?<!\[)\[+(?=(?:' . $names . ')(?![\w-]))/', '', $text );
	}

	/**
	 * The same for shortcodes no plugin has registered yet: [word attr=...]
	 * and [word]...[/word]. A plain [1], [sic] or [Add your pricing] stays.
	 *
	 * @param string $text Text or HTML with real brackets.
	 * @return string
	 */
	private static function remove_unknown_shortcode_brackets( $text ) {
		preg_match_all( '/\[(' . self::SHORTCODE_NAME_RE . ')/', $text, $opened );
		preg_match_all( '/\[\/(' . self::SHORTCODE_NAME_RE . ')\]/', $text, $closed );
		$pairs  = array_intersect_key( array_flip( $opened[1] ), array_flip( $closed[1] ) );
		$result = preg_replace_callback(
			// Brackets, name, and the rest up to the next bracket or block.
			'/(?<!\[)\[++(\/?)(' . self::SHORTCODE_NAME_RE . ')([^\[\]<]*+(?:<(?!!--)[^\[\]<]*+)*+)\]*+/',
			static function ( $match ) use ( $pairs ) {
				list( $all, $slash, $name, $rest ) = $match;
				if ( isset( $pairs[ $name ] ) ) {
					return '' === $slash ? $name . $rest . ' ' : $rest;
				}
				// WordPress also separates attributes at no-break and zero-width spaces.
				$attribute = '/(?:\s|\xC2\xA0|\xE2\x80\x8B)[\w-]+\s*=/';
				return '' === $slash && preg_match( $attribute, $name . Answers::replace( '/<[^<>]*>/', '', $rest ) ) ? $name . $rest : $all;
			},
			$text
		);
		return is_string( $result ) ? $result : $text;
	}

	/**
	 * Heading block. Level one belongs to the page title.
	 *
	 * @param string $text  Markdown.
	 * @param int    $level 1 to 6.
	 * @return string
	 */
	private static function heading_block( $text, $level ) {
		$level = max( 2, min( 6, (int) $level ) );
		$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
		return '<!-- wp:heading' . $attrs . " -->\n<h" . $level . ' class="wp-block-heading">' . self::inline( $text ) . '</h' . $level . ">\n<!-- /wp:heading -->";
	}

	/**
	 * List block.
	 *
	 * @param array[] $items   Lines of every item.
	 * @param bool    $ordered Numbered.
	 * @return string
	 */
	private static function list_block( array $items, $ordered ) {
		$html = array();
		foreach ( $items as $lines ) {
			$html[] = "<!-- wp:list-item -->\n<li>" . implode( '<br>', array_map( array( __CLASS__, 'inline' ), $lines ) ) . "</li>\n<!-- /wp:list-item -->";
		}
		$tag = $ordered ? 'ol' : 'ul';
		return '<!-- wp:list' . ( $ordered ? ' {"ordered":true}' : '' ) . " -->\n<" . $tag . '>' . implode( "\n\n", $html ) . '</' . $tag . ">\n<!-- /wp:list -->";
	}

	/**
	 * Inline Markdown as HTML.
	 *
	 * @param string $text  Markdown of one line.
	 * @param bool   $links Whether links are written; false inside a link.
	 * @return string
	 */
	private static function inline( $text, $links = true ) {
		$text = (string) $text;
		if ( ! preg_match_all( self::INLINE_RE, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return self::escape( $text );
		}
		$html   = '';
		$offset = 0;
		foreach ( $matches as $match ) {
			$html  .= self::escape( substr( $text, $offset, $match[0][1] - $offset ) );
			$offset = $match[0][1] + strlen( $match[0][0] );
			$part   = static function ( $name ) use ( $match ) {
				return isset( $match[ $name ] ) && -1 !== $match[ $name ][1] ? $match[ $name ][0] : '';
			};
			if ( '' !== $part( 'esc' ) ) {
				$html .= self::escape( $part( 'esc' ) );
			} elseif ( '' !== $part( 'code' ) ) {
				$html .= '<code>' . self::escape( $part( 'code' ) ) . '</code>';
			} elseif ( '' !== $part( 'bold' ) . $part( 'bold2' ) ) {
				$html .= '<strong>' . self::inline( $part( 'bold' ) . $part( 'bold2' ), $links ) . '</strong>';
			} elseif ( '' !== $part( 'em' ) . $part( 'em2' ) ) {
				$html .= '<em>' . self::inline( $part( 'em' ) . $part( 'em2' ), $links ) . '</em>';
			} elseif ( '' !== $part( 'bare' ) ) {
				$html .= self::link( $part( 'bare' ), self::escape( $part( 'bare' ) ), $links );
			} else {
				$label = '' !== trim( $part( 'label' ) ) ? $part( 'label' ) : $part( 'url' );
				$html .= self::link( $part( 'url' ), self::inline( $label, false ), $links );
			}
		}
		return $html . self::escape( substr( $text, $offset ) );
	}

	/**
	 * Link, or only its label when the address is not allowed.
	 *
	 * @param string $url   Address.
	 * @param string $label Label as HTML.
	 * @param bool   $links Whether links are written here.
	 * @return string
	 */
	private static function link( $url, $label, $links ) {
		$url = html_entity_decode( self::unescape( $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( ! $links || preg_match( '/[\x00-\x20\x7F]/', $url ) || ! preg_match( '#^(?:https?://[^/]|mailto:[^/]|tel:[+\d]|/(?![/\\\\]))#i', $url ) ) {
			return $label;
		}
		$url = esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) );
		$url = str_replace( array( '[', ']' ), array( '%5B', '%5D' ), $url );
		return '' === $url ? $label : '<a href="' . $url . '">' . $label . '</a>';
	}

	/**
	 * Escaped text in which no shortcode can start. Entities are decoded
	 * first, "&#91;gallery&#93;" is a shortcode in disguise.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		$text = htmlspecialchars( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ENT_QUOTES, 'UTF-8' );
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $text );
	}
}
