<?php
/**
 * Asynchronous platform scan jobs.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Analysis;

use Ayzeo\WP\Api\ErrorMapper;
use Ayzeo\WP\Api\Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * State machine for POST /advanced-analysis { async: true } plus GET /jobs/:id.
 *
 * Pending jobs live in the ayzeo_analysis_jobs option keyed by job id (url,
 * post_id, started_at, status, fails, analysis_id). poll() answers with a
 * status the browser understands and clears the job when it is terminal:
 *
 * - queued / running: keep polling (a platform "failed" flips back to running
 *   between retries, so only three consecutive failed polls are terminal).
 * - completed: the analysis is fetched through GET /analyses/:id and stored;
 *   when that fetch fails the job keeps the analysis id and the next poll
 *   retries the fetch instead of asking the job again.
 * - failed (3x), timeout (10 minutes after start), skipped, unknown: terminal.
 *
 * The client and the store are duck-typed so the machine runs in plain
 * PHPUnit without WordPress: run_advanced_analysis( $url, true ), get_job( $id ),
 * get_analysis( $id ) on the client and save( array ) on the store.
 */
final class Jobs {

	const OPTION           = 'ayzeo_analysis_jobs';
	const MAX_AGE          = 600;
	const MAX_FAILED_POLLS = 3;
	const PRUNE_AFTER      = 1800;

	/**
	 * API client (Api\Client or a test double).
	 *
	 * @var object
	 */
	private $client;

	/**
	 * Analysis store (Store or a test double).
	 *
	 * @var object
	 */
	private $store;

	/**
	 * Clock, returns a Unix timestamp.
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param object        $client API client with run_advanced_analysis(), get_job(), get_analysis().
	 * @param object        $store  Store with save().
	 * @param callable|null $now    Clock returning a Unix timestamp, defaults to time().
	 */
	public function __construct( $client, $store, $now = null ) {
		$this->client = $client;
		$this->store  = $store;
		$this->now    = is_callable( $now ) ? $now : 'time';
	}

	/**
	 * Starts an asynchronous scan, or resumes the pending job of the same URL.
	 *
	 * @param string $url     Absolute URL on the project domain.
	 * @param int    $post_id Post id when the scan belongs to a post, 0 otherwise.
	 * @return array {
	 *     @type bool          $ok       Whether a job or an analysis exists.
	 *     @type string        $status   queued, running, completed, skipped or failed.
	 *     @type array|null    $job      Job record.
	 *     @type array|null    $analysis Analysis object when the platform answered synchronously.
	 *     @type bool          $resumed  True when an existing job was returned.
	 *     @type Response|null $response Failed response when $ok is false.
	 * }
	 */
	public function start( $url, $post_id = 0 ) {
		$url     = (string) $url;
		$post_id = max( 0, (int) $post_id );

		$pending = $this->pending_for_url( $url );
		if ( null !== $pending ) {
			return $this->result( $pending['status'], $pending, null, array( 'resumed' => true ) );
		}

		$response = $this->client->run_advanced_analysis( $url, true );
		if ( ! $response instanceof Response ) {
			return $this->failure( Response::failure( 0, ErrorMapper::INVALID_RESPONSE ) );
		}
		if ( ! $response->ok ) {
			return $this->failure( $response );
		}

		$job_id = $response->get( 'jobId' );
		if ( is_string( $job_id ) && '' !== $job_id ) {
			$job = array(
				'id'          => $this->clean_id( $job_id ),
				'url'         => $url,
				'post_id'     => $post_id,
				'started_at'  => $this->time(),
				'status'      => 'queued',
				'fails'       => 0,
				'analysis_id' => '',
			);
			$this->put( $job );
			return $this->result( 'queued', $job, null );
		}

		// Older platform versions ignore async and answer with the analysis.
		$analysis = $response->get( 'analysis' );
		if ( is_array( $analysis ) && ! empty( $analysis['id'] ) ) {
			$this->store->save( $analysis );
			return $this->result( 'completed', null, $analysis, array( 'terminal' => true ) );
		}

		return $this->failure( Response::failure( $response->status, ErrorMapper::INVALID_RESPONSE ) );
	}

