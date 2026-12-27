<?php
/**
 * Stored state of the llms.txt module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two switches, the hand-edit guard of llms.txt and the stored copy of
 * llms-full.txt.
 *
 * Guard: after every generated version the hash of its text is remembered.
 * A live file whose hash differs was written by somebody else (the owner,
 * the Ayzeo draft, an applied fix), so automatic rebuilds leave it alone.
 * The build writes with a condition on top (OptionStore::swap()), so a save
 * made while it runs wins.
 */
final class State {

	const OPTION_FILE     = 'ayzeo_llms_txt_content';
	const OPTION_SETTINGS = 'ayzeo_llms_settings';
	const OPTION_STATE    = 'ayzeo_llms_state';
	const OPTION_FULL     = 'ayzeo_llms_full_content';

	/**
	 * Seconds after the last check of its pages when llms-full.txt is no
	 * longer served.
	 */
	const FULL_MAX_AGE = 3 * DAY_IN_SECONDS;

	/**
	 * Default switches.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'keep_updated' => false,
			'publish_full' => false,
		);
	}

	/**
	 * Drops this process's copies of everything the module stores.
	 *
	 * @return void
	 */
	public function forget() {
		OptionStore::forget( array( self::OPTION_FILE, self::OPTION_SETTINGS, self::OPTION_STATE, self::OPTION_FULL, 'blog_public' ) );
	}

	/**
	 * Switches.
	 *
	 * @return array keep_updated, publish_full
	 */
	public function settings() {
		return self::clean_settings( get_option( self::OPTION_SETTINGS, array() ) );
	}

	/**
	 * Known switches as booleans.
	 *
	 * @param mixed $stored Stored value.
	 * @return array
	 */
	private static function clean_settings( $stored ) {
		return array_map( 'boolval', array_merge( self::default_settings(), is_array( $stored ) ? array_intersect_key( $stored, self::default_settings() ) : array() ) );
	}

	/**
	 * Sets one switch.
	 *
	 * @param string $key keep_updated or publish_full.
	 * @param bool   $on  On.
	 * @return void
	 */
	public function set_setting( $key, $on ) {
		OptionStore::change(
			self::OPTION_SETTINGS,
			static function ( array $stored ) use ( $key, $on ) {
				return self::clean_settings( array_merge( $stored, array( $key => (bool) $on ) ) );
			},
			true
		);
	}

	/**
	 * Whether llms.txt follows the site.
	 *
	 * @return bool
	 */
	public function keep_updated() {
		$settings = $this->settings();
		return $settings['keep_updated'];
	}

	/**
	 * Whether llms-full.txt is published.
	 *
	 * @return bool
	 */
	public function publish_full() {
		$settings = $this->settings();
		return $settings['publish_full'];
	}

	/* ---------- llms.txt ---------- */

	/**
	 * Live llms.txt.
	 *
	 * @return string
	 */
	public function file() {
		return (string) get_option( self::OPTION_FILE, '' );
	}

	/**
	 * Remembers a draft that was handed to the editor. It only counts as
	 * generated once it is saved unchanged.
	 *
	 * @param string $text Draft.
	 * @return void
	 */
	public function remember_draft( $text ) {
		$this->update( array( 'draft' => self::hash( $text ) ) );
	}

	/**
	 * Called after the owner saved the file: an unchanged draft becomes the
	 * generated version, and a waiting "Resume and replace" is off.
	 *
	 * @param string $text Saved text.
	 * @return void
	 */
	public function on_saved( $text ) {
		$state  = $this->all();
		$values = array( 'replace' => false );
		if ( '' !== $state['draft'] && self::hash( $text ) === $state['draft'] ) {
			$values['hash']         = $state['draft'];
			$values['generated_at'] = time();
		}
		$this->update( $values );
	}

	/**
	 * Stores a generated llms.txt as the live file, unless the file is no
	 * longer the one the build started from.
	 *
	 * @param string      $text Text.
	 * @param string|null $base Hash of the row from OptionStore::read(), null when there was none.
	 * @return bool|null True: stored. False: somebody saved the file meanwhile. Null: the database refused the text.
	 */
	public function store_generated( $text, $base ) {
		$stored = OptionStore::swap( self::OPTION_FILE, $text, $base );
		if ( null === $stored ) {
			$text   = OptionStore::without_emoji( $text );
			$stored = OptionStore::swap( self::OPTION_FILE, $text, $base );
		}
		if ( true === $stored ) {
			$this->update(
				array(
					'hash'         => self::hash( $text ),
					'generated_at' => time(),
					'replace'      => false,
				)
			);
		}
		return $stored;
	}

