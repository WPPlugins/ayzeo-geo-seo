<?php
/**
 * Picks the pages an audit run scans.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

use Ayzeo\WP\Api\Client;
use Ayzeo\WP\Api\ProjectInfo;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scores every published, viewable, non-password post of the public post
 * types and keeps the highest scores (guide section 8.1):
 *
 *   front page or posts page                       100
 *   Search Console rank (GET /api/top-pages)       100 minus rank
 *   in a menu assigned to a theme location          60
 *   Yoast cornerstone or Rank Math pillar content   40
 *   top-level page                                  30
 *   modified in the last 90 days                    up to 20, linear
 *   comments                                        min(20, comment_count)
 *
 * Pinned posts are always included, excluded posts never. Ties break on the
 * post id. The candidate list passes through the ayzeo_audit_candidates
 * filter before ranking.
 */
final class PageSelector {

	const POINTS_FRONT       = 100;
	const POINTS_GSC_BASE    = 100;
	const POINTS_MENU        = 60;
	const POINTS_CORNERSTONE = 40;
	const POINTS_TOP_LEVEL   = 30;
	const POINTS_RECENT_MAX  = 20;
	const RECENT_DAYS        = 90;
	const POINTS_COMMENT_MAX = 20;
	const POINTS_PIN         = 1000;
	const MAX_CANDIDATES     = 2000;
	const GSC_PAGES          = 100;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * API client (null when no platform access should be attempted).
	 *
	 * @var Client|null
	 */
	private $api;

	/**
	 * Project info.
	 *
	 * @var ProjectInfo|null
	 */
	private $project;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings Settings.
	 * @param Client|null      $api      API client.
	 * @param ProjectInfo|null $project  Project info.
	 */
	public function __construct( Settings $settings, $api = null, $project = null ) {
		$this->settings = $settings;
		$this->api      = $api instanceof Client ? $api : null;
		$this->project  = $project instanceof ProjectInfo ? $project : null;
	}

	/**
	 * Selected pages, highest score first.
	 *
	 * @param int|null $limit Page count, default from the audit_page_count setting.
	 * @return array[] post_id, url, title, type, score, reasons, pinned
	 */
	public function select( $limit = null ) {
		$limit = null === $limit ? (int) $this->settings->get( 'audit_page_count', 20 ) : (int) $limit;
		$limit = max( 1, min( 100, $limit ) );

		$candidates = $this->candidates();

		/**
		 * Filters the scored audit candidates before ranking.
		 *
		 * @param array[] $candidates post_id, url, title, type, score, reasons, pinned.
		 * @param int     $limit      Number of pages that will be kept.
		 */
		$filtered = apply_filters( 'ayzeo_audit_candidates', $candidates, $limit );
		if ( is_array( $filtered ) ) {
			$candidates = $filtered;
		}

		return self::rank( $candidates, $limit );
	}

	/**
	 * Every candidate with its score (unsorted, unlimited).
	 *
	 * @return array[]
	 */
	public function candidates() {
		$pins     = $this->id_list( 'audit_pins' );
		$excludes = $this->id_list( 'audit_excludes' );
		$rows     = $this->published_posts();
		$signals  = $this->site_signals();
		$menu_ids = $this->menu_post_ids();
		$flags    = $this->cornerstone_ids( array_keys( $rows ) );
		$gsc      = $this->gsc_ranks();
		$now      = time();

		$candidates = array();

		if ( $signals['home_is_index'] ) {
			$candidates[] = self::candidate(
				0,
				home_url( '/' ),
				get_bloginfo( 'name' ),
				'home',
				self::score(
					array(
						'is_front' => true,
						'gsc_rank' => isset( $gsc[0] ) ? $gsc[0] : null,
					)
				)
			);
		}

		foreach ( $rows as $post_id => $row ) {
			if ( in_array( $post_id, $excludes, true ) ) {
				continue;
			}
			$modified = isset( $row['modified_gmt'] ) ? strtotime( $row['modified_gmt'] . ' UTC' ) : false;
			$input    = array(
				'is_front'            => $post_id === $signals['front_id'] || $post_id === $signals['posts_page_id'],
				'gsc_rank'            => isset( $gsc[ $post_id ] ) ? $gsc[ $post_id ] : null,
				'in_menu'             => isset( $menu_ids[ $post_id ] ),
				'cornerstone'         => isset( $flags[ $post_id ] ),
				'top_level_page'      => 'page' === $row['type'] && 0 === (int) $row['parent'],
				'days_since_modified' => $modified ? (int) floor( ( $now - $modified ) / DAY_IN_SECONDS ) : null,
				'comment_count'       => (int) $row['comments'],
				'pinned'              => in_array( $post_id, $pins, true ),
			);
			$scored   = self::score( $input );
			$url      = get_permalink( $post_id );
			if ( ! $url ) {
				continue;
			}
			$candidate           = self::candidate( $post_id, $url, $row['title'], $row['type'], $scored );
			$candidate['pinned'] = $input['pinned'];
			$candidates[]        = $candidate;
		}

		return $candidates;
	}