	/**
	 * Advances one job.
	 *
	 * @param string $job_id Job id.
	 * @return array {
	 *     @type bool       $ok       False only when the job is unknown.
	 *     @type string     $status   queued, running, failed, completed, skipped, timeout or unknown.
	 *     @type bool       $terminal Whether polling should stop.
	 *     @type array|null $job      Job record while it exists.
	 *     @type array|null $analysis Analysis object on completion.
	 *     @type string     $error    Error code for transient or terminal failures, empty otherwise.
	 *     @type bool       $retrying True when the platform reported a failed attempt that may still succeed.
	 * }
	 */
	public function poll( $job_id ) {
		$job_id = $this->clean_id( $job_id );
		$job    = $this->find( $job_id );
		if ( null === $job ) {
			return $this->result(
				'unknown',
				null,
				null,
				array(
					'terminal' => true,
					'ok'       => false,
					'error'    => ErrorMapper::NOT_FOUND,
				)
			);
		}

		if ( $this->time() - (int) $job['started_at'] > self::MAX_AGE ) {
			$this->forget( $job_id );
			return $this->result(
				'timeout',
				$job,
				null,
				array(
					'terminal' => true,
					'error'    => 'timeout',
				)
			);
		}

		if ( '' !== (string) $job['analysis_id'] ) {
			return $this->fetch_analysis( $job );
		}

		$response = $this->client->get_job( $job_id );
		if ( ! $response instanceof Response || ! $response->ok ) {
			$code = $response instanceof Response ? $response->code : ErrorMapper::INVALID_RESPONSE;
			// A plan that no longer includes scans never answers for the job again.
			if ( ErrorMapper::NOT_FOUND === $code || ErrorMapper::PLAN_REQUIRED === $code ) {
				$this->forget( $job_id );
				return $this->result(
					'failed',
					$job,
					null,
					array(
						'terminal' => true,
						'error'    => $code,
					)
				);
			}
			return $this->result(
				$job['status'],
				$job,
				null,
				array(
					'error'     => $code,
					'transient' => true,
				)
			);
		}

		$status = strtolower( (string) $response->get( 'job.status', '' ) );

		if ( 'completed' === $status ) {
			$result = $response->get( 'job.result' );
			$result = is_array( $result ) ? $result : array();
			if ( ! empty( $result['skipped'] ) || empty( $result['analysisId'] ) ) {
				$this->forget( $job_id );
				return $this->result( 'skipped', $job, null, array( 'terminal' => true ) );
			}
			$job['status']      = 'completed';
			$job['analysis_id'] = $this->clean_id( $result['analysisId'] );
			$job['fails']       = 0;
			$this->put( $job );
			return $this->fetch_analysis( $job );
		}

		if ( 'failed' === $status ) {
			$job['status'] = 'failed';
			$job['fails']  = (int) $job['fails'] + 1;
			$error         = (string) $response->get( 'job.error', '' );
			if ( $job['fails'] >= self::MAX_FAILED_POLLS ) {
				$this->forget( $job_id );
				return $this->result(
					'failed',
					$job,
					null,
					array(
						'terminal'       => true,
						'error'          => ErrorMapper::UPSTREAM,
						'platform_error' => $error,
					)
				);
			}
			$this->put( $job );
			return $this->result( 'failed', $job, null, array( 'retrying' => true ) );
		}

		$job['status'] = in_array( $status, array( 'queued', 'running' ), true ) ? $status : 'running';
		$job['fails']  = 0;
		$this->put( $job );
		return $this->result( $job['status'], $job, null );
	}

	/**
	 * Fetches and stores the finished analysis of a completed job.
	 *
	 * @param array $job Job record with analysis_id.
	 * @return array
	 */
	private function fetch_analysis( array $job ) {
		$response = $this->client->get_analysis( $job['analysis_id'] );
		if ( ! $response instanceof Response || ! $response->ok ) {
			$code = $response instanceof Response ? $response->code : ErrorMapper::INVALID_RESPONSE;
			if ( ErrorMapper::NOT_FOUND === $code || ErrorMapper::PLAN_REQUIRED === $code ) {
				$this->forget( $job['id'] );
				return $this->result(
					'failed',
					$job,
					null,
					array(
						'terminal' => true,
						'error'    => $code,
					)
				);
			}
			return $this->result(
				'completed',
				$job,
				null,
				array(
					'error'     => $code,
					'transient' => true,
				)
			);
		}

		$analysis = $response->get( 'analysis' );
		if ( ! is_array( $analysis ) || empty( $analysis['id'] ) ) {
			$this->forget( $job['id'] );
			return $this->result(
				'failed',
				$job,
				null,
				array(
					'terminal' => true,
					'error'    => ErrorMapper::INVALID_RESPONSE,
				)
			);
		}

		$this->store->save( $analysis );
		$this->forget( $job['id'] );
		return $this->result( 'completed', $job, $analysis, array( 'terminal' => true ) );
	}

	/**
	 * Pending jobs that did not time out, newest first.
	 *
	 * @return array[]
	 */
	public function pending() {
		$now  = $this->time();
		$jobs = array();
		foreach ( $this->all() as $job ) {
			if ( $now - (int) $job['started_at'] <= self::MAX_AGE ) {
				$jobs[] = $job;
			}
		}
		usort(
			$jobs,
			function ( $a, $b ) {
				return (int) $b['started_at'] - (int) $a['started_at'];
			}
		);
		return $jobs;
	}

