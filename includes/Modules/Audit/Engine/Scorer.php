<?php
/**
 * Score calculation (port of utils/scoreService.js calculateScore), driven by the rules file.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use Ayzeo\WP\Modules\Audit\Engine\Runner\PageResult;
use Ayzeo\WP\Modules\Audit\Engine\Runner\SiteResult;

/**
 * Weighted scoring with tiered partial credit and composite groups.
 */
final class Scorer {

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param Rules|null $rules Rules (default: Rules::load()).
	 */
	public function __construct( $rules = null ) {
		$this->rules = $rules instanceof Rules ? $rules : Rules::load();
	}

	/**
	 * Score a flat check map (field => true|false|null|string).
	 *
	 * Platform parity: a direct metric is skipped only when it is advancedOnly AND null (and, when
	 * tiered, its partial field is null too). Composite members that are null are skipped, and a
	 * composite whose members are all null is skipped entirely.
	 *
	 * @param array $data    Check values.
	 * @param array $options { @type bool $skipUncomputed Also skip NON-advancedOnly metrics that are null (content-only pages). Default false. }
	 * @return array { scorePercent: int, earned: int, max: int, breakdown: array }
	 */
	public function score( array $data, array $options = array() ): array {
		$skipUncomputed = ! empty( $options['skipUncomputed'] );
		$earned         = 0;
		$max            = 0;
		$breakdown      = array();

		foreach ( $this->rules->metrics() as $metric ) {
			if ( ! is_array( $metric ) || empty( $metric['field'] ) ) {
				continue;
			}
			$field        = (string) $metric['field'];
			$weight       = isset( $metric['weight'] ) ? (int) $metric['weight'] : 0;
			$partialField = isset( $metric['partialField'] ) && is_string( $metric['partialField'] ) ? $metric['partialField'] : null;
			$advancedOnly = ! empty( $metric['advancedOnly'] );
			$value        = self::valueOf( $data, $field );

			if ( ( $advancedOnly || $skipUncomputed ) && null === $value ) {
				if ( null === $partialField || null === self::valueOf( $data, $partialField ) ) {
					continue;
				}
			}

			$score               = $this->metricScore( $data, $field, $weight, $partialField );
			$earned             += $score;
			$max                += $weight;
			$breakdown[ $field ] = array(
				'earned' => $score,
				'max'    => $weight,
				'tier'   => isset( $metric['tier'] ) ? (string) $metric['tier'] : 'direct',
			);
		}

		foreach ( $this->rules->composites() as $composite ) {
			if ( ! is_array( $composite ) || empty( $composite['key'] ) || empty( $composite['members'] ) ) {
				continue;
			}
			$result = $this->compositeScore( $data, (array) $composite['members'], isset( $composite['weight'] ) ? (int) $composite['weight'] : 0 );
			if ( null === $result ) {
				continue;
			}
			$earned                                 += $result['earned'];
			$max                                    += $result['max'];
			$breakdown[ (string) $composite['key'] ] = array(
				'earned'   => $result['earned'],
				'max'      => $result['max'],
				'tier'     => 'composite',
				'passRate' => $result['passRate'],
			);
		}

		return array(
			'scorePercent' => $max > 0 ? (int) round( ( $earned / $max ) * 100 ) : 0,
			'earned'       => $earned,
			'max'          => $max,
			'breakdown'    => $breakdown,
		);
	}

	/**
	 * Score a page together with the site checks.
	 *
	 * Site values come first; a page value overrides only when it was computed, so a page Context
	 * built without the robots analysis cannot null out a site-level signal.
	 *
	 * @param PageResult      $page    Page result.
	 * @param SiteResult|null $site    Site result.
	 * @param array           $options Options for score().
	 * @return array
	 */
	public function scorePage( PageResult $page, $site = null, array $options = array() ): array {
		$data = $site instanceof SiteResult ? $site->checks() : array();
		foreach ( $page->checks() as $field => $value ) {
			if ( null !== $value || ! array_key_exists( $field, $data ) ) {
				$data[ $field ] = $value;
			}
		}
		return $this->score( $data, $options );
	}

	/**
	 * Value of a field (missing = null).
	 *
	 * @param array  $data  Data.
	 * @param string $field Field.
	 * @return mixed
	 */
	private static function valueOf( array $data, string $field ) {
		return array_key_exists( $field, $data ) ? $data[ $field ] : null;
	}

	/**
	 * getMetricScore / getTieredScore.
	 *
	 * @param array       $data         Data.
	 * @param string      $field        Field.
	 * @param int         $weight       Weight.
	 * @param string|null $partialField Partial-credit field.
	 * @return int
	 */
	private function metricScore( array $data, string $field, int $weight, $partialField ): int {
		if ( Str::truthy( self::valueOf( $data, $field ) ) ) {
			return $weight;
		}
		if ( null !== $partialField && Str::truthy( self::valueOf( $data, $partialField ) ) ) {
			return (int) round( $weight * $this->rules->partialCredit() );
		}
		return 0;
	}

	/**
	 * evaluateComposite, with the pass-rate steps and the special members from the rules
	 * (scoring.compositePassRateSteps / scoring.compositeSpecialCases).
	 *
	 * @param array $data    Data.
	 * @param array $members Member fields.
	 * @param int   $weight  Weight.
	 * @return array|null { earned, max, passRate } or null when every member is null.
	 */
	private function compositeScore( array $data, array $members, int $weight ) {
		$special = $this->rules->compositeSpecialCases();
		$passed  = 0.0;
		$failed  = 0.0;
		foreach ( $members as $member ) {
			$member = (string) $member;
			$value  = self::valueOf( $data, $member );
			if ( null === $value ) {
				continue;
			}
			$spec = isset( $special[ $member ] ) && is_array( $special[ $member ] ) ? $special[ $member ] : null;
			if ( null !== $spec ) {
				$partialValue = isset( $spec['partialPassValue'] ) && is_numeric( $spec['partialPassValue'] ) ? (float) $spec['partialPassValue'] : 0.5;
				if ( array_key_exists( 'full', $spec ) || array_key_exists( 'partial', $spec ) ) {
					// String-rated member (perf_rating): exact value match for full / partial.
					if ( isset( $spec['full'] ) && $value === $spec['full'] ) {
						++$passed;
					} elseif ( isset( $spec['partial'] ) && $value === $spec['partial'] ) {
						$passed += $partialValue;
					} else {
						++$failed;
					}
					continue;
				}
				if ( isset( $spec['partialPassWhen'] ) && is_string( $spec['partialPassWhen'] ) ) {
					// Boolean member with a companion flag (ai_files / has_ai_llmstxt).
					if ( Str::truthy( $value ) ) {
						++$passed;
					} elseif ( Str::truthy( self::valueOf( $data, $spec['partialPassWhen'] ) ) ) {
						$passed += $partialValue;
					} else {
						++$failed;
					}
					continue;
				}
			}
			if ( Str::truthy( $value ) ) {
				++$passed;
			} else {
				++$failed;
			}
		}
		$total = $passed + $failed;
		if ( 0.0 === $total ) {
			return null;
		}
		$steps    = $this->rules->compositeSteps();
		$passRate = $passed / $total;
		if ( $passRate >= $steps['full'] ) {
			$earned = $weight;
		} elseif ( $passRate >= $steps['partial'] ) {
			$earned = (int) round( $weight * $this->rules->partialCredit() );
		} else {
			$earned = 0;
		}
		return array(
			'earned'   => $earned,
			'max'      => $weight,
			'passRate' => $passRate,
		);
	}
}
