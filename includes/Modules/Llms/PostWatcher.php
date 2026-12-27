<?php
/**
 * Watches post changes for the generated files.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two jobs: flag a rebuild while "Keep llms.txt up to date" is on, and take
 * a post out of the published llms-full.txt at once when visitors may no
 * longer read it, whatever that switch says. Nothing is built here.
 */
final class PostWatcher {

	/**
	 * Post meta that holds the noindex setting: Yoast SEO, Rank Math, SEOPress.
	 */
	const NOINDEX_META = array( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots', '_seopress_robots_index' );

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
	 * Answers whether a visitor may read a post id.
	 *
	 * @var callable
	 */
	private $allows;

	/**
	 * Constructor.
	 *
	 * @param State     $state     Stored state.
	 * @param Scheduler $scheduler Scheduler.
	 * @param callable  $allows    function ( int $post_id ): bool.
	 */
	public function __construct( State $state, Scheduler $scheduler, $allows ) {
		$this->state     = $state;
		$this->scheduler = $scheduler;
		$this->allows    = $allows;
	}

	/**
	 * Adds the hooks. wp_after_insert_post runs after terms and meta are
	 * stored and covers publishing, updates, unpublishing and the trash.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_after_insert_post', array( $this, 'on_saved' ), 20, 4 );
		add_action( 'deleted_post', array( $this, 'on_deleted' ), 20, 2 );
		// SEO plugins can store noindex without saving the post.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_meta' ), 20, 3 );
		}
		// All in One SEO keeps it in a table of its own.
		add_action( 'aioseo_insert_post', array( $this, 'on_seo_data' ), 20, 1 );
	}

	/**
	 * Post meta changed.
	 *
	 * @param int|int[] $meta_id  Meta id or ids.
	 * @param int       $post_id  Post id.
	 * @param string    $meta_key Meta key.
	 * @return void
	 */
	public function on_meta( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, self::NOINDEX_META, true ) ) {
			$this->on_seo_data( $post_id );
		}
	}

	/**
	 * The SEO data of a post changed.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public function on_seo_data( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
			$this->changed( (int) $post_id, $post, true );
		}
	}

	/**
	 * A post was created or updated.
	 *
	 * @param int           $post_id Post id.
	 * @param \WP_Post      $post    Post after the change.
	 * @param bool          $update  Whether it existed before.
	 * @param \WP_Post|null $before  Post before the change.
	 * @return void
	 */
	public function on_saved( $post_id, $post, $update = false, $before = null ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
			return;
		}
		$is_public  = 'publish' === $post->post_status;
		$was_public = $before instanceof \WP_Post && 'publish' === $before->post_status;
		if ( ! $is_public && ! $was_public ) {
			return;
		}
		$this->changed( (int) $post_id, $post, $is_public );
	}

	/**
	 * A post was deleted for good.
	 *
	 * @param int           $post_id Post id.
	 * @param \WP_Post|null $post    Deleted post.
	 * @return void
	 */
	public function on_deleted( $post_id, $post = null ) {
		if ( $post instanceof \WP_Post && 'publish' === $post->post_status && 'revision' !== $post->post_type ) {
			$this->changed( (int) $post_id, $post, false );
		}
	}

	/**
	 * Applies a change.
	 *
	 * @param int      $post_id   Post id.
	 * @param \WP_Post $post      Post.
	 * @param bool     $is_public Whether the post is still published.
	 * @return void
	 */
	private function changed( $post_id, \WP_Post $post, $is_public ) {
		if ( $this->state->publish_full() && $this->state->full_has( $post_id ) && ( ! $is_public || ! call_user_func( $this->allows, $post_id ) ) ) {
			$this->state->full_remove( $post_id );
		}
		if ( $this->state->keep_updated() && in_array( $post->post_type, ContentSelector::post_types(), true ) ) {
			$this->scheduler->mark_changed();
		}
	}
}
