<?php
/**
 * Default language of a multilingual site.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The generated files list the default language of WPML and Polylang sites.
 */
final class Languages {

	/**
	 * Whether WPML or Polylang is active.
	 *
	 * @return bool
	 */
	public static function is_multilingual() {
		return self::has_wpml() || self::has_polylang();
	}

	/**
	 * Whether a post is in the default language. Posts of types that are not
	 * translated have no language and count.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_default( \WP_Post $post ) {
		$default = self::default_code();
		if ( '' === $default ) {
			return true;
		}
		if ( self::has_polylang() ) {
			$code = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( (int) $post->ID ) : '';
		} else {
			$code = apply_filters(
				'wpml_element_language_code', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
				null,
				array(
					'element_id'   => (int) $post->ID,
					'element_type' => $post->post_type,
				)
			);
		}
		return ! is_string( $code ) || '' === $code || $code === $default;
	}

	/**
	 * Extra query arguments that keep a post query in the default language.
	 *
	 * @return array
	 */
	public static function query_args() {
		$default = self::has_polylang() ? self::default_code() : '';
		return '' === $default ? array() : array( 'lang' => $default );
	}

	/**
	 * Switches WPML to the default language, or back.
	 *
	 * @param bool $on Switch to the default (true) or restore (false).
	 * @return void
	 */
	public static function use_default( $on ) {
		if ( self::has_wpml() && ! self::has_polylang() ) {
			do_action( 'wpml_switch_language', $on ? self::default_code() : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		}
	}

	/**
	 * Address of the home page in the default language. With a language in
	 * every address the bare one only redirects.
	 *
	 * @return string
	 */
	public static function home_url() {
		$url = '';
		if ( self::has_polylang() ) {
			$url = function_exists( 'pll_home_url' ) ? pll_home_url( self::default_code() ) : '';
		} elseif ( self::has_wpml() ) {
			$url = apply_filters( 'wpml_home_url', home_url( '/' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		}
		return is_string( $url ) && '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * Default language code, '' when unknown.
	 *
	 * @return string
	 */
	private static function default_code() {
		$code = '';
		if ( self::has_polylang() ) {
			$code = pll_default_language();
		} elseif ( self::has_wpml() ) {
			$code = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
		}
		return is_string( $code ) ? $code : '';
	}

	/**
	 * Polylang.
	 *
	 * @return bool
	 */
	private static function has_polylang() {
		return function_exists( 'pll_default_language' );
	}

	/**
	 * WPML.
	 *
	 * @return bool
	 */
	private static function has_wpml() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}
}
