<?php
/**
 * One-line descriptions of the listed pages.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * For a page that was fetched: the description it prints, else a stored one
 * the page shows as well, else the first sentence of its main text. A page can
 * answer everybody with "please log in", so nothing that is only stored gets
 * into an automatic file. Only the draft, which a person checks, lists pages
 * that gave no answer: with the meta description of the SEO plugin, else the
 * excerpt the author wrote.
 */
final class Descriptions {

	/**
	 * Description of an entry of the draft whose page gave no answer.
	 *
	 * @param array $entry ContentSelector entry.
	 * @return string
	 */
	public static function for_draft( array $entry ) {
		return $entry['post_id'] > 0 ? Text::truncate( self::stored( (int) $entry['post_id'] ) ) : '';
	}

	/**
	 * Description of a page that was fetched.
	 *
	 * @param array        $entry ContentSelector entry.
	 * @param PageDocument $page  Answer of the page.
	 * @param string|null  $text  Main text when it was read already.
	 * @return string
	 */
	public static function from_page( array $entry, PageDocument $page, $text = null ) {
		$description = $page->description();
		if ( '' === $description && $entry['post_id'] > 0 ) {
			$stored      = self::stored( (int) $entry['post_id'] );
			$description = $page->mentions( $stored ) ? $stored : '';
		}
		if ( '' === $description && $entry['has_text'] ) {
			$description = Text::lead( null === $text ? $page->text() : $text );
		}
		return Text::truncate( $description );
	}

	/**
	 * Title of a page that was fetched: the stored one when the page shows
	 * it, else the one the page gives itself, else its address. The entry of
	 * a home page that lists posts carries the site name.
	 *
	 * @param array        $entry ContentSelector entry.
	 * @param PageDocument $page  Answer of the page.
	 * @return string
	 */
	public static function title( array $entry, PageDocument $page ) {
		if ( 0 === (int) $entry['post_id'] || $page->mentions( $entry['title'] ) ) {
			return $entry['title'];
		}
		$title = $page->title( Text::line( get_bloginfo( 'name' ) ) );
		return '' !== $title ? $title : $entry['url'];
	}

	/**
	 * Description the owner wrote.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function stored( $post_id ) {
		$text = Text::line( Adapters::detect()->get_meta_description( $post_id ) );
		if ( '' !== $text && ! self::has_variables( $text ) ) {
			return $text;
		}
		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? Text::line( $post->post_excerpt ) : '';
	}

	/**
	 * Whether a stored description still holds template variables: Yoast
	 * %%excerpt%%, Rank Math %excerpt%, AIOSEO #post_excerpt.
	 *
	 * @param string $text Description.
	 * @return bool
	 */
	private static function has_variables( $text ) {
		return (bool) preg_match( '/%%?[a-z_]+(?:\([^)]*\))?%%?|(?:^|\s)#(?:post|site|page|author|taxonomy|category|current|custom|separator|tagline)[a-z_]*/i', $text );
	}
}
