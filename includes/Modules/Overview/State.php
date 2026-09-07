<?php
/**
 * Overview screen state selection.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Overview has three states (guide section 10): not connected, connected
 * without the GEO dashboard, and Pro. A connected project whose plan is not
 * known yet (platform still answering the v1 project shape) counts as
 * connected and never sees an upgrade prompt.
 */
final class State {

	const DISCONNECTED = 'disconnected';
	const CONNECTED    = 'connected';
	const PRO          = 'pro';

	/**
	 * Resolves the state.
	 *
	 * @param bool $connected  Token stored and project known.
	 * @param bool $knows_plan Plan and feature flags reported by the platform.
	 * @param bool $is_pro     features.geoDashboard.
	 * @return string One of the class constants.
	 */
	public static function resolve( $connected, $knows_plan, $is_pro ) {
		if ( ! $connected ) {
			return self::DISCONNECTED;
		}
		if ( $knows_plan && $is_pro ) {
			return self::PRO;
		}
		return self::CONNECTED;
	}

	/**
	 * Whether the upgrade banner for the GEO dashboard may be shown.
	 *
	 * @param bool $connected  Token stored and project known.
	 * @param bool $knows_plan Plan known.
	 * @param bool $is_pro     features.geoDashboard.
	 * @return bool
	 */
	public static function show_upgrade( $connected, $knows_plan, $is_pro ) {
		return (bool) $connected && (bool) $knows_plan && ! $is_pro;
	}
}
