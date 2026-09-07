<?php
/**
 * Audit run orchestration: selection, batches, cron chaining, storage.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\Runner\PageAnalyzer;
use Ayzeo\WP\Modules\Audit\Engine\Runner\SiteAnalyzer;
use Ayzeo\WP\Modules\Audit\Engine\Runner\SiteResult;
use Ayzeo\WP\Modules\Audit\Engine\Scorer;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\RobotsCheck;
use Ayzeo\WP\Settings;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A run (guide 8.6): a run id, the selected pages in a queue stored in the
 * ayzeo_audit_progress option, the first batch processed synchronously so the
 * screen shows movement, the rest on chained single cron events one minute
 * apart, a ten minute lock, and the site-level checks computed once per run
 * and cached in a transient. Every page row is written as soon as it is
 * analysed, so a crashed batch loses at most one page.
 *
 * The lock (option ayzeo_audit_lock, taken with add_option() so two workers
 * cannot both win) serialises batches: the synchronous batch of start(), the
 * cron ticks and a system cron calling wp-cron.php in parallel. Runs are
 * serialised by the status in the progress option. Before every write the
 * batch re-reads the option and stops when the run was cancelled or replaced.
 */
final class Runner {

	const OPTION_PROGRESS   = 'ayzeo_audit_progress';
	const LOCK_OPTION       = 'ayzeo_audit_lock';
	const LOCK_TTL          = 600;
	const SITE_TRANSIENT    = 'ayzeo_audit_site_';
	const SITE_TTL          = 7200;
	const HOOK_TICK         = 'ayzeo_audit_tick';
	const HOOK_WEEKLY       = 'ayzeo_audit_weekly';
	const BATCH_SIZE        = 5;
	const TICK_DELAY        = 60;
	const BATCH_TIME_BUDGET = 40;
	const STALE_AFTER       = 900;
	const TICK_OVERDUE      = 1800;
	const RETENTION_DAYS    = 180;
	const TIME_LIMIT        = 120;

	const STATUS_IDLE      = 'idle';
	const STATUS_RUNNING   = 'running';
	const STATUS_COMPLETED = 'completed';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_FAILED    = 'failed';

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Page selector.
	 *
	 * @var PageSelector
	 */
	private $selector;

	/**
	 * Fetcher.
	 *
	 * @var Fetcher
	 */
	private $fetcher;

	/**
	 * Site context gatherer.
	 *
	 * @var SiteContext
	 */
	private $context;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Site results resolved in this request, by run id.
	 *
	 * @var array<string,SiteResult>
	 */
	private $site_results = array();

	/**
	 * Lock owner token of this runner instance.
	 *
	 * @var string
	 */
	private $owner;

	/**
	 * Constructor.
	 *
	 * @param Store        $store    Store.
	 * @param PageSelector $selector Selector.
	 * @param Fetcher      $fetcher  Fetcher.
	 * @param SiteContext  $context  Site context.
	 * @param Settings     $settings Settings.
	 * @param Rules|null   $rules    Rules.
	 */
	public function __construct( Store $store, PageSelector $selector, Fetcher $fetcher, SiteContext $context, Settings $settings, $rules = null ) {
		$this->store    = $store;
		$this->selector = $selector;
		$this->fetcher  = $fetcher;
		$this->context  = $context;
		$this->settings = $settings;
		$this->rules    = $rules instanceof Rules ? $rules : Rules::load();
		$this->owner    = wp_generate_uuid4();
	}

