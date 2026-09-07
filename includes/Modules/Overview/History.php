<?php
/**
 * Citation history view model.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps the `data` object of GET /citation-history into chart series: one
 * label per day plus the visibility, mention and citation (urlVisitRate)
 * series in percent and the mention position (null when nothing was
 * mentioned that day).
 */
final class History {

	/**
	 * Builds the view model.
	 *
	 * @param array $data { range, dataPoints: [{ date, visibilityRate, urlVisitRate, mentionRate, mentionPosition, promptsAnalyzed }] }.
	 * @return array
	 */
	public static function from_payload( array $data ) {
		$points = isset( $data['dataPoints'] ) && is_array( $data['dataPoints'] ) ? $data['dataPoints'] : array();
		$labels = array();
		$series = array(
			'visibility' => array(),
			'mention'    => array(),
			'citation'   => array(),
			'position'   => array(),
			'prompts'    => array(),
		);
		foreach ( $points as $point ) {
			if ( ! is_array( $point ) || empty( $point['date'] ) || ! is_scalar( $point['date'] ) ) {
				continue;
			}
			$labels[]               = sanitize_text_field( substr( (string) $point['date'], 0, 10 ) );
			$series['visibility'][] = self::rate( isset( $point['visibilityRate'] ) ? $point['visibilityRate'] : null );
			$series['mention'][]    = self::rate( isset( $point['mentionRate'] ) ? $point['mentionRate'] : null );
			$series['citation'][]   = self::rate( isset( $point['urlVisitRate'] ) ? $point['urlVisitRate'] : null );
			$series['position'][]   = isset( $point['mentionPosition'] ) && is_numeric( $point['mentionPosition'] ) ? round( (float) $point['mentionPosition'], 1 ) : null;
			$series['prompts'][]    = isset( $point['promptsAnalyzed'] ) && is_numeric( $point['promptsAnalyzed'] ) ? (int) $point['promptsAnalyzed'] : 0;
		}
		return array(
			'range'  => isset( $data['range'] ) && is_scalar( $data['range'] ) ? sanitize_key( (string) $data['range'] ) : '',
			'labels' => $labels,
			'series' => $series,
			'points' => count( $labels ),
		);
	}

	/**
	 * Rate rounded to one decimal, 0 when absent.
	 *
	 * @param mixed $value Value.
	 * @return float
	 */
	private static function rate( $value ) {
		return is_numeric( $value ) ? round( (float) $value, 1 ) : 0.0;
	}
}
