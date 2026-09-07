<?php
/**
 * Dashboard summary view model.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Overview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps the `data` object of GET /dashboard-summary into what the Overview
 * script renders: four KPI tiles with 7-day deltas, the sentiment tile, the
 * technical score, prompt counts and the competitor table rows (own brand
 * included and flagged). Naming follows the platform: "Citation rate" is
 * urlVisitRate, "Avg. position" is the mention position with null for never
 * mentioned (rendered as "Not mentioned yet", never a sentinel).
 */
final class Summary {

	const DELTA_LABEL_KEY = 'vs. previous 7 days';

	/**
	 * Builds the view model.
	 *
	 * @param array $data Summary data (range, window, kpis, technicalScore, prompts, ownBrand, topCompetitors, deepLinks).
	 * @param array $opts Options: deep_links (fallback map), now (Unix timestamp).
	 * @return array
	 */
	public static function from_payload( array $data, array $opts = array() ) {
		$kpis  = isset( $data['kpis'] ) && is_array( $data['kpis'] ) ? $data['kpis'] : array();
		$links = self::deep_links( $data, isset( $opts['deep_links'] ) && is_array( $opts['deep_links'] ) ? $opts['deep_links'] : array() );

		$tiles = array(
			self::tile( 'visibility', __( 'Visibility share', 'ayzeo-geo-seo' ), self::block( $kpis, 'visibilityShare' ), 'rate', $links['competitors'], __( 'Brand ranking on Ayzeo', 'ayzeo-geo-seo' ) ),
			self::tile( 'mention', __( 'Mention rate', 'ayzeo-geo-seo' ), self::block( $kpis, 'mentionRate' ), 'rate', $links['citationAnalytics'], __( 'Citation analytics on Ayzeo', 'ayzeo-geo-seo' ) ),
			self::tile( 'citation', __( 'Citation rate', 'ayzeo-geo-seo' ), self::block( $kpis, 'citationRate' ), 'rate', $links['citationAnalytics'], __( 'Citation analytics on Ayzeo', 'ayzeo-geo-seo' ) ),
			self::tile( 'position', __( 'Avg. position', 'ayzeo-geo-seo' ), self::block( $kpis, 'avgMentionPosition' ), 'position', $links['citationAnalytics'], __( 'Citation analytics on Ayzeo', 'ayzeo-geo-seo' ) ),
		);

		$sentiment = self::block( $kpis, 'sentimentScore' );
		$positive  = isset( $sentiment['positive'] ) ? max( 0, (int) $sentiment['positive'] ) : 0;
		$neutral   = isset( $sentiment['neutral'] ) ? max( 0, (int) $sentiment['neutral'] ) : 0;
		$negative  = isset( $sentiment['negative'] ) ? max( 0, (int) $sentiment['negative'] ) : 0;
		// A score of 0 next to counted answers is real data; sentiment is only absent without any counted answer.
		$score = $positive + $neutral + $negative > 0 && isset( $sentiment['value'] ) && is_numeric( $sentiment['value'] ) ? round( (float) $sentiment['value'] ) : null;

		$rows = array();
		if ( isset( $data['ownBrand'] ) && is_array( $data['ownBrand'] ) ) {
			$rows[] = self::brand_row( $data['ownBrand'], true );
		}
		if ( isset( $data['topCompetitors'] ) && is_array( $data['topCompetitors'] ) ) {
			foreach ( $data['topCompetitors'] as $row ) {
				if ( is_array( $row ) && empty( $row['isProjectDomain'] ) ) {
					$rows[] = self::brand_row( $row, false );
				}
			}
		}
		usort(
			$rows,
			function ( $a, $b ) {
				if ( null === $a['rank'] || null === $b['rank'] ) {
					return null === $a['rank'] ? 1 : -1;
				}
				return $a['rank'] - $b['rank'];
			}
		);

		$prompts = isset( $data['prompts'] ) && is_array( $data['prompts'] ) ? $data['prompts'] : array();
		$window  = isset( $data['window'] ) && is_array( $data['window'] ) ? $data['window'] : array();
		$ranking = isset( $data['rankingConfig'] ) && is_array( $data['rankingConfig'] ) ? $data['rankingConfig'] : array();
		$basis   = self::basis( $kpis, $prompts, $window );

		return array(
			'range'          => isset( $data['range'] ) && is_scalar( $data['range'] ) ? sanitize_key( (string) $data['range'] ) : '',
			'window'         => array(
				'start' => isset( $window['startDate'] ) ? sanitize_text_field( (string) $window['startDate'] ) : '',
				'end'   => isset( $window['endDate'] ) ? sanitize_text_field( (string) $window['endDate'] ) : '',
			),
			'windowLabel'    => self::window_label( $window ),
			'basis'          => $basis['basis'],
			'basisDate'      => $basis['date'],
			'basisDateLabel' => $basis['dateLabel'],
			'basisLabel'     => $basis['label'],
			'kpis'           => $tiles,
			'sentiment'      => array(
				'label'    => __( 'Sentiment', 'ayzeo-geo-seo' ),
				'score'    => null === $score ? null : (int) $score,
				'display'  => null === $score ? __( 'No data yet', 'ayzeo-geo-seo' ) : number_format_i18n( $score ),
				'positive' => $positive,
				'neutral'  => $neutral,
				'negative' => $negative,
				'total'    => $positive + $neutral + $negative,
				'link'     => $links['citationAnalytics'],
			),
			'technicalScore' => self::technical_score( isset( $data['technicalScore'] ) ? $data['technicalScore'] : null ),
			'prompts'        => array(
				'total'            => isset( $prompts['total'] ) ? (int) $prompts['total'] : 0,
				'analyzed'         => isset( $prompts['analyzed'] ) ? (int) $prompts['analyzed'] : 0,
				'withMentions'     => isset( $prompts['withMentions'] ) ? (int) $prompts['withMentions'] : 0,
				'withCitations'    => isset( $prompts['withCitations'] ) ? (int) $prompts['withCitations'] : 0,
				'lastCalculatedAt' => self::format_date( isset( $prompts['lastCalculatedAt'] ) ? $prompts['lastCalculatedAt'] : null ),
			),
			'competitors'    => $rows,
			'rankingLabel'   => isset( $ranking['label'] ) && is_string( $ranking['label'] ) ? sanitize_text_field( $ranking['label'] ) : '',
			'enabledModels'  => self::models( isset( $data['enabledModels'] ) ? $data['enabledModels'] : array() ),
			'deepLinks'      => $links,
		);
	}

