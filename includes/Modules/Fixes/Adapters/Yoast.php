<?php
/**
 * Yoast SEO adapter.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post meta keys of Yoast SEO: _yoast_wpseo_title, _yoast_wpseo_metadesc,
 * _yoast_wpseo_meta-robots-noindex ("1" = noindex). Verified against the
 * Yoast SEO 20+ meta registry (WPSEO_Meta::$meta_fields).
 */
final class Yoast extends MetaKeyAdapter {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'yoast';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return 'Yoast SEO';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active() {
		return defined( 'WPSEO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function title_key() {
		return '_yoast_wpseo_title';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function description_key() {
		return '_yoast_wpseo_metadesc';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_noindex( $post_id ) {
		return '1' === (string) get_post_meta( (int) $post_id, '_yoast_wpseo_meta-robots-noindex', true );
	}
}
