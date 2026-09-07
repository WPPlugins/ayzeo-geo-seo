<?php
/**
 * Exception that AJAX handlers throw to answer with an error.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries a translated message, an error code and an HTTP status.
 */
class AjaxError extends \RuntimeException {

	/**
	 * Error code (ErrorMapper constants or "validation", "forbidden").
	 *
	 * @var string
	 */
	private $error_code;

	/**
	 * HTTP status for the JSON answer.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Extra payload merged into the error data.
	 *
	 * @var array
	 */
	private $extra;

	/**
	 * Constructor.
	 *
	 * @param string $message    Translated, user-facing message.
	 * @param string $error_code Error code.
	 * @param int    $status     HTTP status.
	 * @param array  $extra      Extra payload.
	 */
	public function __construct( $message, $error_code = 'validation', $status = 400, array $extra = array() ) {
		parent::__construct( (string) $message );
		$this->error_code = (string) $error_code;
		$this->status     = (int) $status;
		$this->extra      = $extra;
	}

	/**
	 * Error code.
	 *
	 * @return string
	 */
	public function error_code() {
		return $this->error_code;
	}

	/**
	 * HTTP status.
	 *
	 * @return int
	 */
	public function status() {
		return $this->status;
	}

	/**
	 * JSON payload.
	 *
	 * @return array
	 */
	public function payload() {
		return array_merge(
			$this->extra,
			array(
				'code'    => $this->error_code,
				'message' => $this->getMessage(),
			)
		);
	}
}
