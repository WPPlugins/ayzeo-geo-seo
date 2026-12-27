<?php
/**
 * Background build of both files.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A run selects the pages once, asks this site for each of them as an
 * anonymous visitor and writes both files from the answers. A page that
 * turns the visitor away is left out, and leaves the published llms-full.txt
 * at once. A run works for about 20 seconds per event, keeps its progress in
 * one option and goes on in the next event; new versions are written only
 * when every page was asked for.
 *
 * When the server gives no answer (timeout, request limit, server error)
 * nothing is known about the page: the event ends, and the next one goes on
 * with the same page. Four events in a row without progress (the first
 * attempt and three retries) end the run, unless the page is the only one
 * without an answer: when the home page and a page that passed before still
 * answer, it is left out and the run goes on. Every event leaves a follow-up
 * event behind before it starts, so a run that crashes is picked up again. It
 * begins with the page it broke off at, and leaves that page out after a
 * second crash. A run leaves out ten pages at most and never more than half
 * of them. The list goes on to the next run (State::all(), "left_out").
 *
 * When no page at all passes, when all pages show one and the same text, or
 * when pages are refused from some moment on, more likely the server's own
 * request is refused than every visitor: llms.txt stays as it is, and only
 * llms-full.txt, which holds full texts, loses the pages or goes offline.
 */
final class Rebuild {

	const OPTION_RUN = 'ayzeo_llms_run';

	/**
	 * Address of the page that is being checked right now. Still there when
	 * the next event starts: the check of that page did not return.
	 */
	const OPTION_PAGE = 'ayzeo_llms_page';

	/**
	 * Seconds one event works; a started page is finished.
	 */
	const TIME_BUDGET = 20;

	/**
	 * Seconds between two saves of the progress inside an event.
	 */
	const SAVE_EVERY = 5;

	/**
	 * Attempts without progress.
	 */
	const MAX_ATTEMPTS = 4;

	/**
	 * Crashes in one run after which a page is left out. A single one can have
	 * nothing to do with the page (a restart, a deploy, a time limit).
	 */
	const MAX_CRASHES = 2;

	/**
	 * Pages a run leaves out newly because they give no answer. A page cache
	 * can answer for the home page of a server that is down.
	 */
	const MAX_SILENT = 3;

	/**
	 * Pages a run leaves out at most, for whatever reason, the ones taken over
	 * from the last run included. Half of the pages is a limit as well.
	 */
	const MAX_LEFT_OUT = 10;

	/**
	 * Seconds a page that crashed the check is left out without being asked
	 * for. Shorter than a day: the daily check asks for it again.
	 */
	const CRASH_MEMORY = 72000;

	/**
	 * Pages with one and the same text that make it suspicious.
	 */
	const SAME_PAGES = 3;

	/**
	 * Days in a row without a finished check after which llms-full.txt goes offline.
	 */
	const SILENT_DAYS = 3;

	/**
	 * Stored state.
	 *
	 * @var State
	 */
	private $state;

	/**
	 * Scheduler.
	 *
	 * @var Scheduler
	 */
	private $scheduler;

	/**
	 * Generator.
	 *
	 * @var Generator
	 */
	private $generator;

	/**
	 * Probe.
	 *
	 * @var Probe
	 */
	private $probe;

	/**
	 * Clock.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param State         $state     Stored state.
	 * @param Scheduler     $scheduler Scheduler.
	 * @param Generator     $generator Generator.
	 * @param Probe|null    $probe     Probe.
	 * @param callable|null $clock     Seconds as float (tests).
	 */
	public function __construct( State $state, Scheduler $scheduler, Generator $generator, $probe = null, $clock = null ) {
		$this->state     = $state;
		$this->scheduler = $scheduler;
		$this->generator = $generator;
		$this->probe     = $probe instanceof Probe ? $probe : new Probe();
		$this->clock     = is_callable( $clock ) ? $clock : static function () {
			return microtime( true );
		};
	}

	/* ---------- Runs ---------- */

