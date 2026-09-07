<?php
/**
 * All in One SEO adapter.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AIOSEO stores per-post data in its own table (aioseo_posts), not in post
 * meta. Reads and writes go through its model API when the class exists
 * (\AIOSEO\Plugin\Common\Models\Post::getPost( $id ) with title, description
 * and robots_noindex columns; method names taken from AIOSEO 4.x source and
 * not verified against a live install in this version). Without the model the
 * adapter is read-only and reports nothing.
 */
final class Aioseo implements SeoPluginAdapter {

	const MODEL = '\\AIOSEO\\Plugin\\Common\\Models\\Post';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'aioseo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return 'All in One SEO';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active() {
		return function_exists( 'aioseo' ) || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_write() {
		return null !== $this->model( 0, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title( $post_id ) {
		$model = $this->model( $post_id );
		return $model && isset( $model->title ) ? (string) $model->title : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_title( $post_id, $title ) {
		return $this->write( $post_id, 'title', $title );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_meta_description( $post_id ) {
		$model = $this->model( $post_id );
		return $model && isset( $model->description ) ? (string) $model->description : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_meta_description( $post_id, $description ) {
		return $this->write( $post_id, 'description', $description );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_noindex( $post_id ) {
		$model = $this->model( $post_id );
		return $model && ! empty( $model->robots_noindex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function outputs_jsonld() {
		return true;
	}

	/**
	 * AIOSEO post model or null.
	 *
	 * @param int  $post_id Post id.
	 * @param bool $load    Load the row (false only tests availability).
	 * @return object|null
	 */
	private function model( $post_id, $load = true ) {
		$class = ltrim( self::MODEL, '\\' );
		if ( ! class_exists( $class ) || ! method_exists( $class, 'getPost' ) ) {
			return null;
		}
		if ( ! $load ) {
			return (object) array();
		}
		try {
			$model = call_user_func( array( $class, 'getPost' ), (int) $post_id );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_object( $model ) ? $model : null;
	}

	/**
	 * Writes one column through the model.
	 *
	 * @param int    $post_id Post id.
	 * @param string $column  Column.
	 * @param string $value   Value.
	 * @return bool
	 */
	private function write( $post_id, $column, $value ) {
		$model = $this->model( $post_id );
		if ( ! $model || ! method_exists( $model, 'save' ) ) {
			return false;
		}
		try {
			$model->{$column} = sanitize_text_field( (string) $value );
			$model->save();
		} catch ( \Throwable $e ) {
			return false;
		}
		return true;
	}
}
