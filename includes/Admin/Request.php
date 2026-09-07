<?php
/**
 * Sanitised access to the POST body of an AJAX request.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- Ajax::register() verifies the nonce before a Request is constructed.

/**
 * Every accessor unslashes and sanitises; raw $_POST never leaves this class.
 */
final class Request {

	/**
	 * Whether the field was sent.
	 *
	 * @param string $key Field name.
	 * @return bool
	 */
	public function has( $key ) {
		return isset( $_POST[ $key ] );
	}

	/**
	 * Single-line text.
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function text( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Multi-line text, line breaks kept.
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function textarea( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		return sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Multi-line text kept verbatim apart from invalid UTF-8 and null bytes.
	 * For bodies that are never rendered as HTML (text files, markdown that
	 * is sanitised at render time).
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function plain_text( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		return wp_kses_no_null( wp_check_invalid_utf8( wp_unslash( $_POST[ $key ] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- plain text, sanitised for UTF-8 and null bytes; never rendered as HTML.
	}

	/**
	 * URL.
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function url( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		$url = esc_url_raw( wp_unslash( $_POST[ $key ] ) );
		return '' === $url ? $default : $url;
	}

	/**
	 * Lowercase key (a-z, 0-9, _, -).
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function key( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		$value = sanitize_key( wp_unslash( $_POST[ $key ] ) );
		return '' === $value ? $default : $value;
	}

	/**
	 * Integer.
	 *
	 * @param string $key     Field name.
	 * @param int    $default Default.
	 * @return int
	 */
	public function int( $key, $default = 0 ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return (int) $default;
		}
		return (int) wp_unslash( $_POST[ $key ] );
	}

	/**
	 * Boolean from "1", "true", "on", "yes".
	 *
	 * @param string $key     Field name.
	 * @param bool   $default Default.
	 * @return bool
	 */
	public function bool( $key, $default = false ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return (bool) $default;
		}
		$value = strtolower( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
		return in_array( $value, array( '1', 'true', 'on', 'yes' ), true );
	}

	/**
	 * HTML limited to post content tags.
	 *
	 * @param string $key     Field name.
	 * @param string $default Default.
	 * @return string
	 */
	public function html( $key, $default = '' ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		return wp_kses_post( wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Decoded JSON object or list.
	 *
	 * @param string $key     Field name.
	 * @param array  $default Default.
	 * @return array
	 */
	public function json( $key, array $default = array() ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return $default;
		}
		$decoded = json_decode( wp_unslash( $_POST[ $key ] ), true );
		return is_array( $decoded ) ? $decoded : $default;
	}

	/**
	 * List of sanitised text values.
	 *
	 * @param string $key Field name.
	 * @return string[]
	 */
	public function text_list( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
			return array();
		}
		$values = array();
		foreach ( wp_unslash( $_POST[ $key ] ) as $value ) {
			if ( is_scalar( $value ) ) {
				$values[] = sanitize_text_field( $value );
			}
		}
		return $values;
	}
}
