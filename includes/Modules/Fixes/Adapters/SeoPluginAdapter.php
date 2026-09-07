<?php
/**
 * SEO plugin adapter contract.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the per-post SEO title and meta description of the active
 * SEO plugin, or of the plugin's own Native fallback when none is active.
 */
interface SeoPluginAdapter {

	/**
	 * Adapter id: yoast, rankmath, seopress, aioseo, native.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human name.
	 *
	 * @return string
	 */
	public function name();

	/**
	 * Whether the plugin behind the adapter is active.
	 *
	 * @return bool
	 */
	public function is_active();

	/**
	 * Whether set_title() and set_meta_description() are implemented.
	 *
	 * @return bool
	 */
	public function can_write();

	/**
	 * Stored SEO title of a post ('' when none).
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public function get_title( $post_id );

	/**
	 * Stores the SEO title ('' removes it).
	 *
	 * @param int    $post_id Post id.
	 * @param string $title   Title.
	 * @return bool
	 */
	public function set_title( $post_id, $title );

	/**
	 * Stored meta description ('' when none).
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public function get_meta_description( $post_id );

	/**
	 * Stores the meta description ('' removes it).
	 *
	 * @param int    $post_id     Post id.
	 * @param string $description Description.
	 * @return bool
	 */
	public function set_meta_description( $post_id, $description );

	/**
	 * Whether the post is set to noindex by the plugin.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function is_noindex( $post_id );

	/**
	 * Whether the plugin prints its own JSON-LD.
	 *
	 * @return bool
	 */
	public function outputs_jsonld();
}
