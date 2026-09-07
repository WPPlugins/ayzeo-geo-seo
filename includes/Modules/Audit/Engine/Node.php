<?php
/**
 * Backend-independent element handle.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * A parsed element: lowercase tag name, lowercase attribute map, head membership
 * and lazily computed text / raw inner content.
 */
final class Node {

	/**
	 * Tag name (lowercase).
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Attributes (lowercase names => decoded string values; boolean attributes => '').
	 *
	 * @var array
	 */
	public $attrs;

	/**
	 * Whether the element sits inside <head>.
	 *
	 * @var bool
	 */
	public $inHead;

	/**
	 * Text provider.
	 *
	 * @var callable
	 */
	private $textFn;

	/**
	 * Raw inner content provider.
	 *
	 * @var callable
	 */
	private $htmlFn;

	/**
	 * Cached text.
	 *
	 * @var string|null
	 */
	private $text = null;

	/**
	 * Cached raw inner content.
	 *
	 * @var string|null
	 */
	private $html = null;

	/**
	 * Constructor.
	 *
	 * @param string   $name   Tag name.
	 * @param array    $attrs  Attributes.
	 * @param bool     $inHead In head.
	 * @param callable $textFn Returns the text content.
	 * @param callable $htmlFn Returns the raw inner content.
	 */
	public function __construct( string $name, array $attrs, bool $inHead, callable $textFn, callable $htmlFn ) {
		$this->name   = $name;
		$this->attrs  = $attrs;
		$this->inHead = $inHead;
		$this->textFn = $textFn;
		$this->htmlFn = $htmlFn;
	}

	/**
	 * Whether the attribute is present.
	 *
	 * @param string $name Attribute (lowercase).
	 * @return bool
	 */
	public function hasAttr( string $name ): bool {
		return array_key_exists( $name, $this->attrs );
	}

	/**
	 * Attribute value or null when absent.
	 *
	 * @param string $name Attribute (lowercase).
	 * @return string|null
	 */
	public function attr( string $name ) {
		return array_key_exists( $name, $this->attrs ) ? $this->attrs[ $name ] : null;
	}

	/**
	 * Attribute value, or null when absent OR empty (cheerio `attr(x) || null`).
	 *
	 * @param string $name Attribute (lowercase).
	 * @return string|null
	 */
	public function attrOrNull( string $name ) {
		$value = $this->attr( $name );
		return null === $value || '' === $value ? null : $value;
	}

	/**
	 * Text content (descendants included, entities decoded).
	 *
	 * @return string
	 */
	public function text(): string {
		if ( null === $this->text ) {
			$this->text = (string) call_user_func( $this->textFn );
		}
		return $this->text;
	}

	/**
	 * Raw inner content (used for JSON-LD scripts).
	 *
	 * @return string
	 */
	public function html(): string {
		if ( null === $this->html ) {
			$this->html = (string) call_user_func( $this->htmlFn );
		}
		return $this->html;
	}
}
