<?php
/**
 * Admin notices queue.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queues notices in a per-user transient so they survive a redirect, then
 * prints them on admin_notices.
 */
final class Notices {

	const TRANSIENT_PREFIX = 'ayzeo_notices_';

	/**
	 * Adds hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Queues a notice for the current user.
	 *
	 * @param string $message     Plain text or limited HTML (links allowed).
	 * @param string $type        success, error, warning or info.
	 * @param bool   $dismissible Whether the notice can be dismissed.
	 * @return void
	 */
	public static function add( $message, $type = 'success', $dismissible = true ) {
		$key     = self::key();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}
		$notices[] = array(
			'message'     => (string) $message,
			'type'        => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'dismissible' => (bool) $dismissible,
		);
		set_transient( $key, $notices, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Prints and clears queued notices.
	 *
	 * @return void
	 */
	public function render() {
		$key     = self::key();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) || empty( $notices ) ) {
			return;
		}
		delete_transient( $key );

		foreach ( $notices as $notice ) {
			wp_admin_notice(
				wp_kses(
					$notice['message'],
					array(
						'a'      => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
						'strong' => array(),
						'code'   => array(),
						'br'     => array(),
					)
				),
				array(
					'type'               => $notice['type'],
					'dismissible'        => $notice['dismissible'],
					'additional_classes' => array( 'ayzeo-admin-notice' ),
				)
			);
		}
	}

	/**
	 * Transient key for the current user.
	 *
	 * @return string
	 */
	private static function key() {
		return self::TRANSIENT_PREFIX . get_current_user_id();
	}
}