	/**
	 * Lets the next build replace an edited file, once (Resume). The text
	 * stays marked as edited until the build has replaced it.
	 *
	 * @param bool $on On.
	 * @return void
	 */
	public function allow_replace( $on ) {
		$state = $this->all();
		if ( (bool) $state['replace'] !== (bool) $on ) {
			$this->update( array( 'replace' => (bool) $on ) );
		}
	}

	/**
	 * Whether a text is not the version generated last.
	 *
	 * @param string|null $file Text, null for the live file.
	 * @return bool
	 */
	public function is_edited( $file = null ) {
		$file  = null === $file ? $this->file() : (string) $file;
		$state = $this->all();
		if ( '' === $state['hash'] ) {
			return '' !== trim( $file );
		}
		return self::hash( $file ) !== $state['hash'];
	}

	/**
	 * Whether automatic rebuilds leave the live file alone.
	 *
	 * @return bool
	 */
	public function is_paused() {
		$state = $this->all();
		return ! $state['replace'] && $this->is_edited();
	}

	/* ---------- llms-full.txt ---------- */

	/**
	 * Stores a built llms-full.txt. A document without pages removes the file.
	 *
	 * @param array    $document head, sections (post id => text), urls (post id => URL), foot, thin.
	 * @param int|null $checked  Unix time when the check of its pages began, null for now.
	 * @return bool Whether it was stored.
	 */
	public function store_full( array $document, $checked = null ) {
		if ( empty( $document['sections'] ) ) {
			$this->delete_full();
			return true;
		}
		$stored = OptionStore::put(
			self::OPTION_FULL,
			array(
				'checked'  => null === $checked ? time() : (int) $checked,
				'head'     => (string) $document['head'],
				'sections' => (array) $document['sections'],
				'urls'     => (array) $document['urls'],
				'foot'     => (string) $document['foot'],
			)
		);
		if ( null === $stored ) {
			return false;
		}
		$this->update(
			array(
				'full_dropped'  => false,
				'full_ids'      => array_map( 'intval', array_keys( $stored['sections'] ) ),
				'full_built_at' => time(),
				'full_bytes'    => strlen( self::join( $stored ) ),
				'full_thin'     => isset( $document['thin'] ) ? (int) $document['thin'] : 0,
			)
		);
		$this->forget();
		if ( ! $this->publish_full() ) {
			// Switched off in the moment between the last check and the write.
			$this->delete_full();
		}
		return true;
	}

	/**
	 * Text of llms-full.txt as it may be served, '' when there is none. A
	 * page can have been closed since the last check, so a file whose pages
	 * were not checked for three days counts as none. The time is stored with
	 * the text: a public request reads one option.
	 *
	 * @return string
	 */
	public function full_text() {
		$document = get_option( self::OPTION_FULL, array() );
		if ( ! is_array( $document ) || ! isset( $document['head'], $document['foot'] ) || empty( $document['sections'] ) ) {
			return '';
		}
		return time() - self::checked( $document ) <= self::FULL_MAX_AGE ? self::join( $document ) : '';
	}

	/**
	 * When the check behind the stored llms-full.txt began.
	 *
	 * @return int Unix time, 0 without a file.
	 */
	public function full_checked_at() {
		return self::checked( get_option( self::OPTION_FULL, array() ) );
	}

	/**
	 * Time of the check in a stored document.
	 *
	 * @param mixed $document Stored value.
	 * @return int
	 */
	private static function checked( $document ) {
		return is_array( $document ) && isset( $document['checked'] ) ? (int) $document['checked'] : 0;
	}

	/**
	 * URLs of the stored llms-full.txt.
	 *
	 * @return array Post id (0 = home page that lists posts) => URL.
	 */
	public function full_urls() {
		$document = get_option( self::OPTION_FULL, array() );
		$urls     = array();
		foreach ( is_array( $document ) && isset( $document['sections'] ) ? array_keys( (array) $document['sections'] ) : array() as $post_id ) {
			$urls[ (int) $post_id ] = isset( $document['urls'][ $post_id ] ) ? (string) $document['urls'][ $post_id ] : '';
		}
		return $urls;
	}

