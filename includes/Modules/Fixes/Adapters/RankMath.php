<?php
/**
 * Rank Math adapter.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post meta keys of Rank Math: rank_math_title, rank_math_description,
 * rank_math_robots (array of directives such as "noindex"). Verified against
 * Rank Math 1.0.2xx (RankMath\Post metadata).
 */
final class RankMath extends MetaKeyAdapter {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'rankmath';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return 'Rank Math';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function title_key() {
		return 'rank_math_title';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function description_key() {
		return 'rank_math_description';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_noindex( $post_id ) {
		$robots = get_post_meta( (int) $post_id, 'rank_math_robots', true );
		return is_array( $robots ) && in_array( 'noindex', $robots, true );
	}
}
