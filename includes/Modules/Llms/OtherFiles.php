<?php
/**
 * Other plugins that answer /llms.txt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast SEO and All in One SEO write a real llms.txt into the root folder,
 * which the web server delivers before WordPress starts. Rank Math serves
 * the address through WordPress, others can do so too. Option names from the plugins' sources
 * (December 2026); every read is guarded, so this is best effort.
 */
final class OtherFiles {

	/**
	 * Notices for the tab.
	 *
	 * @param bool        $has_content  Whether this module serves an llms.txt.
	 * @param bool        $publish_full Whether llms-full.txt is published.
	 * @param string|null $root         Root folder (tests), null for the folder of WordPress and the one of the site address.
	 * @return string[] Plain sentences.
	 */
	public static function notices( $has_content, $publish_full, $root = null ) {
		$roots = null === $root ? self::roots() : array( $root );

		$notices = array();
		$writer  = self::writer();
		if ( self::file_exists( $roots, 'llms.txt' ) ) {
			$notices[] = '' !== $writer
				/* translators: %s: plugin name */
				? sprintf( __( 'There is a file named llms.txt in the root folder of your site, and the llms.txt feature of %s is on. Visitors most likely get that file, not the one from this tab. Switch the feature off there and delete the file to use this one.', 'ayzeo-geo-seo' ), $writer )
				: __( 'There is a file named llms.txt in the root folder of your site. Visitors most likely get that file, not the one from this tab. Delete it to use this one.', 'ayzeo-geo-seo' );
		} elseif ( '' !== $writer ) {
			/* translators: %s: plugin name */
			$notices[] = sprintf( __( 'The llms.txt feature of %s is on. It writes a file into the root folder of your site, and visitors then get that file instead of the one from this tab. Switch it off there to use this one.', 'ayzeo-geo-seo' ), $writer );
		} elseif ( self::has_rank_math() ) {
			$notices[] = $has_content
				? __( 'The llms.txt module of Rank Math is on as well. Visitors most likely get the file from this tab. Switch the module off in Rank Math so that only one plugin answers.', 'ayzeo-geo-seo' )
				: __( 'The llms.txt module of Rank Math is on. Visitors get its file as long as the editor here is empty.', 'ayzeo-geo-seo' );
		} elseif ( $has_content && self::is_taken( 'llms.txt', LlmsModule::QUERY_VAR ) ) {
			$notices[] = self::taken( '/llms.txt' );
		}
		if ( $publish_full && self::file_exists( $roots, 'llms-full.txt' ) ) {
			$notices[] = __( 'There is a file named llms-full.txt in the root folder of your site. Visitors most likely get that file, not the one built here. Delete it to use this one.', 'ayzeo-geo-seo' );
		} elseif ( $publish_full && self::is_taken( 'llms-full.txt', LlmsModule::FULL_QUERY_VAR ) ) {
			$notices[] = self::taken( '/llms-full.txt' );
		}
		return $notices;
	}

	/**
	 * Folders the web server can deliver a file from: the one of WordPress
	 * and, when WordPress has its own folder, the one of the site address.
	 *
	 * @return string[]
	 */
	private static function roots() {
		return array_unique( array_filter( array( ABSPATH, function_exists( 'get_home_path' ) ? (string) get_home_path() : '' ) ) );
	}

	/**
	 * Whether a file is in one of the folders.
	 *
	 * @param string[] $roots Folders.
	 * @param string   $name  File name.
	 * @return bool
	 */
	private static function file_exists( array $roots, $name ) {
		foreach ( $roots as $root ) {
			if ( file_exists( trailingslashit( $root ) . $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the first rewrite rule made for an address belongs to another
	 * plugin.
	 *
	 * @param string $path Address without the leading slash.
	 * @param string $ours Query var of this module.
	 * @return bool
	 */
	private static function is_taken( $path, $ours ) {
		foreach ( (array) get_option( 'rewrite_rules', array() ) as $rule => $target ) {
			if ( false !== stripos( (string) $rule, 'llms' ) && @preg_match( '#^' . $rule . '#', $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a rule of another plugin can be no valid expression.
				return false === strpos( (string) $target, $ours . '=' );
			}
		}
		return false;
	}

	/**
	 * Notice for an address another plugin answers.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	private static function taken( $address ) {
		/* translators: %s: address, for example /llms-full.txt */
		return sprintf( __( 'Another plugin answers the address %s, so visitors get its text, not the file from this tab. Switch that feature off in the other plugin to use this one.', 'ayzeo-geo-seo' ), $address );
	}

	/**
	 * Active plugin whose llms.txt feature writes a file.
	 *
	 * @return string Name, '' when none.
	 */
	private static function writer() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			$options = get_option( 'wpseo', array() );
			if ( is_array( $options ) && ! empty( $options['enable_llms_txt'] ) ) {
				return 'Yoast SEO';
			}
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
			if ( ! empty( $options['sitemap']['llms']['enable'] ) ) {
				return 'All in One SEO';
			}
		}
		return '';
	}

	/**
	 * Whether the llms.txt module of Rank Math is on.
	 *
	 * @return bool
	 */
	private static function has_rank_math() {
		return defined( 'RANK_MATH_VERSION' ) && in_array( 'llms-txt', (array) get_option( 'rank_math_modules', array() ), true );
	}
}
