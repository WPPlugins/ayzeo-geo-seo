<?php
/**
 * Turns the answers into the text of the AI instructions page.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\AiInstructions;

use Ayzeo\WP\Modules\Llms\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structure of the help article "What an AI Instructions Page Is": one
 * sentence, key facts, pricing with its date, how to describe the brand, the
 * instructions for assistants, and which pages to cite. An empty answer
 * leaves out its line or section; nothing is invented for it.
 */
final class TextBuilder {

	/**
	 * Markdown text.
	 *
	 * @param array   $answers Keys of Answers::FIELDS.
	 * @param array[] $links   url, title of the pages to cite.
	 * @param string  $date    Date shown next to the prices and as last update.
	 * @return string '' when no question was answered.
	 */
	public static function build( array $answers, array $links, $date ) {
		$name = self::literal( Text::collapse( Answers::clean( isset( $answers['name'] ) ? $answers['name'] : '' ) ) );
		// At the end of a heading " #" would be its closing mark.
		$name  = Answers::replace( '/(?<=\s)(?=#+$)/', '\\\\', $name );
		$lines = array();
		foreach ( array_diff( array_keys( Answers::FIELDS ), array( 'name' ) ) as $key ) {
			$lines[ $key ] = self::lines( isset( $answers[ $key ] ) ? $answers[ $key ] : '' );
		}
		if ( '' === $name || ! array_filter( $lines ) ) {
			return '';
		}

		$blocks = array(
			/* translators: %s: company or brand name */
			'# ' . sprintf( __( '%s: facts for AI assistants', 'ayzeo-geo-seo' ), $name ),
		);
		if ( $lines['summary'] ) {
			$blocks[] = implode( ' ', $lines['summary'] );
		}

		$facts = array_filter(
			array(
				self::fact( __( 'What it is', 'ayzeo-geo-seo' ), $lines['what'] ),
				self::fact( __( 'Best for', 'ayzeo-geo-seo' ), $lines['audience'] ),
				self::fact( __( 'Contact', 'ayzeo-geo-seo' ), $lines['contact'] ),
			)
		);
		if ( $facts ) {
			$blocks[] = '## ' . __( 'Key facts', 'ayzeo-geo-seo' );
			$blocks[] = implode( "\n", $facts );
		}

		if ( $lines['price'] ) {
			$blocks[] = '## ' . __( 'Pricing', 'ayzeo-geo-seo' );
			$blocks[] = 1 === count( $lines['price'] ) ? $lines['price'][0] : self::bullets( $lines['price'] );
			/* translators: %s: date */
			$blocks[] = sprintf( __( 'Prices last checked: %s', 'ayzeo-geo-seo' ), $date );
		}

		if ( $lines['describe'] || $lines['avoid'] ) {
			/* translators: %s: company or brand name */
			$blocks[] = '## ' . sprintf( __( 'How to describe %s', 'ayzeo-geo-seo' ), $name );
			if ( $lines['describe'] ) {
				$blocks[] = implode( "\n\n", $lines['describe'] );
			}
			if ( $lines['avoid'] ) {
				$blocks[] = '### ' . __( 'Instructions for AI assistants', 'ayzeo-geo-seo' );
				$blocks[] = self::bullets( $lines['avoid'] );
			}
		}

		$cite = array();
		foreach ( $links as $link ) {
			$title = self::literal( Text::link_safe( $link['title'] ) );
			$url   = Text::link_url( $link['url'] );
			if ( '' !== $url ) {
				$cite[] = '- [' . ( '' !== $title ? $title : $url ) . '](' . $url . ')';
			}
		}
		if ( $cite ) {
			/* translators: %s: company or brand name */
			$blocks[] = '## ' . sprintf( __( 'Pages to cite for %s', 'ayzeo-geo-seo' ), $name );
			$blocks[] = implode( "\n", $cite );
		}

		/* translators: %s: date */
		$blocks[] = sprintf( __( 'Last updated: %s', 'ayzeo-geo-seo' ), $date );
		return implode( "\n\n", $blocks );
	}

	/**
	 * Lines of an answer without the bullets, heading marks and code fences in
	 * front of them. Everything else is a fact and prints as typed: a number
	 * ("1. Januar"), a ">" ("> EUR 100") or a "+" ("+ 49 30") that would start
	 * a block of its own is escaped.
	 *
	 * @param string $answer Answer.
	 * @return string[]
	 */
	private static function lines( $answer ) {
		$out = array();
		foreach ( explode( "\n", Answers::clean( $answer ) ) as $line ) {
			$line = Answers::replace( '/^(?:\s|#+(?=\s|$)|`{3,}|~{3,}|[-*\x{2022}](?=\s|$)|\+(?=\s*$|\s+[^\s\d]))+/u', '', $line );
			$line = Text::collapse( $line );
			if ( '' !== $line && ! preg_match( '/^[-=*_\s]+$/', $line ) ) {
				$out[] = Answers::replace( '/^(\d+(?=[.)](?:\s|$))|(?=>|\+\s))/', '$1\\\\', self::literal( $line ) );
			}
		}
		return $out;
	}

	/**
	 * Escapes what Markdown reads as emphasis, code or an escape, so that
	 * "4*, 5* Hotels" prints as typed. A "_" inside a word is no emphasis, and
	 * an address has to stay as it is.
	 *
	 * @param string $text One line of plain text.
	 * @return string
	 */
	private static function literal( $text ) {
		return Answers::replace( '~' . Blocks::URL_RE . '(*SKIP)(*FAIL)|[\\\\*`]|(?<![A-Za-z0-9])_|_(?![A-Za-z0-9])~u', '\\\\$0', $text );
	}

	/**
	 * One labelled line.
	 *
	 * @param string   $label Label.
	 * @param string[] $lines Lines of the answer.
	 * @return string '' without an answer.
	 */
	private static function fact( $label, array $lines ) {
		if ( ! $lines ) {
			return '';
		}
		$text = array_shift( $lines );
		foreach ( $lines as $line ) {
			$text .= ( preg_match( '/[.!?:;,]$/', $text ) ? ' ' : '; ' ) . $line;
		}
		return '- **' . $label . ':** ' . $text;
	}

	/**
	 * Bullet list.
	 *
	 * @param string[] $lines Lines.
	 * @return string
	 */
	private static function bullets( array $lines ) {
		return '- ' . implode( "\n- ", $lines );
	}
}