	/**
	 * Starts a run.
	 *
	 * @param string $hook Event that asked for it: Scheduler::HOOK_AUTO, HOOK_FULL or HOOK_CHECK_NEXT.
	 * @return void
	 */
	public function start( $hook ) {
		if ( ! $this->scheduler->lock() ) {
			$this->scheduler->schedule_in( $hook, Scheduler::QUIET );
			return;
		}
		try {
			if ( null !== $this->load() ) {
				// Another run is on its way: this one waits, and the other gets its next event if that was lost.
				if ( ! $this->scheduler->is_waiting( Scheduler::HOOK_STEP ) ) {
					$this->scheduler->schedule_in( Scheduler::HOOK_STEP, 0 );
				}
				$this->scheduler->schedule_in( $hook, Scheduler::QUIET );
				return;
			}
			$this->scheduler->take_pending();
			delete_option( self::OPTION_PAGE );
			$this->work(
				array(
					'began'    => time(),
					'by_hand'  => Scheduler::HOOK_FULL === $hook,
					'attempts' => 0,
					'worked'   => 0,
					'silent'   => '',
					'entries'  => null,
					'home'     => null,
					'home_url' => '',
					'full_url' => '',
					'target'   => '',
					'index'    => 0,
					'bytes'    => 0,
					'crashes'  => array(), // Page key => number.
					'again'    => '',      // Page the last event broke off at.
					'doubtful' => array(), // Gave no answer in the last run: asked for once.
					'left_out' => array(), // Page key => url, why (crashed or silent), at.
					'silenced' => 0,       // Pages left out newly because they gave no answer.
				)
			);
		} finally {
			$this->scheduler->unlock();
		}
	}

	/**
	 * Goes on with a run.
	 *
	 * @return void
	 */
	public function resume() {
		if ( ! $this->scheduler->lock() ) {
			$this->scheduler->schedule_in( Scheduler::HOOK_STEP, Scheduler::QUIET );
			return;
		}
		try {
			$run = $this->load();
			if ( null !== $run ) {
				$this->work( $run );
			}
		} finally {
			$this->scheduler->unlock();
		}
	}

	/**
	 * Whether a run is on its way.
	 *
	 * @return bool
	 */
	public function is_running() {
		return is_array( get_option( self::OPTION_RUN, null ) );
	}

	/**
	 * Drops the run.
	 *
	 * @return void
	 */
	public function abort() {
		delete_option( self::OPTION_RUN );
		delete_option( self::OPTION_PAGE );
		$this->scheduler->cancel( Scheduler::HOOK_STEP );
	}

