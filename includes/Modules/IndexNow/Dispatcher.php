<?php
/**
 * IndexNow dispatcher: sends pending rows to api.indexnow.org.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs from cron (the hourly ayzeo_indexnow_dispatch safety net and the
 * debounced single event ayzeo_indexnow_dispatch_now). Takes up to 10,000
 * pending rows, posts one JSON request per host and records the outcome:
 * 200 and 202 sent; 400 and 422 failed without retry; 403 pauses the module
 * until the key is verified; 429 waits an hour; 5xx and transport errors
 * retry after 5 minutes, 30 minutes and 6 hours, then fail. Action Scheduler
 * is used for the single event when it is installed.
 */
final class Dispatcher {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	const HOOK         = 'ayzeo_indexnow_dispatch';
	const HOOK_NOW     = 'ayzeo_indexnow_dispatch_now';
	const HOOK_CLEANUP = 'ayzeo_indexnow_cleanup';
	const AS_GROUP     = 'ayzeo';

	const TRANSIENT_LOCK  = 'ayzeo_indexnow_lock';
	const TRANSIENT_DEFER = 'ayzeo_indexnow_defer';

	const BATCH        = 10000;
	const MAX_ATTEMPTS = 4;
	const DEBOUNCE     = 60;
	const LOCK_TTL     = 600;
	const TIMEOUT      = 20;

	const PAUSE_KEY_NOT_VERIFIED = 'key_not_verified';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Key.
	 *
	 * @var Key
	 */
	private $key;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Module settings.
	 * @param Key      $key      Key handling.
	 * @param Queue    $queue    Queue.
	 */
	public function __construct( Settings $settings, Key $key, Queue $queue ) {
		$this->settings = $settings;
		$this->key      = $key;
		$this->queue    = $queue;
	}

	/**
	 * Cron callback: sends what is pending.
	 *
	 * @return array Summary { status, sent, failed, retry, paused, http }.
	 */
	public function run() {
		$summary = array(
			'status' => 'idle',
			'sent'   => 0,
			'failed' => 0,
			'retry'  => 0,
			'paused' => 0,
			'http'   => null,
		);

		if ( ! $this->settings->is_enabled() || $this->settings->is_paused() ) {
			$summary['status'] = 'inactive';
			return $summary;
		}

		$until = self::deferred_until();
		if ( $until > time() ) {
			self::schedule_at( $until );
			$summary['status'] = 'deferred';
			return $summary;
		}

		if ( ! $this->lock() ) {
			$summary['status'] = 'locked';
			return $summary;
		}

		try {
			$rows = $this->queue->take( self::BATCH );
			if ( empty( $rows ) ) {
				return $summary;
			}
			foreach ( $this->group_by_host( $rows ) as $host => $group ) {
				$outcome = $this->send( $host, $group );
				foreach ( array( 'sent', 'failed', 'retry', 'paused' ) as $counter ) {
					$summary[ $counter ] += isset( $outcome[ $counter ] ) ? (int) $outcome[ $counter ] : 0;
				}
				$summary['status'] = $outcome['status'];
				$summary['http']   = $outcome['http'];
				if ( in_array( $outcome['status'], array( 'paused', 'deferred', 'retry' ), true ) ) {
					break;
				}
			}
		} finally {
			$this->unlock();
		}

		if ( 'paused' !== $summary['status'] && $this->queue->has_pending() ) {
			self::schedule_soon();
		}
		return $summary;
	}

