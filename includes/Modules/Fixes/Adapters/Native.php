<?php
/**
 * Plugin-owned fallback adapter (no SEO plugin active).
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the SEO title in _ayzeo_meta_title and the description in
 * _ayzeo_meta_description; Output prints them in wp_head (and through
 * pre_get_document_title) only while no SEO plugin is active.
 */
final class Native extends MetaKeyAdapter {

	const META_TITLE       = '_ayzeo_meta_title';
	const META_DESCRIPTION = '_ayzeo_meta_description';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'native';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name() {
		return 'Ayzeo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function title_key() {
		return self::META_TITLE;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function description_key() {
		return self::META_DESCRIPTION;
	}

	/**
	 * {@inheritDoc}
	 */
	public function outputs_jsonld() {
		return false;
	}
}
