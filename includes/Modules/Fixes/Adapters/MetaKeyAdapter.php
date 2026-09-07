<?php
/**
 * Base adapter for SEO plugins that store title and description in post meta.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subclasses provide the meta keys and the activity test.
 */
abstract class MetaKeyAdapter implements SeoPluginAdapter {

	/**
	 * Meta key of the SEO title.
	 *
	 * @return string
	 */
	abstract protected function title_key();

	/**
	 * Meta key of the meta description.
	 *
	 * @return string
	 */
	abstract protected function description_key();

	/**
	 * {@inheritDoc}
	 */
	public function can_write() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title( $post_id ) {
		return (string) get_post_meta( (int) $post_id, $this->title_key(), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_title( $post_id, $title ) {
		return $this->write( (int) $post_id, $this->title_key(), $title );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_meta_description( $post_id ) {
		return (string) get_post_meta( (int) $post_id, $this->description_key(), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_meta_description( $post_id, $description ) {
		return $this->write( (int) $post_id, $this->description_key(), $description );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_noindex( $post_id ) {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function outputs_jsonld() {
		return true;
	}

	/**
	 * Writes or removes a meta value.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 * @param string $value   Value ('' removes).
	 * @return bool
	 */
	protected function write( $post_id, $key, $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
			return true;
		}
		return false !== update_post_meta( $post_id, $key, $value );
	}
}
