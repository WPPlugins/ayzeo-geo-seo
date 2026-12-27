<?php
/**
 * Atomic reads and writes of the module's options.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The get_option() function answers from a copy this PHP process read
 * earlier, so a save made by another request during a build stays invisible.
 * This class reads the row itself and writes with a condition the database
 * checks. The condition compares MD5 sums made by the database, which is exact
 * whatever the character set and collation of the table are.
 */
final class OptionStore {

	/**
	 * Drops the copies of options this process holds.
	 *
	 * @param string[] $names Option names.
	 * @return void
	 */
	public static function forget( array $names ) {
		foreach ( array_merge( array( 'alloptions', 'notoptions' ), $names ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
	}

	/**
	 * Reads a row past every cache.
	 *
	 * @param string $name Option name.
	 * @return array value (null when missing), hash (null when missing)
	 */
	public static function read( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, MD5(option_value) AS value_hash FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
		return array(
			'value' => is_array( $row ) ? maybe_unserialize( $row['option_value'] ) : null,
			'hash'  => is_array( $row ) ? (string) $row['value_hash'] : null,
		);
	}

	/**
	 * Writes a value only while the row is still the one that was read.
	 *
	 * @param string      $name     Option name.
	 * @param mixed       $value    New value.
	 * @param string|null $hash     Hash from read(), null when the row must not exist yet.
	 * @param bool        $autoload Autoload of a new row.
	 * @return bool|null True: stored. False: another request was faster. Null: the database refused the value.
	 */
	public static function swap( $name, $value, $hash, $autoload = false ) {
		global $wpdb;
		$raw = (string) maybe_serialize( $value );
		if ( null === $hash ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", $name, $raw, $autoload ? 'yes' : 'no' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND MD5(option_value) = %s", $raw, $name, $hash ) );
		}
		self::forget( array( $name ) );
		if ( false === $rows ) {
			return null;
		}
		if ( $rows > 0 ) {
			return true;
		}
		// MySQL also counts zero rows when the row holds this very value already.
		$now = self::read( $name );
		return null !== $now['hash'] && maybe_serialize( $now['value'] ) === $raw;
	}

	/**
	 * Deletes a row only while it is still the one that was read.
	 *
	 * @param string $name Option name.
	 * @param string $hash Hash from read().
	 * @return void
	 */
	public static function remove( $name, $hash ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND MD5(option_value) = %s", $name, $hash ) );
		self::forget( array( $name ) );
	}

	/**
	 * Changes a stored array without losing what another request writes at
	 * the same time.
	 *
	 * @param string   $name     Option name.
	 * @param callable $change   Gets the stored array, returns the new one.
	 * @param bool     $autoload Autoload.
	 * @return array Stored array.
	 */
	public static function change( $name, $change, $autoload = false ) {
		$value = array();
		for ( $try = 0; $try < 5; $try++ ) {
			$row   = self::read( $name );
			$value = (array) call_user_func( $change, is_array( $row['value'] ) ? $row['value'] : array() );
			$done  = self::swap( $name, $value, $row['hash'], $autoload );
			if ( true === $done ) {
				return $value;
			}
			if ( null === $done ) {
				break;
			}
		}
		update_option( $name, $value, $autoload );
		return $value;
	}

	/**
	 * Writes an option without autoload and confirms it. Databases on the old
	 * three-byte utf8 charset refuse four-byte characters (emoji), so a
	 * refused write is tried once more without them.
	 *
	 * @param string $name  Option name.
	 * @param array  $value Value.
	 * @return array|null Stored value, null when the write failed.
	 */
	public static function put( $name, array $value ) {
		self::forget( array( $name ) );
		update_option( $name, $value, false );
		if ( get_option( $name ) === $value ) {
			return $value;
		}
		$value = self::without_emoji( $value );
		update_option( $name, $value, false );
		return get_option( $name ) === $value ? $value : null;
	}

	/**
	 * Removes characters outside the basic plane.
	 *
	 * @param mixed $value String or array.
	 * @return mixed
	 */
	public static function without_emoji( $value ) {
		return map_deep(
			$value,
			static function ( $text ) {
				return is_string( $text ) ? (string) preg_replace( '/[\x{10000}-\x{10FFFF}]/u', '', $text ) : $text;
			}
		);
	}
}
