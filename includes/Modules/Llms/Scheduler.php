<?php
/**
 * Decides when the generated files are rebuilt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post changes write a flag and make sure one single event exists. The event
 * waits until the changes have been quiet for a minute (thirty minutes at
 * most) and until the pause after the last build is over, so a bulk import
 * ends in one rebuild. The pause is five times as long as the build worked
 * and never under five minutes, so a slow site is not busy with itself most
 * of the time. The daily check keeps to the same pause.
 *
 * A run marks the flag as taken and only a successful run removes it; a
 * change during the run replaces the mark, so it is not lost. The lock is one
 * database row with an owner and an expiry.
 */
final class Scheduler {

	const HOOK_AUTO       = 'ayzeo_llms_rebuild';
	const HOOK_FULL       = 'ayzeo_llms_build_full';
	const HOOK_STEP       = 'ayzeo_llms_continue';
	const HOOK_CHECK      = 'ayzeo_llms_check';
	const HOOK_CHECK_NEXT = 'ayzeo_llms_check_next';
	const OPTION_PENDING  = 'ayzeo_llms_pending';
	const OPTION_LOCK     = 'ayzeo_llms_lock';
	const THROTTLE_PREFIX = 'ayzeo_llms_throttle_';

	/**
	 * Seconds without a further change before a rebuild starts.
	 */
	const QUIET = 60;

	/**
	 * Seconds after the first change when a rebuild starts even though changes go on.
	 */
	const MAX_WAIT = 1800;

	/**
	 * Seconds between two automatic rebuilds.
	 */
	const MIN_INTERVAL = 300;

	/**
	 * Seconds between two writes of the flag during a burst of changes.
	 */
	const FLAG_REFRESH = 20;

	/**
	 * Length of the pause after a build, in lengths of the build.
	 */
	const PAUSE_FACTOR = 5;

	/**
	 * Seconds after which a due event counts as not started.
	 */
	const OVERDUE = 600;

	/**
	 * The same where a system cron starts the events, usually every 15 to 60 minutes.
	 */
	const OVERDUE_SYSTEM_CRON = 7200;

	/**
	 * Seconds between two presses of the same button.
	 */
	const BUTTON_INTERVAL = 15;

	/**
	 * Seconds after which the lock of a crashed build is free again. One
	 * event works for about 30 seconds.
	 */
	const LOCK_TTL = 300;

	/**
	 * Stored state.
	 *
	 * @var State
	 */
	private $state;

	/**
	 * Clock.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Time this process last wrote the flag.
	 *
	 * @var int
	 */
	private $flagged_at = 0;

	/**
	 * Whether a change after the last flag write is noted at shutdown.
	 *
	 * @var bool
	 */
	private $flush_at_shutdown = false;

	/**
	 * Lock value of this process, '' without a lock.
	 *
	 * @var string
	 */
	private $lock = '';

	/**
	 * Constructor.
	 *
	 * @param State         $state Stored state.
	 * @param callable|null $clock Unix time (tests).
	 */
	public function __construct( State $state, $clock = null ) {
		$this->state = $state;
		$this->clock = is_callable( $clock ) ? $clock : 'time';
	}

	/* ---------- Requests ---------- */

	/**
	 * Notes a change and schedules the one rebuild event.
	 *
	 * @return void
	 */
	public function mark_changed() {
		if ( $this->flagged_at > 0 && $this->now() - $this->flagged_at < self::FLAG_REFRESH ) {
			if ( ! $this->flush_at_shutdown ) {
				$this->flush_at_shutdown = true;
				add_action( 'shutdown', array( $this, 'flag' ) );
			}
			return;
		}
		$this->flag();
	}

	/**
	 * Writes the flag. A long process (an importer) holds old copies of the
	 * flag and of the cron list, so they are dropped first.
	 *
	 * @return void
	 */
	public function flag() {
		$now              = $this->now();
		$this->flagged_at = $now;
		$this->forget();
		$pending = $this->pending();
		if ( null === $pending || $pending['taken'] || $now - $pending['last'] >= self::FLAG_REFRESH ) {
			update_option(
				self::OPTION_PENDING,
				array(
					'since' => null === $pending || $pending['taken'] ? $now : $pending['since'],
					'last'  => $now,
					'taken' => 0,
				),
				false
			);
		}
		if ( ! wp_next_scheduled( self::HOOK_AUTO ) ) {
			wp_schedule_single_event( max( $now + self::QUIET, $this->next_allowed() ), self::HOOK_AUTO );
		}
	}

