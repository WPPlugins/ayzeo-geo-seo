<?php
/**
 * IndexNow submission queue and log.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table {prefix}ayzeo_indexnow_log. Every row is one URL with an action
 * (add or remove) and a status: pending (waiting for the dispatcher), sent,
 * failed, skipped (eligibility said no, message carries the reason) or
 * paused (the endpoint answered 403 and the module is on hold).
 */
class Queue {

	const TABLE = 'ayzeo_indexnow_log';

	const ACTION_ADD    = 'add';
	const ACTION_REMOVE = 'remove';

	const STATUS_PENDING = 'pending';
	const STATUS_SENT    = 'sent';
	const STATUS_FAILED  = 'failed';
	const STATUS_SKIPPED = 'skipped';
	const STATUS_PAUSED  = 'paused';

	const CHUNK = 500;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Eligibility.
	 *
	 * @var Eligibility
	 */
	protected $eligibility;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings    Module settings.
	 * @param Eligibility $eligibility Eligibility rules.
	 */
	public function __construct( Settings $settings, Eligibility $eligibility ) {
		$this->settings    = $settings;
		$this->eligibility = $eligibility;
	}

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
			url varchar(2048) NOT NULL,
			url_hash char(40) NOT NULL,
			action varchar(10) NOT NULL DEFAULT 'add',
			status varchar(10) NOT NULL DEFAULT 'pending',
			http_status smallint(6) DEFAULT NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			message text,
			batch_id varchar(36) DEFAULT NULL,
			created_at datetime NOT NULL,
			sent_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at),
			KEY url_hash (url_hash)
		) $collate;";
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Hash used for dedupe lookups.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function hash( $url ) {
		return sha1( (string) $url );
	}

	/**
	 * Queues one URL. Pending rows with the same URL and action are not
	 * duplicated.
	 *
	 * @param string $url    Absolute URL.
	 * @param string $action add or remove.
	 * @return bool Whether a new pending row was inserted.
	 */
	public function enqueue( $url, $action ) {
		return 1 === $this->enqueue_many( array( $url ), $action );
	}

	/**
	 * Queues many URLs of one action in chunks: one lookup of existing pending
	 * hashes and one multi-row insert per 500 URLs.
	 *
	 * @param string[] $urls   Absolute URLs.
	 * @param string   $action add or remove.
	 * @return int Number of new pending rows.
	 */
	public function enqueue_many( array $urls, $action ) {
		$action   = self::ACTION_REMOVE === $action ? self::ACTION_REMOVE : self::ACTION_ADD;
		$inserted = 0;
		$seen     = array();
		$batch    = array();

		foreach ( $urls as $url ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' === $url ) {
				continue;
			}
			$hash = self::hash( $url );
			if ( isset( $seen[ $hash ] ) ) {
				continue;
			}
			$seen[ $hash ]  = true;
			$batch[ $hash ] = $url;
			if ( count( $batch ) >= self::CHUNK ) {
				$inserted += $this->flush( $batch, $action );
				$batch     = array();
			}
		}
		if ( ! empty( $batch ) ) {
			$inserted += $this->flush( $batch, $action );
		}
		return $inserted;
	}

	/**
	 * Records a URL that was not submitted, with the reason.
	 *
	 * @param string $url    URL, may be empty when the post has none.
	 * @param string $action add or remove.
	 * @param string $reason Eligibility reason code.
	 * @return void
	 */
	public function skip( $url, $action, $reason ) {
		$url    = esc_url_raw( trim( (string) $url ) );
		$action = self::ACTION_REMOVE === $action ? self::ACTION_REMOVE : self::ACTION_ADD;
		$reason = sanitize_key( $reason );
		$hash   = self::hash( $url );
		if ( $this->recent_skip_exists( $hash, $action, $reason ) ) {
			return;
		}
		$this->insert_rows(
			array(
				array(
					'url'      => $url,
					'url_hash' => $hash,
					'action'   => $action,
					'status'   => self::STATUS_SKIPPED,
					'message'  => $reason,
				),
			)
		);
	}

	/**
	 * Dedupes a chunk against pending rows and inserts the rest.
	 *
	 * @param array<string,string> $batch  hash => url.
	 * @param string               $action Action.
	 * @return int Inserted rows.
	 */
	private function flush( array $batch, $action ) {
		$existing = $this->pending_hashes( array_keys( $batch ), $action );
		$rows     = array();
		foreach ( $batch as $hash => $url ) {
			if ( in_array( $hash, $existing, true ) ) {
				continue;
			}
			$rows[] = array(
				'url'      => $url,
				'url_hash' => $hash,
				'action'   => $action,
				'status'   => self::STATUS_PENDING,
				'message'  => '',
			);
		}
		if ( empty( $rows ) ) {
			return 0;
		}
		return $this->insert_rows( $rows );
	}

	/**
	 * Hashes that already have a pending row for the action.
	 *
	 * @param string[] $hashes Hashes.
	 * @param string   $action Action.
	 * @return string[]
	 */
	protected function pending_hashes( array $hashes, $action ) {
		global $wpdb;
		if ( empty( $hashes ) ) {
			return array();
		}
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$params       = array_merge( array( self::STATUS_PENDING, $action ), array_values( $hashes ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT url_hash FROM {$table} WHERE status = %s AND action = %s AND url_hash IN ({$placeholders})", $params ) );
		return is_array( $found ) ? array_map( 'strval', $found ) : array();
	}

	/**
	 * Whether the same skip was logged in the last day.
	 *
	 * @param string $hash   URL hash.
	 * @param string $action Action.
	 * @param string $reason Reason code.
	 * @return bool
	 */
	protected function recent_skip_exists( $hash, $action, $reason ) {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s AND action = %s AND url_hash = %s AND message = %s AND created_at >= %s LIMIT 1", self::STATUS_SKIPPED, $action, $hash, $reason, $since ) );
		return ! empty( $id );
	}

	/**
	 * Multi-row insert.
	 *
	 * @param array[] $rows Rows with url, url_hash, action, status, message.
	 * @return int Inserted rows.
	 */
	protected function insert_rows( array $rows ) {
		global $wpdb;
		if ( empty( $rows ) ) {
			return 0;
		}
		$table  = self::table();
		$now    = current_time( 'mysql', true );
		$values = array();
		$params = array();
		foreach ( $rows as $row ) {
			$values[] = '(%s, %s, %s, %s, %s, %s)';
			$params[] = substr( (string) $row['url'], 0, 2048 );
			$params[] = (string) $row['url_hash'];
			$params[] = (string) $row['action'];
			$params[] = (string) $row['status'];
			$params[] = (string) $row['message'];
			$params[] = $now;
		}
		$sql = "INSERT INTO {$table} (url, url_hash, action, status, message, created_at) VALUES " . implode( ', ', $values );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$result = $wpdb->query( $wpdb->prepare( $sql, $params ) );
		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Oldest pending rows.
	 *
	 * @param int $limit Maximum rows.
	 * @return array[] Rows with id, url, url_hash, action, attempts.
	 */
	public function take( $limit ) {
		global $wpdb;
		$table = self::table();
		$limit = max( 1, min( 10000, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, url_hash, action, attempts FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d", self::STATUS_PENDING, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Updates rows after a dispatch attempt.
	 *
	 * @param int[]       $ids               Row ids.
	 * @param string      $status            New status.
	 * @param int|null    $http              HTTP status of the attempt, null for a transport failure.
	 * @param string      $message           Message.
	 * @param string|null $batch             Batch id.
	 * @param bool        $increment_attempt Whether to count an attempt.
	 * @return void
	 */
	public function mark( array $ids, $status, $http, $message, $batch = null, $increment_attempt = true ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$set          = array( 'status = %s', 'message = %s' );
		$params       = array( (string) $status, (string) $message );
		if ( null === $http ) {
			$set[] = 'http_status = NULL';
		} else {
			$set[]    = 'http_status = %d';
			$params[] = (int) $http;
		}
		if ( null === $batch ) {
			$set[] = 'batch_id = NULL';
		} else {
			$set[]    = 'batch_id = %s';
			$params[] = (string) $batch;
		}
		if ( self::STATUS_SENT === $status ) {
			$set[]    = 'sent_at = %s';
			$params[] = current_time( 'mysql', true );
		} else {
			$set[] = 'sent_at = NULL';
		}
		if ( $increment_attempt ) {
			$set[] = 'attempts = attempts + 1';
		}
		$sql    = "UPDATE {$table} SET " . implode( ', ', $set ) . " WHERE id IN ({$placeholders})";
		$params = array_merge( $params, $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Marks rows that hit the retry ceiling as failed and returns the others.
	 *
	 * @param array[] $rows         Rows from take() with attempts.
	 * @param int     $max_attempts Attempts after which a row fails.
	 * @param string  $message      Failure message.
	 * @param string  $batch        Batch id.
	 * @return array{retry:int[],failed:int[]} Row ids that stay pending and ids that failed.
	 */
	public function retry_or_fail( array $rows, $max_attempts, $message, $batch ) {
		$retry  = array();
		$failed = array();
		foreach ( $rows as $row ) {
			if ( (int) $row['attempts'] + 1 >= (int) $max_attempts ) {
				$failed[] = (int) $row['id'];
			} else {
				$retry[] = (int) $row['id'];
			}
		}
		return array(
			'retry'  => $retry,
			'failed' => $failed,
		);
	}

	/**
	 * Moves every paused row back to pending (after the key was verified).
	 *
	 * @return int Rows changed.
	 */
	public function resume_paused() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, message = '' WHERE status = %s", self::STATUS_PENDING, self::STATUS_PAUSED ) );
		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Whether pending rows exist.
	 *
	 * @return bool
	 */
	public function has_pending() {
		return $this->count_status( self::STATUS_PENDING ) > 0;
	}

	/**
	 * Number of rows with a status.
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public function count_status( $status ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) );
	}

	/**
	 * Queues every published, eligible post of the selected post types.
	 * WP_Query pages through ids 500 at a time and primes the post and meta
	 * caches so eligibility needs no extra queries per post.
	 *
	 * @return array { queued: int, skipped: int, scanned: int }
	 */
	public function bulk_enqueue_published() {
		$queued  = 0;
		$skipped = 0;
		$scanned = 0;

		foreach ( $this->settings->post_types() as $type ) {
			$page = 1;
			do {
				$query = new \WP_Query(
					array(
						'post_type'              => $type,
						'post_status'            => 'publish',
						'posts_per_page'         => self::CHUNK,
						'paged'                  => $page,
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'orderby'                => 'ID',
						'order'                  => 'ASC',
						'ignore_sticky_posts'    => true,
						'update_post_term_cache' => false,
						'update_post_meta_cache' => false,
						'suppress_filters'       => false,
					)
				);
				$ids   = is_array( $query->posts ) ? array_map( 'intval', $query->posts ) : array();
				if ( empty( $ids ) ) {
					break;
				}
				if ( function_exists( '_prime_post_caches' ) ) {
					_prime_post_caches( $ids, false, true );
				}
				$urls = array();
				foreach ( $ids as $id ) {
					$post = get_post( $id );
					if ( ! $post instanceof \WP_Post ) {
						continue;
					}
					++$scanned;
					$verdict = $this->eligibility->evaluate( $post );
					if ( $verdict['eligible'] ) {
						$urls[] = $verdict['url'];
					} else {
						++$skipped;
					}
				}
				$queued += $this->enqueue_many( $urls, self::ACTION_ADD );
				$found   = count( $ids );
				++$page;
			} while ( self::CHUNK === $found );
		}

		return array(
			'queued'  => $queued,
			'skipped' => $skipped,
			'scanned' => $scanned,
		);
	}

	/**
	 * Counts per status for the last N days plus the latest sent row.
	 *
	 * @param int $days Window in days.
	 * @return array { sent: int, failed: int, pending: int, skipped: int, paused: int, last: array|null }
	 */
	public function stats( $days = 7 ) {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE created_at >= %s GROUP BY status", $since ), ARRAY_A );
		$stats = array(
			'sent'    => 0,
			'failed'  => 0,
			'pending' => 0,
			'skipped' => 0,
			'paused'  => 0,
			'last'    => null,
		);
		foreach ( (array) $rows as $row ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';
			if ( isset( $stats[ $status ] ) ) {
				$stats[ $status ] = (int) $row['n'];
			}
		}
		// Pending rows are not bound to the window: everything waiting counts.
		$stats['pending'] = $this->count_status( self::STATUS_PENDING );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$last          = $wpdb->get_row( $wpdb->prepare( "SELECT id, url, action, status, http_status, message, created_at, sent_at FROM {$table} WHERE status IN (%s, %s, %s) ORDER BY id DESC LIMIT 1", self::STATUS_SENT, self::STATUS_FAILED, self::STATUS_PAUSED ), ARRAY_A );
		$stats['last'] = is_array( $last ) ? $last : null;
		return $stats;
	}

	/**
	 * Most recent rows, newest first.
	 *
	 * @param int   $limit   Maximum rows.
	 * @param array $filters status and action filters.
	 * @return array[]
	 */
	public function recent( $limit = 50, array $filters = array() ) {
		global $wpdb;
		$table  = self::table();
		$limit  = max( 1, min( 500, (int) $limit ) );
		$where  = array( '1 = 1' );
		$params = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::statuses(), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['action'] ) && in_array( $filters['action'], array( self::ACTION_ADD, self::ACTION_REMOVE ), true ) ) {
			$where[]  = 'action = %s';
			$params[] = $filters['action'];
		}
		$params[] = $limit;
		$sql      = "SELECT id, url, action, status, http_status, attempts, message, batch_id, created_at, sent_at FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Latest row per URL for a set of URLs (list table column).
	 *
	 * @param string[] $urls URLs.
	 * @return array<string,array> hash => row.
	 */
	public function latest_for_urls( array $urls ) {
		global $wpdb;
		$hashes = array();
		foreach ( $urls as $url ) {
			$url = trim( (string) $url );
			if ( '' !== $url ) {
				$hashes[ self::hash( $url ) ] = true;
			}
		}
		if ( empty( $hashes ) ) {
			return array();
		}
		$table        = self::table();
		$hashes       = array_keys( $hashes );
		$placeholders = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, url_hash, action, status, http_status, message, created_at, sent_at FROM {$table} WHERE url_hash IN ({$placeholders}) AND status <> 'skipped' ORDER BY id DESC LIMIT %d", array_merge( $hashes, array( count( $hashes ) * 20 ) ) ), ARRAY_A );
		$latest = array();
		foreach ( (array) $rows as $row ) {
			$hash = (string) $row['url_hash'];
			if ( ! isset( $latest[ $hash ] ) ) {
				$latest[ $hash ] = $row;
			}
		}
		return $latest;
	}

	/**
	 * Deletes rows older than the retention window, pending rows excluded.
	 *
	 * @param int $days Retention in days.
	 * @return int Deleted rows.
	 */
	public function cleanup( $days = 30 ) {
		global $wpdb;
		$table  = self::table();
		$before = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s AND status <> %s", $before, self::STATUS_PENDING ) );
		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Known statuses.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		return array( self::STATUS_PENDING, self::STATUS_SENT, self::STATUS_FAILED, self::STATUS_SKIPPED, self::STATUS_PAUSED );
	}
}
