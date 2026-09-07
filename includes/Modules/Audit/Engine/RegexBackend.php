<?php
/**
 * Reduced regex backend used when ext-dom is unavailable.
 *
 * Tokenises start tags in document order, tracks the <head> region and resolves
 * element text by scanning to the matching closing tag. Same public surface as
 * the DOM backend, lower fidelity on malformed markup.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Regex tokenizer backend.
 */
final class RegexBackend implements Backend {

	/**
	 * Void elements (never have content).
	 */
	const VOID_TAGS = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * Original HTML (comments removed, UTF-8).
	 *
	 * @var string
	 */
	private $html;

	/**
	 * Scan copy: same length as $html with script/style contents blanked out.
	 *
	 * @var string
	 */
	private $scan;

	/**
	 * Parsed start tags in document order.
	 *
	 * @var array
	 */
	private $tags = array();

	/**
	 * Head region [start, end) in byte offsets, or null.
	 *
	 * @var array|null
	 */
	private $head = null;

	/**
	 * Constructor.
	 *
	 * @param string $html HTML.
	 */
	public function __construct( string $html ) {
		$html       = DomBackend::prepare( $html );
		$html       = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$this->html = $html;
		$this->scan = self::mask( $html );
		$this->tokenize();
	}

	/**
	 * Blank out script/style bodies so their content is not scanned for tags.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function mask( string $html ): string {
		return (string) preg_replace_callback(
			'#(<(script|style)\b[^>]*>)(.*?)(</\2\s*>)#is',
			function ( $m ) {
				return $m[1] . str_repeat( ' ', strlen( $m[3] ) ) . $m[4];
			},
			$html
		);
	}

	/**
	 * Tokenise start tags.
	 *
	 * @return void
	 */
	private function tokenize() {
		if ( ! preg_match_all( '#<([a-zA-Z][a-zA-Z0-9:_-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#s', $this->scan, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return;
		}
		$headStart = null;
		foreach ( $matches as $m ) {
			$name         = strtolower( $m[1][0] );
			$start        = (int) $m[0][1];
			$end          = $start + strlen( $m[0][0] );
			$this->tags[] = array(
				'name'  => $name,
				'attrs' => self::parseAttrs( $m[2][0] ),
				'start' => $start,
				'end'   => $end,
				'self'  => '/' === substr( rtrim( $m[2][0] ), -1 ),
			);
			if ( 'head' === $name && null === $headStart ) {
				$headStart = $end;
			}
		}
		if ( null !== $headStart ) {
			$headEnd = stripos( $this->scan, '</head', $headStart );
			if ( false === $headEnd ) {
				$bodyPos = stripos( $this->scan, '<body', $headStart );
				$headEnd = false === $bodyPos ? strlen( $this->scan ) : $bodyPos;
			}
			$this->head = array( $headStart, (int) $headEnd );
		}
	}

	/**
	 * Parse an attribute string into a lowercase map with decoded values.
	 *
	 * @param string $attrString Attribute string.
	 * @return array
	 */
	private static function parseAttrs( string $attrString ): array {
		$attrs = array();
		if ( ! preg_match_all( '#([^\s=/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+)))?#s', $attrString, $m, PREG_SET_ORDER ) ) {
			return $attrs;
		}
		foreach ( $m as $a ) {
			$name = strtolower( $a[1] );
			if ( '' === $name || '/' === $name ) {
				continue;
			}
			$value = '';
			if ( isset( $a[2] ) && '' !== $a[2] ) {
				$value = $a[2];
			} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
				$value = $a[3];
			} elseif ( isset( $a[4] ) && '' !== $a[4] ) {
				$value = $a[4];
			}
			if ( ! array_key_exists( $name, $attrs ) ) {
				$attrs[ $name ] = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $attrs;
	}

	/**
	 * {@inheritDoc}
	 */
	public function select( array $tagNames ): array {
		$all   = in_array( '*', $tagNames, true );
		$names = array_map( 'strtolower', $tagNames );
		$nodes = array();
		foreach ( $this->tags as $i => $tag ) {
			if ( ! $all && ! in_array( $tag['name'], $names, true ) ) {
				continue;
			}
			$nodes[] = $this->wrap( $i );
		}
		return $nodes;
	}

	/**
	 * Wrap a token.
	 *
	 * @param int $index Token index.
	 * @return Node
	 */
	private function wrap( int $index ): Node {
		$tag    = $this->tags[ $index ];
		$inHead = null !== $this->head && $tag['start'] >= $this->head[0] && $tag['start'] < $this->head[1];
		$self   = $this;
		$textFn = function () use ( $self, $index ) {
			return $self->textOf( $index );
		};
		$htmlFn = function () use ( $self, $index ) {
			return $self->innerOf( $index );
		};
		return new Node( $tag['name'], $tag['attrs'], $inHead, $textFn, $htmlFn );
	}

	/**
	 * Raw inner content of a token (up to its closing tag).
	 *
	 * @param int $index Token index.
	 * @return string
	 */
	public function innerOf( int $index ): string {
		$tag = $this->tags[ $index ];
		if ( $tag['self'] || in_array( $tag['name'], self::VOID_TAGS, true ) ) {
			return '';
		}
		$close = stripos( $this->scan, '</' . $tag['name'], $tag['end'] );
		if ( false === $close ) {
			$close = strlen( $this->html );
		}
		return substr( $this->html, $tag['end'], $close - $tag['end'] );
	}

	/**
	 * Text content of a token.
	 *
	 * @param int $index Token index.
	 * @return string
	 */
	public function textOf( int $index ): string {
		$inner = $this->innerOf( $index );
		if ( '' === $inner ) {
			return '';
		}
		return self::htmlToText( $inner );
	}

	/**
	 * Strip tags and decode entities.
	 *
	 * @param string $fragment HTML fragment.
	 * @return string
	 */
	private static function htmlToText( string $fragment ): string {
		$noScripts = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $fragment );
		$noTags    = (string) preg_replace( '/<[^>]*>/s', '', $noScripts );
		return html_entity_decode( $noTags, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function bodyText( array $excludeTags ): string {
		$bodyOpen = stripos( $this->scan, '<body' );
		if ( false !== $bodyOpen ) {
			$tagEnd = strpos( $this->scan, '>', $bodyOpen );
			$from   = false === $tagEnd ? $bodyOpen : $tagEnd + 1;
			$to     = stripos( $this->scan, '</body', $from );
			$region = substr( $this->html, $from, ( false === $to ? strlen( $this->html ) : $to ) - $from );
		} else {
			$region = $this->html;
		}
		foreach ( array_map( 'strtolower', $excludeTags ) as $tag ) {
			if ( ! preg_match( '/^[a-z][a-z0-9-]*$/', $tag ) ) {
				continue;
			}
			$region = (string) preg_replace( '#<' . $tag . '\b[^>]*>.*?</' . $tag . '\s*>#is', ' ', $region );
		}
		$region = (string) preg_replace( '/<[^>]*>/s', ' ', $region );
		return html_entity_decode( $region, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function isReduced(): bool {
		return true;
	}
}