	/**
	 * One KPI tile.
	 *
	 * @param string     $key        visibility, mention, citation or position.
	 * @param string     $label      Tile label.
	 * @param array      $block      { value, delta } from the payload.
	 * @param string     $kind       rate (percent, higher is better) or position (rank, lower is better).
	 * @param string     $link       Deep link.
	 * @param string     $link_label Link text.
	 * @return array
	 */
	public static function tile( $key, $label, array $block, $kind, $link = '', $link_label = '' ) {
		$value = isset( $block['value'] ) && is_numeric( $block['value'] ) ? (float) $block['value'] : null;
		$delta = isset( $block['delta'] ) && is_numeric( $block['delta'] ) ? (float) $block['delta'] : null;

		if ( 'position' === $kind ) {
			$display = null === $value ? __( 'Not mentioned yet', 'ayzeo-geo-seo' ) : number_format_i18n( $value, 1 );
			$unit    = '';
		} else {
			$display = null === $value ? __( 'No data yet', 'ayzeo-geo-seo' ) : number_format_i18n( $value, 1 );
			$unit    = null === $value ? '' : '%';
		}

		return array(
			'key'       => $key,
			'label'     => $label,
			'value'     => $value,
			'display'   => $display,
			'unit'      => $unit,
			'empty'     => null === $value,
			'delta'     => null === $value ? null : self::format_delta( $delta, $kind ),
			'link'      => $link,
			'linkLabel' => $link_label,
			'count'     => isset( $block['count'] ) && is_numeric( $block['count'] ) ? (int) $block['count'] : null,
		);
	}

	/**
	 * Delta descriptor: sign, direction and tone (good or bad) in the metric's
	 * own unit. For rates a rise is good; for the mention position a drop is
	 * good (1 = named first).
	 *
	 * @param float|null $delta Delta value.
	 * @param string     $kind  rate or position.
	 * @return array|null
	 */
	public static function format_delta( $delta, $kind ) {
		if ( null === $delta || ! is_numeric( $delta ) ) {
			return null;
		}
		$delta = round( (float) $delta, 1 );
		$label = __( 'vs. previous 7 days', 'ayzeo-geo-seo' );
		if ( abs( $delta ) < 0.05 ) {
			return array(
				'value'     => 0.0,
				'display'   => __( 'No change', 'ayzeo-geo-seo' ),
				'direction' => 'flat',
				'tone'      => 'neutral',
				'label'     => $label,
			);
		}
		$sign      = $delta > 0 ? '+' : '-';
		$magnitude = number_format_i18n( abs( $delta ), 1 );
		if ( 'position' === $kind ) {
			$display = $sign . $magnitude;
			$tone    = $delta < 0 ? 'good' : 'bad';
		} else {
			/* translators: %s: signed number of percentage points, e.g. +1.3 */
			$display = sprintf( __( '%s pts', 'ayzeo-geo-seo' ), $sign . $magnitude );
			$tone    = $delta > 0 ? 'good' : 'bad';
		}
		return array(
			'value'     => $delta,
			'display'   => $display,
			'direction' => $delta > 0 ? 'up' : 'down',
			'tone'      => $tone,
			'label'     => $label,
		);
	}

