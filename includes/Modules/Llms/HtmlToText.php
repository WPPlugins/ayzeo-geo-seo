<?php
/**
 * HTML to simple Markdown.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps headings, paragraphs, lists, quotes, code, table rows and links of a
 * rendered page and drops everything that is not reading text. Content
 * headings start at level three: llms-full.txt uses level one for the site
 * and level two for each page. Bold and italic text stays as plain text on
 * purpose: the words carry the meaning ("What it is: ..."), and a "*" of the
 * page itself cannot be mistaken for formatting.
 */
final class HtmlToText {

	const SKIP   = array( 'script', 'style', 'noscript', 'template', 'form', 'input', 'button', 'select', 'textarea', 'iframe', 'object', 'embed', 'svg', 'canvas', 'video', 'audio', 'nav', 'img', 'picture', 'dialog', 'head' );
	const BLOCKS = array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'blockquote', 'pre', 'table', 'hr', 'div', 'section', 'article', 'main', 'aside', 'header', 'footer', 'figure', 'figcaption', 'details', 'summary', 'address', 'fieldset', 'body', 'dt', 'dd', 'li', 'tr' );

	/**
	 * Classes and ids of what visitors wrote, not the site, and of text for
	 * screen readers.
	 */
	const DROPPED_NAMES = 'screen-reader-text|comments|comments-area|comment-list|commentlist|comment-respond|respond|wp-block-comments|wp-block-comments-query-loop|wp-block-post-comments|wp-block-comment-template|wp-block-woocommerce-product-reviews';

	/**
	 * Marks a line break until whitespace is collapsed.
	 */
	const BREAK_MARK = "\x01";

	/**
	 * Ids a button opens (accordions, tabs), for the current conversion.
	 *
	 * @var array<string,bool>
	 */
	private static $controlled = array();

	/**
	 * Converts HTML.
	 *
	 * @param string $html HTML of the page content.
	 * @return string
	 */
	public static function convert( $html ) {
		$html = Text::valid_utf8( $html );
		if ( '' === trim( $html ) ) {
			return '';
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			$html = (string) preg_replace( '#<(script|style|noscript|template|form|button|select|textarea|iframe|object|svg|nav)\b.*?</\1\s*>#is', '', $html );
			return Text::line( $html );
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$body = $loaded ? $dom->getElementsByTagName( 'body' )->item( 0 ) : null;
		return $body ? self::from_node( $body ) : '';
	}

	/**
	 * Converts an element of a parsed page.
	 *
	 * @param \DOMElement $element Element.
	 * @return string
	 */
	public static function from_node( \DOMElement $element ) {
		self::$controlled = array();
		foreach ( $element->getElementsByTagName( '*' ) as $child ) {
			foreach ( preg_split( '/\s+/', $child->getAttribute( 'aria-controls' ), -1, PREG_SPLIT_NO_EMPTY ) as $id ) {
				self::$controlled[ $id ] = true;
			}
		}
		return trim( implode( "\n\n", self::blocks( $element ) ) );
	}

	/**
	 * Blocks of a container.
	 *
	 * @param \DOMNode $node Node.
	 * @return string[]
	 */
	private static function blocks( \DOMNode $node ) {
		$out = array();
		$run = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( $child instanceof \DOMElement && ! self::skipped( $child ) && self::has_block( $child ) ) {
				self::push( $out, self::tidy( $run ) );
				$run = '';
				foreach ( self::block( $child ) as $block ) {
					self::push( $out, $block );
				}
				continue;
			}
			$run .= self::inline( $child );
		}
		self::push( $out, self::tidy( $run ) );
		return $out;
	}

	/**
	 * One block element.
	 *
	 * @param \DOMElement $element Element.
	 * @return string[]
	 */
	private static function block( \DOMElement $element ) {
		$name = strtolower( $element->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		switch ( $name ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$text  = Text::collapse( str_replace( self::BREAK_MARK, ' ', self::inline_children( $element ) ) );
				$level = min( 6, max( 3, (int) $name[1] + 1 ) );
				return '' === $text ? array() : array( str_repeat( '#', $level ) . ' ' . $text );
			case 'ul':
			case 'ol':
				$list = self::list_lines( $element, 0 );
				return '' === $list ? array() : array( $list );
			case 'blockquote':
				$inner = implode( "\n\n", self::blocks( $element ) );
				return '' === $inner ? array() : array( '> ' . str_replace( "\n", "\n> ", $inner ) );
			case 'pre':
				$code = trim( str_replace( array( "\r\n", "\r" ), "\n", $element->textContent ), "\n" ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				return '' === trim( $code ) ? array() : array( "```\n" . str_replace( '```', "'''", $code ) . "\n```" );
			case 'table':
				if ( $element->getElementsByTagName( 'table' )->length > 0 ) {
					return self::layout_blocks( $element );
				}
				$rows = self::rows( $element );
				return '' === $rows ? array() : array( $rows );
			case 'hr':
				return array();
		}
		return self::blocks( $element );
	}

	/**
	 * Lines of a list, nested lists indented.
	 *
	 * @param \DOMElement $element ul or ol.
	 * @param int         $depth   Nesting depth.
	 * @return string
	 */
	private static function list_lines( \DOMElement $element, $depth ) {
		$ordered = 'ol' === strtolower( $element->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		$lines   = array();
		$number  = 0;
		foreach ( $element->childNodes as $item ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( ! $item instanceof \DOMElement || self::skipped( $item ) ) {
				continue;
			}
			$text   = '';
			$nested = array();
			foreach ( $item->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				if ( $child instanceof \DOMElement && in_array( strtolower( $child->nodeName ), array( 'ul', 'ol' ), true ) && ! self::skipped( $child ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
					$nested[] = self::list_lines( $child, $depth + 1 );
				} else {
					$text .= self::inline( $child );
				}
			}
			$text = Text::collapse( str_replace( self::BREAK_MARK, ' ', $text ) );
			if ( '' !== $text ) {
				++$number;
				$lines[] = str_repeat( '  ', $depth ) . ( $ordered ? $number . '. ' : '- ' ) . $text;
			}
			$lines = array_merge( $lines, array_filter( $nested, 'strlen' ) );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Table rows, cells separated by a pipe.
	 *
	 * @param \DOMElement $table Table.
	 * @return string
	 */
	private static function rows( \DOMElement $table ) {
		$lines = array();
		foreach ( self::own_rows( $table ) as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cells[] = Text::collapse( str_replace( self::BREAK_MARK, ' ', self::inline_children( $cell ) ) );
			}
			if ( '' !== implode( '', $cells ) ) {
				$lines[] = self::guard_line( implode( ' | ', $cells ) );
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Blocks of a table that holds other tables: it arranges the page and is
	 * no table of values.
	 *
	 * @param \DOMElement $table Table.
	 * @return string[]
	 */
	private static function layout_blocks( \DOMElement $table ) {
		$out = array();
		foreach ( self::own_rows( $table ) as $row ) {
			foreach ( $row as $cell ) {
				$out = array_merge( $out, self::blocks( $cell ) );
			}
		}
		return $out;
	}

	/**
	 * Cells of the rows that belong to a table itself, not to one inside it.
	 *
	 * @param \DOMElement $table Table.
	 * @return array[] Rows of \DOMElement.
	 */
	private static function own_rows( \DOMElement $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $row ) {
			$parent = $row->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			while ( $parent instanceof \DOMElement && 'table' !== strtolower( $parent->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				$parent = $parent->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			}
			if ( ! $parent || ! $parent->isSameNode( $table ) || self::inside_skipped( $row, $table ) ) {
				continue;
			}
			$cells = array();
			foreach ( $row->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				if ( $cell instanceof \DOMElement && ! self::skipped( $cell ) ) {
					$cells[] = $cell;
				}
			}
			$rows[] = $cells;
		}
		return $rows;
	}

	/**
	 * Whether a node or one of its ancestors up to the table is dropped.
	 *
	 * @param \DOMNode $node Node.
	 * @param \DOMNode $stop Ancestor to stop at.
	 * @return bool
	 */
	private static function inside_skipped( \DOMNode $node, \DOMNode $stop ) {
		while ( $node instanceof \DOMElement && ! $node->isSameNode( $stop ) ) {
			if ( self::skipped( $node ) ) {
				return true;
			}
			$node = $node->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		return false;
	}

	/**
	 * Inline text of a node.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function inline( \DOMNode $node ) {
		if ( $node instanceof \DOMText ) {
			return (string) $node->nodeValue; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		if ( ! $node instanceof \DOMElement || self::skipped( $node ) ) {
			return '';
		}
		$name = strtolower( $node->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		if ( 'br' === $name ) {
			return self::BREAK_MARK;
		}
		$text = self::inline_children( $node );
		if ( 'a' === $name ) {
			$label = Text::collapse( str_replace( self::BREAK_MARK, ' ', $text ) );
			$url   = self::absolute( $node->getAttribute( 'href' ) );
			// A link that puts something into the cart or carries a security token is an action, not a source.
			if ( '' === $label || '' === $url || false !== stripos( $url, 'add-to-cart' ) || false !== stripos( $url, '_wpnonce' ) ) {
				return $text;
			}
			return '[' . strtr(
				$label,
				array(
					'[' => '(',
					']' => ')',
				)
			) . '](' . Text::link_url( $url ) . ')';
		}
		return in_array( $name, self::BLOCKS, true ) ? ' ' . $text . ' ' : $text;
	}

	/**
	 * Inline text of the children of a node.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function inline_children( \DOMNode $node ) {
		$text = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			$text .= self::inline( $child );
		}
		return $text;
	}

	/**
	 * Absolute http(s) URL of a link, '' for anchors, scripts and other schemes.
	 *
	 * @param string $href href attribute.
	 * @return string
	 */
	public static function absolute( $href ) {
		$href = trim( (string) $href );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $href ) ) {
			return $href;
		}
		if ( 0 === strpos( $href, '//' ) ) {
			return 'https:' . $href;
		}
		if ( '/' === $href[0] ) {
			$home = wp_parse_url( home_url( '/' ) );
			return isset( $home['scheme'], $home['host'] ) ? $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $href : '';
		}
		return '';
	}

	/**
	 * Whether an element is dropped with everything inside it.
	 *
	 * @param \DOMElement $element Element.
	 * @return bool
	 */
	private static function skipped( \DOMElement $element ) {
		$name = strtolower( $element->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		if ( in_array( $name, self::SKIP, true ) && ! ( 'button' === $name && self::inside( $element, '/^h[1-6]$/i' ) ) ) {
			return true;
		}
		if ( 'true' === strtolower( $element->getAttribute( 'aria-hidden' ) ) ) {
			return true;
		}
		if ( in_array( strtolower( $element->getAttribute( 'role' ) ), array( 'navigation', 'search', 'dialog' ), true ) ) {
			return true;
		}
		// A collapsed answer is hidden, but a visitor opens it with its button or its summary.
		if ( ( $element->hasAttribute( 'hidden' ) || preg_match( '/(?:^|[;\s])(?:display\s*:\s*none|visibility\s*:\s*(?:hidden|collapse))\b/i', $element->getAttribute( 'style' ) ) )
			&& ! isset( self::$controlled[ $element->getAttribute( 'id' ) ] ) && ! self::inside( $element, '/^details$/i' ) ) {
			return true;
		}
		// The class "reviews" can hold testimonials the site chose, the id is the review list of WooCommerce.
		if ( 'reviews' === $element->getAttribute( 'id' ) ) {
			return true;
		}
		$marks = ' ' . $element->getAttribute( 'class' ) . ' ' . $element->getAttribute( 'id' ) . ' ';
		return (bool) preg_match( '/\s(?:' . self::DROPPED_NAMES . ')\s/', $marks );
	}

	/**
	 * Whether an element is inside another one: a button in a heading is the
	 * question of an accordion, a hidden text in details its answer.
	 *
	 * @param \DOMElement $element Element.
	 * @param string      $names   Regular expression for the tag name.
	 * @return bool
	 */
	private static function inside( \DOMElement $element, $names ) {
		$parent = $element->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		while ( $parent instanceof \DOMElement ) {
			if ( preg_match( $names, $parent->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				return true;
			}
			$parent = $parent->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		return false;
	}

	/**
	 * Whether an element is a block or wraps one.
	 *
	 * @param \DOMElement $element Element.
	 * @return bool
	 */
	private static function has_block( \DOMElement $element ) {
		if ( in_array( strtolower( $element->nodeName ), self::BLOCKS, true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			return true;
		}
		foreach ( $element->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
			if ( $child instanceof \DOMElement && ! self::skipped( $child ) && self::has_block( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Collapses whitespace and brings the line breaks back.
	 *
	 * @param string $text Inline text.
	 * @return string
	 */
	private static function tidy( $text ) {
		$lines = array_map( array( Text::class, 'collapse' ), explode( self::BREAK_MARK, $text ) );
		return implode( "\n", array_map( array( __CLASS__, 'guard_line' ), array_filter( $lines, 'strlen' ) ) );
	}

	/**
	 * Escapes a line of page text that would read as structure of
	 * llms-full.txt: a heading, an underlined heading, a code fence or the
	 * "URL:" line of a page header.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function guard_line( $line ) {
		$line = (string) preg_replace( '/^(?=#|```|~~~|=+$|-+$)/', '\\\\', $line );
		return (string) preg_replace( '/^(url\s*):/i', '$1\\\\:', $line );
	}

	/**
	 * Takes the escapes of guard_line() back, for text outside the file.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	public static function unguard_line( $line ) {
		return (string) preg_replace( array( '/^\\\\(?=[#`~=-])/', '/^(url\s*)\\\\:/i' ), array( '', '$1:' ), $line );
	}

	/**
	 * Appends a block unless it is empty.
	 *
	 * @param string[] $out   Blocks.
	 * @param string   $block Block.
	 * @return void
	 */
	private static function push( array &$out, $block ) {
		if ( '' !== trim( $block ) ) {
			$out[] = $block;
		}
	}
}
