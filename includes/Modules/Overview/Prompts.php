<?php
/**
 * Prompt snapshot view model.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top prompts by visibility for the Overview snapshot, from the `prompts`
 * list of GET /prompts/summary.
 */
final class Prompts {

	const DEFAULT_LIMIT = 10;

	/**
	 * Builds the snapshot: sorted by visibilityRate desc, mentionRate desc,
	 * text asc, cut to $limit.
	 *
	 * @param array $prompts Prompt rows ({ id, text, isMentioned, isCited, visibilityRate, mentionRate, lastExecutedAt, models }).
	 * @param int   $limit   Rows to keep.
	 * @return array { prompts, total, shown }
	 */
	public static function snapshot( array $prompts, $limit = self::DEFAULT_LIMIT ) {
		$rows = array();
		foreach ( $prompts as $prompt ) {
			if ( ! is_array( $prompt ) || ! isset( $prompt['text'] ) || ! is_scalar( $prompt['text'] ) ) {
				continue;
			}
			$models = array();
			if ( isset( $prompt['models'] ) && is_array( $prompt['models'] ) ) {
				foreach ( $prompt['models'] as $model ) {
					if ( is_scalar( $model ) ) {
						$models[] = sanitize_key( (string) $model );
					}
				}
			}
			$rows[] = array(
				'id'             => isset( $prompt['id'] ) && is_scalar( $prompt['id'] ) ? sanitize_text_field( (string) $prompt['id'] ) : '',
				'text'           => sanitize_text_field( (string) $prompt['text'] ),
				'isMentioned'    => ! empty( $prompt['isMentioned'] ),
				'isCited'        => ! empty( $prompt['isCited'] ),
				'visibilityRate' => isset( $prompt['visibilityRate'] ) && is_numeric( $prompt['visibilityRate'] ) ? round( (float) $prompt['visibilityRate'], 1 ) : 0.0,
				'mentionRate'    => isset( $prompt['mentionRate'] ) && is_numeric( $prompt['mentionRate'] ) ? round( (float) $prompt['mentionRate'], 1 ) : 0.0,
				'lastExecutedAt' => isset( $prompt['lastExecutedAt'] ) && is_string( $prompt['lastExecutedAt'] ) ? Summary::format_date( $prompt['lastExecutedAt'] ) : '',
				'executed'       => ! empty( $prompt['lastExecutedAt'] ),
				'models'         => $models,
			);
		}

		usort(
			$rows,
			function ( $a, $b ) {
				if ( $a['visibilityRate'] !== $b['visibilityRate'] ) {
					return $b['visibilityRate'] > $a['visibilityRate'] ? 1 : -1;
				}
				if ( $a['mentionRate'] !== $b['mentionRate'] ) {
					return $b['mentionRate'] > $a['mentionRate'] ? 1 : -1;
				}
				return strcmp( $a['text'], $b['text'] );
			}
		);

		$limit = max( 1, (int) $limit );
		return array(
			'prompts' => array_slice( $rows, 0, $limit ),
			'total'   => count( $rows ),
			'shown'   => min( $limit, count( $rows ) ),
		);
	}
}