	/**
	 * Works on a run for one event.
	 *
	 * @param array $run Run.
	 * @return void
	 */
	private function work( array $run ) {
		$started = $this->now();
		$broken  = OptionStore::read( self::OPTION_PAGE );
		if ( is_string( $broken['value'] ) && '' !== $broken['value'] ) {
			$run = $this->note_crash( $run, $broken['value'] );
			delete_option( self::OPTION_PAGE );
		}
		++$run['attempts'];
		if ( $run['attempts'] > self::MAX_ATTEMPTS ) {
			$this->give_up( $run );
			return;
		}
		$run = OptionStore::put( self::OPTION_RUN, $run );
		if ( null === $run ) {
			$this->give_up( array( 'worked' => 0 ) );
			return;
		}
		$this->scheduler->schedule_in( Scheduler::HOOK_STEP, Scheduler::LOCK_TTL );

		if ( null === $run['entries'] ) {
			$run = $this->prepare( $run );
			if ( ! $run['llms'] && ! $run['full'] ) {
				$this->finish( $run, '' );
				return;
			}
			// A crash from here on is one of a page: the next event has to find the selection.
			$run = OptionStore::put( self::OPTION_RUN, $run );
			if ( null === $run ) {
				$this->give_up( array( 'worked' => 0 ) );
				return;
			}
		}
		$first = $run['index'];
		if ( null === $run['home'] ) {
			$home = $this->ask( $run, $run['home_url'] );
			if ( 'redirect' === $home['reason'] && 0 === strpos( $home['target'], 'https:' ) && 0 === strpos( $run['home_url'], 'http:' ) && self::key( $home['target'] ) === self::key( $run['home_url'] ) ) {
				// The site address is stored with http and this event was started over http, but visitors get https.
				$run  = self::with_https( $run );
				$home = $this->ask( $run, $run['home_url'] );
			}
			if ( Probe::is_no_answer( $home['reason'] ) ) {
				$this->stop( $run, $home['reason'], '', $started, false );
				return;
			}
			$run['home']   = $home['reason'];
			$run['target'] = $home['target'];
			if ( isset( $run['entries'][0] ) && self::is_home( $run, $run['entries'][0] ) ) {
				$run          = $this->absorb( $run, 0, $home );
				$run['index'] = 1;
			}
		}

		$again        = self::find( $run, $run['again'] );
		$run['again'] = '';
		if ( null !== $again && ! isset( $run['entries'][ $again ]['passed'] ) ) {
			$url    = $run['entries'][ $again ]['url'];
			$answer = $this->ask( $run, $url );
			if ( Probe::is_no_answer( $answer['reason'] ) ) {
				$this->stop( $run, $answer['reason'], $url, $started, $run['index'] > $first );
				return;
			}
			$run             = $this->absorb( $run, $again, $answer );
			$run['attempts'] = 0;
			if ( $this->scheduler->owns_lock() ) {
				OptionStore::put( self::OPTION_RUN, $run );
			}
		}

		$saved = $this->now();
		$count = count( $run['entries'] );
		while ( $run['index'] < $count ) {
			if ( isset( $run['entries'][ $run['index'] ]['passed'] ) ) {
				++$run['index'];
				continue;
			}
			if ( $this->now() - $started > self::TIME_BUDGET ) {
				$this->remove_closed( $run );
				$run['attempts'] = 0;
				$run['silent']   = '';
				$run['worked']  += $this->now() - $started;
				delete_option( self::OPTION_PAGE );
				if ( $this->scheduler->owns_lock() && null !== OptionStore::put( self::OPTION_RUN, $run ) ) {
					$this->scheduler->schedule_in( Scheduler::HOOK_STEP, 0 );
				}
				return;
			}
			$url    = $run['entries'][ $run['index'] ]['url'];
			$answer = $this->ask( $run, $url );
			if ( Probe::is_no_answer( $answer['reason'] ) ) {
				$this->stop( $run, $answer['reason'], $url, $started, $run['index'] > $first );
				return;
			}
			$run = $this->absorb( $run, $run['index'], $answer );
			++$run['index'];
			if ( $this->now() - $saved > self::SAVE_EVERY && $this->scheduler->owns_lock() ) {
				OptionStore::put( self::OPTION_RUN, $run );
				$saved = $this->now();
			}
		}
		$this->complete( $run, $started );
	}

	/**
	 * Asks for a page and notes before that it does. A page that is left out
	 * is not asked for.
	 *
	 * @param array  $run Run.
	 * @param string $url URL.
	 * @return array Probe::check() result; reason "left_out" for a page that is left out.
	 */
	private function ask( array $run, $url ) {
		if ( isset( $run['left_out'][ self::key( $url ) ] ) ) {
			return array(
				'passed' => false,
				'reason' => 'left_out',
				'page'   => null,
				'target' => '',
			);
		}
		update_option( self::OPTION_PAGE, $url, false );
		return $this->probe->check( $url );
	}

	/**
	 * Ends an event because the server gave no answer. The live files stay,
	 * and the waiting event goes on with the same page, or with the next one
	 * when only this page gives no answer.
	 *
	 * @param array  $run      Run.
	 * @param string $reason   Probe reason.
	 * @param string $url      Page, '' for the home page.
	 * @param float  $started  Start of the event.
	 * @param bool   $progress Whether this event got answers before.
	 * @return void
	 */
	private function stop( array $run, $reason, $url, $started, $progress ) {
		delete_option( self::OPTION_PAGE );
		$this->remove_closed( $run );
		$this->state->set_problem( $reason, $url );
		if ( $progress ) {
			$run['attempts'] = 0;
		}
		$run['silent'] = $reason;
		if ( ! $this->scheduler->owns_lock() ) {
			return;
		}
		$doubtful = isset( $run['doubtful'][ self::key( $url ) ] );
		$used_up  = $run['attempts'] >= self::MAX_ATTEMPTS;
		$leave    = '' !== $url && ( $doubtful || ( $used_up && $run['silenced'] < self::MAX_SILENT ) ) && self::may_leave_out( $run ) && $this->still_answers( $run );
		if ( $leave ) {
			$run              = self::leave_out( $run, $url, 'silent', (int) $this->now() );
			$run['silenced'] += $doubtful ? 0 : 1;
			$run['silent']    = '';
			$this->state->set_problem( '' );
		}
		$run['worked'] += $this->now() - $started;
		if ( $used_up && ! $leave ) {
			$this->give_up( $run );
			return;
		}
		OptionStore::put( self::OPTION_RUN, $run );
		if ( $leave ) {
			$this->scheduler->schedule_in( Scheduler::HOOK_STEP, 0 );
		}
	}

