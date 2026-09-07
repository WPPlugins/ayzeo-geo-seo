<?php
/**
 * The block to paste into a physical robots.txt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Robots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When a physical robots.txt sits in the web root the web server answers
 * /robots.txt itself and the robots_txt filter never runs, so the helper
 * shows the exact block to paste plus the file path instead of filtering.
 */
final class PasteBlock {

	/**
	 * Path of the physical file.
	 *
	 * @return string
	 */
	public static function path() {
		return ABSPATH . 'robots.txt';
	}

	/**
	 * Whether a physical robots.txt exists.
	 *
	 * @return bool
	 */
	public static function is_needed() {
		return file_exists( self::path() );
	}

	/**
	 * The block to paste, with the comment marker.
	 *
	 * @param string[] $allowed Allowed tokens.
	 * @param string[] $blocked Blocked tokens.
	 * @return string
	 */
	public static function render( array $allowed, array $blocked = array() ) {
		return RobotsTxtFilter::block( $allowed, $blocked, true );
	}

	/**
	 * Which groups the physical file still lacks.
	 *
	 * @param string   $content Physical file content.
	 * @param string[] $allowed Allowed tokens.
	 * @param string[] $blocked Blocked tokens.
	 * @return string Missing groups only, empty when the file already covers every bot.
	 */
	public static function missing( $content, array $allowed, array $blocked = array() ) {
		$content = (string) $content;
		$patched = RobotsTxtFilter::apply( $content, $allowed, $blocked );
		if ( $patched === $content ) {
			return '';
		}
		$added = substr( $patched, strlen( $content ) );
		return ltrim( $added, "\n" );
	}
}
