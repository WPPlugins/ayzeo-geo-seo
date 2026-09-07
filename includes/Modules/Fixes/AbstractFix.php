<?php
/**
 * Shared behaviour of fixes.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers for the log, the context and the preview shape.
 */
abstract class AbstractFix implements Fix {

	/**
	 * Log.
	 *
	 * @var Log
	 */
	protected $log;

	/**
	 * Constructor.
	 *
	 * @param Log $log Log.
	 */
	public function __construct( Log $log ) {
		$this->log = $log;
	}

	/**
	 * {@inheritDoc}
	 */
	public function kind() {
		return Fix::KIND_APPLY;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_site_wide() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function revert( array $context ) {
		return array( 'message' => __( 'Nothing to revert.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Post id from the context.
	 *
	 * @param array $context Context.
	 * @return int
	 */
	protected static function post_id( array $context ) {
		return isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
	}

	/**
	 * Post from the context, or null.
	 *
	 * @param array $context Context.
	 * @return \WP_Post|null
	 */
	protected static function post( array $context ) {
		$post_id = self::post_id( $context );
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * URL from the context.
	 *
	 * @param array $context Context.
	 * @return string
	 */
	protected static function url( array $context ) {
		if ( ! empty( $context['url'] ) ) {
			return (string) $context['url'];
		}
		$post_id = self::post_id( $context );
		return $post_id > 0 ? (string) get_permalink( $post_id ) : home_url( '/' );
	}

	/**
	 * Log scope: the post id for post fixes, 0 for site-wide fixes.
	 *
	 * @param array $context Context.
	 * @return int
	 */
	protected function scope( array $context ) {
		return $this->is_site_wide() ? 0 : self::post_id( $context );
	}

	/**
	 * Whether the log has an entry for this fix in the context scope.
	 *
	 * @param array $context Context.
	 * @return bool
	 */
	protected function applied( array $context ) {
		return $this->log->has( $this->scope( $context ), $this->id() );
	}

	/**
	 * Preview array with defaults.
	 *
	 * @param array $values Overrides.
	 * @return array
	 */
	protected function preview_shape( array $values ) {
		return array_merge(
			array(
				'title'      => $this->label(),
				'summary'    => '',
				'before'     => '',
				'after'      => '',
				'advice'     => '',
				'links'      => array(),
				'notes'      => array(),
				'can_apply'  => Fix::KIND_APPLY === $this->kind(),
				'applied'    => false,
				'can_revert' => false,
				'kind'       => $this->kind(),
			),
			$values
		);
	}

	/**
	 * Edit link of the context post ('' without one).
	 *
	 * @param array $context Context.
	 * @return string
	 */
	protected static function edit_link( array $context ) {
		$post_id = self::post_id( $context );
		if ( $post_id <= 0 ) {
			return '';
		}
		$link = get_edit_post_link( $post_id, 'raw' );
		return is_string( $link ) ? $link : '';
	}
}