	/* ---------- Pages that are left out ---------- */

	/**
	 * Notes that an event broke off at a page. After the first crash the page
	 * is asked for first in this event; after the second it is left out.
	 *
	 * @param array  $run Run.
	 * @param string $url Page.
	 * @return array
	 */
	private function note_crash( array $run, $url ) {
		$key                    = self::key( $url );
		$run['crashes'][ $key ] = isset( $run['crashes'][ $key ] ) ? $run['crashes'][ $key ] + 1 : 1;
		if ( $run['crashes'][ $key ] >= self::MAX_CRASHES && self::may_leave_out( $run ) ) {
			return self::leave_out( $run, $url, 'crashed', (int) $this->now() );
		}
		$run['again'] = $url;
		return $run;
	}

	/**
	 * Whether the run may leave out one more page. At least half of the pages
	 * next to the home page have to give an answer.
	 *
	 * @param array $run Run.
	 * @return bool
	 */
	private static function may_leave_out( array $run ) {
		return count( $run['left_out'] ) < min( self::MAX_LEFT_OUT, (int) floor( ( count( (array) $run['entries'] ) - 1 ) / 2 ) );
	}

	/**
	 * Puts a page on the list. The run has got further with that.
	 *
	 * @param array  $run Run.
	 * @param string $url Page.
	 * @param string $why crashed or silent.
	 * @param int    $at  Unix time.
	 * @return array
	 */
	private static function leave_out( array $run, $url, $why, $at ) {
		$key = self::key( $url );
		unset( $run['doubtful'][ $key ] );
		$run['left_out'][ $key ] = array(
			'url' => $url,
			'why' => $why,
			'at'  => $at,
		);
		$run['attempts']         = 0;
		return $run;
	}

	/**
	 * Whether the server still answers for other pages: the home page as at
	 * the start of the run, and a page that passed. The home page alone can
	 * come from a page cache.
	 *
	 * @param array $run Run.
	 * @return bool
	 */
	private function still_answers( array $run ) {
		$home   = $this->ask( $run, $run['home_url'] );
		$passed = self::first_passed( $run );
		$answer = 'left_out' === $run['home'] ? null !== $passed : $home['reason'] === $run['home'];
		if ( $answer && null !== $passed ) {
			$page   = $this->ask( $run, $run['entries'][ $passed ]['url'] );
			$answer = $page['passed'];
		}
		delete_option( self::OPTION_PAGE );
		return $answer;
	}

	/**
	 * Takes over the pages the last run left out. One that crashed the check
	 * stays out for less than a day, or until somebody presses "Rebuild now".
	 * One that gave no answer is asked for once, without the retries.
	 *
	 * @param array $run    Run with entries.
	 * @param array $stored Stored list.
	 * @return array
	 */
	private function take_over( array $run, array $stored ) {
		foreach ( $stored as $key => $page ) {
			if ( null === self::find( $run, $page['url'] ) ) {
				continue;
			}
			if ( 'silent' === $page['why'] ) {
				$run['doubtful'][ $key ] = $page;
			} elseif ( ! $run['by_hand'] && $this->now() - $page['at'] < self::CRASH_MEMORY && self::may_leave_out( $run ) ) {
				$run = self::leave_out( $run, $page['url'], $page['why'], $page['at'] );
			}
		}
		return $run;
	}

	/**
	 * List for the next run.
	 *
	 * @param array $run Run.
	 * @return array
	 */
	private static function hand_over( array $run ) {
		return array_merge( $run['doubtful'], $run['left_out'] );
	}

	/* ---------- Results ---------- */

	/**
	 * Takes the pages that turned the visitor away out of the published
	 * llms-full.txt. This does not wait for the end of the run. Nothing is
	 * known about a page that is left out: it goes when the new file comes.
	 *
	 * @param array $run Run.
	 * @return void
	 */
	private function remove_closed( array $run ) {
		if ( ! $run['full'] ) {
			return;
		}
		$closed = array();
		foreach ( $run['entries'] as $entry ) {
			if ( isset( $entry['passed'] ) && ! $entry['passed'] && 'left_out' !== $entry['reason'] ) {
				$closed[] = (int) $entry['post_id'];
			}
		}
		$this->state->full_remove( $closed );
	}

