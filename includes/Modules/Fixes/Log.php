<?php
/**
 * Fix log: before/after values for revert.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post fixes log into the _ayzeo_fix_log post meta, site-wide fixes into the
 * ayzeo_fix_log option. One entry per apply: fix id, before, after, time and
 * user; revert() reads the newest entry of the fix and removes it.
 */
final class Log {

	const META   = '_ayzeo_fix_log';
	const OPTION = 'ayzeo_fix_log';
	const LIMIT  = 50;

	/**
	 * Records an applied fix.
	 *
	 * @param int    $post_id Post id, 0 for site-wide.
	 * @param string $fix_id  Fix id.
	 * @param array  $before  Values before.
	 * @param array  $after   Values after.
	 * @param string $note    Optional note.
	 * @return array The stored entry.
	 */
	public function record( $post_id, $fix_id, array $before, array $after, $note = '' ) {
		$entries   = $this->entries( $post_id );
		$entry     = array(
			'fix'    => sanitize_key( $fix_id ),
			'before' => $before,
			'after'  => $after,
			'note'   => sanitize_text_field( (string) $note ),
			'at'     => current_time( 'mysql', true ),
			'user'   => get_current_user_id(),
		);
		$entries[] = $entry;
		if ( count( $entries ) > self::LIMIT ) {
			$entries = array_slice( $entries, - self::LIMIT );
		}
		$this->write( $post_id, $entries );
		return $entry;
	}

	/**
	 * Newest entry of a fix, or null.
	 *
	 * @param int    $post_id Post id.
	 * @param string $fix_id  Fix id.
	 * @return array|null
	 */
	public function last( $post_id, $fix_id ) {
		$entries = $this->entries( $post_id );
		for ( $i = count( $entries ) - 1; $i >= 0; $i-- ) {
			if ( isset( $entries[ $i ]['fix'] ) && $entries[ $i ]['fix'] === $fix_id ) {
				return $entries[ $i ];
			}
		}
		return null;
	}

	/**
	 * Whether the fix has an entry (is applied).
	 *
	 * @param int    $post_id Post id.
	 * @param string $fix_id  Fix id.
	 * @return bool
	 */
	public function has( $post_id, $fix_id ) {
		return null !== $this->last( $post_id, $fix_id );
	}

	/**
	 * Removes the newest entry of a fix (after a revert).
	 *
	 * @param int    $post_id Post id.
	 * @param string $fix_id  Fix id.
	 * @return void
	 */
	public function forget( $post_id, $fix_id ) {
		$entries = $this->entries( $post_id );
		for ( $i = count( $entries ) - 1; $i >= 0; $i-- ) {
			if ( isset( $entries[ $i ]['fix'] ) && $entries[ $i ]['fix'] === $fix_id ) {
				array_splice( $entries, $i, 1 );
				break;
			}
		}
		$this->write( $post_id, $entries );
	}

	/**
	 * All entries, oldest first.
	 *
	 * @param int $post_id Post id, 0 for site-wide.
	 * @return array[]
	 */
	public function entries( $post_id ) {
		$post_id = (int) $post_id;
		$stored  = $post_id > 0 ? get_post_meta( $post_id, self::META, true ) : get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$stored,
				static function ( $entry ) {
					return is_array( $entry ) && isset( $entry['fix'] );
				}
			)
		);
	}

	/**
	 * Persists entries.
	 *
	 * @param int   $post_id Post id.
	 * @param array $entries Entries.
	 * @return void
	 */
	private function write( $post_id, array $entries ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 ) {
			if ( empty( $entries ) ) {
				delete_post_meta( $post_id, self::META );
			} else {
				update_post_meta( $post_id, self::META, $entries );
			}
			return;
		}
		if ( empty( $entries ) ) {
			delete_option( self::OPTION );
		} else {
			update_option( self::OPTION, $entries, false );
		}
	}
}