	/**
	 * Scores one candidate from its signals.
	 *
	 * @param array $s is_front, gsc_rank, in_menu, cornerstone, top_level_page, days_since_modified, comment_count, pinned.
	 * @return array score (int), reasons (string[] keys)
	 */
	public static function score( array $s ) {
		$score   = 0;
		$reasons = array();

		if ( ! empty( $s['is_front'] ) ) {
			$score    += self::POINTS_FRONT;
			$reasons[] = 'front';
		}
		if ( isset( $s['gsc_rank'] ) && null !== $s['gsc_rank'] ) {
			$points = max( 0, self::POINTS_GSC_BASE - (int) $s['gsc_rank'] );
			if ( $points > 0 ) {
				$score    += $points;
				$reasons[] = 'gsc';
			}
		}
		if ( ! empty( $s['in_menu'] ) ) {
			$score    += self::POINTS_MENU;
			$reasons[] = 'menu';
		}
		if ( ! empty( $s['cornerstone'] ) ) {
			$score    += self::POINTS_CORNERSTONE;
			$reasons[] = 'cornerstone';
		}
		if ( ! empty( $s['top_level_page'] ) ) {
			$score    += self::POINTS_TOP_LEVEL;
			$reasons[] = 'top_level';
		}
		if ( isset( $s['days_since_modified'] ) && null !== $s['days_since_modified'] ) {
			$days = max( 0, (int) $s['days_since_modified'] );
			if ( $days <= self::RECENT_DAYS ) {
				$points = (int) round( self::POINTS_RECENT_MAX * ( self::RECENT_DAYS - $days ) / self::RECENT_DAYS );
				if ( $points > 0 ) {
					$score    += $points;
					$reasons[] = 'recent';
				}
			}
		}
		if ( ! empty( $s['comment_count'] ) ) {
			$points = min( self::POINTS_COMMENT_MAX, (int) $s['comment_count'] );
			if ( $points > 0 ) {
				$score    += $points;
				$reasons[] = 'comments';
			}
		}
		if ( ! empty( $s['pinned'] ) ) {
			$score    += self::POINTS_PIN;
			$reasons[] = 'pinned';
		}

		return array(
			'score'   => $score,
			'reasons' => $reasons,
		);
	}