	/**
	 * Decides what the run writes, remembers the live file and selects the pages.
	 *
	 * @param array $run Run.
	 * @return array
	 */
	private function prepare( array $run ) {
		$this->state->forget();
		$live   = OptionStore::read( State::OPTION_FILE );
		$values = $this->state->all();
		$public = Visibility::site_is_public();
		$edited = $this->state->is_edited( (string) $live['value'] );

		$run['llms']    = $public && $this->state->keep_updated() && ( ! $edited || $values['replace'] );
		$run['replace'] = $edited;
		$run['base']    = $live['hash'];
		$run['full']    = $public && $this->state->publish_full();
		$run['epoch']   = (int) $values['full_epoch'];
		$run['entries'] = $run['llms'] || $run['full'] ? $this->generator->entries() : array();
		// The scheme of home_url() can change between two events, so all addresses are made here.
		$run['home_url'] = $this->generator->home_url();
		$run['full_url'] = $this->generator->full_url();

		$run = $this->take_over( $run, (array) $values['left_out'] );
		if ( $run['full'] ) {
			// What WordPress itself knows to be closed needs no answer from the server.
			$this->state->full_remove(
				array_filter(
					$values['full_ids'],
					function ( $id ) {
						return $id > 0 && ! $this->generator->allows( $id );
					}
				)
			);
		}
		return $run;
	}

	/**
	 * Takes over what the files need from the answer of a page.
	 *
	 * @param array $run    Run.
	 * @param int   $index  Entry index.
	 * @param array $answer Probe::check() result.
	 * @return array
	 */
	private function absorb( array $run, $index, array $answer ) {
		$entry           = $run['entries'][ $index ];
		$entry['passed'] = (bool) $answer['passed'];
		$entry['reason'] = $answer['reason'];
		unset( $run['doubtful'][ self::key( $entry['url'] ) ] );
		if ( $entry['passed'] ) {
			$text           = $answer['page']->text();
			$entry['hash']  = self::fingerprint( $answer['page'], $text );
			$entry['title'] = Descriptions::title( $entry, $answer['page'] );
			if ( $run['full'] ) {
				$entry['thin'] = $entry['has_text'] && mb_strlen( $text ) < FullBuilder::THIN;
				if ( $run['bytes'] < FullBuilder::max_bytes() ) {
					$entry['section'] = FullBuilder::section( $entry, $entry['has_text'] ? $text : '' );
					$run['bytes']    += strlen( $entry['section'] );
				}
			}
			$entry['description'] = Descriptions::from_page( $entry, $answer['page'], $text );
		}
		$run['entries'][ $index ] = $entry;
		return $run;
	}

	/**
	 * Writes both files, llms.txt first. Without a page that passed, or when
	 * all of them show the same text, llms.txt stays, and llms-full.txt goes
	 * offline.
	 *
	 * @param array $run     Run.
	 * @param float $started Start of the event.
	 * @return void
	 */
	private function complete( array $run, $started ) {
		$this->remove_closed( $run );
		$hashes   = self::hashes( $run );
		$repeated = self::repeated( $hashes );
		$same     = self::is_same( $hashes );
		$blocked  = ! $same && $this->is_blocked( $run, $repeated );
		delete_option( self::OPTION_PAGE );
		$entries = $this->generator->still_public(
			array_filter(
				$run['entries'],
				static function ( $entry ) use ( $same, $blocked, $repeated ) {
					return ! $same && ! empty( $entry['passed'] ) && ! ( $blocked && $entry['hash'] === $repeated );
				}
			)
		);
		// The switches and the file may have changed in another request since the run began.
		$this->state->forget();
		if ( ! $this->scheduler->owns_lock() ) {
			return;
		}
		$public   = Visibility::site_is_public();
		$values   = $this->state->all();
		$with     = $public && $run['full'] && $this->state->publish_full() && (int) $values['full_epoch'] === $run['epoch'];
		$document = $with ? $this->generator->full( $entries ) : null;

		if ( $public && $run['llms'] && ! empty( $entries ) && ! $blocked && $this->state->keep_updated() && ( ! $run['replace'] || $values['replace'] ) ) {
			$has_full = $with ? ! empty( $document['sections'] ) : $this->state->publish_full() && '' !== $this->state->full_text();
			if ( null === $this->state->store_generated( $this->generator->llms_txt( $entries, $has_full ? $run['full_url'] : '' ), $run['base'] ) ) {
				return; // The database refused the text: the waiting event tries again.
			}
		}
		if ( $with && ! $this->state->store_full( $document, $run['began'] ) ) {
			return;
		}
		$run['worked'] += $this->now() - $started;
		if ( empty( $run['entries'] ) ) {
			$this->finish( $run, 'empty' );
			return;
		}
		if ( $same ) {
			$this->finish( $run, 'same' );
			return;
		}
		$home = self::home_problem( $run['home'] );
		if ( empty( $entries ) ) {
			$this->finish( $run, in_array( $home, array( 'redirect', 'noindex' ), true ) ? $home : 'refused', true );
			return;
		}
		if ( $blocked ) {
			$this->finish( $run, 'blocked' );
			return;
		}
		$this->finish( $run, $home );
	}

