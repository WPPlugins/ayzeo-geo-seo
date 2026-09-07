<?php
/**
 * Parsed HTML page with the accessors the checks need (mirror of htmlChecker.extractAll).
 *
 * Selector semantics follow cheerio/css-select in HTML mode: tag and attribute NAMES
 * are case-insensitive, attribute VALUES are case-sensitive except for `rel`, `type`
 * and `media`, which the HTML spec (and css-select) match case-insensitively.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Immutable document facade over a parser backend.
 */
final class HtmlDocument {

	/**
	 * Social profile URL patterns (htmlChecker SOCIAL_PROFILE_PATTERNS), tested against origin + pathname.
	 */
	const SOCIAL_PROFILE_PATTERNS = array(
		array( 'linkedin.com', '#linkedin\.com/(company|in)/[^/]+#' ),
		array( 'x.com', '#x\.com/[A-Za-z0-9_]{1,30}/?$#D' ),
		array( 'twitter.com', '#twitter\.com/[A-Za-z0-9_]{1,30}/?$#D' ),
		array( 'facebook.com', '#facebook\.com/[A-Za-z0-9.]+/?$#D' ),
		array( 'instagram.com', '#instagram\.com/[A-Za-z0-9_.]+/?$#D' ),
		array( 'youtube.com', '#youtube\.com/(@[^/]+|channel/[^/]+|c/[^/]+)#' ),
		array( 'github.com', '#github\.com/[A-Za-z0-9_-]+/?$#D' ),
		array( 'tiktok.com', '#tiktok\.com/@[^/]+#' ),
		array( 'pinterest.com', '#pinterest\.com/[A-Za-z0-9_-]+/?$#D' ),
	);

	/**
	 * Share/intent paths excluded from social profile detection.
	 */
	const SHARE_PATH_RE = '#/(intent|sharer|share|dialog)\b#i';

	/**
	 * Resource selectors for mixed-content detection (httpChecker.checkMixedContent).
	 */
	const RESOURCE_ATTRS = array(
		'img'    => 'src',
		'script' => 'src',
		'link'   => 'href',
		'iframe' => 'src',
		'source' => 'src',
		'video'  => 'src',
		'audio'  => 'src',
		'object' => 'data',
		'form'   => 'action',
	);

	/**
	 * Elements dropped before counting visible words.
	 */
	const WORD_COUNT_EXCLUDE = array( 'script', 'style', 'noscript', 'iframe', 'svg', 'template', 'nav', 'footer' );

	/**
	 * Backend.
	 *
	 * @var Backend
	 */
	private $backend;

	/**
	 * Memoised element lists by tag key.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Memoised JSON-LD parse.
	 *
	 * @var array|null
	 */
	private $jsonLd = null;

	/**
	 * Constructor.
	 *
	 * @param string $html    HTML.
	 * @param array  $options { @type bool $forceReduced Use the regex backend even when DOM is available. }
	 */
	public function __construct( string $html, array $options = array() ) {
		$forceReduced  = ! empty( $options['forceReduced'] );
		$this->backend = ( ! $forceReduced && class_exists( 'DOMDocument' ) && class_exists( 'DOMXPath' ) )
			? new DomBackend( $html )
			: new RegexBackend( $html );
	}

	/**
	 * Whether the reduced regex backend is in use.
	 *
	 * @return bool
	 */
	public function isReduced(): bool {
		return $this->backend->isReduced();
	}

	/**
	 * Elements by tag names (memoised).
	 *
	 * @param array $tagNames Lowercase tag names.
	 * @return Node[]
	 */
	public function select( array $tagNames ): array {
		$key = implode( ',', $tagNames );
		if ( ! array_key_exists( $key, $this->cache ) ) {
			$this->cache[ $key ] = $this->backend->select( $tagNames );
		}
		return $this->cache[ $key ];
	}

	/**
	 * Combined text of every <title> element, trimmed; null when empty.
	 *
	 * @return string|null
	 */
	public function title() {
		$text = '';
		foreach ( $this->select( array( 'title' ) ) as $node ) {
			$text .= $node->text();
		}
		$text = Str::trim( $text );
		return '' === $text ? null : $text;
	}

