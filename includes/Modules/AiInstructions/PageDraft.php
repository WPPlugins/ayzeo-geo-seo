<?php
/**
 * The WordPress page that holds the AI instructions.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\AiInstructions;

use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Modules\Audit\Engine\Url;
use Ayzeo\WP\Modules\Audit\SiteContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the page and writes the draft. The plugin only ever writes a page it
 * created itself (post meta) and that is still a draft; it never publishes.
 * The meta value is a hash of what was written, so that text the owner changed
 * in the WordPress editor is not replaced without asking.
 *
 * Only a post named ai-instructions, or a page with one of the other names the
 * Site Audit knows, counts as the page. A blog article named ai-facts is
 * reported next to it (article) and does not stop anyone from creating one.
 */
final class PageDraft {

	const META = '_ayzeo_ai_instructions';
	const SLUG = 'ai-instructions';

	/**
	 * No page yet.
	 */
	const NONE = 'none';

	/**
	 * A draft of this plugin, which it may update.
	 */
	const DRAFT = 'draft';

	/**
	 * Another unpublished page that the plugin leaves alone.
	 */
	const EXISTING = 'existing';

	/**
	 * A published page.
	 */
	const PUBLISHED = 'published';

	/**
	 * State of the page.
	 *
	 * @return array state, post (\WP_Post|null), own (bool), recognised (bool: the audit accepts the address), article (\WP_Post|null)
	 */
	public function current() {
		$named   = array();
		$article = null;
		foreach ( $this->named_posts() as $post ) {
			if ( self::SLUG === $post->post_name || 'page' === $post->post_type ) {
				$named[] = $post;
			} elseif ( null === $article && 'publish' === $post->post_status && self::is_recognised( $post ) ) {
				$article = $post;
			}
		}
		return array( 'article' => $article ) + $this->find( $named );
	}

	/**
	 * The page among the posts that carry its name and those the plugin created.
	 *
	 * @param \WP_Post[] $named Posts with a name that counts, best first.
	 * @return array See current().
	 */
	private function find( array $named ) {
		foreach ( $named as $post ) {
			if ( 'publish' === $post->post_status ) {
				return self::result( self::PUBLISHED, $post );
			}
		}
		$own = $this->own_pages();
		foreach ( array( 'publish', 'draft' ) as $status ) {
			foreach ( $own as $post ) {
				if ( $status === $post->post_status ) {
					return self::result( 'publish' === $status ? self::PUBLISHED : self::DRAFT, $post );
				}
			}
		}
		$rest = array_merge( $named, $own );
		return $rest ? self::result( self::EXISTING, $rest[0] ) : self::result( self::NONE, null );
	}

	/**
	 * Whether the current user may create the page.
	 *
	 * @return bool
	 */
	public static function user_can_create() {
		return current_user_can( 'edit_pages' ) && current_user_can( 'publish_pages' );
	}

