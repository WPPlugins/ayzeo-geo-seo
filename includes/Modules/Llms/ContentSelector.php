<?php
/**
 * Picks and orders the entries of the generated files.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Modules\Audit\PageSelector;
use Ayzeo\WP\Modules\Audit\SiteContext;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Home page, AI instructions page, the most important pages and the newest
 * posts, in that order. Pages with a strong reason (menu, cornerstone, pin,
 * top level) are looked up on their own and come before all others, so any
 * number of newer posts or products cannot push them out. The points are the
 * ones of the Site Audit. Every post comes from a query with filters on, so
 * plugins that hide posts from queries take part. Call select() inside
 * VisitorContext::run().
 */
final class ContentSelector {

	/**
	 * Links in the file, all groups together.
	 */
	const MAX_LINKS = 50;

	/**
	 * Highest value the ayzeo_llms_max_links filter can set.
	 */
	const MAX_LINKS_CEILING = 500;

	/**
	 * Share of the links kept for the newest posts when there are enough.
	 */
	const NEWEST_SHARE = 0.4;

	/**
	 * Posts loaded at most for one strong reason.
	 */
	const STRONG_QUERY_MAX = 1000;

	/**
	 * Newest posts loaded at most.
	 */
	const NEWEST_QUERY_MAX = 300;

	/**
	 * Reasons that put a page before all pages without one.
	 */
	const STRONG_REASONS = array( 'front', 'menu', 'cornerstone', 'pinned', 'top_level' );

	/**
	 * Post types listed without a filter. A type of another plugin can hold
	 * lessons, tickets or orders, so it is only listed when a filter asks for it.
	 */
	const DEFAULT_TYPES = array( 'post', 'page', 'product' );

	/**
	 * Preferences: pages pinned to or excluded from the Site Audit.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Visibility rules.
	 *
	 * @var Visibility
	 */
	private $visibility;

	/**
	 * Constructor.
	 *
	 * @param PageSelector  $pages      Not used any more; the AI instructions module still passes it.
	 * @param Visibility    $visibility Visibility rules.
	 * @param Settings|null $settings   Preferences.
	 */
	public function __construct( PageSelector $pages, Visibility $visibility, $settings = null ) {
		$this->visibility = $visibility;
		$this->settings   = $settings instanceof Settings ? $settings : new Settings();
	}

