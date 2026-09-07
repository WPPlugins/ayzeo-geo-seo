<?php
/**
 * Request budget guard.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps all screens together under 90 requests per 5 minutes, below the
 * platform limit of 100 per 5 minutes per token. Backed by a transient so it
 * works across requests and with an external object cache.
 */
final class RequestBudget {

	const TRANSIENT = 'ayzeo_api_budget';
	const LIMIT     = 90;
	const WINDOW    = 300;

	/**
	 * Reserves one request. Returns false when the window is exhausted.
	 *
	 * @return bool
	 */
	public function allow() {
		$state = $this->state();
		if ( $state['count'] >= self::LIMIT ) {
			return false;
		}
		++$state['count'];
		$ttl = self::WINDOW - ( time() - $state['start'] );
		set_transient( self::TRANSIENT, $state, max( 1, $ttl ) );
		return true;
	}

	/**
	 * Requests left in the current window.
	 *
	 * @return int
	 */
	public function remaining() {
		$state = $this->state();
		return max( 0, self::LIMIT - $state['count'] );
	}

	/**
	 * Seconds until the window resets.
	 *
	 * @return int
	 */
	public function retry_after() {
		$state = $this->state();
		return max( 1, self::WINDOW - ( time() - $state['start'] ) );
	}

	/**
	 * Clears the counter.
	 *
	 * @return void
	 */
	public function reset() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Current window state.
	 *
	 * @return array{start:int,count:int}
	 */
	private function state() {
		$state = get_transient( self::TRANSIENT );
		$now   = time();
		if ( ! is_array( $state ) || ! isset( $state['start'], $state['count'] ) || ( $now - (int) $state['start'] ) >= self::WINDOW ) {
			$state = array(
				'start' => $now,
				'count' => 0,
			);
		}
		return array(
			'start' => (int) $state['start'],
			'count' => (int) $state['count'],
		);
	}
}
