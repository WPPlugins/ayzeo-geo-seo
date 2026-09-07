<?php
/**
 * Plugin preferences stored in one option.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All preferences live in the ayzeo_settings option as one array. Modules add
 * keys through the ayzeo_settings_defaults and ayzeo_settings_sanitize filters
 * and render their form section through the ayzeo_settings_sections action.
 * Form fields are named ayzeo[<key>].
 */
final class Settings {

	const OPTION = 'ayzeo_settings';

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Core defaults.
	 *
	 * @return array
	 */
	public function defaults() {
		$defaults = array(
			'audit_page_count' => 20,
			'weekly_audit'     => false,
			'columns_enabled'  => true,
			'refresh_interval' => 5,
		);

		/**
		 * Filters the default settings. Modules add their own keys here.
		 *
		 * @param array $defaults Key => default value.
		 */
		$filtered = apply_filters( 'ayzeo_settings_defaults', $defaults );
		return is_array( $filtered ) ? array_merge( $defaults, $filtered ) : $defaults;
	}

	/**
	 * All settings with defaults applied.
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
	 * Reads one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default when the key is unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitises raw form input and stores it merged over the current values.
	 *
	 * @param array $raw Raw values from the form (already unslashed).
	 * @return array Stored settings.
	 */
	public function update( array $raw ) {
		$current = $this->all();
		$clean   = $current;

		if ( array_key_exists( 'audit_page_count', $raw ) ) {
			$clean['audit_page_count'] = max( 5, min( 100, (int) $raw['audit_page_count'] ) );
		}
		$clean['weekly_audit']    = ! empty( $raw['weekly_audit'] );
		$clean['columns_enabled'] = ! empty( $raw['columns_enabled'] );
		if ( array_key_exists( 'refresh_interval', $raw ) ) {
			$interval                  = (int) $raw['refresh_interval'];
			$clean['refresh_interval'] = in_array( $interval, array( 5, 15, 30, 60 ), true ) ? $interval : 5;
		}

		/**
		 * Filters the sanitised settings before they are stored. Modules read
		 * their own keys from $raw, sanitise them and write them into $clean.
		 *
		 * @param array $clean   Sanitised settings so far.
		 * @param array $raw     Raw form values.
		 * @param array $current Settings before this update.
		 */
		$clean = apply_filters( 'ayzeo_settings_sanitize', $clean, $raw, $current );

		update_option( self::OPTION, $clean, false );
		$this->cache = null;
		return $this->all();
	}

	/**
	 * Writes a single key without going through the form sanitiser.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value, must already be sanitised.
	 * @return void
	 */
	public function set( $key, $value ) {
		$all         = $this->all();
		$all[ $key ] = $value;
		update_option( self::OPTION, $all, false );
		$this->cache = null;
	}
}
