<?php
/**
 * Reads stored platform analyses for a URL.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks up the Analysis module's table ({prefix}ayzeo_analyses) for the newest
 * completed platform scan of a URL and normalises its results. Both shapes
 * the platform emits are understood: the flat legacy map plugin 1.x stored
 * (check columns, suggested_* snippets, detailed_recommendations) and the
 * structured resultsV2 payload (checks, performance, suggestedSnippets,
 * recommendations).
 */
final class PlatformResults {

	const TABLE = 'ayzeo_analyses';

	/**
	 * Platform check ids merged into the local report (guide 8.7).
	 */
	const EXTRA_CHECKS = array(
		'has_ai_links',
		'valuable_unique_content',
		'seo_optimized',
		'search_enginge_relevance',
		'llm_chatbot_relevant',
		'is_llmstxt_valid',
	);

	const PERF_FIELDS = array( 'perf_lcp_ms', 'perf_cls_score', 'perf_tbt_ms', 'perf_dom_nodes', 'perf_rating', 'has_no_render_blocking' );

	/**
	 * Newest stored analysis for a URL (with or without trailing slash, any scheme), or null.
	 *
	 * @param string $url URL.
	 * @return array|null id, ayzeo_id, url, score, status, iframe_url, created_at, checks, performance, snippets, recommendations, scanner_details
	 */
	public function latest_for_url( $url ) {
		global $wpdb;
		$forms = self::url_forms( $url );
		if ( empty( $forms ) ) {
			return null;
		}
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return null;
		}
		$placeholders = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, ayzeo_id, url, score_percent, status, iframe_url, results, created_at FROM {$table} WHERE url IN ({$placeholders}) ORDER BY created_at DESC, id DESC LIMIT 1", $forms ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		return self::normalise( $row );
	}

	/**
	 * URL variants the platform may have stored.
	 *
	 * @param string $url URL.
	 * @return string[]
	 */
	public static function url_forms( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return array();
		}
		$bare  = preg_replace( '#^https?://#i', '', $url );
		$bare  = untrailingslashit( (string) $bare );
		$forms = array();
		foreach ( array( 'https://', 'http://' ) as $scheme ) {
			$forms[] = $scheme . $bare;
			$forms[] = $scheme . $bare . '/';
			if ( 0 === stripos( $bare, 'www.' ) ) {
				$forms[] = $scheme . substr( $bare, 4 );
				$forms[] = $scheme . substr( $bare, 4 ) . '/';
			} else {
				$forms[] = $scheme . 'www.' . $bare;
				$forms[] = $scheme . 'www.' . $bare . '/';
			}
		}
		return array_values( array_unique( $forms ) );
	}

	/**
	 * Normalises a stored row.
	 *
	 * @param array $row Row with a JSON results column.
	 * @return array
	 */
	public static function normalise( array $row ) {
		$results = isset( $row['results'] ) && is_string( $row['results'] ) ? json_decode( $row['results'], true ) : ( isset( $row['results'] ) && is_array( $row['results'] ) ? $row['results'] : null );
		$results = is_array( $results ) ? $results : array();
		$v2      = isset( $results['resultsV2'] ) && is_array( $results['resultsV2'] ) ? $results['resultsV2'] : ( isset( $results['checks'] ) && is_array( $results['checks'] ) ? $results : null );

		$checks = array();
		$source = null !== $v2 && isset( $v2['checks'] ) && is_array( $v2['checks'] ) ? $v2['checks'] : $results;
		foreach ( $source as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^[a-z_]+$/', $key ) && ( is_bool( $value ) || null === $value || is_int( $value ) ) ) {
				$checks[ $key ] = $value;
			}
		}

		$performance = array();
		$perf_source = null !== $v2 && isset( $v2['performance'] ) && is_array( $v2['performance'] ) ? $v2['performance'] : $results;
		foreach ( self::PERF_FIELDS as $field ) {
			$performance[ $field ] = array_key_exists( $field, $perf_source ) ? $perf_source[ $field ] : null;
		}
		if ( isset( $performance['has_no_render_blocking'] ) ) {
			$checks['has_no_render_blocking'] = $performance['has_no_render_blocking'];
		}

		$snippets = array(
			'metaTags' => null,
			'jsonLd'   => null,
			'llmsTxt'  => null,
		);
		if ( null !== $v2 && isset( $v2['suggestedSnippets'] ) && is_array( $v2['suggestedSnippets'] ) ) {
			foreach ( array_keys( $snippets ) as $key ) {
				$snippets[ $key ] = isset( $v2['suggestedSnippets'][ $key ] ) && is_string( $v2['suggestedSnippets'][ $key ] ) && '' !== trim( $v2['suggestedSnippets'][ $key ] ) ? $v2['suggestedSnippets'][ $key ] : null;
			}
		}
		$flat_map = array(
			'metaTags' => 'suggested_meta_attr',
			'jsonLd'   => 'json_ld_suggested_content',
			'llmsTxt'  => 'suggested_llmstxt_content',
		);
		foreach ( $flat_map as $key => $column ) {
			if ( null === $snippets[ $key ] && isset( $results[ $column ] ) && is_string( $results[ $column ] ) && '' !== trim( $results[ $column ] ) ) {
				$snippets[ $key ] = $results[ $column ];
			}
		}

		$recommendations = array();
		if ( null !== $v2 && isset( $v2['recommendations'] ) && is_array( $v2['recommendations'] ) ) {
			$recommendations = $v2['recommendations'];
		} elseif ( isset( $results['detailed_recommendations'] ) ) {
			$recommendations = self::parse_recommendations( $results['detailed_recommendations'] );
		} elseif ( null !== $v2 && isset( $v2['detailedRecommendations'] ) ) {
			$recommendations = self::parse_recommendations( $v2['detailedRecommendations'] );
		}
		$recommendations = self::clean_recommendations( $recommendations );

		$scanner = null;
		if ( null !== $v2 && isset( $v2['scannerDetails'] ) && is_array( $v2['scannerDetails'] ) ) {
			$scanner = $v2['scannerDetails'];
		} elseif ( isset( $results['scanner_details'] ) ) {
			$scanner = is_array( $results['scanner_details'] ) ? $results['scanner_details'] : json_decode( (string) $results['scanner_details'], true );
			$scanner = is_array( $scanner ) ? $scanner : null;
		}

		return array(
			'id'              => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'ayzeo_id'        => isset( $row['ayzeo_id'] ) ? (string) $row['ayzeo_id'] : '',
			'url'             => isset( $row['url'] ) ? (string) $row['url'] : '',
			'score'           => isset( $row['score_percent'] ) && '' !== (string) $row['score_percent'] ? (int) $row['score_percent'] : null,
			'status'          => isset( $row['status'] ) ? (string) $row['status'] : '',
			'iframe_url'      => isset( $row['iframe_url'] ) ? (string) $row['iframe_url'] : '',
			'created_at'      => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
			'checks'          => $checks,
			'performance'     => $performance,
			'snippets'        => $snippets,
			'recommendations' => $recommendations,
			'scanner_details' => $scanner,
		);
	}

	/**
	 * Only the platform-only checks of a normalised analysis.
	 *
	 * @param array $analysis normalise() result.
	 * @return array id => value
	 */
	public static function extra_checks( array $analysis ) {
		$out = array();
		foreach ( self::EXTRA_CHECKS as $id ) {
			if ( isset( $analysis['checks'] ) && array_key_exists( $id, $analysis['checks'] ) ) {
				$out[ $id ] = $analysis['checks'][ $id ];
			}
		}
		if ( isset( $analysis['performance']['perf_rating'] ) && null !== $analysis['performance']['perf_rating'] ) {
			$out['perf_rating'] = $analysis['performance']['perf_rating'];
		}
		return $out;
	}

	/**
	 * Parses the recommendations column (JSON string or array).
	 *
	 * @param mixed $raw Raw value.
	 * @return array
	 */
	private static function parse_recommendations( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Keeps only well-formed recommendation entries with scalar strings.
	 *
	 * @param array $list Raw list.
	 * @return array[] category, title, description, suggestions
	 */
	private static function clean_recommendations( array $list ) {
		$out = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$suggestions = array();
			if ( isset( $item['suggestions'] ) && is_array( $item['suggestions'] ) ) {
				foreach ( $item['suggestions'] as $suggestion ) {
					if ( is_scalar( $suggestion ) ) {
						$suggestions[] = (string) $suggestion;
					}
				}
			}
			$out[] = array(
				'category'    => isset( $item['category'] ) && is_scalar( $item['category'] ) ? (string) $item['category'] : '',
				'title'       => isset( $item['title'] ) && is_scalar( $item['title'] ) ? (string) $item['title'] : '',
				'description' => isset( $item['description'] ) && is_scalar( $item['description'] ) ? (string) $item['description'] : '',
				'suggestions' => $suggestions,
			);
		}
		return $out;
	}
}
