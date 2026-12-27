<?php
/**
 * Writes llms-full.txt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One section per page (title, URL, main text) within two limits: characters
 * per page and bytes for the file.
 */
final class FullBuilder {

	const MAX_PAGE_CHARS = 20000;
	const MAX_BYTES      = 1000000;

	/**
	 * Bytes kept free for the closing note.
	 */
	const NOTE_RESERVE = 500;

	/**
	 * Characters under which a page counts as having little text.
	 */
	const THIN = 100;

	/**
	 * Size limit of the file.
	 *
	 * @return int
	 */
	public static function max_bytes() {
		/**
		 * Filters the size limit of llms-full.txt.
		 *
		 * @param int $bytes Default 1000000.
		 */
		return max( 2000, (int) apply_filters( 'ayzeo_llms_full_max_bytes', self::MAX_BYTES ) );
	}

	/**
	 * One page. Its title is the heading of the section, so the text does not
	 * begin with it again.
	 *
	 * @param array  $entry Entry.
	 * @param string $body  Text.
	 * @return string
	 */
	public static function section( array $entry, $body ) {
		/**
		 * Filters the characters of one page kept in llms-full.txt.
		 *
		 * @param int $chars Default 20000.
		 */
		$max     = max( 200, (int) apply_filters( 'ayzeo_llms_full_page_chars', self::MAX_PAGE_CHARS ) );
		$section = '## ' . Text::link_safe( $entry['title'] ) . "\n\nURL: " . Text::link_url( $entry['url'] ) . "\n\n";
		$body    = trim( self::without_title( $body, $entry['title'] ) );
		if ( '' === $body ) {
			return $section;
		}
		if ( mb_strlen( $body ) > $max ) {
			$cut  = mb_substr( $body, 0, $max );
			$word = (string) preg_replace( '/\s+\S*$/u', '', $cut );
			$body = mb_strlen( $word ) >= (int) ( $max / 2 ) ? $word : $cut;
			if ( 1 === preg_match_all( '/^```/m', $body ) % 2 ) {
				$body .= "\n```";
			}
			$body .= "\n\n" . __( '(shortened)', 'ayzeo-geo-seo' );
		}
		return $section . $body . "\n\n";
	}

	/**
	 * Takes the first heading off a text when it is the title of the page.
	 *
	 * @param string $body  HtmlToText output.
	 * @param string $title Title.
	 * @return string
	 */
	private static function without_title( $body, $title ) {
		$blocks = explode( "\n\n", (string) $body );
		foreach ( $blocks as $index => $block ) {
			if ( 0 === strpos( $block, '```' ) ) {
				break; // A line of code can begin with "#" as well.
			}
			if ( ! preg_match( '/^#{3,6} (.+)$/s', $block, $match ) ) {
				continue;
			}
			$heading = Text::words( (string) preg_replace( '/\[([^\]]*)\]\([^)]*\)/', '$1', $match[1] ) );
			if ( '' !== $heading && Text::words( $title ) === $heading ) {
				unset( $blocks[ $index ] );
			}
			break;
		}
		return implode( "\n\n", $blocks );
	}

	/**
	 * Puts the document together.
	 *
	 * @param string  $head    Title and summary (Builder::head()).
	 * @param array[] $entries Entries with section (null when the size limit was reached before) and thin.
	 * @return array head, sections (post id => text), urls (post id => URL), foot, thin
	 */
	public static function assemble( $head, array $entries ) {
		$document = array(
			'head'     => $head . "\n\n",
			'sections' => array(),
			'urls'     => array(),
			'foot'     => '',
			'thin'     => 0,
		);
		$bytes    = strlen( $document['head'] );
		$room     = self::max_bytes() - self::NOTE_RESERVE;
		$left_out = 0;
		foreach ( $entries as $entry ) {
			if ( $left_out > 0 || ! isset( $entry['section'] ) || $bytes + strlen( $entry['section'] ) > $room ) {
				++$left_out;
				continue;
			}
			$document['sections'][ (int) $entry['post_id'] ] = $entry['section'];
			$document['urls'][ (int) $entry['post_id'] ]     = $entry['url'];

			$document['thin'] += empty( $entry['thin'] ) ? 0 : 1;
			$bytes            += strlen( $entry['section'] );
		}
		if ( $left_out > 0 ) {
			$document['foot'] = '---' . "\n\n" . sprintf(
				/* translators: %d: number of pages */
				_n( 'This file reached its limit. %d more page is not included.', 'This file reached its limit. %d more pages are not included.', $left_out, 'ayzeo-geo-seo' ),
				$left_out
			) . "\n";
		}
		return $document;
	}
}
