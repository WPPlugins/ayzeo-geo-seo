<?php
/**
 * The site's own robots.txt as crawlers see it.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the physical ABSPATH/robots.txt when one exists (the web server
 * serves it and WordPress never sees the request), otherwise rebuilds the
 * virtual file the way do_robots() does (WordPress 7.1: bool blog_public and
 * admin_url() paths), including every robots_txt filter, without sending
 * headers or echoing.
 */
final class SiteRobots {

	/**
	 * Absolute path of a physical robots.txt.
	 *
	 * @return string
	 */
	public static function physical_path() {
		return ABSPATH . 'robots.txt';
	}

	/**
	 * Whether a physical robots.txt exists in the web root.
	 *
	 * @return bool
	 */
	public static function is_physical() {
		return is_readable( self::physical_path() );
	}

	/**
	 * Current robots.txt content.
	 *
	 * @return string
	 */
	public static function content() {
		if ( self::is_physical() ) {
			$body = file_get_contents( self::physical_path() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in the web root.
			return is_string( $body ) ? $body : '';
		}
		return self::virtual();
	}

	/**
	 * The virtual robots.txt: core defaults plus the robots_txt filter.
	 *
	 * @return string
	 */
	public static function virtual() {
		$public  = (bool) get_option( 'blog_public' );
		$output  = "User-agent: *\n";
		$output .= 'Disallow: ' . wp_parse_url( admin_url(), PHP_URL_PATH ) . "\n";
		$output .= 'Allow: ' . wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH ) . "\n";

		/** This filter is documented in wp-includes/functions.php */
		$filtered = apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		return is_string( $filtered ) ? $filtered : $output;
	}
}