	/**
	 * Listed post types.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = class_exists( 'WooCommerce', false ) ? self::DEFAULT_TYPES : array_diff( self::DEFAULT_TYPES, array( 'product' ) );

		/**
		 * Filters the post types listed in llms.txt and llms-full.txt.
		 *
		 * @param string[] $types Post type names. Only public, viewable types that the site search covers are used.
		 */
		$types = (array) apply_filters( 'ayzeo_llms_post_types', array_values( $types ) );
		$types = array_values( array_unique( array_map( 'sanitize_key', $types ) ) );
		return array_values(
			array_filter(
				$types,
				static function ( $type ) {
					$object = get_post_type_object( $type );
					return 'attachment' !== $type && $object && ! empty( $object->public ) && empty( $object->exclude_from_search ) && is_post_type_viewable( $type );
				}
			)
		);
	}

	/**
	 * Link limit.
	 *
	 * @return int
	 */
	public static function max_links() {
		/**
		 * Filters the number of links in the generated llms.txt.
		 *
		 * @param int $limit Default 50, at most 500.
		 */
		return max( 1, min( self::MAX_LINKS_CEILING, (int) apply_filters( 'ayzeo_llms_max_links', self::MAX_LINKS ) ) );
	}

	/**
	 * Entries in file order.
	 *
	 * @param int $limit Number of entries.
	 * @return array[] post_id (0 = home page that lists posts), url, title, type, main (home or AI instructions page), has_text
	 */
	public function select( $limit ) {
		$types = self::post_types();
		if ( empty( $types ) || ! Visibility::site_is_public() ) {
			return array();
		}
		$entries = array();
		$this->add_home( $entries );
		$this->add_ai_page( $entries, $types );

		$newest = $this->newest( $types, $limit, $entries );
		$room   = max( 0, $limit - count( $entries ) );
		$ranked = $this->ranked( $types, $limit, $room - min( count( $newest ), (int) floor( $limit * self::NEWEST_SHARE ) ), $entries );
		foreach ( array_merge( $ranked, $newest ) as $post ) {
			$this->add( $entries, $post );
		}
		return array_slice( array_values( $entries ), 0, $limit );
	}

	/**
	 * Adds the home page.
	 *
	 * @param array $entries Entries, by URL.
	 * @return void
	 */
	private function add_home( array &$entries ) {
		$front_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front_id > 0 ) {
			$found = $this->query(
				array(
					'post__in'       => array( $front_id ),
					'post_type'      => 'any',
					'posts_per_page' => 1,
				)
			);
			if ( isset( $found[0] ) && $this->visibility->allows( $found[0] ) ) {
				$this->add( $entries, $found[0], true );
			}
			return;
		}
		$url                          = Languages::home_url();
		$entries[ self::key( $url ) ] = array(
			'post_id'  => 0,
			'url'      => $url,
			'title'    => Text::line( get_bloginfo( 'name' ) ),
			'type'     => 'page',
			'main'     => true,
			'has_text' => false,
		);
	}

	/**
	 * Adds the published AI instructions page, best slug first.
	 *
	 * @param array    $entries Entries, by URL.
	 * @param string[] $types   Post types.
	 * @return void
	 */
	private function add_ai_page( array &$entries, array $types ) {
		$slugs = SiteContext::AI_PAGE_SLUGS;
		$posts = $this->query(
			array(
				'post_name__in'  => $slugs,
				'post_type'      => $types,
				'posts_per_page' => SiteContext::AI_PAGE_CANDIDATE_LIMIT,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		usort(
			$posts,
			static function ( $a, $b ) use ( $slugs ) {
				$by_slug = array_search( $a->post_name, $slugs, true ) <=> array_search( $b->post_name, $slugs, true );
				return 0 !== $by_slug ? $by_slug : $a->ID <=> $b->ID;
			}
		);
		foreach ( $posts as $post ) {
			if ( $this->visibility->allows( $post ) ) {
				$this->add( $entries, $post, true );
				return;
			}
		}
	}

	/**
	 * Most important pages: the ones with a strong reason first, then the
	 * pages and products changed last. Blog posts only come in with a strong
	 * reason, the others are listed as newest posts.
	 *
	 * @param string[] $types   Post types.
	 * @param int      $limit   Total link limit.
	 * @param int      $want    Number of pages.
	 * @param array    $entries Entries so far, by URL.
	 * @return \WP_Post[]
	 */
	private function ranked( array $types, $limit, $want, array $entries ) {
		$out = array();
		if ( $want < 1 ) {
			return $out;
		}
		$pins        = $this->id_list( 'audit_pins' );
		$menu        = self::menu_post_ids();
		$cornerstone = self::cornerstone_ids();
		$posts_page  = (int) get_option( 'page_for_posts' );
		$strong      = array_slice( array_values( array_unique( array_filter( array_merge( $pins, $menu, array( $posts_page ), $cornerstone ) ) ) ), 0, self::STRONG_QUERY_MAX );
		$found       = empty( $strong ) ? array() : $this->query(
			array(
				'post__in'       => $strong,
				'post_type'      => $types,
				'posts_per_page' => count( $strong ),
				'orderby'        => 'post__in',
			)
		);
		if ( in_array( 'page', $types, true ) ) {
			$found = array_merge(
				$found,
				$this->query(
					array(
						'post_type'      => 'page',
						'post_parent'    => 0,
						'posts_per_page' => min( self::STRONG_QUERY_MAX, max( 200, $limit * 4 ) ),
						'orderby'        => array(
							'menu_order' => 'ASC',
							'ID'         => 'ASC',
						),
					)
				)
			);
		}
		foreach ( array_intersect( array( 'page', 'product' ), $types ) as $type ) {
			$found = array_merge(
				$found,
				$this->query(
					array(
						'post_type'      => $type,
						'posts_per_page' => $limit * 2,
						'orderby'        => 'modified',
						'order'          => 'DESC',
					)
				)
			);
		}

		$excluded = $this->id_list( 'audit_excludes' );
		$ranked   = array();
		foreach ( $found as $post ) {
			$id = (int) $post->ID;
			if ( isset( $ranked[ $id ] ) || in_array( $id, $excluded, true ) ) {
				continue;
			}
			$changed       = strtotime( $post->post_modified_gmt . ' UTC' );
			$score         = PageSelector::score(
				array(
					'is_front'            => $id === $posts_page,
					'in_menu'             => in_array( $id, $menu, true ),
					'cornerstone'         => in_array( $id, $cornerstone, true ),
					'top_level_page'      => 'page' === $post->post_type && 0 === (int) $post->post_parent,
					'days_since_modified' => $changed ? (int) floor( ( time() - $changed ) / DAY_IN_SECONDS ) : null,
					'comment_count'       => (int) $post->comment_count,
					'pinned'              => in_array( $id, $pins, true ),
				)
			);
			$ranked[ $id ] = array(
				'post'   => $post,
				'strong' => (bool) array_intersect( self::STRONG_REASONS, $score['reasons'] ),
				'score'  => $score['score'],
			);
		}
		uasort(
			$ranked,
			static function ( $a, $b ) {
				return array( $b['strong'], $b['score'], $a['post']->ID ) <=> array( $a['strong'], $a['score'], $b['post']->ID );
			}
		);
		self::prime_parents( $found );
		foreach ( $ranked as $row ) {
			if ( count( $out ) >= $want ) {
				break;
			}
			if ( $this->visibility->allows( $row['post'] ) && ! isset( $entries[ self::key( get_permalink( $row['post'] ) ) ] ) ) {
				$out[] = $row['post'];
			}
		}
		return $out;
	}

	/**
	 * Loads the parents of pages in one query per level: the address of a
	 * page holds the names of its parents.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @return void
	 */
	private static function prime_parents( array $posts ) {
		if ( ! function_exists( '_prime_post_caches' ) ) {
			return;
		}
		$parents = array_filter( array_map( 'intval', array_column( $posts, 'post_parent' ) ) );
		for ( $level = 0; $level < 5 && ! empty( $parents ); $level++ ) {
			$parents = array_values( array_unique( $parents ) );
			_prime_post_caches( $parents, false, false );
			$parents = array_filter( array_map( 'intval', array_column( array_filter( array_map( 'get_post', $parents ) ), 'post_parent' ) ) );
		}
	}

	/**
	 * Posts in a menu assigned to a theme location.
	 *
	 * @return int[]
	 */
	private static function menu_post_ids() {
		$ids = array();
		foreach ( array_unique( array_filter( array_map( 'intval', (array) get_nav_menu_locations() ) ) ) as $menu_id ) {
			foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
				if ( isset( $item->type, $item->object_id ) && 'post_type' === $item->type ) {
					$ids[] = (int) $item->object_id;
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Cornerstone (Yoast SEO) and pillar content (Rank Math). Only ids; the
	 * posts come from the filtered query.
	 *
	 * @return int[]
	 */
	private static function cornerstone_ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND meta_value IN ('1', 'on', 'true', 'yes') ORDER BY post_id ASC LIMIT %d", '_yoast_wpseo_is_cornerstone', 'rank_math_pillar_content', self::STRONG_QUERY_MAX ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Integer list from the preferences.
	 *
	 * @param string $key Setting key.
	 * @return int[]
	 */
	private function id_list( $key ) {
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $this->settings->get( $key, array() ) ) ) ) );
	}

	/**
	 * Newest posts, newest first: blog posts and the types a filter added.
	 *
	 * @param string[] $types   Post types.
	 * @param int      $limit   Number of posts.
	 * @param array    $entries Entries so far, by URL.
	 * @return \WP_Post[]
	 */
	private function newest( array $types, $limit, array $entries ) {
		$types = array_values( array_diff( $types, array( 'page', 'product' ) ) );
		if ( empty( $types ) ) {
			return array();
		}
		$posts = array();
		$found = $this->query(
			array(
				'post_type'      => $types,
				'posts_per_page' => min( max( self::NEWEST_QUERY_MAX, $limit ), $limit * 3 ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $found as $post ) {
			if ( count( $posts ) >= $limit ) {
				break;
			}
			if ( ! isset( $entries[ self::key( get_permalink( $post ) ) ] ) && $this->visibility->allows( $post ) ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * Published posts without a password. Query filters stay on, so plugins
	 * that hide posts from visitors take part.
	 *
	 * @param array $args Query arguments.
	 * @return \WP_Post[]
	 */
	private function query( array $args ) {
		$posts = get_posts(
			array_merge(
				$args,
				Languages::query_args(),
				array(
					'post_status'         => 'publish',
					'has_password'        => false,
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'suppress_filters'    => false,
				)
			)
		);
		return array_values(
			array_filter(
				(array) $posts,
				static function ( $post ) {
					return $post instanceof \WP_Post;
				}
			)
		);
	}

	/**
	 * Adds a post unless its URL is listed already.
	 *
	 * @param array    $entries Entries, by URL.
	 * @param \WP_Post $post    Post.
	 * @param bool     $main    Home or AI instructions page.
	 * @return void
	 */
	private function add( array &$entries, \WP_Post $post, $main = false ) {
		$url = (string) get_permalink( $post );
		$key = self::key( $url );
		if ( '' === $url || isset( $entries[ $key ] ) ) {
			return;
		}
		$title           = Text::line( get_the_title( $post ) );
		$entries[ $key ] = array(
			'post_id'  => (int) $post->ID,
			'url'      => $url,
			'title'    => '' !== $title ? $title : $url,
			'type'     => (string) $post->post_type,
			'main'     => (bool) $main,
			// The posts page shows a list of posts, never its own content.
			'has_text' => (int) get_option( 'page_for_posts' ) !== (int) $post->ID,
		);
	}

	/**
	 * Array key of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function key( $url ) {
		return untrailingslashit( (string) $url );
	}
}
