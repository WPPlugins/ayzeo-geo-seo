<?php
/**
 * Minimal markdown to HTML fallback.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Used only when the browser did not send pre-rendered HTML (marked.js is
 * the primary renderer). Handles headings, emphasis, links, lists and
 * paragraphs.
 */
final class Markdown {

	/**
	 * Converts markdown to HTML.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	public static function to_html( $markdown ) {
		$html = (string) $markdown;

		$html = preg_replace( '/^### (.+)$/m', '<h3>$1</h3>', $html );
		$html = preg_replace( '/^## (.+)$/m', '<h2>$1</h2>', $html );
		$html = preg_replace( '/^# (.+)$/m', '<h1>$1</h1>', $html );

		$html = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html );
		$html = preg_replace( '/(?<!\*)\*(?!\*)(.+?)\*/', '<em>$1</em>', $html );

		$html = preg_replace( '/\[(.+?)\]\((https?:\/\/[^\s)]+)\)/', '<a href="$2">$1</a>', $html );

		$html = preg_replace( '/^[-*] (.+)$/m', '<li>$1</li>', $html );
		$html = preg_replace( '/((?:<li>.*<\/li>\n?)+)/', "<ul>\n$1</ul>\n", $html );

		$blocks = preg_split( '/\n{2,}/', trim( $html ) );
		$out    = array();
		foreach ( $blocks as $block ) {
			$block = trim( $block );
			if ( '' === $block ) {
				continue;
			}
			if ( preg_match( '/^<(h[1-6]|ul|ol|p|blockquote|pre|table)/i', $block ) ) {
				$out[] = $block;
			} else {
				$out[] = '<p>' . nl2br( $block ) . '</p>';
			}
		}

		return wp_kses_post( implode( "\n", $out ) );
	}
}
