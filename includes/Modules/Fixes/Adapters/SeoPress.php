<?php
/**
 * SEOPress adapter.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post meta keys of SEOPress: _seopress_titles_title, _seopress_titles_desc,
 * _seopress_robots_index ("yes" = noindex). Keys taken from the SEOPress
 * documentation and its metabox source; not verified against a live install
 * in this version, treat as unverified.
 */
final class SeoPress extends MetaKeyAdapter {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'seopress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return 'SEOPress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active() {
		return defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function title_key() {
		return '_seopress_titles_title';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function description_key() {
		return '_seopress_titles_desc';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_noindex( $post_id ) {
		return 'yes' === (string) get_post_meta( (int) $post_id, '_seopress_robots_index', true );
	}
}