	/**
	 * Pending job for a URL (trailing slash ignored).
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	public function pending_for_url( $url ) {
		$needle = untrailingslashit( strtolower( (string) $url ) );
		foreach ( $this->pending() as $job ) {
			if ( untrailingslashit( strtolower( (string) $job['url'] ) ) === $needle ) {
				return $job;
			}
		}
		return null;
	}

	/**
	 * Pending job for a post id.
	 *
	 * @param int $post_id Post id.
	 * @return array|null
	 */
	public function pending_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return null;
		}
		foreach ( $this->pending() as $job ) {
			if ( (int) $job['post_id'] === $post_id ) {
				return $job;
			}
		}
		return null;
	}

	/**
	 * Job by id, including timed-out ones that were not pruned yet.
	 *
	 * @param string $job_id Job id.
	 * @return array|null
	 */
	public function find( $job_id ) {
		$jobs   = $this->all();
		$job_id = $this->clean_id( $job_id );
		return isset( $jobs[ $job_id ] ) ? $jobs[ $job_id ] : null;
	}

	/**
	 * Removes a job.
	 *
	 * @param string $job_id Job id.
	 * @return void
	 */
	public function forget( $job_id ) {
		$jobs = $this->all();
		unset( $jobs[ $this->clean_id( $job_id ) ] );
		$this->write( $jobs );
	}

	/**
	 * Drops jobs older than PRUNE_AFTER seconds.
	 *
	 * @return void
	 */
	public function prune() {
		$jobs    = $this->all();
		$now     = $this->time();
		$changed = false;
		foreach ( $jobs as $id => $job ) {
			if ( $now - (int) $job['started_at'] > self::PRUNE_AFTER ) {
				unset( $jobs[ $id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			$this->write( $jobs );
		}
	}

	/**
	 * Fields of a job the browser may see.
	 *
	 * @param array|null $job Job record.
	 * @return array|null
	 */
	public static function for_browser( $job ) {
		if ( ! is_array( $job ) ) {
			return null;
		}
		return array(
			'id'        => (string) $job['id'],
			'url'       => (string) $job['url'],
			'postId'    => (int) $job['post_id'],
			'startedAt' => (int) $job['started_at'],
			'status'    => (string) $job['status'],
		);
	}

	/**
	 * All stored jobs keyed by id, normalised.
	 *
	 * @return array[]
	 */
	private function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$jobs = array();
		foreach ( $stored as $id => $job ) {
			if ( ! is_array( $job ) || empty( $job['id'] ) ) {
				continue;
			}
			$jobs[ (string) $id ] = array(
				'id'          => (string) $job['id'],
				'url'         => isset( $job['url'] ) ? (string) $job['url'] : '',
				'post_id'     => isset( $job['post_id'] ) ? (int) $job['post_id'] : 0,
				'started_at'  => isset( $job['started_at'] ) ? (int) $job['started_at'] : 0,
				'status'      => isset( $job['status'] ) ? (string) $job['status'] : 'queued',
				'fails'       => isset( $job['fails'] ) ? (int) $job['fails'] : 0,
				'analysis_id' => isset( $job['analysis_id'] ) ? (string) $job['analysis_id'] : '',
			);
		}
		return $jobs;
	}

	/**
	 * Stores one job.
	 *
	 * @param array $job Job record.
	 * @return void
	 */
	private function put( array $job ) {
		$jobs               = $this->all();
		$jobs[ $job['id'] ] = $job;
		$this->write( $jobs );
	}

	/**
	 * Writes the option without autoload.
	 *
	 * @param array $jobs Jobs keyed by id.
	 * @return void
	 */
	private function write( array $jobs ) {
		update_option( self::OPTION, $jobs, false );
	}

	/**
	 * Current time.
	 *
	 * @return int
	 */
	private function time() {
		return (int) call_user_func( $this->now );
	}

	/**
	 * Restricts an id to safe characters.
	 *
	 * @param string $id Job or analysis id.
	 * @return string
	 */
	private function clean_id( $id ) {
		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id ), 0, 64 );
	}

	/**
	 * Result array.
	 *
	 * @param string     $status   Status.
	 * @param array|null $job      Job.
	 * @param array|null $analysis Analysis.
	 * @param array      $extra    Overrides.
	 * @return array
	 */
	private function result( $status, $job, $analysis, array $extra = array() ) {
		return array_merge(
			array(
				'ok'       => true,
				'status'   => $status,
				'terminal' => false,
				'job'      => $job,
				'analysis' => $analysis,
				'error'    => '',
				'retrying' => false,
				'resumed'  => false,
				'response' => null,
			),
			$extra
		);
	}

	/**
	 * Failure result.
	 *
	 * @param Response $response Failed response.
	 * @return array
	 */
	private function failure( Response $response ) {
		return $this->result(
			'failed',
			null,
			null,
			array(
				'ok'       => false,
				'terminal' => true,
				'error'    => $response->code,
				'response' => $response,
			)
		);
	}
}