	/**
	 * Starts a run. Returns the progress; when a run is already active (or a
	 * batch of the previous run still holds the lock) the existing progress is
	 * returned with already_running set.
	 *
	 * @param string       $trigger    manual, weekly, request or single.
	 * @param array[]|null $candidates Pages to scan, default PageSelector::select().
	 * @return array Progress.
	 */
	public function start( $trigger = 'manual', $candidates = null ) {
		$current = $this->progress();
		if ( $current['is_running'] ) {
			$current['already_running'] = true;
			return $current;
		}

		$run_id = wp_generate_uuid4();
		if ( ! $this->acquire_lock( $run_id ) ) {
			$current['already_running'] = true;
			return $current;
		}
		self::extend_time_limit();

		$candidates = is_array( $candidates ) ? $candidates : $this->selector->select();
		$candidates = array_values(
			array_filter(
				$candidates,
				static function ( $candidate ) {
					return is_array( $candidate ) && ! empty( $candidate['url'] );
				}
			)
		);

		$progress = array(
			'run_id'      => $run_id,
			'status'      => self::STATUS_RUNNING,
			'trigger'     => sanitize_key( (string) $trigger ),
			'total'       => count( $candidates ),
			'done'        => 0,
			'failed'      => 0,
			'queue'       => $candidates,
			'current'     => null,
			'started_at'  => current_time( 'mysql', true ),
			'updated_at'  => current_time( 'mysql', true ),
			'finished_at' => '',
			'batch_size'  => self::BATCH_SIZE,
			'errors'      => array(),
		);

		if ( empty( $candidates ) ) {
			$progress['status']      = self::STATUS_FAILED;
			$progress['finished_at'] = current_time( 'mysql', true );
			$progress['errors'][]    = 'no_pages';
			$this->save( $progress );
			$this->release_lock();
			return $this->progress();
		}

		$this->save( $progress );
		delete_transient( self::SITE_TRANSIENT . $run_id );

		/**
		 * Fires when an audit run starts.
		 *
		 * @param array $progress Progress array.
		 */
		do_action( 'ayzeo_audit_run_started', $progress );

		$this->process_batch( $progress, self::BATCH_SIZE );
		$this->continue_or_finish( $progress );
		$this->release_lock();
		return $this->progress();
	}

	/**
	 * Cron target: processes the next batch of a run. When another worker
	 * holds the lock the tick is retried a minute later.
	 *
	 * @param string $run_id Run id the event was scheduled for.
	 * @return void
	 */
	public function tick( $run_id = '' ) {
		$progress = $this->load();
		if ( self::STATUS_RUNNING !== $progress['status'] ) {
			return;
		}
		if ( '' !== (string) $run_id && $progress['run_id'] !== $run_id ) {
			return;
		}
		if ( ! $this->acquire_lock( $progress['run_id'] ) ) {
			$this->schedule_tick( $progress['run_id'] );
			return;
		}
		self::extend_time_limit();
		$this->process_batch( $progress, self::BATCH_SIZE );
		$this->continue_or_finish( $progress );
		$this->release_lock();
	}

	/**
	 * Audits one page immediately, outside the queue. The row joins the
	 * latest run so it shows up in the pages table. The site checks come from
	 * the running or latest run; only the very first audit gathers them.
	 *
	 * @param int    $post_id Post id (0 for the posts index).
	 * @param string $url     URL override.
	 * @return array Stored row.
	 */
	public function audit_post( $post_id, $url = '' ) {
		self::extend_time_limit();
		$post_id = (int) $post_id;
		if ( '' === $url ) {
			$url = $post_id > 0 ? (string) get_permalink( $post_id ) : home_url( '/' );
		}
		$candidate = array(
			'post_id' => $post_id,
			'url'     => $url,
			'title'   => $post_id > 0 ? get_the_title( $post_id ) : get_bloginfo( 'name' ),
			'type'    => $post_id > 0 ? (string) get_post_type( $post_id ) : 'home',
			'score'   => 0,
			'reasons' => array( 'single' ),
			'pinned'  => false,
		);

		$progress = $this->load();
		$run_id   = self::STATUS_RUNNING === $progress['status'] ? $progress['run_id'] : '';
		if ( '' === $run_id ) {
			$latest = $this->store->latest_run();
			$run_id = $latest ? $latest['run_id'] : wp_generate_uuid4();
		}
		return $this->process_page( $candidate, $this->site_result_for_single( $run_id ), $run_id );
	}

