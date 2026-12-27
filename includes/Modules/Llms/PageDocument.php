<?php
/**
 * The HTML answer of a page.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the robots directives, the title, the description and the main text
 * out of the HTML a visitor gets.
 */
final class PageDocument {

	/**
	 * What is not part of the main content. Some themes wrap the whole page
	 * in one form: a form around the main content stays.
	 */
	const DROP = '//script|//style|//noscript|//template|//nav|//header|//footer|//aside|//form[not(.//main or .//article or .//*[@role="main"])]|//iframe|//svg|//*[@aria-hidden="true"]|//*[@role="navigation" or @role="banner" or @role="contentinfo" or @role="search" or @role="complementary"]';

	/**
	 * Where themes put what the author wrote, without title, date, author and
	 * lists of other posts, best first.
	 */
	const CONTENT = array( '.wp-block-post-content', '.entry-content', '[itemprop]articleBody', '.post-content', '.page-content' );

	/**
	 * The content element counts when it holds at least one part in this many
	 * of the text of the page. Some page builders and themes leave it nearly
	 * empty and print the page next to it.
	 */
	const CONTENT_SHARE = 2;

	/**
	 * Classes of what a theme or plugin puts around or into the content:
	 * lists of other posts, post navigation, date, author and terms, comments,
	 * share buttons, related posts, breadcrumbs.
	 */
	const CHROME = array( 'wp-block-query', 'wp-block-post-navigation-link', 'wp-block-post-terms', 'wp-block-post-date', 'wp-block-post-author', 'wp-block-post-author-name', 'wp-block-latest-posts', 'wp-block-comments', 'sharedaddy', 'jp-relatedposts', 'related-posts', 'yarpp-related', 'addtoany_share_save_container', 'breadcrumb', 'breadcrumbs', 'rank-math-breadcrumb', 'yoast-breadcrumbs' );

	/**
	 * Ids and classes themes give the area around the content, best first.
	 */
	const CONTAINERS = array( 'main-content', 'main', 'content', 'primary', 'site-content', 'site-main' );

	/**
	 * Tags that can stand inside a word.
	 */
	const INLINE = 'a|abbr|b|bdi|bdo|big|cite|code|data|del|dfn|em|font|i|ins|kbd|mark|q|s|samp|small|span|strike|strong|sub|sup|time|tt|u|var|wbr';

	/**
	 * HTML.
	 *
	 * @var string
	 */
	private $html;

	/**
	 * Parsed document, null without the DOM extension.
	 *
	 * @var \DOMDocument|null
	 */
	private $dom = null;

	/**
	 * Words of the page, once with a space for every tag and once with inline
	 * tags taken out, next to its descriptions. Null until they are asked for.
	 *
	 * @var string[]|null
	 */
	private $words = null;

