<?php
/**
 * Local storage of platform analyses.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Analysis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table {prefix}ayzeo_analyses, one row per platform analysis id (upsert).
 *
 * The results column holds the structured resultsV2 payload (checks,
 * performance, scannerDetails, recommendations, suggestedSnippets) of the
 * platform's GET /analyses/:id envelope; older platform versions without
 * resultsV2 fall back to the legacy flat results map. Screenshots are never
 * stored: they are streamed on demand through the plugin's screenshot proxy.
 */
final class Store {

	const TABLE       = 'ayzeo_analyses';
	const CACHE_GROUP = 'ayzeo';

	/**
	 * Keys dropped from every stored payload (binary or oversized blobs).
	 *
	 * @var string[]
	 */
	private static $dropped_keys = array( 'screenshot', 'screenshotBase64', 'screenshot_base64', 'aiPageMarkdown', 'suggest_ai_content_md' );

	/**
	 * CREATE TABLE statement for dbDelta.
	 *
	 * @return string
	 */
	public static function schema() {
		global $wpdb;
		$table   = $wpdb->prefix . self::TABLE;
		$collate = $wpdb->get_charset_collate();
		return "CREATE TABLE $table (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			ayzeo_id varchar(255) NOT NULL,
			url varchar(255) NOT NULL,
			type varchar(50) NOT NULL,
			score_percent int(3) DEFAULT 0,
			status varchar(50) NOT NULL,
			iframe_url text,
			results longtext,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY ayzeo_id (ayzeo_id)
		) $collate;";
	}

	/**
	 * Table row for an analysis object from the platform. Pure: no database,
	 * no screenshot, resultsV2 preferred over the legacy flat map.
	 *
	 * @param array $analysis Analysis object (GET /analyses/:id shape).
	 * @return array|null Column => value, null when the object has no id.
	 */
	public static function row_from_analysis( array $analysis ) {
		if ( empty( $analysis['id'] ) || ! is_scalar( $analysis['id'] ) ) {
			return null;
		}

		$results = self::results_from_analysis( $analysis );

		return array(
			'ayzeo_id'      => sanitize_text_field( (string) $analysis['id'] ),
			'url'           => isset( $analysis['url'] ) ? esc_url_raw( (string) $analysis['url'] ) : '',
			'type'          => isset( $analysis['type'] ) ? sanitize_text_field( (string) $analysis['type'] ) : 'advanced',
			'score_percent' => isset( $analysis['scorePercent'] ) && is_numeric( $analysis['scorePercent'] ) ? (int) $analysis['scorePercent'] : 0,
			'status'        => isset( $analysis['status'] ) ? sanitize_text_field( (string) $analysis['status'] ) : 'completed',
			'iframe_url'    => isset( $analysis['iframeUrl'] ) ? esc_url_raw( (string) $analysis['iframeUrl'] ) : '',
			'results'       => wp_json_encode( $results ),
			'created_at'    => self::created_at( isset( $analysis['createdAt'] ) ? $analysis['createdAt'] : '' ),
		);
	}

	/**
	 * The payload stored in the results column: resultsV2 when present, else
	 * the legacy flat map, always without screenshot and AI page blobs, plus
	 * the dashboard link so the results view can deep link later.
	 *
	 * @param array $analysis Analysis object.
	 * @return array
	 */
	public static function results_from_analysis( array $analysis ) {
		if ( isset( $analysis['resultsV2'] ) && is_array( $analysis['resultsV2'] ) ) {
			$results            = $analysis['resultsV2'];
			$results['version'] = 2;
		} elseif ( isset( $analysis['results'] ) && is_array( $analysis['results'] ) ) {
			$results            = $analysis['results'];
			$results['version'] = 1;
		} else {
			$results = array( 'version' => 2 );
		}
		foreach ( self::$dropped_keys as $key ) {
			unset( $results[ $key ] );
		}
		if ( isset( $analysis['dashboardUrl'] ) && is_string( $analysis['dashboardUrl'] ) ) {
			$results['dashboardUrl'] = esc_url_raw( $analysis['dashboardUrl'] );
		}
		return $results;
	}

	/**
	 * An analysis object without the screenshot and AI page blobs in either
	 * results shape (for answers that relay the whole object to the browser).
	 *
	 * @param array $analysis Analysis object.
	 * @return array
	 */
	public static function strip_blobs( array $analysis ) {
		foreach ( self::$dropped_keys as $key ) {
			unset( $analysis[ $key ], $analysis['results'][ $key ], $analysis['resultsV2'][ $key ] );
		}
		return $analysis;
	}

	/**
	 * Local datetime for the created_at column from the platform timestamp.
	 *
	 * @param mixed $created_at ISO 8601 timestamp from the platform.
	 * @return string MySQL datetime in the site timezone.
	 */
	private static function created_at( $created_at ) {
		if ( is_string( $created_at ) && '' !== $created_at ) {
			$timestamp = strtotime( $created_at );
			if ( $timestamp ) {
				return get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ) );
			}
		}
		return current_time( 'mysql' );
	}

	/**
	 * Upserts an analysis object from the platform by its id.
	 *
	 * @param array $analysis Analysis object.
	 * @return bool Whether a row was written.
	 */
	public function save( array $analysis ) {
		global $wpdb;

		$row = self::row_from_analysis( $analysis );
		if ( null === $row ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$written = $wpdb->replace(
			$wpdb->prefix . self::TABLE,
			$row,
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		wp_cache_delete( 'recent_analyses', self::CACHE_GROUP );
		return false !== $written;
	}

	/**
	 * Most recent analyses, newest first (without results).
	 *
	 * @param int $limit Number of rows.
	 * @return array[]
	 */
	public function recent( $limit = 5 ) {
		global $wpdb;

		$limit  = max( 1, min( 50, (int) $limit ) );
		$cached = wp_cache_get( 'recent_analyses', self::CACHE_GROUP );
		if ( is_array( $cached ) && count( $cached ) >= $limit ) {
			return array_slice( $cached, 0, $limit );
		}

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, ayzeo_id, url, type, score_percent, status, iframe_url, created_at FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d", max( $limit, 10 ) ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		wp_cache_set( 'recent_analyses', $rows, self::CACHE_GROUP, 300 );
		return array_slice( $rows, 0, $limit );
	}

	/**
	 * Latest analysis row or null.
	 *
	 * @return array|null
	 */
	public function latest() {
		$rows = $this->recent( 1 );
		return empty( $rows ) ? null : $rows[0];
	}

	/**
	 * Latest analysis row of one URL (trailing slash ignored), without results.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	public function latest_for_url( $url ) {
		global $wpdb;

		$bare = untrailingslashit( esc_url_raw( (string) $url ) );
		if ( '' === $bare ) {
			return null;
		}
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, ayzeo_id, url, type, score_percent, status, iframe_url, created_at FROM {$table} WHERE url = %s OR url = %s ORDER BY created_at DESC, id DESC LIMIT 1", $bare, $bare . '/' ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * One analysis row by platform id, without results.
	 *
	 * @param string $ayzeo_id Platform analysis id.
	 * @return array|null
	 */
	public function find( $ayzeo_id ) {
		global $wpdb;

		$ayzeo_id = sanitize_text_field( (string) $ayzeo_id );
		if ( '' === $ayzeo_id ) {
			return null;
		}
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, ayzeo_id, url, type, score_percent, status, iframe_url, created_at FROM {$table} WHERE ayzeo_id = %s", $ayzeo_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Stored results payload of one analysis.
	 *
	 * @param string $ayzeo_id Platform analysis id.
	 * @return array|null
	 */
	public function results( $ayzeo_id ) {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$json = $wpdb->get_var( $wpdb->prepare( "SELECT results FROM {$table} WHERE ayzeo_id = %s", sanitize_text_field( (string) $ayzeo_id ) ) );
		if ( ! is_string( $json ) ) {
			return null;
		}
		$decoded = json_decode( $json, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Rebuilds the platform analysis object from a stored row and its results,
	 * the shape Results::build() and the results view expect.
	 *
	 * @param array      $row     Table row.
	 * @param array|null $results Decoded results column, fetched when null.
	 * @return array
	 */
	public function to_analysis( array $row, $results = null ) {
		if ( null === $results ) {
			$results = $this->results( $row['ayzeo_id'] );
		}
		$results  = is_array( $results ) ? $results : array();
		$analysis = array(
			'id'           => (string) $row['ayzeo_id'],
			'url'          => (string) $row['url'],
			'scorePercent' => '' === (string) $row['score_percent'] ? null : (int) $row['score_percent'],
			'status'       => (string) $row['status'],
			'type'         => (string) $row['type'],
			'createdAt'    => (string) $row['created_at'],
			'iframeUrl'    => (string) $row['iframe_url'],
			'dashboardUrl' => isset( $results['dashboardUrl'] ) ? (string) $results['dashboardUrl'] : '',
			'stored'       => true,
		);
		unset( $results['dashboardUrl'] );
		if ( isset( $results['version'] ) && 1 === (int) $results['version'] ) {
			unset( $results['version'] );
			$analysis['results'] = $results;
		} else {
			unset( $results['version'] );
			$analysis['resultsV2'] = $results;
		}
		return $analysis;
	}
}
