<?php
/**
 * DOMDocument + DOMXPath backend.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use SplObjectStorage;

/**
 * libxml-based backend (errors silenced, UTF-8 forced).
 */
final class DomBackend implements Backend {

	/**
	 * libxml HTML_PARSE_IGNORE_ENC (1 << 21): ignore in-document encoding hints.
	 */
	const HTML_PARSE_IGNORE_ENC = 2097152;

	/**
	 * Document.
	 *
	 * @var DOMDocument
	 */
	private $dom;

	/**
	 * XPath.
	 *
	 * @var DOMXPath
	 */
	private $xpath;

	/**
	 * Every element inside <head> (references kept so node identity is stable).
	 *
	 * @var SplObjectStorage
	 */
	private $headSet;

	/**
	 * Constructor.
	 *
	 * @param string $html HTML (any encoding; converted to UTF-8).
	 */
	public function __construct( string $html ) {
		$prepared = self::prepare( $html );

		$previous  = libxml_use_internal_errors( true );
		$this->dom = new DOMDocument( '1.0', 'UTF-8' );
		$flags     = LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET | self::HTML_PARSE_IGNORE_ENC;
		if ( defined( 'LIBXML_PARSEHUGE' ) ) {
			$flags |= LIBXML_PARSEHUGE;
		}
		if ( defined( 'LIBXML_HTML_NODEFDTD' ) ) {
			$flags |= LIBXML_HTML_NODEFDTD;
		}
		$this->dom->loadHTML( '<?xml encoding="utf-8" ?>' . $prepared, $flags );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$this->xpath   = new DOMXPath( $this->dom );
		$this->headSet = new SplObjectStorage();
		$headNodes     = $this->xpath->query( '//head//*' );
		if ( false !== $headNodes ) {
			foreach ( $headNodes as $node ) {
				$this->headSet->offsetSet( $node, true );
			}
		}
	}

	/**
	 * Make the markup safe for libxml: valid UTF-8 and a utf-8 charset declaration.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	public static function prepare( string $html ): string {
		if ( ! Str::isUtf8( $html ) ) {
			$declared  = self::declaredCharset( $html );
			$converted = null;
			if ( null !== $declared && function_exists( 'mb_convert_encoding' ) ) {
				$encodings = function_exists( 'mb_list_encodings' ) ? array_map( 'strtolower', mb_list_encodings() ) : array();
				if ( in_array( strtolower( $declared ), $encodings, true ) ) {
					$converted = @mb_convert_encoding( $html, 'UTF-8', $declared ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unsupported charset names.
				}
			}
			if ( ( null === $converted || false === $converted ) && null !== $declared && function_exists( 'iconv' ) ) {
				$converted = @iconv( $declared, 'UTF-8//IGNORE', $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unsupported charset names.
			}
			if ( is_string( $converted ) && '' !== $converted && Str::isUtf8( $converted ) ) {
				$html = $converted;
			} elseif ( function_exists( 'iconv' ) ) {
				$clean = @iconv( 'UTF-8', 'UTF-8//IGNORE', $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort byte cleanup.
				$html  = is_string( $clean ) ? $clean : (string) preg_replace( '/[\x80-\xFF]+/', '', $html );
			} else {
				$html = (string) preg_replace( '/[\x80-\xFF]+/', '', $html );
			}
		}
		// Neutralise in-document charset hints so libxml never re-decodes the UTF-8 we hand it.
		$html = (string) preg_replace( '/(<meta\b[^>]*?charset\s*=\s*["\']?)([A-Za-z0-9_.:-]+)/i', '${1}utf-8', $html );
		if ( '' === trim( $html ) ) {
			$html = '<html></html>';
		}
		return $html;
	}

	/**
	 * Charset declared by a <meta> tag, or null.
	 *
	 * @param string $html Raw HTML.
	 * @return string|null
	 */
	private static function declaredCharset( string $html ) {
		if ( preg_match( '/<meta\b[^>]*?charset\s*=\s*["\']?([A-Za-z0-9_.:-]+)/i', $html, $m ) ) {
			return $m[1];
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function select( array $tagNames ): array {
		if ( 0 === count( $tagNames ) ) {
			return array();
		}
		if ( in_array( '*', $tagNames, true ) ) {
			$expr = '//*';
		} else {
			$parts = array();
			foreach ( $tagNames as $tag ) {
				$tag = strtolower( $tag );
				if ( preg_match( '/^[a-z][a-z0-9-]*$/', $tag ) ) {
					$parts[] = '//' . $tag;
				}
			}
			if ( 0 === count( $parts ) ) {
				return array();
			}
			$expr = implode( ' | ', $parts );
		}
		$list  = $this->xpath->query( $expr );
		$nodes = array();
		if ( false === $list ) {
			return $nodes;
		}
		foreach ( $list as $el ) {
			if ( ! $el instanceof DOMElement ) {
				continue;
			}
			$nodes[] = $this->wrap( $el );
		}
		return $nodes;
	}

	/**
	 * Wrap a DOMElement.
	 *
	 * @param DOMElement $el Element.
	 * @return Node
	 */
	private function wrap( DOMElement $el ): Node {
		$attrs = array();
		if ( $el->hasAttributes() ) {
			foreach ( $el->attributes as $attr ) {
				$attrs[ strtolower( $attr->nodeName ) ] = (string) $attr->nodeValue;
			}
		}
		$inHead = $this->headSet->offsetExists( $el );
		$textFn = function () use ( $el ) {
			return (string) $el->textContent;
		};
		$htmlFn = function () use ( $el ) {
			return (string) $el->textContent;
		};
		return new Node( strtolower( $el->nodeName ), $attrs, $inHead, $textFn, $htmlFn );
	}

	/**
	 * {@inheritDoc}
	 */
	public function bodyText( array $excludeTags ): string {
		$exclude = array_map( 'strtolower', $excludeTags );
		$bodies  = $this->dom->getElementsByTagName( 'body' );
		$root    = $bodies->length > 0 ? $bodies->item( 0 ) : $this->dom->documentElement;
		if ( ! $root instanceof DOMNode ) {
			return '';
		}
		$parts = array();
		$this->collectText( $root, $exclude, $parts );
		return implode( ' ', $parts );
	}

	/**
	 * Recursive text collection skipping excluded elements.
	 *
	 * @param DOMNode $node    Node.
	 * @param array   $exclude Lowercase tag names.
	 * @param array   $parts   Accumulator.
	 * @return void
	 */
	private function collectText( DOMNode $node, array $exclude, array &$parts ) {
		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) {
				$parts[] = (string) $child->nodeValue;
			} elseif ( XML_ELEMENT_NODE === $child->nodeType ) {
				if ( in_array( strtolower( $child->nodeName ), $exclude, true ) ) {
					continue;
				}
				$this->collectText( $child, $exclude, $parts );
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function isReduced(): bool {
		return false;
	}
}
