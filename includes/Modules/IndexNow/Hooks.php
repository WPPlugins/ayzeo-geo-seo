<?php
/**
 * Post lifecycle hooks that feed the IndexNow queue.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * transition_post_status: publish from any other status adds the URL;
 * publish to publish adds it when "submit on update" is on.
 * post_updated: a published post that leaves publish is removed when
 * "submit on unpublish" is on (the pre-change object still carries the
 * public URL, which the transition hook no longer has for trashed posts);
 * a slug or permalink change while published removes the old URL and adds
 * the new one. deleted_post: a live post deleted for good is removed.
 * Nothing runs synchronously beyond the eligibility checks and one insert;
 * every enqueue asks the dispatcher for a run in 60 seconds.
 */
final class Hooks {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Eligibility.
	 *
	 * @var Eligibility
	 */
	private $eligibility;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * Called after every enqueue; defaults to Dispatcher::schedule_soon().
	 *
	 * @var callable
	 */
	private $schedule;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings    Module settings.
	 * @param Eligibility   $eligibility Eligibility rules.
	 * @param Queue         $queue       Queue.
	 * @param callable|null $schedule    Scheduler callback (tests).
	 */
	public function __construct( Settings $settings, Eligibility $eligibility, Queue $queue, $schedule = null ) {
		$this->settings    = $settings;
		$this->eligibility = $eligibility;
		$this->queue       = $queue;
		$this->schedule    = is_callable( $schedule ) ? $schedule : array( Dispatcher::class, 'schedule_soon' );
	}

	/**
	 * Adds the WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_deleted' ), 10, 2 );
	}

	/**
	 * Status transitions.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public function on_transition( $new_status, $old_status, $post ) {
		if ( ! $post instanceof \WP_Post || ! $this->settings->is_enabled() ) {
			return;
		}
		if ( 'publish' !== (string) $new_status ) {
			return;
		}
		if ( 'publish' === (string) $old_status && ! $this->settings->submit_on_update() ) {
			return;
		}
		$this->submit( $post, Queue::ACTION_ADD );
	}

	/**
	 * Updates of existing posts: unpublish and permalink changes.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $after   Post after the update.
	 * @param \WP_Post $before  Post before the update.
	 * @return void
	 */
	public function on_post_updated( $post_id, $after, $before ) {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || ! $this->settings->is_enabled() ) {
			return;
		}
		if ( 'publish' !== (string) $before->post_status ) {
			return;
		}
		if ( 'publish' !== (string) $after->post_status ) {
			if ( $this->settings->submit_on_unpublish() ) {
				$this->submit( $before, Queue::ACTION_REMOVE );
			}
			return;
		}
		$old_url = $this->eligibility->removal_url( $before );
		$new_url = (string) get_permalink( $after );
		if ( '' === $old_url || '' === $new_url || $old_url === $new_url ) {
			return;
		}
		if ( $this->settings->submit_on_unpublish() ) {
			$this->submit( $before, Queue::ACTION_REMOVE );
		}
		$this->submit( $after, Queue::ACTION_ADD );
	}

	/**
	 * Permanent deletion of a post that was still live.
	 *
	 * @param int           $post_id Post id.
	 * @param \WP_Post|null $post    Post (WordPress 5.5 and later).
	 * @return void
	 */
	public function on_deleted( $post_id, $post = null ) {
		if ( ! $post instanceof \WP_Post || ! $this->settings->is_enabled() ) {
			return;
		}
		if ( 'publish' !== (string) $post->post_status || ! $this->settings->submit_on_unpublish() ) {
			return;
		}
		$this->submit( $post, Queue::ACTION_REMOVE );
	}

	/**
	 * Evaluates and queues one post, logging the skip reason otherwise.
	 *
	 * @param \WP_Post $post   Post.
	 * @param string   $action add or remove.
	 * @return bool Whether the URL was queued (or already pending).
	 */
	public function submit( \WP_Post $post, $action ) {
		$verdict = $this->eligibility->evaluate( $post, Queue::ACTION_REMOVE === $action );
		if ( ! $verdict['eligible'] ) {
			if ( ! in_array( $verdict['reason'], array( Eligibility::REASON_TYPE, Eligibility::REASON_NOT_SELECTED ), true ) ) {
				$this->queue->skip( $verdict['url'], $action, $verdict['reason'] );
			}
			return false;
		}
		$this->queue->enqueue( $verdict['url'], $action );
		call_user_func( $this->schedule );
		return true;
	}
}
