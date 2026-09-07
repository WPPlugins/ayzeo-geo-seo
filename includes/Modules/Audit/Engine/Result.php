<?php
/**
 * Result of a single check.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Immutable check result: value (true / false / null = not applicable), evidence
 * (scalars and lists of scalars for the UI) and details (platform-shaped detail block).
 */
final class Result {

	/**
	 * Check value.
	 *
	 * @var bool|null
	 */
	private $value;

	/**
	 * Evidence.
	 *
	 * @var array
	 */
	private $evidence;

	/**
	 * Details.
	 *
	 * @var array
	 */
	private $details;

	/**
	 * Constructor.
	 *
	 * @param bool|null $value    Value.
	 * @param array     $evidence Evidence.
	 * @param array     $details  Details.
	 */
	public function __construct( $value, array $evidence = array(), array $details = array() ) {
		$this->value    = null === $value ? null : (bool) $value;
		$this->evidence = $evidence;
		$this->details  = $details;
	}

	/**
	 * Factory.
	 *
	 * @param bool|null $value    Value.
	 * @param array     $evidence Evidence.
	 * @param array     $details  Details.
	 * @return Result
	 */
	public static function of( $value, array $evidence = array(), array $details = array() ): Result {
		return new Result( $value, $evidence, $details );
	}

	/**
	 * Passing result.
	 *
	 * @param array $evidence Evidence.
	 * @param array $details  Details.
	 * @return Result
	 */
	public static function pass( array $evidence = array(), array $details = array() ): Result {
		return new Result( true, $evidence, $details );
	}

	/**
	 * Failing result.
	 *
	 * @param array $evidence Evidence.
	 * @param array $details  Details.
	 * @return Result
	 */
	public static function fail( array $evidence = array(), array $details = array() ): Result {
		return new Result( false, $evidence, $details );
	}

	/**
	 * Not-applicable / not-computed result.
	 *
	 * @param array $evidence Evidence.
	 * @param array $details  Details.
	 * @return Result
	 */
	public static function na( array $evidence = array(), array $details = array() ): Result {
		return new Result( null, $evidence, $details );
	}

	/**
	 * Value.
	 *
	 * @return bool|null
	 */
	public function value() {
		return $this->value;
	}

	/**
	 * Evidence.
	 *
	 * @return array
	 */
	public function evidence(): array {
		return $this->evidence;
	}

	/**
	 * Details.
	 *
	 * @return array
	 */
	public function details(): array {
		return $this->details;
	}

	/**
	 * Whether the check was computed.
	 *
	 * @return bool
	 */
	public function isComputed(): bool {
		return null !== $this->value;
	}

	/**
	 * Array form.
	 *
	 * @return array
	 */
	public function toArray(): array {
		return array(
			'value'    => $this->value,
			'evidence' => $this->evidence,
			'details'  => $this->details,
		);
	}
}
