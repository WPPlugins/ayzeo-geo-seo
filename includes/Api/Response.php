<?php
/**
 * API response value object.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalised result of one API call. Never throws; callers check $ok and
 * read $code plus message() for user-facing copy.
 */
final class Response {

	/**
	 * Whether the call succeeded (2xx and no success:false envelope).
	 *
	 * @var bool
	 */
	public $ok = false;

	/**
	 * HTTP status, 0 when the request never reached the server.
	 *
	 * @var int
	 */
	public $status = 0;

	/**
	 * Decoded JSON body (array) on success or the error envelope on failure.
	 *
	 * @var array
	 */
	public $data = array();

	/**
	 * Machine readable error code, empty on success. See ErrorMapper constants.
	 *
	 * @var string
	 */
	public $code = '';

	/**
	 * Raw error string from the platform. Never shown to users directly.
	 *
	 * @var string
	 */
	public $error = '';

	/**
	 * True when the data came from the transient cache.
	 *
	 * @var bool
	 */
	public $from_cache = false;

	/**
	 * Builds a successful response.
	 *
	 * @param int   $status HTTP status.
	 * @param array $data   Decoded body.
	 * @return Response
	 */
	public static function success( $status, array $data ) {
		$response         = new self();
		$response->ok     = true;
		$response->status = (int) $status;
		$response->data   = $data;
		return $response;
	}

	/**
	 * Builds a failed response.
	 *
	 * @param int    $status HTTP status, 0 for local failures.
	 * @param string $code   Error code.
	 * @param string $error  Raw error text from the platform or transport.
	 * @param array  $data   Decoded body when available.
	 * @return Response
	 */
	public static function failure( $status, $code, $error = '', array $data = array() ) {
		$response         = new self();
		$response->ok     = false;
		$response->status = (int) $status;
		$response->code   = (string) $code;
		$response->error  = (string) $error;
		$response->data   = $data;
		return $response;
	}

	/**
	 * Reads a value from the body using dot notation, e.g. "project.domain".
	 *
	 * @param string $path    Dot separated path.
	 * @param mixed  $default Default when missing.
	 * @return mixed
	 */
	public function get( $path, $default = null ) {
		$value = $this->data;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	/**
	 * Whether the failure carries the given code.
	 *
	 * @param string $code Error code.
	 * @return bool
	 */
	public function is( $code ) {
		return ! $this->ok && $this->code === $code;
	}

	/**
	 * Translated, user-facing message for a failure.
	 *
	 * @return string
	 */
	public function message() {
		return ErrorMapper::message( $this );
	}

	/**
	 * Array shape used by AJAX error payloads.
	 *
	 * @return array
	 */
	public function to_error_array() {
		$payload = array(
			'code'    => $this->code,
			'message' => $this->message(),
			'status'  => $this->status,
		);
		$upgrade = $this->get( 'upgradeUrl' );
		if ( is_string( $upgrade ) && '' !== $upgrade ) {
			$payload['upgradeUrl'] = esc_url_raw( $upgrade );
		}
		return $payload;
	}
}