	/**
	 * Sorts candidates by score (desc) then post id (asc) and applies the limit.
	 * Pinned candidates are always kept, even beyond the limit.
	 *
	 * @param array[] $candidates Candidates.
	 * @param int     $limit      Limit.
	 * @return array[]
	 */
	public static function rank( array $candidates, $limit ) {
		$limit = max( 1, (int) $limit );
		$list  = array();
		foreach ( $candidates as $candidate ) {
			if ( ! is_array( $candidate ) || ! isset( $candidate['url'] ) ) {
				continue;
			}
			$candidate['post_id'] = isset( $candidate['post_id'] ) ? (int) $candidate['post_id'] : 0;
			$candidate['score']   = isset( $candidate['score'] ) ? (int) $candidate['score'] : 0;
			$candidate['pinned']  = ! empty( $candidate['pinned'] );
			$list[]               = $candidate;
		}
		usort(
			$list,
			static function ( $a, $b ) {
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] <=> $a['score'];
				}
				return $a['post_id'] <=> $b['post_id'];
			}
		);
		$out  = array();
		$seen = array();
		foreach ( $list as $candidate ) {
			$key = Store::url_hash( $candidate['url'] );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			if ( count( $out ) >= $limit && ! $candidate['pinned'] ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $candidate;
		}
		return $out;
	}

	/**
	 * Builds a candidate array.
	 *
	 * @param int    $post_id Post id (0 for the posts index).
	 * @param string $url     URL.
	 * @param string $title   Title.
	 * @param string $type    Post type or "home".
	 * @param array  $scored  score() result.
	 * @return array
	 */
	private static function candidate( $post_id, $url, $title, $type, array $scored ) {
		return array(
			'post_id' => (int) $post_id,
			'url'     => (string) $url,
			'title'   => (string) $title,
			'type'    => (string) $type,
			'score'   => (int) $scored['score'],
			'reasons' => $scored['reasons'],
			'pinned'  => false,
		);
	}

	/**
	 * Post types the audit considers.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		$types = array_values( array_filter( $types, 'is_post_type_viewable' ) );

		/**
		 * Filters the post types whose posts can be audited.
		 *
		 * @param string[] $types Post type names.
		 */
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'ayzeo_audit_post_types', $types ) ) ) );
	}

	/**
	 * Published, public, password-free posts: id => type, parent, modified_gmt, comments, title.
	 *
	 * @return array
	 */
	private function published_posts() {
		global $wpdb;
		$types = self::post_types();
		if ( empty( $types ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$args         = array_merge( $types, array( self::MAX_CANDIDATES ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_parent, post_modified_gmt, comment_count, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ({$placeholders}) ORDER BY post_modified_gmt DESC, ID ASC LIMIT %d", $args ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['ID'] ] = array(
				'type'         => (string) $row['post_type'],
				'parent'       => (int) $row['post_parent'],
				'modified_gmt' => (string) $row['post_modified_gmt'],
				'comments'     => (int) $row['comment_count'],
				'title'        => (string) $row['post_title'],
			);
		}
		return $out;
	}

	/**
	 * Front page and posts page configuration.
	 *
	 * @return array front_id, posts_page_id, home_is_index
	 */
	private function site_signals() {
		$show_on_front = get_option( 'show_on_front' );
		$front_id      = 'page' === $show_on_front ? (int) get_option( 'page_on_front' ) : 0;
		$posts_page_id = 'page' === $show_on_front ? (int) get_option( 'page_for_posts' ) : 0;
		return array(
			'front_id'      => $front_id,
			'posts_page_id' => $posts_page_id,
			'home_is_index' => $front_id <= 0,
		);
	}

	/**
	 * Post ids that appear in a menu assigned to a theme location.
	 *
	 * @return array id => true
	 */
	private function menu_post_ids() {
		$out       = array();
		$locations = get_nav_menu_locations();
		if ( ! is_array( $locations ) ) {
			return $out;
		}
		foreach ( array_unique( array_map( 'intval', $locations ) ) as $menu_id ) {
			if ( $menu_id <= 0 ) {
				continue;
			}
			$items = wp_get_nav_menu_items( $menu_id );
			if ( ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				if ( isset( $item->type, $item->object_id ) && 'post_type' === $item->type && (int) $item->object_id > 0 ) {
					$out[ (int) $item->object_id ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Posts flagged as cornerstone (Yoast) or pillar content (Rank Math).
	 *
	 * @param int[] $post_ids Candidate ids (unused filter, kept for a future per-id query).
	 * @return array id => true
	 */
	private function cornerstone_ids( array $post_ids ) {
		global $wpdb;
		if ( empty( $post_ids ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND meta_value IN ('1', 'on', 'true', 'yes')", '_yoast_wpseo_is_cornerstone', 'rank_math_pillar_content' ) );
		$out  = array();
		foreach ( (array) $rows as $id ) {
			$out[ (int) $id ] = true;
		}
		return $out;
	}

	/**
	 * Search Console ranks from the platform: post id => rank (1 = most clicks).
	 * The posts index is keyed 0. Empty when not connected, on the free plan or without data.
	 *
	 * @return array
	 */
	private function gsc_ranks() {
		if ( null === $this->api || null === $this->project || ! $this->project->is_connected() || $this->project->is_free() ) {
			return array();
		}
		$response = $this->api->top_pages( self::GSC_PAGES );
		if ( ! $response->ok ) {
			return array();
		}
		$pages = $response->get( 'pages', array() );
		if ( ! is_array( $pages ) ) {
			return array();
		}
		return self::ranks_from_pages( $pages, home_url( '/' ) );
	}

	/**
	 * Maps platform top pages to post ids by their path.
	 *
	 * @param array  $pages List of { url, clicks, impressions } ordered by clicks.
	 * @param string $home  Home URL.
	 * @return array post id => rank
	 */
	public static function ranks_from_pages( array $pages, $home ) {
		$out       = array();
		$home_host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$home_path = untrailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );
		$rank      = 0;
		foreach ( $pages as $page ) {
			$url = is_array( $page ) && isset( $page['url'] ) ? (string) $page['url'] : ( is_string( $page ) ? $page : '' );
			if ( '' === $url ) {
				continue;
			}
			++$rank;
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' !== $host && '' !== $home_host && preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $home_host ) ) {
				continue;
			}
			$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			$local = untrailingslashit( $home ) . ( '' !== $home_path && 0 === strpos( $path, $home_path ) ? substr( $path, strlen( $home_path ) ) : $path ) . ( '' !== $query ? '?' . $query : '' );
			if ( untrailingslashit( $local ) === untrailingslashit( $home ) ) {
				if ( ! isset( $out[0] ) ) {
					$out[0] = $rank;
				}
				continue;
			}
			$post_id = url_to_postid( $local );
			if ( $post_id > 0 && ! isset( $out[ $post_id ] ) ) {
				$out[ $post_id ] = $rank;
			}
		}
		if ( isset( $out[0] ) ) {
			$front = (int) get_option( 'page_on_front' );
			if ( 'page' === get_option( 'show_on_front' ) && $front > 0 && ! isset( $out[ $front ] ) ) {
				$out[ $front ] = $out[0];
			}
		}
		return $out;
	}

	/**
	 * Integer list from a setting.
	 *
	 * @param string $key Setting key.
	 * @return int[]
	 */
	private function id_list( $key ) {
		$value = $this->settings->get( $key, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $value ) ) ) );
	}
}