	/**
	 * Asks for an automatic rebuild without the quiet minute (switch on, resume).
	 *
	 * @return void
	 */
	public function request_auto() {
		$now = $this->now();
		$this->forget();
		update_option(
			self::OPTION_PENDING,
			array(
				'since' => $now - self::MAX_WAIT,
				'last'  => $now,
				'taken' => 0,
			),
			false
		);
		$this->schedule( self::HOOK_AUTO, max( $now, $this->next_allowed() ) );
	}

	/**
	 * Asks for a build now, in the background (llms-full.txt switch and button).
	 *
	 * @return void
	 */
	public function request_full() {
		$this->schedule( self::HOOK_FULL, $this->now() );
	}

	/**
	 * Asks for a check of the published pages as soon as the pause is over.
	 * It has its own hook: the daily event stays as it is.
	 *
	 * @return void
	 */
	public function request_check() {
		$this->forget();
		$this->schedule( self::HOOK_CHECK_NEXT, max( $this->now(), $this->next_allowed() ) );
	}

	/**
	 * Whether the check may start now. When it is too early, it is scheduled.
	 *
	 * @return bool
	 */
	public function check_due() {
		$this->forget();
		if ( $this->now() < $this->next_allowed() ) {
			$this->request_check();
			return false;
		}
		return true;
	}

	/**
	 * Whether the automatic rebuild may start now. When it is too early, the
	 * event is scheduled again.
	 *
	 * @return bool
	 */
	public function auto_due() {
		$this->flagged_at = 0;
		$this->forget();
		$pending = $this->pending();
		if ( null === $pending ) {
			return false;
		}
		$when = max( min( $pending['last'] + self::QUIET, $pending['since'] + self::MAX_WAIT ), $this->next_allowed() );
		if ( $this->now() < $when ) {
			$this->schedule( self::HOOK_AUTO, $when );
			return false;
		}
		return true;
	}

	/**
	 * Called when a run starts: its changes are being worked on.
	 *
	 * @return void
	 */
	public function take_pending() {
		$pending = $this->pending();
		if ( null !== $pending ) {
			$pending['taken'] = 1;
			update_option( self::OPTION_PENDING, $pending, false );
		}
		$this->state->update( array( 'last_build' => $this->now() ) );
	}

