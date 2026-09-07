<?php
/**
 * Result of analysing one page.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Runner;

use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Immutable page result: checks (field => value), per-check evidence, extras and platform-shaped details.
 */
final class PageResult {

	/**
	 * Partial-credit companion flags: never reported as failing checks.
	 */
	const PARTIAL_FLAGS = array( 'meta_partial', 'json_ld_exists' );

	/**
	 * Check results by field.
	 *
	 * @var Result[]
	 */
	private $results;

	/**
	 * Extras.
	 *
	 * @var array
	 */
	private $extras;

	/**
	 * Details (platform scanner_details subset).
	 *
	 * @var array
	 */
	private $details;

	/**
	 * Reduced parser flag.
	 *
	 * @var bool
	 */
	private $reduced;

	/**
	 * Page URL.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Constructor.
	 *
	 * @param string   $url     Page URL.
	 * @param Result[] $results Results by field.
	 * @param array    $extras  Extras.
	 * @param array    $details Details.
	 * @param bool     $reduced Whether the reduced parser was used.
	 */
	public function __construct( string $url, array $results, array $extras, array $details, bool $reduced ) {
		$this->url     = $url;
		$this->results = $results;
		$this->extras  = $extras;
		$this->details = $details;
		$this->reduced = $reduced;
	}

	/**
	 * Page URL.
	 *
	 * @return string
	 */
	public function url(): string {
		return $this->url;
	}

	/**
	 * Field => true|false|null.
	 *
	 * @return array
	 */
	public function checks(): array {
		$out = array();
		foreach ( $this->results as $field => $result ) {
			$out[ $field ] = $result->value();
		}
		return $out;
	}

	/**
	 * Field => evidence array.
	 *
	 * @return array
	 */
	public function evidence(): array {
		$out = array();
		foreach ( $this->results as $field => $result ) {
			$out[ $field ] = $result->evidence();
		}
		return $out;
	}

	/**
	 * Raw Result objects by field.
	 *
	 * @return Result[]
	 */
	public function results(): array {
		return $this->results;
	}

	/**
	 * One result.
	 *
	 * @param string $field Field.
	 * @return Result|null
	 */
	public function result( string $field ) {
		return isset( $this->results[ $field ] ) ? $this->results[ $field ] : null;
	}

	/**
	 * Informational extras.
	 *
	 * @return array
	 */
	public function extras(): array {
		return $this->extras;
	}

	/**
	 * Platform-shaped details.
	 *
	 * @return array
	 */
	public function details(): array {
		return $this->details;
	}

	/**
	 * Whether the reduced (regex) parser was used.
	 *
	 * @return bool
	 */
	public function isReduced(): bool {
		return $this->reduced;
	}

	/**
	 * Fields whose value is false.
	 *
	 * @return array
	 */
	public function failing(): array {
		$out = array();
		foreach ( $this->results as $field => $result ) {
			if ( in_array( $field, self::PARTIAL_FLAGS, true ) ) {
				continue;
			}
			if ( false === $result->value() ) {
				$out[] = $field;
			}
		}
		return $out;
	}

	/**
	 * Array form (JSON-friendly).
	 *
	 * @return array
	 */
	public function toArray(): array {
		return array(
			'url'      => $this->url,
			'checks'   => $this->checks(),
			'evidence' => $this->evidence(),
			'extras'   => $this->extras,
			'details'  => $this->details,
			'reduced'  => $this->reduced,
		);
	}
}