	/**
	 * Stops the active run. Pages already scanned are kept.
	 *
	 * @return array Progress.
	 */
	public function cancel() {
		$progress = $this->load();
		if ( self::STATUS_RUNNING === $progress['status'] ) {
			$progress['status']      = self::STATUS_CANCELLED;
			$progress['finished_at'] = current_time( 'mysql', true );
			$progress['current']     = null;
			$progress['queue']       = array();
			$this->save( $progress );
			delete_transient( self::SITE_TRANSIENT . $progress['run_id'] );
		}
		wp_unschedule_hook( self::HOOK_TICK );
		return $this->progress();
	}

	/**
	 * Progress with derived fields. A run whose worker died (no lock, no
	 * pending tick, or a tick that is long overdue) is marked failed.
	 *
	 * @return array run_id, status, trigger, total, done, failed, remaining, percent, current, started_at, updated_at, finished_at, is_running, errors, batch_size, next_tick, queue_preview
	 */
	public function progress() {
		$progress = $this->load();
		if ( self::STATUS_RUNNING === $progress['status'] ) {
			$updated = strtotime( $progress['updated_at'] . ' UTC' );
			$held    = null !== $this->lock_holder();
			$next    = wp_next_scheduled( self::HOOK_TICK, array( $progress['run_id'] ) );
			$stalled = $updated && ( time() - $updated ) > self::STALE_AFTER && ! $held && ( ! $next || $next < time() - self::TICK_OVERDUE );
			if ( $stalled ) {
				$progress['status']      = self::STATUS_FAILED;
				$progress['errors'][]    = 'stalled';
				$progress['finished_at'] = current_time( 'mysql', true );
				$progress['queue']       = array();
				$this->save( $progress );
				wp_unschedule_hook( self::HOOK_TICK );
			}
		}
		$remaining = count( $progress['queue'] );
		$total     = (int) $progress['total'];
		$done      = (int) $progress['done'];
		$out       = $progress;
		unset( $out['queue'] );
		$out['remaining']     = $remaining;
		$out['percent']       = $total > 0 ? (int) floor( ( $done / $total ) * 100 ) : 0;
		$out['is_running']    = self::STATUS_RUNNING === $progress['status'];
		$out['next_tick']     = $out['is_running'] ? (int) wp_next_scheduled( self::HOOK_TICK, array( $progress['run_id'] ) ) : 0;
		$out['queue_preview'] = array_slice(
			array_map(
				static function ( $candidate ) {
					return isset( $candidate['title'] ) ? (string) $candidate['title'] : (string) $candidate['url'];
				},
				$progress['queue']
			),
			0,
			5
		);
		return $out;
	}

	/**
	 * Number of batches a run needs.
	 *
	 * @param int $total Pages.
	 * @param int $size  Batch size.
	 * @return int
	 */
	public static function batches_for( $total, $size = self::BATCH_SIZE ) {
		$total = max( 0, (int) $total );
		$size  = max( 1, (int) $size );
		return (int) ceil( $total / $size );
	}

	/**
	 * Splits the queue into the next batch and the rest.
	 *
	 * @param array $queue Queue.
	 * @param int   $size  Batch size.
	 * @return array batch, rest
	 */
	public static function next_batch( array $queue, $size = self::BATCH_SIZE ) {
		$size = max( 1, (int) $size );
		return array(
			'batch' => array_slice( $queue, 0, $size ),
			'rest'  => array_slice( $queue, $size ),
		);
	}

	/**
	 * Whether a run is active.
	 *
	 * @return bool
	 */
	public function is_running() {
		$progress = $this->progress();
		return $progress['is_running'];
	}

