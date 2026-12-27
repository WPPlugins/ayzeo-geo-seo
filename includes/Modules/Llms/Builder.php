<?php
/**
 * Writes llms.txt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format of https://llmstxt.org/: a level one title, the summary as a
 * blockquote, then level two sections that each hold a list of links with
 * notes.
 */
final class Builder {

	/**
	 * Heading of the section for secondary links. Kept in English: it is a
	 * convention of the llms.txt proposal that some tools look for.
	 */
	const OPTIONAL_HEADING = 'Optional';

	/**
	 * File text. Every text comes in as plain text (Text::line()).
	 *
	 * @param string   $name      Site name.
	 * @param string   $summary   Summary.
	 * @param array[]  $entries   Entries with url, title, type, main and description.
	 * @param callable $group     Returns the heading for a post type.
	 * @param array    $secondary Links of the Optional section: url, title, description.
	 * @return string
	 */
	public static function build( $name, $summary, array $entries, $group, array $secondary = array() ) {
		$groups = array();
		foreach ( $entries as $entry ) {
			// The home page and the AI instructions page lead the file whatever their type is.
			$heading              = (string) call_user_func( $group, ! empty( $entry['main'] ) ? 'page' : $entry['type'] );
			$groups[ $heading ][] = self::link( $entry );
		}
		foreach ( $secondary as $entry ) {
			$groups[ self::OPTIONAL_HEADING ][] = self::link( $entry );
		}

		$text = self::head( $name, $summary );
		foreach ( $groups as $heading => $lines ) {
			$text .= "\n\n## " . Text::link_safe( (string) $heading ) . "\n\n" . implode( "\n", $lines );
		}
		return $text;
	}

	/**
	 * Title line and summary, shared with llms-full.txt.
	 *
	 * @param string $name    Site name.
	 * @param string $summary Summary.
	 * @return string
	 */
	public static function head( $name, $summary ) {
		return '# ' . Text::collapse( $name ) . "\n\n> " . Text::collapse( $summary );
	}

	/**
	 * One link line.
	 *
	 * @param array $entry url, title, description.
	 * @return string
	 */
	public static function link( array $entry ) {
		$description = isset( $entry['description'] ) ? Text::link_safe( $entry['description'] ) : '';
		return '- [' . Text::link_safe( $entry['title'] ) . '](' . Text::link_url( $entry['url'] ) . ')' . ( '' !== $description ? ': ' . $description : '' );
	}
}
