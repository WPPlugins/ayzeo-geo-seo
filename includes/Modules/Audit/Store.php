<?php
/**
 * Storage of local audit results.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table {prefix}ayzeo_audit_pages: one row per audited page per run. A page
 * that is rescanned inside a run gets a second row; readers always take the
 * newest row per url_hash.
 */
class Store {

	const TABLE = 'ayzeo_audit_pages';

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
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url varchar(2048) NOT NULL DEFAULT '',
			url_hash char(40) NOT NULL DEFAULT '',
			mode varchar(16) NOT NULL DEFAULT 'rendered',
			score tinyint(3) unsigned DEFAULT NULL,
			checks longtext,
			evidence longtext,
			extras longtext,
			issues_count smallint(5) unsigned NOT NULL DEFAULT 0,
			http_status smallint(5) unsigned DEFAULT NULL,
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			scanned_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			run_id varchar(36) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY url_hash (url_hash),
			KEY scanned_at (scanned_at),
			KEY run_id (run_id)
		) $collate;";
	}

	/**
	 * Hash used to find rows for a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function url_hash( $url ) {
		return sha1( untrailingslashit( strtolower( (string) $url ) ) );
	}

	/**
	 * Table name with prefix.
	 *
	 * @return string
	 */
	protected function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Inserts a page row.
	 *
	 * @param array $row post_id, url, mode, score, checks, evidence, extras, issues_count, http_status, duration_ms, run_id.
	 * @return int Row id, 0 on failure.
	 */
	public function insert( array $row ) {
		global $wpdb;

		$data = array(
			'post_id'      => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
			'url'          => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'] ) : '',
			'url_hash'     => self::url_hash( isset( $row['url'] ) ? $row['url'] : '' ),
			'mode'         => isset( $row['mode'] ) && 'content_only' === $row['mode'] ? 'content_only' : 'rendered',
			'score'        => isset( $row['score'] ) && null !== $row['score'] ? max( 0, min( 100, (int) $row['score'] ) ) : null,
			'checks'       => wp_json_encode( isset( $row['checks'] ) && is_array( $row['checks'] ) ? $row['checks'] : array() ),
			'evidence'     => wp_json_encode( isset( $row['evidence'] ) && is_array( $row['evidence'] ) ? $row['evidence'] : array() ),
			'extras'       => wp_json_encode( isset( $row['extras'] ) && is_array( $row['extras'] ) ? $row['extras'] : array() ),
			'issues_count' => isset( $row['issues_count'] ) ? max( 0, (int) $row['issues_count'] ) : 0,
			'http_status'  => isset( $row['http_status'] ) && null !== $row['http_status'] ? (int) $row['http_status'] : null,
			'duration_ms'  => isset( $row['duration_ms'] ) ? max( 0, (int) $row['duration_ms'] ) : 0,
			'scanned_at'   => isset( $row['scanned_at'] ) ? (string) $row['scanned_at'] : current_time( 'mysql', true ),
			'run_id'       => isset( $row['run_id'] ) ? sanitize_text_field( (string) $row['run_id'] ) : '',
		);

		$formats = array();
		foreach ( $data as $key => $value ) {
			if ( null === $value ) {
				continue;
			}
			$formats[ $key ] = in_array( $key, array( 'post_id', 'score', 'issues_count', 'http_status', 'duration_ms' ), true ) ? '%d' : '%s';
		}
		$data = array_filter(
			$data,
			static function ( $value ) {
				return null !== $value;
			}
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert( $this->table(), $data, array_values( $formats ) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Newest row for a post.
	 *
	 * @param int $post_id Post id.
	 * @return array|null Decoded row.
	 */
	public function latest_for_post( $post_id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id DESC LIMIT 1", (int) $post_id ), ARRAY_A );
		return is_array( $row ) ? $this->decode( $row ) : null;
	}

	/**
	 * Newest row for a URL.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	public function latest_for_url( $url ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE url_hash = %s ORDER BY id DESC LIMIT 1", self::url_hash( $url ) ), ARRAY_A );
		return is_array( $row ) ? $this->decode( $row ) : null;
	}

	/**
	 * One row by id.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );
		return is_array( $row ) ? $this->decode( $row ) : null;
	}

	/**
	 * The most recent run: run_id, first and last scanned_at, page count.
	 *
	 * @return array|null
	 */
	public function latest_run() {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$run_id = $wpdb->get_var( "SELECT run_id FROM {$table} WHERE run_id <> '' ORDER BY id DESC LIMIT 1" );
		if ( ! is_string( $run_id ) || '' === $run_id ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT run_id, MIN(scanned_at) AS started_at, MAX(scanned_at) AS finished_at, COUNT(DISTINCT url_hash) AS pages FROM {$table} WHERE run_id = %s", $run_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['pages'] = (int) $row['pages'];
		return $row;
	}

	/**
	 * Newest row per page inside a run, worst pages first.
	 *
	 * @param string $run_id Run id.
	 * @return array[] Decoded rows.
	 */
	public function pages_for_run( $run_id ) {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.* FROM {$table} p INNER JOIN ( SELECT url_hash, MAX(id) AS id FROM {$table} WHERE run_id = %s GROUP BY url_hash ) m ON m.id = p.id ORDER BY (p.score IS NULL) ASC, p.issues_count DESC, p.score ASC, p.id ASC", (string) $run_id ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $this->decode( $row );
			}
		}
		return $out;
	}

	/**
	 * Pages of the latest run.
	 *
	 * @return array[]
	 */
	public function latest_pages() {
		$run = $this->latest_run();
		return $run ? $this->pages_for_run( $run['run_id'] ) : array();
	}

	/**
	 * Mean score, counts and failing checks over the latest run.
	 *
	 * @param string|null $run_id Run id, default latest.
	 * @return array score (int|null), pages, scored_pages, issues_by_check (id => count), page_issues, site_checks (id => value), scanned_at, run_id
	 */
	public function site_summary( $run_id = null ) {
		if ( null === $run_id ) {
			$run    = $this->latest_run();
			$run_id = $run ? $run['run_id'] : '';
		}
		$summary = array(
			'run_id'          => (string) $run_id,
			'score'           => null,
			'pages'           => 0,
			'scored_pages'    => 0,
			'page_issues'     => 0,
			'issues_by_check' => array(),
			'site_checks'     => array(),
			'site_evidence'   => array(),
			'scanned_at'      => '',
			'content_only'    => 0,
		);
		if ( '' === $run_id ) {
			return $summary;
		}
		$rows  = $this->pages_for_run( $run_id );
		$total = 0;
		foreach ( $rows as $row ) {
			++$summary['pages'];
			if ( null !== $row['score'] ) {
				++$summary['scored_pages'];
				$total += (int) $row['score'];
			}
			if ( 'content_only' === $row['mode'] ) {
				++$summary['content_only'];
			}
			if ( $row['scanned_at'] > $summary['scanned_at'] ) {
				$summary['scanned_at'] = $row['scanned_at'];
			}
			$summary['page_issues'] += (int) $row['issues_count'];
			$page_checks             = isset( $row['extras']['page_checks'] ) && is_array( $row['extras']['page_checks'] ) ? $row['extras']['page_checks'] : array_keys( $row['checks'] );
			foreach ( $page_checks as $check_id ) {
				if ( array_key_exists( $check_id, $row['checks'] ) && false === $row['checks'][ $check_id ] ) {
					$summary['issues_by_check'][ $check_id ] = isset( $summary['issues_by_check'][ $check_id ] ) ? $summary['issues_by_check'][ $check_id ] + 1 : 1;
				}
			}
			if ( empty( $summary['site_checks'] ) && ! empty( $row['extras']['site_checks'] ) && is_array( $row['extras']['site_checks'] ) ) {
				$summary['site_checks']   = $row['extras']['site_checks'];
				$summary['site_evidence'] = isset( $row['extras']['site_evidence'] ) && is_array( $row['extras']['site_evidence'] ) ? $row['extras']['site_evidence'] : array();
			}
		}
		if ( $summary['scored_pages'] > 0 ) {
			$summary['score'] = (int) round( $total / $summary['scored_pages'] );
		}
		arsort( $summary['issues_by_check'] );
		return $summary;
	}

	/**
	 * Compact site score for other modules (Overview, dashboard widget):
	 * score (int|null), pages, issues (page issues plus failing site checks),
	 * finished_at (GMT MySQL datetime of the newest row), run_id.
	 *
	 * @return array
	 */
	public function latest_score() {
		$summary = $this->site_summary();
		$site    = 0;
		foreach ( $summary['site_checks'] as $value ) {
			if ( false === $value ) {
				++$site;
			}
		}
		return array(
			'score'       => $summary['score'],
			'pages'       => (int) $summary['pages'],
			'issues'      => (int) $summary['page_issues'] + $site,
			'page_issues' => (int) $summary['page_issues'],
			'site_issues' => $site,
			'finished_at' => (string) $summary['scanned_at'],
			'run_id'      => (string) $summary['run_id'],
		);
	}

	/**
	 * Previous rows of a post, newest first.
	 *
	 * @param int $post_id Post id.
	 * @param int $limit   Rows.
	 * @return array[] id, score, issues_count, mode, scanned_at, run_id
	 */
	public function history_for_post( $post_id, $limit = 10 ) {
		global $wpdb;
		$table = $this->table();
		$limit = max( 1, min( 100, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, score, issues_count, mode, http_status, scanned_at, run_id FROM {$table} WHERE post_id = %d ORDER BY id DESC LIMIT %d", (int) $post_id, $limit ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'           => (int) $row['id'],
				'score'        => null === $row['score'] ? null : (int) $row['score'],
				'issues_count' => (int) $row['issues_count'],
				'mode'         => (string) $row['mode'],
				'http_status'  => null === $row['http_status'] ? null : (int) $row['http_status'],
				'scanned_at'   => (string) $row['scanned_at'],
				'run_id'       => (string) $row['run_id'],
			);
		}
		return $out;
	}

	/**
	 * Score chips for many posts at once (list tables).
	 *
	 * @param int[] $post_ids Post ids.
	 * @return array post_id => array( score, issues_count, scanned_at, id )
	 */
	public function latest_for_posts( array $post_ids ) {
		global $wpdb;
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		if ( empty( $post_ids ) ) {
			return array();
		}
		$table        = $this->table();
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.id, p.post_id, p.score, p.issues_count, p.scanned_at, p.mode FROM {$table} p INNER JOIN ( SELECT post_id, MAX(id) AS id FROM {$table} WHERE post_id IN ({$placeholders}) GROUP BY post_id ) m ON m.id = p.id", $post_ids ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['post_id'] ] = array(
				'id'           => (int) $row['id'],
				'score'        => null === $row['score'] ? null : (int) $row['score'],
				'issues_count' => (int) $row['issues_count'],
				'scanned_at'   => (string) $row['scanned_at'],
				'mode'         => (string) $row['mode'],
			);
		}
		return $out;
	}

	/**
	 * Removes rows older than the retention window, except the newest row of
	 * every page.
	 *
	 * @param int $days Retention in days.
	 * @return int Rows deleted.
	 */
	public function prune( $days = 180 ) {
		global $wpdb;
		$table  = $this->table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE p FROM {$table} p INNER JOIN ( SELECT url_hash, MAX(id) AS id FROM {$table} GROUP BY url_hash ) m ON m.url_hash = p.url_hash AND m.id <> p.id WHERE p.scanned_at < %s", $cutoff ) );
		return (int) $deleted;
	}

	/**
	 * Deletes every row of a run (cancel before completion).
	 *
	 * @param string $run_id Run id.
	 * @return void
	 */
	public function delete_run( $run_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $this->table(), array( 'run_id' => (string) $run_id ), array( '%s' ) );
	}

	/**
	 * Number of stored rows.
	 *
	 * @return int
	 */
	public function count() {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Decodes the JSON columns and casts scalars.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	public function decode( array $row ) {
		foreach ( array( 'checks', 'evidence', 'extras' ) as $column ) {
			$decoded        = isset( $row[ $column ] ) && is_string( $row[ $column ] ) ? json_decode( $row[ $column ], true ) : null;
			$row[ $column ] = is_array( $decoded ) ? $decoded : array();
		}
		$row['id']           = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$row['post_id']      = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
		$row['score']        = isset( $row['score'] ) && null !== $row['score'] && '' !== $row['score'] ? (int) $row['score'] : null;
		$row['issues_count'] = isset( $row['issues_count'] ) ? (int) $row['issues_count'] : 0;
		$row['http_status']  = isset( $row['http_status'] ) && null !== $row['http_status'] && '' !== $row['http_status'] ? (int) $row['http_status'] : null;
		$row['duration_ms']  = isset( $row['duration_ms'] ) ? (int) $row['duration_ms'] : 0;
		$row['mode']         = isset( $row['mode'] ) ? (string) $row['mode'] : 'rendered';
		$row['url']          = isset( $row['url'] ) ? (string) $row['url'] : '';
		$row['scanned_at']   = isset( $row['scanned_at'] ) ? (string) $row['scanned_at'] : '';
		$row['run_id']       = isset( $row['run_id'] ) ? (string) $row['run_id'] : '';
		return $row;
	}
}