	/**
	 * Whether the server began to refuse the checks in the middle of the
	 * run. After a number of requests a firewall can answer "forbidden", with
	 * a redirect or with a page of its own. A page that passed is asked for
	 * again then: it is closed now, or changed places with the text that many
	 * pages show.
	 *
	 * @param array  $run      Run.
	 * @param string $repeated Fingerprint many pages share, '' when none.
	 * @return bool
	 */
	private function is_blocked( array $run, $repeated ) {
		$index = self::first_passed( $run );
		if ( null === $index && ! empty( $run['entries'][0]['passed'] ) ) {
			$index = 0;
		}
		if ( null === $index || ( '' === $repeated && ! array_diff( array_column( $run['entries'], 'reason' ), array( '', 'left_out' ) ) ) ) {
			return false;
		}
		$entry  = $run['entries'][ $index ];
		$answer = $this->ask( $run, $entry['url'] );
		if ( ! $answer['passed'] ) {
			return true;
		}
		$hash = '' === $repeated ? $entry['hash'] : self::fingerprint( $answer['page'], $answer['page']->text() );
		return $hash !== $entry['hash'] && in_array( $repeated, array( $hash, $entry['hash'] ), true );
	}

	/**
	 * First page that passed, without the home page: a page cache can answer
	 * for that one.
	 *
	 * @param array $run Run.
	 * @return int|null Entry index.
	 */
	private static function first_passed( array $run ) {
		foreach ( $run['entries'] as $index => $entry ) {
			if ( ! empty( $entry['passed'] ) && ! self::is_home( $run, $entry ) ) {
				return $index;
			}
		}
		return null;
	}

	/**
	 * What tells the answers of two pages apart.
	 *
	 * @param PageDocument $page Page.
	 * @param string       $text Its main text.
	 * @return string
	 */
	public static function fingerprint( PageDocument $page, $text ) {
		return md5( $page->title( '' ) . "\n" . $text );
	}

	/**
	 * Fingerprints of the pages that passed, without the home page.
	 *
	 * @param array $run Run.
	 * @return string[]
	 */
	private static function hashes( array $run ) {
		$hashes = array();
		foreach ( $run['entries'] as $entry ) {
			if ( ! empty( $entry['passed'] ) && ! self::is_home( $run, $entry ) ) {
				$hashes[] = $entry['hash'];
			}
		}
		return $hashes;
	}

	/**
	 * Whether all pages, three or more, show the same text.
	 *
	 * @param string[] $hashes Fingerprints of the pages that passed, without the home page.
	 * @return bool
	 */
	public static function is_same( array $hashes ) {
		return '' !== self::repeated( $hashes ) && 1 === count( array_unique( $hashes ) );
	}

	/**
	 * Fingerprint three or more pages share.
	 *
	 * @param string[] $hashes Fingerprints.
	 * @return string '' when there is none.
	 */
	private static function repeated( array $hashes ) {
		$counts = array_count_values( $hashes );
		arsort( $counts );
		return ! empty( $counts ) && reset( $counts ) >= self::SAME_PAGES ? (string) key( $counts ) : '';
	}