	/**
	 * Whether a post is part of the stored llms-full.txt.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function full_has( $post_id ) {
		$state = $this->all();
		return in_array( (int) $post_id, $state['full_ids'], true );
	}

	/**
	 * Takes posts out of the stored llms-full.txt at once. That is no check
	 * of the others: the time of the last one stays.
	 *
	 * @param int|int[] $post_ids Post id or ids.
	 * @return void
	 */
	public function full_remove( $post_ids ) {
		$gone = array_flip( array_map( 'intval', (array) $post_ids ) );
		$row  = empty( $gone ) ? array( 'value' => null ) : OptionStore::read( self::OPTION_FULL );
		if ( ! is_array( $row['value'] ) || ! isset( $row['value']['sections'] ) || ! array_intersect_key( (array) $row['value']['sections'], $gone ) ) {
			return;
		}
		$document = OptionStore::change(
			self::OPTION_FULL,
			static function ( array $document ) use ( $gone ) {
				foreach ( array( 'sections', 'urls' ) as $part ) {
					$document[ $part ] = isset( $document[ $part ] ) ? array_diff_key( (array) $document[ $part ], $gone ) : array();
				}
				return $document;
			}
		);
		if ( empty( $document['sections'] ) ) {
			$this->delete_full();
			return;
		}
		$this->update(
			array(
				'full_ids'   => array_map( 'intval', array_keys( $document['sections'] ) ),
				'full_bytes' => strlen( self::join( $document ) ),
			)
		);
	}

	/**
	 * Deletes the stored llms-full.txt.
	 *
	 * @return void
	 */
	public function delete_full() {
		delete_option( self::OPTION_FULL );
		$this->update(
			array(
				'full_ids'      => array(),
				'full_built_at' => 0,
				'full_bytes'    => 0,
				'full_thin'     => 0,
				'full_dropped'  => false,
			)
		);
	}

	/* ---------- Bookkeeping ---------- */

	/**
	 * Bookkeeping values. "problem" says what went wrong with the last check
	 * or build, "problem_url" which page it is about ('' = the home page):
	 *
	 * unreachable, busy: the server got no answer from itself. The files stay
	 * as they are while the run tries again, and also when it ends with that.
	 * refused: no page passed. same: all pages show one text. blocked: pages
	 * were refused after a while. empty: there is no page to list. In these
	 * four cases llms.txt stays.
	 * redirect (problem_url is the target), noindex, home_closed: the home
	 * page is left out. unfinished: every attempt broke off.
	 *
	 * "none_passed" adds to redirect and noindex that no page passed.
	 * "problem_left_out" names the pages the last finished check left out,
	 * because they gave no answer or crashed it; the files were written
	 * without them. "left_out" is the list for the next run (page key => url,
	 * why, at), see Rebuild::take_over(); it is also kept when a run did not
	 * finish.
	 * "silent_days" counts the days in a row on which no check was finished.
	 *
	 * @return array
	 */
	public function all() {
		$defaults = array(
			'hash'             => '',
			'draft'            => '',
			'replace'          => false,
			'generated_at'     => 0,
			'last_build'       => 0,
			'problem'          => '',
			'problem_at'       => 0,
			'problem_url'      => '',
			'problem_left_out' => '',
			'none_passed'      => false,
			'left_out'         => array(),
			'next_build'       => 0,
			'silent_days'      => 0,
			'silent_at'        => 0,
			'full_dropped'     => false,
			'full_epoch'       => 0,
			'full_ids'         => array(),
			'full_built_at'    => 0,
			'full_bytes'       => 0,
			'full_thin'        => 0,
		);
		$stored   = get_option( self::OPTION_STATE, array() );
		return array_merge( $defaults, is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Merges values into the bookkeeping option as it is stored now.
	 *
	 * @param array $values Values.
	 * @return void
	 */
	public function update( array $values ) {
		OptionStore::change(
			self::OPTION_STATE,
			static function ( array $stored ) use ( $values ) {
				return array_merge( $stored, $values );
			}
		);
	}

	/**
	 * Notes what went wrong, '' when nothing did.
	 *
	 * @param string $problem     Problem, see all().
	 * @param string $url         Page or redirect target.
	 * @param bool   $none_passed Whether no page passed.
	 * @param string $left_out    Pages that were left out, separated by commas.
	 * @return void
	 */
	public function set_problem( $problem, $url = '', $none_passed = false, $left_out = '' ) {
		$this->update(
			array(
				'problem'          => $problem,
				'problem_at'       => '' === $problem . $left_out ? 0 : time(),
				'problem_url'      => $url,
				'problem_left_out' => $left_out,
				'none_passed'      => $none_passed,
			)
		);
	}

	/**
	 * Hash used by the guard.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function hash( $text ) {
		return sha1( LlmsModule::clean( $text ) );
	}

	/**
	 * Joins the parts of a stored llms-full.txt.
	 *
	 * @param array $document head, sections, foot.
	 * @return string
	 */
	private static function join( array $document ) {
		return rtrim( $document['head'] . implode( '', (array) $document['sections'] ) . $document['foot'] ) . "\n";
	}
}
