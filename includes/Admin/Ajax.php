<?php
/**
 * AJAX action registry.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

use Ayzeo\WP\Api\Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers wp_ajax_* handlers with the mandatory order: nonce check,
 * capability check, then the handler. Handlers receive a Request and return
 * an array that becomes wp_send_json_success() data, or throw AjaxError.
 *
 * Usage:
 *   Ajax::register( 'ayzeo_do_thing', function ( Request $request ) {
 *       $value = $request->text( 'value' );
 *       if ( '' === $value ) {
 *           throw new AjaxError( esc_html__( 'Value is required.', 'ayzeo-geo-seo' ) );
 *       }
 *       return array( 'message' => __( 'Done.', 'ayzeo-geo-seo' ) );
 *   } );
 */
final class Ajax {

	/**
	 * Nonce action shared by every AJAX call; the value is window.ayzeoConfig.nonce.
	 */
	const NONCE_ACTION = 'ayzeo_nonce';

	/**
	 * Registers a handler.
	 *
	 * @param string        $action     Action name, must start with "ayzeo_".
	 * @param callable      $handler    function ( Request $request ): array.
	 * @param string|null   $capability Capability, defaults to the filtered plugin capability.
	 * @return void
	 */
	public static function register( $action, $handler, $capability = null ) {
		add_action(
			'wp_ajax_' . $action,
			function () use ( $handler, $capability ) {
				Ajax::dispatch( $handler, $capability );
			}
		);
	}

	/**
	 * Nonce value for the current user.
	 *
	 * @return string
	 */
	public static function nonce() {
		return wp_create_nonce( self::NONCE_ACTION );
	}

	/**
	 * Plugin capability.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability required for the plugin screens and actions.
		 *
		 * @param string $capability Default manage_options.
		 */
		return apply_filters( 'ayzeo_capability', 'manage_options' );
	}

	/**
	 * Sends an error built from a failed API response and exits.
	 *
	 * @param Response $response Failed response.
	 * @return void
	 */
	public static function fail_with( Response $response ) {
		$status = self::http_status_for( $response );
		wp_send_json_error( $response->to_error_array(), $status );
	}

	/**
	 * Runs the checks and the handler.
	 *
	 * @param callable    $handler    Handler.
	 * @param string|null $capability Capability.
	 * @return void
	 */
	public static function dispatch( $handler, $capability ) {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$capability = $capability ? $capability : self::capability();
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array(
					'code'    => 'forbidden',
					'message' => __( 'You are not allowed to do this.', 'ayzeo-geo-seo' ),
				),
				403
			);
		}

		try {
			$result = call_user_func( $handler, new Request() );
			if ( $result instanceof Response ) {
				if ( ! $result->ok ) {
					self::fail_with( $result );
				}
				$result = $result->data;
			}
			wp_send_json_success( is_array( $result ) ? $result : array() );
		} catch ( AjaxError $error ) {
			wp_send_json_error( $error->payload(), $error->status() );
		} catch ( \Throwable $throwable ) {
			if ( 0 === strpos( get_class( $throwable ), 'WPDie' ) || 0 === strpos( get_class( $throwable ), 'WPAjaxDie' ) ) {
				throw $throwable; // PHPUnit's wp_die handler; the JSON answer was already sent.
			}
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Ayzeo AJAX error: ' . $throwable->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			wp_send_json_error(
				array(
					'code'    => 'server_error',
					'message' => __( 'Something went wrong on the server. Enable WP_DEBUG for details.', 'ayzeo-geo-seo' ),
				),
				500
			);
		}
	}

	/**
	 * HTTP status for the JSON error answer.
	 *
	 * @param Response $response Failed response.
	 * @return int
	 */
	private static function http_status_for( Response $response ) {
		if ( $response->status >= 400 && $response->status < 600 ) {
			return $response->status;
		}
		return 502;
	}
}