	/**
	 * Posts one batch for one host and records the outcome.
	 *
	 * @param string  $host Host name.
	 * @param array[] $rows Rows with id, url, attempts.
	 * @return array { status, sent, failed, retry, paused, http }
	 */
	public function send( $host, array $rows ) {
		$key      = $this->key->value();
		$location = $this->key->key_location();
		$ids      = array_map( 'intval', array_column( $rows, 'id' ) );
		$batch    = wp_generate_uuid4();

		if ( '' === $key || '' === $location ) {
			$this->queue->mark( $ids, Queue::STATUS_FAILED, null, 'no_key', $batch, false );
			return $this->outcome( 'failed', null, array( 'failed' => count( $ids ) ) );
		}

		$payload = array(
			'host'        => $host,
			'key'         => $key,
			'keyLocation' => $location,
			'urlList'     => array_values( array_map( 'strval', array_column( $rows, 'url' ) ) ),
		);

		$response = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 2,
				'headers'     => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept'       => 'application/json, text/plain, */*',
					'User-Agent'   => 'AyzeoWordPress/' . AYZEO_PLUGIN_VERSION . ' (+' . home_url( '/' ) . ')',
				),
				'body'        => wp_json_encode( $payload ),
			)
		);

		return $this->handle( $rows, $response, $batch );
	}

	/**
	 * Applies the response rules to a batch.
	 *
	 * @param array[]         $rows     Rows.
	 * @param array|\WP_Error $response wp_safe_remote_post() result.
	 * @param string          $batch    Batch id.
	 * @return array { status, sent, failed, retry, paused, http }
	 */
	public function handle( array $rows, $response, $batch ) {
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );

		if ( is_wp_error( $response ) ) {
			return $this->retry( $rows, null, sanitize_text_field( $response->get_error_message() ), $batch );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$snippet = sanitize_text_field( substr( trim( (string) wp_remote_retrieve_body( $response ) ), 0, 300 ) );

		if ( $status >= 200 && $status < 300 ) {
			$this->queue->mark( $ids, Queue::STATUS_SENT, $status, '', $batch );
			return $this->outcome( 'sent', $status, array( 'sent' => count( $ids ) ) );
		}

		switch ( $status ) {
			case 400:
			case 422:
				$this->queue->mark( $ids, Queue::STATUS_FAILED, $status, $snippet, $batch );
				return $this->outcome( 'failed', $status, array( 'failed' => count( $ids ) ) );

			case 403:
				$this->settings->update( array( 'paused_reason' => self::PAUSE_KEY_NOT_VERIFIED ) );
				$this->queue->mark( $ids, Queue::STATUS_PAUSED, $status, $snippet, $batch, false );
				return $this->outcome( 'paused', $status, array( 'paused' => count( $ids ) ) );

			case 429:
				self::defer( HOUR_IN_SECONDS );
				return $this->outcome( 'deferred', $status, array( 'retry' => count( $ids ) ) );
		}

		if ( $status >= 500 || 0 === $status ) {
			return $this->retry( $rows, $status, $snippet, $batch );
		}

		$this->queue->mark( $ids, Queue::STATUS_FAILED, $status, $snippet, $batch );
		return $this->outcome( 'failed', $status, array( 'failed' => count( $ids ) ) );
	}

	/**
	 * Counts an attempt, fails rows at the ceiling and defers the rest.
	 *
	 * @param array[]  $rows    Rows.
	 * @param int|null $http    HTTP status, null for a transport error.
	 * @param string   $message Message.
	 * @param string   $batch   Batch id.
	 * @return array
	 */
	private function retry( array $rows, $http, $message, $batch ) {
		$split = $this->queue->retry_or_fail( $rows, self::MAX_ATTEMPTS, $message, $batch );
		if ( ! empty( $split['failed'] ) ) {
			$this->queue->mark( $split['failed'], Queue::STATUS_FAILED, $http, 'gave_up ' . $message, $batch );
		}
		if ( ! empty( $split['retry'] ) ) {
			$this->queue->mark( $split['retry'], Queue::STATUS_PENDING, $http, $message, $batch );
			$lowest = PHP_INT_MAX;
			foreach ( $rows as $row ) {
				if ( in_array( (int) $row['id'], $split['retry'], true ) ) {
					$lowest = min( $lowest, (int) $row['attempts'] + 1 );
				}
			}
			self::defer( self::backoff( $lowest ) );
		}
		return $this->outcome(
			'retry',
			$http,
			array(
				'retry'  => count( $split['retry'] ),
				'failed' => count( $split['failed'] ),
			)
		);
	}

	/**
	 * Delay before the next try, by number of attempts made so far.
	 *
	 * @param int $attempts Attempts made.
	 * @return int Seconds.
	 */
	public static function backoff( $attempts ) {
		switch ( max( 1, (int) $attempts ) ) {
			case 1:
				return 5 * MINUTE_IN_SECONDS;
			case 2:
				return 30 * MINUTE_IN_SECONDS;
		}
		return 6 * HOUR_IN_SECONDS;
	}

	/**
	 * Outcome shape.
	 *
	 * @param string   $status Outcome status.
	 * @param int|null $http   HTTP status.
	 * @param array    $counts Counters.
	 * @return array
	 */
	private function outcome( $status, $http, array $counts ) {
		return array_merge(
			array(
				'status' => $status,
				'http'   => $http,
				'sent'   => 0,
				'failed' => 0,
				'retry'  => 0,
				'paused' => 0,
			),
			$counts
		);
	}

	/**
	 * Rows grouped by host (the protocol takes one host per request).
	 *
	 * @param array[] $rows Rows.
	 * @return array<string,array[]>
	 */
	private function group_by_host( array $rows ) {
		$groups = array();
		foreach ( $rows as $row ) {
			$host = wp_parse_url( (string) $row['url'], PHP_URL_HOST );
			$host = is_string( $host ) ? strtolower( $host ) : '';
			if ( '' === $host ) {
				$this->queue->mark( array( (int) $row['id'] ), Queue::STATUS_FAILED, null, 'invalid_url', null, false );
				continue;
			}
			$groups[ $host ][] = $row;
		}
		return $groups;
	}

	/**
	 * Acquires the transient lock.
	 *
	 * @return bool
	 */
	private function lock() {
		if ( get_transient( self::TRANSIENT_LOCK ) ) {
			return false;
		}
		set_transient( self::TRANSIENT_LOCK, time(), self::LOCK_TTL );
		return true;
	}

	/**
	 * Releases the lock.
	 *
	 * @return void
	 */
	private function unlock() {
		delete_transient( self::TRANSIENT_LOCK );
	}

	/**
	 * Schedules a dispatch in 60 seconds (debounced, never twice).
	 *
	 * @return int Timestamp of the scheduled run.
	 */
	public static function schedule_soon() {
		return self::schedule_at( time() + self::DEBOUNCE );
	}

	/**
	 * Schedules a single dispatch at a time, respecting an active deferral
	 * and an event that already exists.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return int Timestamp of the event that will run.
	 */
	public static function schedule_at( $timestamp ) {
		$timestamp = max( (int) $timestamp, time() + 1 );
		$until     = self::deferred_until();
		if ( $until > $timestamp ) {
			$timestamp = $until;
		}

		$existing = self::next_single();
		if ( $existing ) {
			if ( abs( $existing - $timestamp ) <= self::DEBOUNCE ) {
				return $existing;
			}
			self::unschedule_single();
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $timestamp, self::HOOK_NOW, array(), self::AS_GROUP );
		} else {
			wp_schedule_single_event( $timestamp, self::HOOK_NOW );
		}
		return $timestamp;
	}