	/**
	 * Constructor.
	 *
	 * @param string $html HTML of the whole page.
	 */
	public function __construct( $html ) {
		$this->html = Text::valid_utf8( $html );
		if ( '' === trim( $this->html ) || ! class_exists( '\DOMDocument' ) ) {
			return;
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8">' . $this->html, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$this->dom = $loaded ? $dom : null;
	}

	/**
	 * Whether there is an HTML page at all. An empty answer, or one that is
	 * no HTML, cannot be judged.
	 *
	 * @return bool
	 */
	public function is_readable() {
		return 1 === preg_match( '/<(?:!doctype\s+html|html|head|body)\b/i', $this->html ) && ( null !== $this->dom || ! class_exists( '\DOMDocument' ) );
	}

	/**
	 * Whether the structured data of the page says that reading it is not
	 * free. Paywalls use it to tell search engines about hidden text.
	 *
	 * @return bool
	 */
	public function is_paid() {
		return StructuredData::is_paid( $this->html );
	}

	/**
	 * Whether a robots or googlebot meta tag says noindex or none.
	 *
	 * @return bool
	 */
	public function is_noindex() {
		foreach ( $this->metas( array( 'robots', 'googlebot' ) ) as $content ) {
			if ( self::says_noindex( $content ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether robots directives hold noindex or none.
	 *
	 * @param string $directives Header or meta value.
	 * @return bool
	 */
	public static function says_noindex( $directives ) {
		// "max-image-preview:none" is about images.
		$directives = (string) preg_replace( '/max-image-preview\s*:\s*\w+/i', '', (string) $directives );
		return 1 === preg_match( '/(?:^|[\s,:;])(?:noindex|none)(?:$|[\s,;])/i', $directives );
	}

	/**
	 * Description the page prints about itself.
	 *
	 * @return string
	 */
	public function description() {
		foreach ( array( 'description', 'og:description' ) as $name ) {
			foreach ( $this->metas( array( $name ) ) as $content ) {
				$content = Text::collapse( Text::remove_shortcodes( $content ) );
				if ( '' !== $content ) {
					return $content;
				}
			}
		}
		return '';
	}

	/**
	 * Title the page prints about itself, without the site name around it.
	 *
	 * @param string $site Site name.
	 * @return string
	 */
	public function title( $site ) {
		$titles   = $this->metas( array( 'og:title' ) );
		$titles[] = $this->first( '//title[not(ancestor::svg)]', 'title' );
		$titles[] = $this->first( '//h1', 'h1' );
		$name     = preg_quote( trim( (string) $site ), '/' );
		foreach ( $titles as $title ) {
			$title = Text::collapse( Text::remove_shortcodes( $title ) );
			if ( '' !== $name ) {
				$short = Text::collapse( preg_replace( '/\s+[^\p{L}\p{N}\s]+\s+' . $name . '$|^' . $name . '\s+[^\p{L}\p{N}\s]+\s+/iu', '', $title ) );
				$title = '' !== $short ? $short : $title;
			}
			if ( '' !== $title ) {
				return $title;
			}
		}
		return '';
	}

	/**
	 * Whether the page itself says a text somewhere: in what it prints, its
	 * title or its descriptions.
	 *
	 * @param string $text Plain text.
	 * @return bool
	 */
	public function mentions( $text ) {
		if ( null === $this->words ) {
			// Not through the parsed page: collecting every text node of a large one takes minutes.
			$html  = preg_replace( '#<(script|style)\b.*?</\1\s*>|<!--.*?-->#is', ' ', $this->html );
			$metas = implode( ' ', $this->metas( array( 'description', 'og:description', 'og:title' ) ) );

			$this->words = array( Text::words( $metas ) );
			foreach ( null === $html ? array() : array( $html, preg_replace( '#</?(?:' . self::INLINE . ')(?:\s[^>]*|/)?>#i', '', $html ) ) as $version ) {
				$version = null === $version ? null : preg_replace( '/<[^>]*>/', ' ', $version );
				if ( null !== $version ) {
					$this->words[] = Text::words( html_entity_decode( $version, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				}
			}
		}
		$words = Text::words( $text );
		foreach ( '' === $words ? array() : $this->words as $version ) {
			if ( false !== strpos( $version, $words ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Text of the first element an expression finds.
	 *
	 * @param string $query XPath expression.
	 * @param string $tag   Tag name, for servers without the DOM extension.
	 * @return string
	 */
	private function first( $query, $tag ) {
		if ( null !== $this->dom ) {
			$xpath = new \DOMXPath( $this->dom );
			$node  = $xpath->query( '(' . $query . ')[1]' )->item( 0 );
			return $node ? (string) $node->textContent : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		return preg_match( '#<' . $tag . '\b[^>]*>(.*?)</' . $tag . '\s*>#is', $this->html, $match ) ? Text::line( $match[1] ) : '';
	}

	/**
	 * Main text as simple Markdown: the content element of the theme when it
	 * holds a fair share of the text, else the main area of the page.
	 *
	 * @return string
	 */
	public function text() {
		if ( null === $this->dom ) {
			$html = (string) preg_replace( '#<(head|script|style|noscript|template)\b.*?</\1\s*>#is', ' ', $this->html );
			if ( preg_match( '#<main\b[^>]*>(.*)</main\s*>#is', $html, $match ) ) {
				$html = $match[1];
			}
			return HtmlToText::convert( (string) preg_replace( '#<(nav|header|footer|aside|form|iframe|svg)\b.*?</\1\s*>#is', ' ', $html ) );
		}
		// The parsed page stays as it is: nodes are dropped from a copy.
		$dom   = clone $this->dom;
		$xpath = new \DOMXPath( $dom );
		foreach ( iterator_to_array( $xpath->query( self::DROP ) ) as $node ) {
			if ( $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				$node->parentNode->removeChild( $node ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			}
		}
		// Found before anything else is dropped: a template can wrap the content itself in a query loop.
		$contents = self::contents( $xpath );
		$areas    = self::candidates( $xpath );
		$texts    = array();
		foreach ( $contents as $nodes ) {
			$text = '';
			foreach ( $nodes as $node ) {
				$text .= "\n\n" . self::convert( $xpath, $node );
			}
			$texts[] = trim( $text );
		}
		$whole = '';
		foreach ( $areas as $node ) {
			$whole = self::convert( $xpath, $node );
			if ( '' !== $whole ) {
				break;
			}
		}
		foreach ( $texts as $text ) {
			if ( '' !== $text && self::size( $text ) * self::CONTENT_SHARE >= self::size( $whole ) ) {
				return $text;
			}
		}
		return $whole;
	}

	/**
	 * Text of an element without the chrome inside it.
	 *
	 * @param \DOMXPath $xpath XPath of the cleaned page.
	 * @param \DOMNode  $node  Element.
	 * @return string
	 */
	private static function convert( \DOMXPath $xpath, \DOMNode $node ) {
		foreach ( iterator_to_array( $xpath->query( './/*[' . self::is_chrome() . ']', $node ) ) as $chrome ) {
			$chrome->parentNode->removeChild( $chrome ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		return HtmlToText::from_node( $node );
	}

	/**
	 * Characters of a text without the addresses of its links.
	 *
	 * @param string $text HtmlToText output.
	 * @return int
	 */
	private static function size( $text ) {
		return mb_strlen( (string) preg_replace( '/\]\([^)]*\)/', '', $text ) );
	}

	/**
	 * XPath condition for an element with a class.
	 *
	 * @param string $name Class.
	 * @return string
	 */
	private static function has_class( $name ) {
		return 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';
	}

	/**
	 * XPath condition for an element that is chrome.
	 *
	 * @return string
	 */
	private static function is_chrome() {
		return implode( ' or ', array_map( array( __CLASS__, 'has_class' ), self::CHROME ) );
	}

	/**
	 * Elements with the content of the page, one for every entry of CONTENT
	 * that is there, best first. Of several the one with the most text counts,
	 * together with its siblings, and one inside a list of posts only when it
	 * is the only one. One around the main area is a wrapper of the theme. A
	 * product page of WooCommerce has none: its "entry-content" is one of the
	 * tabs, and the price stands outside.
	 *
	 * @param \DOMXPath $xpath XPath of the cleaned page.
	 * @return array[] Lists of \DOMNode in document order.
	 */
	private static function contents( \DOMXPath $xpath ) {
		$out = array();
		if ( $xpath->query( '//body[' . self::has_class( 'single-product' ) . ']' )->length > 0 ) {
			return $out;
		}
		foreach ( self::CONTENT as $mark ) {
			$is    = '.' === $mark[0] ? self::has_class( substr( $mark, 1 ) ) : '@itemprop="' . substr( $mark, 10 ) . '"';
			$is    = '(' . $is . ') and not(.//main or .//*[@role="main"])';
			$nodes = $xpath->query( '//*[' . $is . '][not(ancestor::*[' . self::is_chrome() . '])]' );
			if ( 0 === $nodes->length ) {
				$nodes = $xpath->query( '//*[' . $is . ']' );
				$nodes = 1 === $nodes->length ? $nodes : array();
			}
			$largest = self::largest( $nodes );
			$group   = array();
			foreach ( null === $largest ? array() : $nodes as $node ) {
				if ( $node->parentNode->isSameNode( $largest->parentNode ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
					$group[] = $node;
				}
			}
			$out[] = $group;
		}
		return array_filter( $out );
	}

	/**
	 * Element with the most text.
	 *
	 * @param iterable $nodes Elements.
	 * @return \DOMNode|null Null when none has any.
	 */
	private static function largest( $nodes ) {
		$largest = null;
		$length  = 0;
		foreach ( $nodes as $node ) {
			$size = strlen( trim( $node->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( $size > $length ) {
				$largest = $node;
				$length  = $size;
			}
		}
		return $largest;
	}

	/**
	 * Elements that can hold the main content, best first: main, the largest
	 * article that is no entry of a list of posts, a common container, body.
	 *
	 * @param \DOMXPath $xpath XPath of the cleaned page.
	 * @return \DOMNode[]
	 */
	private static function candidates( \DOMXPath $xpath ) {
		$nodes   = array( $xpath->query( '(//main|//*[@role="main"])[1]' )->item( 0 ) );
		$nodes[] = self::largest( $xpath->query( '//article[not(ancestor-or-self::*[' . self::is_chrome() . '])]' ) );
		foreach ( self::CONTAINERS as $name ) {
			$nodes[] = $xpath->query( '(//*[@id="' . $name . '" or ' . self::has_class( $name ) . '])[1]' )->item( 0 );
		}
		$nodes[] = $xpath->query( '//body' )->item( 0 );
		return array_filter( $nodes );
	}

	/**
	 * Content values of meta tags.
	 *
	 * @param string[] $names Values of the name or property attribute, lowercase.
	 * @return string[]
	 */
	private function metas( array $names ) {
		$out = array();
		if ( null !== $this->dom ) {
			foreach ( $this->dom->getElementsByTagName( 'meta' ) as $meta ) {
				$name = '' !== $meta->getAttribute( 'name' ) ? $meta->getAttribute( 'name' ) : $meta->getAttribute( 'property' );
				if ( in_array( strtolower( trim( $name ) ), $names, true ) ) {
					$out[] = $meta->getAttribute( 'content' );
				}
			}
			return $out;
		}
		preg_match_all( '/<meta\b[^>]*>/i', $this->html, $tags );
		foreach ( $tags[0] as $tag ) {
			if ( preg_match( '/\b(?:name|property)\s*=\s*["\']?\s*([^"\'\s>]+)/i', $tag, $name ) && in_array( strtolower( $name[1] ), $names, true )
				&& preg_match( '/\bcontent\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $content ) ) {
				$out[] = html_entity_decode( (string) end( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $out;
	}
}
