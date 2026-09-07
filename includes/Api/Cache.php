<?php
/**
 * Transient cache for API responses.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-endpoint transient cache. Keys use a "prefix:detail" shape, e.g.
 * "summary:30d" or "analysis:<id>"; forget_prefix('summary') retires every
 * key of that family by bumping a generation counter, which also works with
 * external object caches where transients cannot be enumerated.
 */
final class Cache {

	const PREFIX             = 'ayzeo_c_';
	const OPTION_GENERATIONS = 'ayzeo_cache_generations';

	const TTL_PROJECT_INFO = 900;
	const TTL_SUMMARY      = 300;
	const TTL_HISTORY      = 300;
	const TTL_PROMPTS      = 300;
	const TTL_ANALYSIS     = 86400;
	const TTL_TOP_PAGES    = 21600;
	const TTL_AI_CRAWLERS  = 86400;

	/**
	 * Returns the cached value or produces, stores and returns a fresh one.
	 * Null and false results are not cached.
	 *
	 * @param string   $key      Cache key ("prefix:detail").
	 * @param int      $ttl      Seconds to keep the value.
	 * @param callable $producer Produces the value on a miss.
	 * @return mixed
	 */
	public function remember( $key, $ttl, $producer ) {
		$hit = $this->get( $key );
		if ( null !== $hit ) {
			return $hit;
		}
		$value = call_user_func( $producer );
		if ( null !== $value && false !== $value ) {
			$this->set( $key, $value, $ttl );
		}
		return $value;
	}

	/**
	 * Reads a cached value, null on a miss.
	 *
	 * @param string $key Cache key.
	 * @return mixed|null
	 */
	public function get( $key ) {
		$value = get_transient( $this->name( $key ) );
		return false === $value ? null : $value;
	}

	/**
	 * Stores a value.
	 *
	 * @param string $key   Cache key.
	 * @param mixed  $value Value (arrays and scalars).
	 * @param int    $ttl   Seconds.
	 * @return void
	 */
	public function set( $key, $value, $ttl ) {
		set_transient( $this->name( $key ), $value, max( 1, (int) $ttl ) );
	}

	/**
	 * Deletes one key.
	 *
	 * @param string $key Cache key.
	 * @return void
	 */
	public function forget( $key ) {
		delete_transient( $this->name( $key ) );
	}

	/**
	 * Retires every key of a family.
	 *
	 * @param string $prefix Key family, the part before the colon.
	 * @return void
	 */
	public function forget_prefix( $prefix ) {
		$generations            = $this->generations();
		$prefix                 = $this->normalise_prefix( $prefix );
		$generations[ $prefix ] = isset( $generations[ $prefix ] ) ? (int) $generations[ $prefix ] + 1 : 1;
		update_option( self::OPTION_GENERATIONS, $generations, false );
	}

	/**
	 * Retires every cached API value.
	 *
	 * @return void
	 */
	public function flush() {
		$generations = $this->generations();
		foreach ( array_keys( $generations ) as $prefix ) {
			$generations[ $prefix ] = (int) $generations[ $prefix ] + 1;
		}
		$generations['*'] = isset( $generations['*'] ) ? (int) $generations['*'] + 1 : 1;
		update_option( self::OPTION_GENERATIONS, $generations, false );
	}

	/**
	 * Transient name for a key.
	 *
	 * @param string $key Cache key.
	 * @return string
	 */
	private function name( $key ) {
		$parts       = explode( ':', $key, 2 );
		$prefix      = $this->normalise_prefix( $parts[0] );
		$generations = $this->generations();
		$generation  = isset( $generations[ $prefix ] ) ? (int) $generations[ $prefix ] : 0;
		$global      = isset( $generations['*'] ) ? (int) $generations['*'] : 0;
		return self::PREFIX . $prefix . '_' . $global . '_' . $generation . '_' . md5( $key );
	}

	/**
	 * Generation counters per family.
	 *
	 * @return array<string,int>
	 */
	private function generations() {
		$generations = get_option( self::OPTION_GENERATIONS, array() );
		return is_array( $generations ) ? $generations : array();
	}

	/**
	 * Restricts a prefix to safe characters.
	 *
	 * @param string $prefix Family name.
	 * @return string
	 */
	private function normalise_prefix( $prefix ) {
		$prefix = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $prefix ) );
		return '' === $prefix ? 'misc' : substr( $prefix, 0, 40 );
	}
}