	/**
	 * Called when a run is over: removes the flag unless something changed
	 * while the run was on; that change gets the next rebuild.
	 *
	 * @param float $worked Seconds the run worked.
	 * @return void
	 */
	public function settle_pending( $worked = 0 ) {
		$this->forget();
		$this->state->update( array( 'next_build' => $this->now() + (int) max( self::MIN_INTERVAL, ceil( self::PAUSE_FACTOR * $worked ) ) ) );
		$row     = OptionStore::read( self::OPTION_PENDING );
		$pending = $this->pending();
		if ( null === $pending || $pending['taken'] ) {
			if ( null !== $row['hash'] ) {
				OptionStore::remove( self::OPTION_PENDING, $row['hash'] );
			}
			wp_clear_scheduled_hook( self::HOOK_AUTO );
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK_AUTO ) ) {
			wp_schedule_single_event( max( $pending['last'] + self::QUIET, $this->next_allowed() ), self::HOOK_AUTO );
		}
	}

	/**
	 * Whether a hook has an event.
	 *
	 * @param string $hook Hook.
	 * @return bool
	 */
	public function is_waiting( $hook ) {
		return (bool) wp_next_scheduled( $hook );
	}

	/**
	 * Since when an event should have run. WP-Cron starts its events with a
	 * request of the server to itself, so they stay on the list for ever
	 * where that request does not get through.
	 *
	 * @param string $hook  Hook.
	 * @param int    $grace Seconds that are normal, 0 for the usual ones.
	 * @return int Unix time, 0 when the event is not overdue.
	 */
	public function overdue_since( $hook, $grace = 0 ) {
		if ( $grace <= 0 ) {
			$grace = self::has_system_cron() ? self::OVERDUE_SYSTEM_CRON : self::OVERDUE;
		}
		$time = (int) wp_next_scheduled( $hook );
		return $time > 0 && $this->now() - $time > $grace ? $time : 0;
	}

	/**
	 * Drops the automatic rebuild.
	 *
	 * @return void
	 */
	public function cancel_auto() {
		wp_clear_scheduled_hook( self::HOOK_AUTO );
		delete_option( self::OPTION_PENDING );
	}

	/**
	 * Drops the event of a hook.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function cancel( $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Schedules an event a number of seconds from now, in place of an
	 * earlier one of the same hook. Starts WP-Cron when it is due.
	 *
	 * @param string $hook    Hook.
	 * @param int    $seconds Seconds.
	 * @return void
	 */
	public function schedule_in( $hook, $seconds ) {
		$this->schedule( $hook, $this->now() + (int) $seconds );
	}

	/**
	 * Takes the slot of a button press.
	 *
	 * @param string $button Button key.
	 * @return bool False when the button was pressed less than 15 seconds ago.
	 */
	public function press( $button ) {
		$key = self::THROTTLE_PREFIX . $button;
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, self::BUTTON_INTERVAL );
		return true;
	}

	/* ---------- Lock ---------- */

	/**
	 * Takes the lock. Two processes cannot both get it: the database inserts
	 * the row once, and an expired row changes hands once.
	 *
	 * @return bool
	 */
	public function lock() {
		$row = OptionStore::read( self::OPTION_LOCK );
		if ( null !== $row['hash'] && self::expiry( $row['value'] ) > $this->now() ) {
			return false;
		}
		$mine = wp_generate_uuid4() . '|' . ( $this->now() + self::LOCK_TTL );
		if ( true !== OptionStore::swap( self::OPTION_LOCK, $mine, $row['hash'] ) ) {
			return false;
		}
		$this->lock = $mine;
		return true;
	}

	/**
	 * Whether this process still holds the lock. A run that hung past the
	 * expiry must not write any more.
	 *
	 * @return bool
	 */
	public function owns_lock() {
		$row = OptionStore::read( self::OPTION_LOCK );
		return '' !== $this->lock && $row['value'] === $this->lock;
	}

	/**
	 * Releases the lock of this process, never the one of another.
	 *
	 * @return void
	 */
	public function unlock() {
		if ( '' !== $this->lock ) {
			OptionStore::remove( self::OPTION_LOCK, md5( $this->lock ) );
			$this->lock = '';
		}
	}

	/**
	 * Expiry of a lock value.
	 *
	 * @param mixed $value Stored value.
	 * @return int
	 */
	private static function expiry( $value ) {
		$parts = explode( '|', (string) $value );
		return isset( $parts[1] ) ? (int) $parts[1] : 0;
	}

	/* ---------- Helpers ---------- */

	/**
	 * Drops this process's copies of the flag, the bookkeeping and the cron list.
	 *
	 * @return void
	 */
	private function forget() {
		OptionStore::forget( array( self::OPTION_PENDING, State::OPTION_STATE, 'cron' ) );
	}

	/**
	 * Earliest time of the next automatic rebuild.
	 *
	 * @return int
	 */
	private function next_allowed() {
		$state = $this->state->all();
		return max( (int) $state['last_build'] + self::MIN_INTERVAL, (int) $state['next_build'] );
	}

	/**
	 * Stored flag.
	 *
	 * @return array|null since, last, taken
	 */
	private function pending() {
		$pending = get_option( self::OPTION_PENDING, null );
		return is_array( $pending ) && isset( $pending['since'], $pending['last'] ) ? array_map( 'intval', array_merge( array( 'taken' => 0 ), $pending ) ) : null;
	}

	/**
	 * Replaces the event of a hook, and starts WP-Cron when it is due.
	 *
	 * @param string $hook Hook.
	 * @param int    $time Unix time.
	 * @return void
	 */
	private function schedule( $hook, $time ) {
		OptionStore::forget( array( 'cron' ) );
		wp_clear_scheduled_hook( $hook );
		wp_schedule_single_event( $time, $hook );
		if ( $time <= $this->now() && ! self::has_system_cron() ) {
			spawn_cron();
		}
	}

	/**
	 * Whether visits do not start WP-Cron.
	 *
	 * @return bool
	 */
	private static function has_system_cron() {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	/**
	 * Unix time.
	 *
	 * @return int
	 */
	private function now() {
		return (int) call_user_func( $this->clock );
	}
}