	/**
	 * What the verdict about the home page means for the owner. A home page
	 * that is left out is named with the other pages that are.
	 *
	 * @param string $reason Probe reason.
	 * @return string Problem, see State::all().
	 */
	public static function home_problem( $reason ) {
		return in_array( $reason, array( '', 'unreachable', 'busy', 'redirect', 'noindex' ), true ) ? $reason : ( 'left_out' === $reason ? '' : 'home_closed' );
	}

	/**
	 * Ends a run whose pages were all asked for.
	 *
	 * @param array  $run         Run.
	 * @param string $problem     Problem, '' when there is none.
	 * @param bool   $none_passed Whether no page passed.
	 * @return void
	 */
	private function finish( array $run, $problem, $none_passed = false ) {
		$this->state->set_problem( $problem, 'redirect' === $problem ? $run['target'] : '', $none_passed, implode( ', ', array_column( $run['left_out'], 'url' ) ) );
		$this->state->update(
			array(
				'silent_days' => 0,
				'left_out'    => self::hand_over( $run ),
			)
		);
		$this->abort();
		$this->scheduler->settle_pending( $run['worked'] );
	}

	/**
	 * Ends a run after its last attempt. Nothing is written. After three
	 * days in a row without a finished check nobody knows whether the pages
	 * in llms-full.txt are still open, so it goes offline.
	 *
	 * @param array $run Run.
	 * @return void
	 */
	private function give_up( array $run ) {
		$values = $this->state->all();
		if ( isset( $run['left_out'] ) ) {
			$this->state->update( array( 'left_out' => self::hand_over( $run ) ) );
		}
		if ( empty( $run['silent'] ) ) {
			$this->state->set_problem( 'unfinished' );
		}
		if ( $this->now() - $values['silent_at'] > 20 * HOUR_IN_SECONDS ) {
			$days = (int) $values['silent_days'] + 1;
			$this->state->update(
				array(
					'silent_days' => $days,
					'silent_at'   => (int) $this->now(),
				)
			);
			if ( $days >= self::SILENT_DAYS && $values['full_built_at'] > 0 ) {
				$this->state->delete_full();
				$this->state->update( array( 'full_dropped' => true ) );
			}
		}
		$this->abort();
		$this->scheduler->settle_pending( $run['worked'] );
	}

	/* ---------- Helpers ---------- */

	/**
	 * Stored run, read past the cache.
	 *
	 * @return array|null
	 */
	private function load() {
		OptionStore::forget( array( self::OPTION_RUN ) );
		$run = get_option( self::OPTION_RUN, null );
		return is_array( $run ) && isset( $run['attempts'], $run['began'] ) ? $run : null;
	}

	/**
	 * Array key of a page: its address without the scheme, which can differ
	 * between two runs.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function key( $url ) {
		return untrailingslashit( (string) preg_replace( '/^https?:/i', '', (string) $url ) );
	}

	/**
	 * Whether an entry is the home page.
	 *
	 * @param array $run   Run.
	 * @param array $entry Entry.
	 * @return bool
	 */
	private static function is_home( array $run, array $entry ) {
		return self::key( $entry['url'] ) === self::key( $run['home_url'] );
	}

	/**
	 * Entry index of a page.
	 *
	 * @param array  $run Run.
	 * @param string $url URL, '' for none.
	 * @return int|null
	 */
	private static function find( array $run, $url ) {
		foreach ( '' === $url ? array() : $run['entries'] as $index => $entry ) {
			if ( self::key( $entry['url'] ) === self::key( $url ) ) {
				return $index;
			}
		}
		return null;
	}

	/**
	 * The run with https addresses.
	 *
	 * @param array $run Run.
	 * @return array
	 */
	private static function with_https( array $run ) {
		foreach ( array( 'home_url', 'full_url' ) as $name ) {
			$run[ $name ] = (string) preg_replace( '/^http:/i', 'https:', $run[ $name ] );
		}
		foreach ( $run['entries'] as $index => $entry ) {
			$run['entries'][ $index ]['url'] = (string) preg_replace( '/^http:/i', 'https:', $entry['url'] );
		}
		return $run;
	}

	/**
	 * Seconds.
	 *
	 * @return float
	 */
	private function now() {
		return (float) call_user_func( $this->clock );
	}
}