	/**
	 * One row of the competitor table.
	 *
	 * @param array $row    Serialised ranking row.
	 * @param bool  $is_own Whether this is the project's own brand.
	 * @return array
	 */
	public static function brand_row( array $row, $is_own ) {
		$sentiment = isset( $row['sentiment'] ) && is_array( $row['sentiment'] ) ? $row['sentiment'] : array();
		$position  = isset( $row['avgMentionPosition'] ) && is_numeric( $row['avgMentionPosition'] ) ? (float) $row['avgMentionPosition'] : null;
		$favicon   = isset( $row['faviconUrl'] ) && is_string( $row['faviconUrl'] ) ? esc_url_raw( $row['faviconUrl'], array( 'http', 'https' ) ) : '';
		return array(
			'rank'               => isset( $row['rank'] ) && is_numeric( $row['rank'] ) ? (int) $row['rank'] : null,
			'name'               => isset( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '',
			'domain'             => isset( $row['domain'] ) ? sanitize_text_field( (string) $row['domain'] ) : '',
			'faviconUrl'         => $favicon,
			'visibilityShare'    => isset( $row['visibilityShare'] ) && is_numeric( $row['visibilityShare'] ) ? round( (float) $row['visibilityShare'], 1 ) : null,
			'mentionRate'        => isset( $row['mentionRate'] ) && is_numeric( $row['mentionRate'] ) ? round( (float) $row['mentionRate'], 1 ) : null,
			'citationRate'       => isset( $row['urlCitationRate'] ) && is_numeric( $row['urlCitationRate'] ) ? round( (float) $row['urlCitationRate'], 1 ) : null,
			'avgMentionPosition' => null === $position ? null : round( $position, 1 ),
			'positionDisplay'    => null === $position ? __( 'Not mentioned yet', 'ayzeo-geo-seo' ) : number_format_i18n( $position, 1 ),
			'sentiment'          => array(
				'positive' => isset( $sentiment['positive'] ) ? max( 0, (int) $sentiment['positive'] ) : 0,
				'neutral'  => isset( $sentiment['neutral'] ) ? max( 0, (int) $sentiment['neutral'] ) : 0,
				'negative' => isset( $sentiment['negative'] ) ? max( 0, (int) $sentiment['negative'] ) : 0,
			),
			'isOwn'              => (bool) $is_own,
		);
	}

	/**
	 * Whether the KPI tiles are period averages that match the chart ('period')
	 * or the latest result per prompt regardless of the window ('latest', the
	 * platform's fallback when the enabled models produced nothing inside the
	 * window). Reads kpis.basis; without the flag (older platforms) a last
	 * calculation older than the window start means 'latest'.
	 *
	 * @param array $kpis    Kpis block (basis, lastCalculatedAt).
	 * @param array $prompts Prompts block (lastCalculatedAt).
	 * @param array $window  startDate, endDate.
	 * @return array basis, date (Y-m-d or ''), dateLabel (site date format or ''), label.
	 */
	public static function basis( array $kpis, array $prompts, array $window ) {
		$last = '';
		foreach ( array( isset( $kpis['lastCalculatedAt'] ) ? $kpis['lastCalculatedAt'] : null, isset( $prompts['lastCalculatedAt'] ) ? $prompts['lastCalculatedAt'] : null ) as $candidate ) {
			if ( is_string( $candidate ) && '' !== $candidate && strtotime( $candidate ) ) {
				$last = $candidate;
				break;
			}
		}
		$basis = isset( $kpis['basis'] ) && is_string( $kpis['basis'] ) ? strtolower( $kpis['basis'] ) : '';
		if ( ! in_array( $basis, array( 'period', 'latest' ), true ) ) {
			$basis = 'period';
			$start = isset( $window['startDate'] ) && is_string( $window['startDate'] ) ? strtotime( $window['startDate'] . ' UTC' ) : false;
			$stamp = '' !== $last ? strtotime( $last ) : false;
			if ( $start && $stamp && $stamp < $start ) {
				$basis = 'latest';
			}
		}
		$date       = '' !== $last ? gmdate( 'Y-m-d', strtotime( $last ) ) : '';
		$date_label = '' !== $last ? wp_date( get_option( 'date_format' ), strtotime( $last ) ) : '';
		$label      = '';
		if ( 'latest' === $basis ) {
			$label = '' !== $date_label
				/* translators: %s: date of the last prompt run */
				? sprintf( __( 'Latest results from %s. No prompt runs in the selected range.', 'ayzeo-geo-seo' ), $date_label )
				: __( 'Latest results. No prompt runs in the selected range.', 'ayzeo-geo-seo' );
		}
		return array(
			'basis'     => $basis,
			'date'      => $date,
			'dateLabel' => $date_label,
			'label'     => $label,
		);
	}

	/**
	 * Technical score block.
	 *
	 * @param mixed $block { score, analysisId, url, analyzedAt } or null.
	 * @return array|null
	 */
	private static function technical_score( $block ) {
		if ( ! is_array( $block ) ) {
			return null;
		}
		return array(
			'score'      => isset( $block['score'] ) && is_numeric( $block['score'] ) ? (int) $block['score'] : null,
			'analysisId' => isset( $block['analysisId'] ) ? sanitize_text_field( (string) $block['analysisId'] ) : '',
			'url'        => isset( $block['url'] ) ? esc_url_raw( (string) $block['url'] ) : '',
			'analyzedAt' => self::format_date( isset( $block['analyzedAt'] ) ? $block['analyzedAt'] : null ),
		);
	}

	/**
	 * Deep links from the payload with the stored project links as fallback.
	 *
	 * @param array $data     Summary data.
	 * @param array $fallback Project deep links.
	 * @return array<string,string>
	 */
	private static function deep_links( array $data, array $fallback ) {
		$links = array();
		$raw   = isset( $data['deepLinks'] ) && is_array( $data['deepLinks'] ) ? $data['deepLinks'] : array();
		foreach ( array( 'citationAnalytics', 'prompts', 'analyses', 'competitors', 'dashboard', 'billing' ) as $key ) {
			$url = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? esc_url_raw( $raw[ $key ] ) : '';
			if ( '' === $url && isset( $fallback[ $key ] ) && is_string( $fallback[ $key ] ) ) {
				$url = esc_url_raw( $fallback[ $key ] );
			}
			if ( '' === $url && 'competitors' === $key ) {
				$url = isset( $links['citationAnalytics'] ) ? $links['citationAnalytics'] : '';
			}
			$links[ $key ] = $url;
		}
		return $links;
	}

	/**
	 * KPI block or an empty array.
	 *
	 * @param array  $kpis Kpis map.
	 * @param string $key  Block key.
	 * @return array
	 */
	private static function block( array $kpis, $key ) {
		return isset( $kpis[ $key ] ) && is_array( $kpis[ $key ] ) ? $kpis[ $key ] : array();
	}

	/**
	 * Sanitised model keys.
	 *
	 * @param mixed $models List.
	 * @return string[]
	 */
	private static function models( $models ) {
		$out = array();
		if ( is_array( $models ) ) {
			foreach ( $models as $model ) {
				if ( is_scalar( $model ) ) {
					$out[] = sanitize_key( (string) $model );
				}
			}
		}
		return $out;
	}

	/**
	 * "7 Aug 2026 to 6 Sep 2026" from the window dates.
	 *
	 * @param array $window startDate, endDate (YYYY-MM-DD).
	 * @return string
	 */
	private static function window_label( array $window ) {
		$start = isset( $window['startDate'] ) ? strtotime( (string) $window['startDate'] . ' UTC' ) : false;
		$end   = isset( $window['endDate'] ) ? strtotime( (string) $window['endDate'] . ' UTC' ) : false;
		if ( ! $start || ! $end ) {
			return '';
		}
		$format = get_option( 'date_format' );
		/* translators: 1: start date, 2: end date */
		return sprintf( __( '%1$s to %2$s', 'ayzeo-geo-seo' ), wp_date( $format, $start, new \DateTimeZone( 'UTC' ) ), wp_date( $format, $end, new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * Localised date and time for an ISO timestamp, empty when absent.
	 *
	 * @param mixed $value Timestamp.
	 * @return string
	 */
	public static function format_date( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$timestamp = strtotime( $value );
		return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : '';
	}
}