	/**
	 * Content attribute of every meta[name="$name"] (case-sensitive), null when the attribute is missing.
	 *
	 * @param string $name Meta name.
	 * @return array
	 */
	public function metaByName( string $name ): array {
		$out = array();
		foreach ( $this->select( array( 'meta' ) ) as $node ) {
			if ( $node->attr( 'name' ) === $name ) {
				$out[] = $node->attr( 'content' );
			}
		}
		return $out;
	}

	/**
	 * Content attribute of every meta[property="$property"] (case-sensitive).
	 *
	 * @param string $property Property.
	 * @return array
	 */
	public function metaByProperty( string $property ): array {
		$out = array();
		foreach ( $this->select( array( 'meta' ) ) as $node ) {
			if ( $node->attr( 'property' ) === $property ) {
				$out[] = $node->attr( 'content' );
			}
		}
		return $out;
	}

	/**
	 * First content value of a list, with '' folded to null (cheerio `attr() || null`).
	 *
	 * @param array $values Values.
	 * @return string|null
	 */
	private static function firstOrNull( array $values ) {
		if ( 0 === count( $values ) ) {
			return null;
		}
		$first = $values[0];
		return null === $first || '' === $first ? null : $first;
	}

	/**
	 * Meta description (first occurrence) or null.
	 *
	 * @return string|null
	 */
	public function description() {
		return self::firstOrNull( $this->metaByName( 'description' ) );
	}

	/**
	 * Meta robots content (first occurrence) or null.
	 *
	 * @return string|null
	 */
	public function robotsMeta() {
		return self::firstOrNull( $this->metaByName( 'robots' ) );
	}

	/**
	 * Meta author content (first occurrence) or null.
	 *
	 * @return string|null
	 */
	public function authorMeta() {
		return self::firstOrNull( $this->metaByName( 'author' ) );
	}

	/**
	 * og:description (first occurrence) or null.
	 *
	 * @return string|null
	 */
	public function ogDescription() {
		return self::firstOrNull( $this->metaByProperty( 'og:description' ) );
	}

	/**
	 * og:type (first occurrence) or null.
	 *
	 * @return string|null
	 */
	public function ogType() {
		return self::firstOrNull( $this->metaByProperty( 'og:type' ) );
	}

	/**
	 * Viewport meta content or null.
	 *
	 * @return string|null
	 */
	public function viewport() {
		return self::firstOrNull( $this->metaByName( 'viewport' ) );
	}

	/**
	 * Canonical href (first link[rel=canonical]) or null.
	 *
	 * @return string|null
	 */
	public function canonical() {
		foreach ( $this->select( array( 'link' ) ) as $node ) {
			if ( 'canonical' === strtolower( (string) $node->attr( 'rel' ) ) ) {
				return $node->attrOrNull( 'href' );
			}
		}
		return null;
	}

	/**
	 * Parse JSON-LD blocks once.
	 *
	 * @return array { blocks: string[], parsed: mixed[], errors: array, firstRaw: string|null, firstParsed: mixed }
	 */
	private function jsonLd(): array {
		if ( null !== $this->jsonLd ) {
			return $this->jsonLd;
		}
		$blocks      = array();
		$parsed      = array();
		$errors      = array();
		$firstRaw    = null;
		$firstParsed = null;
		foreach ( $this->select( array( 'script' ) ) as $node ) {
			if ( 'application/ld+json' !== strtolower( (string) $node->attr( 'type' ) ) ) {
				continue;
			}
			$raw = $node->html();
			if ( '' === Str::trim( $raw ) ) {
				continue;
			}
			$index    = count( $blocks );
			$blocks[] = $raw;
			$decoded  = JsonLd::decode( $raw );
			if ( $decoded['ok'] ) {
				$parsed[] = $decoded['value'];
				if ( null === $firstRaw ) {
					$firstRaw = $raw;
				}
				if ( null === $firstParsed && Str::truthy( $decoded['value'] ) ) {
					$firstParsed = $decoded['value'];
				}
			} else {
				$errors[ $index ] = (string) $decoded['error'];
				if ( null === $firstRaw ) {
					$firstRaw = $raw;
				}
			}
		}
		$this->jsonLd = array(
			'blocks'      => $blocks,
			'parsed'      => $parsed,
			'errors'      => $errors,
			'firstRaw'    => $firstRaw,
			'firstParsed' => $firstParsed,
		);
		return $this->jsonLd;
	}