	/**
	 * Current lock holder as array( run_id, owner, expires ) or null when free
	 * or expired.
	 *
	 * @return array|null
	 */
	public function lock_holder() {
		$raw = get_option( self::LOCK_OPTION, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$parts = explode( '|', $raw );
		if ( 3 !== count( $parts ) ) {
			return null;
		}
		$holder = array(
			'run_id'  => $parts[0],
			'owner'   => $parts[1],
			'expires' => (int) $parts[2],
		);
		return $holder['expires'] > time() ? $holder : null;
	}

	/**
	 * Processes up to $size queued pages within the time budget. Stops
	 * without writing when the stored run was cancelled or replaced.
	 *
	 * @param array $progress Progress (by reference).
	 * @param int   $size     Batch size.
	 * @return void
	 */
	private function process_batch( array &$progress, $size ) {
		$started = microtime( true );
		$site    = $this->site_result( $progress['run_id'] );
		/**
		 * Filters the seconds one batch may spend before handing over to the next cron tick.
		 *
		 * @param int $seconds Default 40.
		 */
		$budget = (int) apply_filters( 'ayzeo_audit_batch_seconds', self::BATCH_TIME_BUDGET );
		$count  = 0;

		while ( $count < $size && ! empty( $progress['queue'] ) ) {
			if ( ! $this->still_active( $progress ) ) {
				return;
			}
			$candidate              = array_shift( $progress['queue'] );
			$progress['current']    = isset( $candidate['url'] ) ? (string) $candidate['url'] : null;
			$progress['updated_at'] = current_time( 'mysql', true );
			$this->save( $progress );
			try {
				$this->process_page( $candidate, $site, $progress['run_id'] );
			} catch ( Throwable $e ) {
				++$progress['failed'];
				$progress['errors'][] = substr( ( isset( $candidate['url'] ) ? $candidate['url'] : '' ) . ': ' . $e->getMessage(), 0, 300 );
			}
			++$progress['done'];
			++$count;
			$progress['current']    = null;
			$progress['updated_at'] = current_time( 'mysql', true );
			if ( ! $this->still_active( $progress ) ) {
				return;
			}
			$this->save( $progress );
			$this->refresh_lock( $progress['run_id'] );
			if ( $budget > 0 && ( microtime( true ) - $started ) > $budget ) {
				break;
			}
		}
	}

	/**
	 * Schedules the next tick or finishes the run.
	 *
	 * @param array $progress Progress (by reference).
	 * @return void
	 */
	private function continue_or_finish( array &$progress ) {
		if ( self::STATUS_RUNNING !== $progress['status'] || ! $this->still_active( $progress ) ) {
			return;
		}
		if ( ! empty( $progress['queue'] ) ) {
			$this->schedule_tick( $progress['run_id'] );
			return;
		}
		$progress['status']      = self::STATUS_COMPLETED;
		$progress['finished_at'] = current_time( 'mysql', true );
		$progress['current']     = null;
		$this->save( $progress );
		// The site-check cache is keyed by run id, so it would otherwise sit
		// orphaned until its TTL expires, once per run.
		delete_transient( self::SITE_TRANSIENT . $progress['run_id'] );
		$this->store->prune( self::RETENTION_DAYS );

		/**
		 * Fires when an audit run finished.
		 *
		 * @param array $progress Progress array.
		 */
		do_action( 'ayzeo_audit_run_finished', $progress );
	}

	/**
	 * Whether the stored progress still belongs to this run and is running
	 * (false after Cancel or when another run replaced it). The in-memory
	 * copy is refreshed with the stored status so callers see the change.
	 *
	 * @param array $progress Progress (by reference).
	 * @return bool
	 */
	private function still_active( array &$progress ) {
		$stored = $this->load();
		if ( $stored['run_id'] !== $progress['run_id'] || self::STATUS_RUNNING !== $stored['status'] ) {
			$progress['status'] = $stored['run_id'] === $progress['run_id'] ? $stored['status'] : self::STATUS_CANCELLED;
			return false;
		}
		return true;
	}

	/**
	 * Schedules the next tick of a run unless one is pending.
	 *
	 * @param string $run_id Run id.
	 * @return void
	 */
	private function schedule_tick( $run_id ) {
		if ( ! wp_next_scheduled( self::HOOK_TICK, array( $run_id ) ) ) {
			wp_schedule_single_event( time() + self::TICK_DELAY, self::HOOK_TICK, array( $run_id ) );
		}
	}

	/**
	 * Fetches, analyses, scores and stores one page.
	 *
	 * @param array      $candidate post_id, url, title, type, score, reasons.
	 * @param SiteResult $site      Site result.
	 * @param string     $run_id    Run id.
	 * @return array Stored row (decoded shape).
	 */
	public function process_page( array $candidate, SiteResult $site, $run_id ) {
		$url     = (string) $candidate['url'];
		$post_id = isset( $candidate['post_id'] ) ? (int) $candidate['post_id'] : 0;
		$started = microtime( true );

		$fetched = $this->fetcher->fetch( $url );
		$reason  = Fetcher::failure_reason( $fetched );
		$mode    = 'rendered';
		$status  = $fetched['status'] > 0 ? (int) $fetched['status'] : null;
		$headers = $fetched['headers'];
		$body    = $fetched['body'];
		$error   = $fetched['error'];

		if ( '' !== $reason ) {
			$mode = 'content_only';
			$body = '';
			if ( $post_id > 0 ) {
				$fallback = $this->fetcher->content_only( $post_id, $reason );
				$body     = $fallback['body'];
			}
			$headers = array();
		}

		$home = untrailingslashit( home_url( '/' ) );
		$ctx  = new Context(
			$url,
			array(
				'robotsAnalysis'  => $site->robotsAnalysis(),
				'responseHeaders' => $headers,
				'rules'           => $this->rules,
				'isHomepage'      => untrailingslashit( $url ) === $home,
			)
		);

		$checks   = array();
		$evidence = array();
		$extras   = array();
		$details  = array();
		$reduced  = false;
		$jsonld   = array();

		if ( '' !== $body ) {
			$doc      = new HtmlDocument( $body );
			$page     = ( new PageAnalyzer( $this->rules ) )->analyzeDocument( $doc, $ctx );
			$checks   = $page->checks();
			$evidence = $page->evidence();
			$extras   = $page->extras();
			$details  = $page->details();
			$reduced  = $page->isReduced();
			$jsonld   = $doc->jsonLdBlocks();
			if ( 'content_only' === $mode ) {
				foreach ( Fetcher::CONTENT_ONLY_NULL as $id ) {
					if ( array_key_exists( $id, $checks ) ) {
						$checks[ $id ]   = null;
						$evidence[ $id ] = array( 'skipped' => 'content_only' );
					}
				}
			}
		}

		$page_ids = array_keys( $checks );
		$merged   = $site->checks();
		foreach ( $checks as $id => $value ) {
			$merged[ $id ] = $value;
		}
		$all_evidence = $site->evidence();
		foreach ( $evidence as $id => $value ) {
			$all_evidence[ $id ] = $value;
		}

		$score  = null;
		$scored = array(
			'breakdown' => array(),
			'earned'    => 0,
			'max'       => 0,
		);
		if ( '' !== $body ) {
			$scored = ( new Scorer( $this->rules ) )->score( $merged, array( 'skipUncomputed' => 'content_only' === $mode ) );
			$score  = $scored['max'] > 0 ? (int) $scored['scorePercent'] : null;
		}

		$computed = 0;
		foreach ( $page_ids as $id ) {
			if ( null !== $checks[ $id ] ) {
				++$computed;
			}
		}
		$issues = count( Catalogue::failing_ids( $checks, $page_ids ) );

		$extras['title']         = isset( $candidate['title'] ) ? (string) $candidate['title'] : '';
		$extras['truncated']     = ! empty( $fetched['truncated'] );
		$extras['computed']      = $computed;
		$extras['total_checks']  = count( $page_ids );
		$extras['post_type']     = isset( $candidate['type'] ) ? (string) $candidate['type'] : '';
		$extras['final_url']     = (string) $fetched['final_url'];
		$extras['mode']          = $mode;
		$extras['reason']        = $reason;
		$extras['fetch_error']   = (string) $error;
		$extras['reduced']       = $reduced;
		$extras['page_checks']   = $page_ids;
		$extras['site_checks']   = $site->checks();
		$extras['site_evidence'] = $site->evidence();
		$extras['details']       = $details;
		$extras['breakdown']     = $scored['breakdown'];
		$extras['earned']        = $scored['earned'];
		$extras['max']           = $scored['max'];
		$extras['jsonld_blocks'] = count( $jsonld );
		$extras['selection']     = array(
			'score'   => isset( $candidate['score'] ) ? (int) $candidate['score'] : 0,
			'reasons' => isset( $candidate['reasons'] ) && is_array( $candidate['reasons'] ) ? array_values( $candidate['reasons'] ) : array(),
		);

		$row       = array(
			'post_id'      => $post_id,
			'url'          => $url,
			'mode'         => $mode,
			'score'        => $score,
			'checks'       => $merged,
			'evidence'     => $all_evidence,
			'extras'       => $extras,
			'issues_count' => $issues,
			'http_status'  => $status,
			'duration_ms'  => (int) round( ( microtime( true ) - $started ) * 1000 ),
			'scanned_at'   => current_time( 'mysql', true ),
			'run_id'       => (string) $run_id,
		);
		$row['id'] = $this->store->insert( $row );

		/**
		 * Fires after a page was analysed and stored.
		 *
		 * @param int    $post_id Post id (0 for the posts index).
		 * @param string $url     URL.
		 * @param array  $info    checks (page-level), mode, jsonld_blocks (raw JSON-LD strings), row_id, run_id.
		 */
		do_action(
			'ayzeo_audit_page_analyzed',
			$post_id,
			$url,
			array(
				'checks'        => $checks,
				'mode'          => $mode,
				'jsonld_blocks' => $jsonld,
				'row_id'        => $row['id'],
				'run_id'        => (string) $run_id,
			)
		);

		return $row;
	}

	/**
	 * Site checks for a run, computed once and cached in a transient that
	 * outlives the run so single-page audits can reuse it.
	 *
	 * @param string $run_id Run id.
	 * @return SiteResult
	 */
	public function site_result( $run_id ) {
		$run_id = (string) $run_id;
		if ( isset( $this->site_results[ $run_id ] ) ) {
			return $this->site_results[ $run_id ];
		}
		$cached = $this->cached_site_result( $run_id );
		if ( null !== $cached ) {
			$this->site_results[ $run_id ] = $cached;
			return $cached;
		}
		$inputs = $this->context->gather( array( 'broken_links' => (bool) $this->settings->get( 'audit_broken_links', false ) ) );
		$result = ( new SiteAnalyzer( $this->rules ) )->analyze( $inputs );
		set_transient(
			self::SITE_TRANSIENT . $run_id,
			array(
				'checks'         => $result->checks(),
				'evidence'       => $result->evidence(),
				'details'        => $result->details(),
				'robotsAnalysis' => $result->robotsAnalysis(),
				'gathered_at'    => $inputs['gathered_at'],
				'errors'         => $inputs['errors'],
			),
			self::SITE_TTL
		);
		$this->site_results[ $run_id ] = $result;
		return $result;
	}

	/**
	 * Site checks for a single-page audit: the cached result of the run,
	 * else the checks stored with the latest audited page plus a fresh local
	 * robots.txt analysis (no network), else a full gathering.
	 *
	 * @param string $run_id Run id the page joins.
	 * @return SiteResult
	 */
	public function site_result_for_single( $run_id ) {
		$run_id = (string) $run_id;
		if ( isset( $this->site_results[ $run_id ] ) ) {
			return $this->site_results[ $run_id ];
		}
		$cached = $this->cached_site_result( $run_id );
		if ( null !== $cached ) {
			$this->site_results[ $run_id ] = $cached;
			return $cached;
		}
		$rows = $this->store->pages_for_run( $run_id );
		$row  = ! empty( $rows ) ? $rows[0] : null;
		if ( $row && ! empty( $row['extras']['site_checks'] ) && is_array( $row['extras']['site_checks'] ) ) {
			$checks   = $row['extras']['site_checks'];
			$evidence = isset( $row['extras']['site_evidence'] ) && is_array( $row['extras']['site_evidence'] ) ? $row['extras']['site_evidence'] : array();
			$robots   = RobotsCheck::evaluate( $this->context->robots_text(), $this->rules );
			foreach ( $robots['checks'] as $id => $value ) {
				$checks[ $id ] = $value;
			}
			foreach ( $robots['evidence'] as $id => $value ) {
				$evidence[ $id ] = $value;
			}
			$result                        = new SiteResult( $checks, $evidence, $robots['details'], $robots['analysis'] );
			$this->site_results[ $run_id ] = $result;
			return $result;
		}
		return $this->site_result( $run_id );
	}

	/**
	 * Site result from the run transient, or null.
	 *
	 * @param string $run_id Run id.
	 * @return SiteResult|null
	 */
	private function cached_site_result( $run_id ) {
		$cached = get_transient( self::SITE_TRANSIENT . $run_id );
		if ( is_array( $cached ) && isset( $cached['checks'], $cached['evidence'], $cached['details'] ) ) {
			return new SiteResult( $cached['checks'], $cached['evidence'], $cached['details'], isset( $cached['robotsAnalysis'] ) ? $cached['robotsAnalysis'] : null );
		}
		return null;
	}

	/**
	 * Stored progress with defaults.
	 *
	 * @return array
	 */
	private function load() {
		$stored   = get_option( self::OPTION_PROGRESS, array() );
		$defaults = array(
			'run_id'      => '',
			'status'      => self::STATUS_IDLE,
			'trigger'     => '',
			'total'       => 0,
			'done'        => 0,
			'failed'      => 0,
			'queue'       => array(),
			'current'     => null,
			'started_at'  => '',
			'updated_at'  => '',
			'finished_at' => '',
			'batch_size'  => self::BATCH_SIZE,
			'errors'      => array(),
		);
		$progress = is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
		if ( ! is_array( $progress['queue'] ) ) {
			$progress['queue'] = array();
		}
		if ( ! is_array( $progress['errors'] ) ) {
			$progress['errors'] = array();
		}
		return $progress;
	}

	/**
	 * Persists progress.
	 *
	 * @param array $progress Progress.
	 * @return void
	 */
	private function save( array $progress ) {
		update_option( self::OPTION_PROGRESS, $progress, false );
	}

	/**
	 * Takes the batch lock. add_option() fails when the row exists, so only
	 * one worker wins; an expired lock is removed and taken over.
	 *
	 * @param string $run_id Run id.
	 * @return bool
	 */
	private function acquire_lock( $run_id ) {
		$value = $this->lock_value( $run_id );
		if ( add_option( self::LOCK_OPTION, $value, '', false ) ) {
			return true;
		}
		$holder = $this->lock_holder();
		if ( null === $holder ) {
			delete_option( self::LOCK_OPTION );
			return (bool) add_option( self::LOCK_OPTION, $value, '', false );
		}
		if ( $holder['owner'] === $this->owner ) {
			update_option( self::LOCK_OPTION, $value, false );
			return true;
		}
		return false;
	}

	/**
	 * Extends the lock while this runner holds it.
	 *
	 * @param string $run_id Run id.
	 * @return void
	 */
	private function refresh_lock( $run_id ) {
		$holder = $this->lock_holder();
		if ( null === $holder || $holder['owner'] === $this->owner ) {
			update_option( self::LOCK_OPTION, $this->lock_value( $run_id ), false );
		}
	}

	/**
	 * Releases the lock when this runner holds it.
	 *
	 * @return void
	 */
	private function release_lock() {
		$holder = $this->lock_holder();
		if ( null === $holder || $holder['owner'] === $this->owner ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Serialised lock value.
	 *
	 * @param string $run_id Run id.
	 * @return string
	 */
	private function lock_value( $run_id ) {
		return (string) $run_id . '|' . $this->owner . '|' . ( time() + self::LOCK_TTL );
	}

	/**
	 * Raises the execution time limit for a batch when the host allows it.
	 *
	 * @return void
	 */
	private static function extend_time_limit() {
		if ( ! function_exists( 'set_time_limit' ) || false !== strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			return;
		}
		$current = (int) ini_get( 'max_execution_time' );
		if ( 0 !== $current && $current < self::TIME_LIMIT ) {
			@set_time_limit( self::TIME_LIMIT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best effort, some hosts forbid the call.
		}
	}
}
