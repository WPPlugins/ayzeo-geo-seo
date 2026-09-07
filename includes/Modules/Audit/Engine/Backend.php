<?php
/**
 * Parser backend contract.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Minimal element access that both the DOM and the regex backend provide.
 */
interface Backend {

	/**
	 * Elements with any of the given tag names, in document order ('*' = all).
	 *
	 * @param array $tagNames Lowercase tag names.
	 * @return Node[]
	 */
	public function select( array $tagNames ): array;

	/**
	 * Text of <body> (whole document when there is none) without the given elements.
	 *
	 * @param array $excludeTags Lowercase tag names to drop with their content.
	 * @return string
	 */
	public function bodyText( array $excludeTags ): string;

	/**
	 * Whether this is the reduced (regex) backend.
	 *
	 * @return bool
	 */
	public function isReduced(): bool;
}
