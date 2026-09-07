<?php
/**
 * Result of the site-level checks.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Runner;

/**
 * Immutable site result.
 */
final class SiteResult {

	/**
	 * Field => value.
	 *
	 * @var array
	 */
	private $checks;

	/**
	 * Field => evidence.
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
	 * Robots analysis (for page Contexts) or null.
	 *
	 * @var array|null
	 */
	private $robotsAnalysis;

	/**
	 * Constructor.
	 *
	 * @param array      $checks         Checks.
	 * @param array      $evidence       Evidence.
	 * @param array      $details        Details.
	 * @param array|null $robotsAnalysis Robots analysis.
	 */
	public function __construct( array $checks, array $evidence, array $details, $robotsAnalysis ) {
		$this->checks         = $checks;
		$this->evidence       = $evidence;
		$this->details        = $details;
		$this->robotsAnalysis = is_array( $robotsAnalysis ) ? $robotsAnalysis : null;
	}

	/**
	 * Field => true|false|null|int.
	 *
	 * @return array
	 */
	public function checks(): array {
		return $this->checks;
	}

	/**
	 * Field => evidence.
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
	 * Robots analysis for Context 'robotsAnalysis', or null.
	 *
	 * @return array|null
	 */
	public function robotsAnalysis() {
		return $this->robotsAnalysis;
	}

	/**
	 * Boolean fields whose value is false.
	 *
	 * @return array
	 */
	public function failing(): array {
		$out = array();
		foreach ( $this->checks as $field => $value ) {
			if ( false === $value ) {
				$out[] = $field;
			}
		}
		return $out;
	}

	/**
	 * Array form.
	 *
	 * @return array
	 */
	public function toArray(): array {
		return array(
			'checks'   => $this->checks,
			'evidence' => $this->evidence,
			'details'  => $this->details,
		);
	}
}