	/**
	 * Next scheduled single dispatch, 0 when none.
	 *
	 * @return int
	 */
	public static function next_single() {
		$candidates = array();
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$next = as_next_scheduled_action( self::HOOK_NOW, array(), self::AS_GROUP );
			if ( is_int( $next ) && $next > 0 ) {
				$candidates[] = $next;
			} elseif ( true === $next ) {
				$candidates[] = time();
			}
		}
		$next = wp_next_scheduled( self::HOOK_NOW );
		if ( $next ) {
			$candidates[] = (int) $next;
		}
		return empty( $candidates ) ? 0 : min( $candidates );
	}

	/**
	 * Next dispatch of any kind (single or hourly), 0 when none.
	 *
	 * @return int
	 */
	public static function next_run() {
		$candidates = array();
		$single     = self::next_single();
		if ( $single ) {
			$candidates[] = $single;
		}
		$hourly = wp_next_scheduled( self::HOOK );
		if ( $hourly ) {
			$candidates[] = (int) $hourly;
		}
		$next  = empty( $candidates ) ? 0 : min( $candidates );
		$until = self::deferred_until();
		return $next && $until > $next ? $until : $next;
	}

	/**
	 * Removes the single event.
	 *
	 * @return void
	 */
	public static function unschedule_single() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK_NOW, array(), self::AS_GROUP );
		}
		wp_clear_scheduled_hook( self::HOOK_NOW );
	}

	/**
	 * Holds dispatching for a number of seconds and schedules the next run.
	 *
	 * @param int $seconds Seconds.
	 * @return void
	 */
	public static function defer( $seconds ) {
		$seconds = max( 1, (int) $seconds );
		$until   = time() + $seconds;
		set_transient( self::TRANSIENT_DEFER, $until, $seconds );
		self::schedule_at( $until );
	}

	/**
	 * Timestamp until which dispatching is held, 0 when not deferred.
	 *
	 * @return int
	 */
	public static function deferred_until() {
		$until = get_transient( self::TRANSIENT_DEFER );
		return $until ? (int) $until : 0;
	}

	/**
	 * Clears a deferral (after the user resumed or rotated the key).
	 *
	 * @return void
	 */
	public static function clear_deferral() {
		delete_transient( self::TRANSIENT_DEFER );
	}

	/**
	 * Plain-language explanation of an HTTP status from the endpoint.
	 *
	 * @param int|null $status HTTP status, null or 0 for a transport error.
	 * @return string
	 */
	public static function explain_http( $status ) {
		$status = (int) $status;
		if ( 200 === $status ) {
			return __( 'Submitted. Bing and the other IndexNow engines received the URL.', 'ayzeo-geo-seo' );
		}
		if ( 202 === $status ) {
			return __( 'Accepted. The engine validates the key on first contact, later submissions confirm within a minute.', 'ayzeo-geo-seo' );
		}
		if ( $status >= 200 && $status < 300 ) {
			return __( 'Submitted.', 'ayzeo-geo-seo' );
		}
		switch ( $status ) {
			case 0:
				return __( 'The endpoint could not be reached. The plugin retries automatically.', 'ayzeo-geo-seo' );
			case 400:
				return __( 'The request was malformed. Please report this.', 'ayzeo-geo-seo' );
			case 403:
				return __( 'The key file could not be verified. Check the key file, then resume.', 'ayzeo-geo-seo' );
			case 422:
				return __( 'URLs do not belong to this host or the key does not match.', 'ayzeo-geo-seo' );
			case 429:
				return __( 'Too many requests. Submissions resume automatically.', 'ayzeo-geo-seo' );
		}
		if ( $status >= 500 ) {
			return __( 'The IndexNow endpoint had a problem. The plugin retries automatically.', 'ayzeo-geo-seo' );
		}
		/* translators: %d: HTTP status */
		return sprintf( __( 'Unexpected answer (HTTP %d).', 'ayzeo-geo-seo' ), $status );
	}

	/**
	 * Plain-language explanation of a row status.
	 *
	 * @param string $status Row status.
	 * @return string
	 */
	public static function explain_status( $status ) {
		switch ( $status ) {
			case Queue::STATUS_PENDING:
				return __( 'Waiting for the next dispatch.', 'ayzeo-geo-seo' );
			case Queue::STATUS_SENT:
				return __( 'Sent to the IndexNow endpoint.', 'ayzeo-geo-seo' );
			case Queue::STATUS_FAILED:
				return __( 'Not accepted; no further retries.', 'ayzeo-geo-seo' );
			case Queue::STATUS_SKIPPED:
				return __( 'Not submitted because the page is not eligible.', 'ayzeo-geo-seo' );
			case Queue::STATUS_PAUSED:
				return __( 'On hold until the key is verified and submissions are resumed.', 'ayzeo-geo-seo' );
		}
		return '';
	}
}
