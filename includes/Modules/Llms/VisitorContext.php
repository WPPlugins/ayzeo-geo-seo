<?php
/**
 * Runs code the way an anonymous visitor would see the site.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugins that hide posts from queries decide by the current user, by
 * cookies and by whether the request is an admin request. While the callback
 * runs there is no current user, no cookie and no admin screen, the default
 * language is active, and WordPress HTTP requests are refused. Everything is
 * restored afterwards, also when the callback throws. A call inside another
 * one changes nothing. This is for choosing posts only: access control that
 * runs in the template never acts here, so page text always comes from Probe.
 */
final class VisitorContext {

	/**
	 * Number of running calls.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Runs a callback.
	 *
	 * @param callable $callback Callback.
	 * @return mixed Its result.
	 */
	public static function run( $callback ) {
		if ( self::$depth > 0 ) {
			return call_user_func( $callback );
		}
		++self::$depth;
		$user    = (int) get_current_user_id();
		$cookies = $_COOKIE;
		$screen  = isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : null;

		try {
			wp_set_current_user( 0 );
			$_COOKIE = array();
			if ( class_exists( '\WP_Screen' ) ) {
				// The "front" screen makes is_admin() false inside admin-ajax.php.
				$GLOBALS['current_screen'] = \WP_Screen::get( 'front' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
			}
			$switched = switch_to_locale( get_locale() );
			Languages::use_default( true );
			add_filter( 'pre_http_request', array( __CLASS__, 'refuse_http' ), 99999 );
			return call_user_func( $callback );
		} finally {
			remove_filter( 'pre_http_request', array( __CLASS__, 'refuse_http' ), 99999 );
			Languages::use_default( false );
			if ( ! empty( $switched ) ) {
				restore_previous_locale();
			}
			$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- puts the original value back.
			$_COOKIE                   = $cookies;
			wp_set_current_user( $user );
			--self::$depth;
		}
	}

	/**
	 * Answer for HTTP requests a filter tries to send meanwhile.
	 *
	 * @return \WP_Error
	 */
	public static function refuse_http() {
		return new \WP_Error( 'ayzeo_llms_no_http', 'No HTTP requests while posts are selected.' );
	}
}
