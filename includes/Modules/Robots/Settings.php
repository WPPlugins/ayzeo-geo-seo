<?php
/**
 * AI crawler helper settings.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Robots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option ayzeo_robots: enabled, allowed_bots (tokens the user left on),
 * blocked_bots (tokens the user switched off) and refreshed_at. A bot that is
 * in neither list, for example one that arrived with a list refresh, counts
 * as allowed so the default "allow all" survives new entries.
 */
final class Settings {

	const OPTION = 'ayzeo_robots';

	/**
	 * Cached values for this request.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'enabled'      => true,
			'allowed_bots' => BotList::bundled_tokens(),
			'blocked_bots' => array(),
			'refreshed_at' => '',
		);
	}

	/**
	 * All values with defaults applied.
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array_merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Whether the helper appends blocks to robots.txt.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$all = $this->all();
		return ! empty( $all['enabled'] );
	}

	/**
	 * Tokens the user switched off.
	 *
	 * @return string[]
	 */
	public function blocked_bots() {
		$all = $this->all();
		return is_array( $all['blocked_bots'] ) ? array_values( array_map( 'strtolower', array_map( 'strval', $all['blocked_bots'] ) ) ) : array();
	}

	/**
	 * Tokens the user left on.
	 *
	 * @return string[]
	 */
	public function allowed_bots() {
		$all = $this->all();
		return is_array( $all['allowed_bots'] ) ? array_values( array_map( 'strtolower', array_map( 'strval', $all['allowed_bots'] ) ) ) : array();
	}

	/**
	 * Whether a token is allowed (not explicitly blocked).
	 *
	 * @param string $token Bot token.
	 * @return bool
	 */
	public function is_allowed( $token ) {
		return ! in_array( strtolower( (string) $token ), $this->blocked_bots(), true );
	}

	/**
	 * Stores the enabled flag and the allowed selection against a known list.
	 *
	 * @param bool     $enabled Enabled.
	 * @param string[] $allowed Allowed tokens from the form.
	 * @param string[] $known   Every known token.
	 * @return array Stored values.
	 */
	public function update( $enabled, array $allowed, array $known ) {
		$known   = array_values( array_unique( array_map( 'strtolower', array_map( 'strval', $known ) ) ) );
		$allowed = array_values( array_intersect( $known, array_map( 'strtolower', array_map( 'strval', $allowed ) ) ) );
		$blocked = array_values( array_diff( $known, $allowed ) );
		$clean   = $this->all();

		$clean['enabled']      = (bool) $enabled;
		$clean['allowed_bots'] = $allowed;
		$clean['blocked_bots'] = $blocked;

		update_option( self::OPTION, $clean, false );
		$this->cache = null;
		return $this->all();
	}

	/**
	 * Records a successful remote refresh.
	 *
	 * @return void
	 */
	public function touch_refreshed() {
		$clean                 = $this->all();
		$clean['refreshed_at'] = current_time( 'mysql', true );
		update_option( self::OPTION, $clean, false );
		$this->cache = null;
	}
}