	/**
	 * Creates the page draft, or updates the draft this plugin created.
	 *
	 * @param string $markdown  Page text.
	 * @param bool   $overwrite Replace changes made in the WordPress editor.
	 * @return bool True when a draft was created, false when it was updated.
	 * @throws AjaxError When the page may not be written.
	 */
	public function save( $markdown, $overwrite = false ) {
		if ( ! self::user_can_create() ) {
			throw new AjaxError( esc_html__( 'You are not allowed to create pages.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
		}
		list( $title, $rest ) = Blocks::split_title( $markdown );
		$content              = wp_kses_post( Blocks::from_markdown( $rest ) );
		if ( '' === trim( $content ) ) {
			throw new AjaxError( esc_html__( 'The page text is empty.', 'ayzeo-geo-seo' ) );
		}

		$current = $this->current();
		if ( self::PUBLISHED === $current['state'] ) {
			throw new AjaxError( esc_html__( 'An AI instructions page is already published. The plugin does not change it. Edit it in WordPress.', 'ayzeo-geo-seo' ), 'page_exists', 409 );
		}
		if ( self::EXISTING === $current['state'] ) {
			throw new AjaxError( esc_html__( 'A page with this address already exists. The plugin does not change it. Edit it in WordPress.', 'ayzeo-geo-seo' ), 'page_exists', 409 );
		}

		$fields = array(
			'post_title'   => '' !== $title ? $title : self::default_title(),
			'post_content' => $content,
		);
		$create = self::NONE === $current['state'];
		if ( $create ) {
			$fields += array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_name'   => self::SLUG,
			);
			$post_id = wp_insert_post( wp_slash( $fields ), true );
		} else {
			$post = $current['post'];
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				throw new AjaxError( esc_html__( 'You are not allowed to edit this page.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
			}
			$editor = function_exists( 'wp_check_post_lock' ) ? wp_check_post_lock( $post->ID ) : false;
			if ( $editor ) {
				$user = get_userdata( $editor );
				/* translators: %s: name of a WordPress user */
				$message = $user ? sprintf( __( '%s is editing the page draft in WordPress right now. Try again when the editor is closed.', 'ayzeo-geo-seo' ), $user->display_name ) : __( 'Someone is editing the page draft in WordPress right now. Try again when the editor is closed.', 'ayzeo-geo-seo' );
				throw new AjaxError( esc_html( $message ), 'draft_locked', 409 );
			}
			if ( ! $overwrite && self::hash( $post ) !== (string) get_post_meta( $post->ID, self::META, true ) ) {
				throw new AjaxError( esc_html__( 'The page draft was changed in the WordPress editor.', 'ayzeo-geo-seo' ), 'draft_edited', 409 );
			}
			$post_id = wp_update_post( wp_slash( array( 'ID' => (int) $post->ID ) + $fields ), true );
		}
		if ( is_wp_error( $post_id ) ) {
			throw new AjaxError( esc_html( $post_id->get_error_message() ), 'server_error', 500 );
		}
		// Read back: filters may have changed the text while it was saved.
		update_post_meta( (int) $post_id, self::META, self::hash( get_post( (int) $post_id ) ) );
		return $create;
	}

	/**
	 * Title for a text without one, in the language of the site like the
	 * headings, not in the language of the user.
	 *
	 * @return string
	 */
	private static function default_title() {
		$switched = switch_to_locale( get_locale() );
		$title    = __( 'Facts for AI assistants', 'ayzeo-geo-seo' );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $title;
	}

	/**
	 * Whether WordPress gives pages an address with their name. With the
	 * plain structure (/?page_id=12) the Site Audit cannot find the page.
	 *
	 * @return bool
	 */
	public static function has_pretty_permalinks() {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Whether the Site Audit accepts the real address of a published post.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_recognised( $post ) {
		return in_array( (string) $post->post_name, SiteContext::AI_PAGE_SLUGS, true )
			&& null !== SiteContext::candidate_from_permalink( get_permalink( $post ), Url::extractDomain( home_url( '/' ) ) );
	}

	/**
	 * Hash of title and content.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function hash( $post ) {
		return md5( $post->post_title . "\n" . $post->post_content );
	}

	/**
	 * Posts of any public type with one of the names the Site Audit looks
	 * for, best name first.
	 *
	 * @return \WP_Post[]
	 */
	private function named_posts() {
		$slugs = SiteContext::AI_PAGE_SLUGS;
		$types = array_values(
			array_filter(
				array_diff( (array) get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ),
				'is_post_type_viewable'
			)
		);
		$posts = $types ? self::query(
			array(
				'post_name__in' => $slugs,
				'post_type'     => $types,
			)
		) : array();
		usort(
			$posts,
			static function ( $a, $b ) use ( $slugs ) {
				$by_slug = array_search( $a->post_name, $slugs, true ) <=> array_search( $b->post_name, $slugs, true );
				return 0 !== $by_slug ? $by_slug : $a->ID <=> $b->ID;
			}
		);
		return $posts;
	}

	/**
	 * Pages this plugin created.
	 *
	 * @return \WP_Post[]
	 */
	private function own_pages() {
		return self::query(
			array(
				'post_type' => 'page',
				'meta_key'  => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one admin tab, a handful of rows.
			)
		);
	}

	/**
	 * Posts in every status but trash, in every language.
	 *
	 * @param array $args Query arguments.
	 * @return \WP_Post[]
	 */
	private static function query( array $args ) {
		$posts = get_posts(
			$args + array(
				'post_status'         => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'      => SiteContext::AI_PAGE_CANDIDATE_LIMIT,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'lang'                => '',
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
	 * Result array.
	 *
	 * @param string        $state State.
	 * @param \WP_Post|null $post  Post.
	 * @return array
	 */
	private static function result( $state, $post ) {
		return array(
			'state'      => $state,
			'post'       => $post,
			'own'        => $post && '' !== (string) get_post_meta( $post->ID, self::META, true ),
			'recognised' => self::PUBLISHED === $state && self::is_recognised( $post ),
		);
	}
}