	/**
	 * Raw JSON-LD blocks (non-empty), document order.
	 *
	 * @return string[]
	 */
	public function jsonLdBlocks(): array {
		return $this->jsonLd()['blocks'];
	}

	/**
	 * Decoded JSON-LD blocks (successful parses only), document order.
	 *
	 * @return array
	 */
	public function jsonLdParsed(): array {
		return $this->jsonLd()['parsed'];
	}

	/**
	 * JSON-LD parse errors, keyed by block index.
	 *
	 * @return array
	 */
	public function jsonLdErrors(): array {
		return $this->jsonLd()['errors'];
	}

	/**
	 * Raw content of the first non-empty JSON-LD block (valid or not), or null.
	 *
	 * @return string|null
	 */
	public function jsonLdFirstRaw() {
		return $this->jsonLd()['firstRaw'];
	}

	/**
	 * First successfully parsed (truthy) JSON-LD value, or null.
	 *
	 * @return mixed
	 */
	public function jsonLdFirstParsed() {
		return $this->jsonLd()['firstParsed'];
	}

	/**
	 * Headings in document order.
	 *
	 * @return array List of [level, text].
	 */
	public function headings(): array {
		$out = array();
		foreach ( $this->select( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) ) as $node ) {
			$out[] = array( (int) substr( $node->name, 1 ), Str::trim( $node->text() ) );
		}
		return $out;
	}

	/**
	 * Images.
	 *
	 * @return array List of { src, hasAlt, alt }.
	 */
	public function images(): array {
		$out = array();
		foreach ( $this->select( array( 'img' ) ) as $node ) {
			$out[] = array(
				'src'    => $node->attr( 'src' ),
				'hasAlt' => $node->hasAttr( 'alt' ),
				'alt'    => $node->attr( 'alt' ),
			);
		}
		return $out;
	}

	/**
	 * Anchors.
	 *
	 * @return array List of { href, text, title, rel }.
	 */
	public function links(): array {
		$out = array();
		foreach ( $this->select( array( 'a' ) ) as $node ) {
			$out[] = array(
				'href'  => $node->attr( 'href' ),
				'text'  => Str::trim( $node->text() ),
				'title' => Str::trim( (string) $node->attr( 'title' ) ),
				'rel'   => $node->attr( 'rel' ),
			);
		}
		return $out;
	}

	/**
	 * datetime attribute of every time[datetime], document order.
	 *
	 * @return array
	 */
	public function timeElements(): array {
		$out = array();
		foreach ( $this->select( array( 'time' ) ) as $node ) {
			if ( $node->hasAttr( 'datetime' ) ) {
				$out[] = (string) $node->attr( 'datetime' );
			}
		}
		return $out;
	}

	/**
	 * Social profile links (htmlChecker socialLinks).
	 *
	 * @return array List of { url, platform }.
	 */
	public function socialProfileLinks(): array {
		$out  = array();
		$seen = array();
		foreach ( $this->select( array( 'a' ) ) as $node ) {
			if ( ! $node->hasAttr( 'href' ) ) {
				continue;
			}
			$href = (string) $node->attr( 'href' );
			if ( ! Str::startsWith( $href, 'http' ) ) {
				continue;
			}
			$parsed = Url::parse( $href );
			if ( null === $parsed ) {
				continue;
			}
			$hostname = $parsed['hostname'];
			$pathname = $parsed['pathname'];
			if ( preg_match( self::SHARE_PATH_RE, $pathname ) ) {
				continue;
			}
			$cleanUrl = $parsed['origin'] . $pathname;
			foreach ( self::SOCIAL_PROFILE_PATTERNS as $sp ) {
				if ( ( $hostname === $sp[0] || Str::endsWith( $hostname, '.' . $sp[0] ) ) && preg_match( $sp[1], $cleanUrl ) ) {
					if ( ! isset( $seen[ $cleanUrl ] ) ) {
						$seen[ $cleanUrl ] = true;
						$out[]             = array(
							'url'      => $cleanUrl,
							'platform' => $sp[0],
						);
					}
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Resource URLs considered for mixed content.
	 *
	 * @return array List of { tag, attr, url }.
	 */
	public function resourceUrls(): array {
		$out = array();
		foreach ( self::RESOURCE_ATTRS as $tag => $attr ) {
			foreach ( $this->select( array( $tag ) ) as $node ) {
				if ( $node->hasAttr( $attr ) ) {
					$out[] = array(
						'tag'  => $tag,
						'attr' => $attr,
						'url'  => (string) $node->attr( $attr ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * External scripts inside <head>.
	 *
	 * @return array List of { src, async, defer, type }.
	 */
	public function headScripts(): array {
		$out = array();
		foreach ( $this->select( array( 'script' ) ) as $node ) {
			if ( ! $node->inHead || ! $node->hasAttr( 'src' ) ) {
				continue;
			}
			$out[] = array(
				'src'   => (string) $node->attr( 'src' ),
				'async' => $node->hasAttr( 'async' ),
				'defer' => $node->hasAttr( 'defer' ),
				'type'  => $node->attr( 'type' ),
			);
		}
		return $out;
	}

	/**
	 * Stylesheet links inside <head>.
	 *
	 * @return array List of { href, media }.
	 */
	public function headStylesheets(): array {
		$out = array();
		foreach ( $this->select( array( 'link' ) ) as $node ) {
			if ( ! $node->inHead || 'stylesheet' !== strtolower( (string) $node->attr( 'rel' ) ) ) {
				continue;
			}
			$out[] = array(
				'href'  => $node->attr( 'href' ),
				'media' => $node->attr( 'media' ),
			);
		}
		return $out;
	}

	/**
	 * Number of inline (src-less) scripts.
	 *
	 * @return int
	 */
	public function inlineScriptCount(): int {
		$count = 0;
		foreach ( $this->select( array( 'script' ) ) as $node ) {
			if ( ! $node->hasAttr( 'src' ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * html[lang] or null.
	 *
	 * @return string|null
	 */
	public function lang() {
		$html = $this->select( array( 'html' ) );
		if ( 0 === count( $html ) ) {
			return null;
		}
		return $html[0]->attrOrNull( 'lang' );
	}

	/**
	 * Visible word count of the body (script/style/noscript/iframe/svg/template/nav/footer removed).
	 *
	 * @return int
	 */
	public function wordCount(): int {
		return Str::wordCount( $this->backend->bodyText( self::WORD_COUNT_EXCLUDE ) );
	}

	/**
	 * Occurrence counts used by the duplicate-meta check.
	 *
	 * @return array { title, description, robots }
	 */
	public function counts(): array {
		return array(
			'title'       => count( $this->select( array( 'title' ) ) ),
			'description' => count( $this->metaByName( 'description' ) ),
			'robots'      => count( $this->metaByName( 'robots' ) ),
		);
	}

	/**
	 * Whether the page has byline markup: [class*="author"], [itemprop="author"], [rel="author"].
	 *
	 * @return bool
	 */
	public function hasBylineMarkup(): bool {
		foreach ( $this->select( array( '*' ) ) as $node ) {
			$class = $node->attr( 'class' );
			if ( null !== $class && Str::contains( $class, 'author' ) ) {
				return true;
			}
			if ( 'author' === $node->attr( 'itemprop' ) ) {
				return true;
			}
			$rel = $node->attr( 'rel' );
			if ( null !== $rel && 'author' === strtolower( $rel ) ) {
				return true;
			}
		}
		return false;
	}
}
