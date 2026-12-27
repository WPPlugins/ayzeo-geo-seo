<?php
/**
 * Decides whether a post may appear in the generated files.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Modules\Fixes\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Published, no password, viewable, default language, indexable and not
 * restricted by a membership plugin. Call it inside VisitorContext::run().
 */
final class Visibility {

	/**
	 * Noindex per post type, for this request.
	 *
	 * @var array<string,bool>
	 */
	private $type_noindex = array();

	/**
	 * Whether the site asks search engines to stay away (Settings, Reading):
	 * WordPress then marks every page noindex.
	 *
	 * @return bool
	 */
	public static function site_is_public() {
		return '0' !== (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Whether a post may be listed.
	 *
	 * @param mixed $post Post.
	 * @return bool
	 */
	public function allows( $post ) {
		if ( ! $post instanceof \WP_Post || ! self::site_is_public() ) {
			return false;
		}
		if ( 'publish' !== (string) $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}
		if ( 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}
		if ( $this->is_noindex( $post ) || self::is_restricted( $post ) || ! Languages::is_default( $post ) ) {
			return false;
		}

		/**
		 * Excludes a post from llms.txt and llms-full.txt.
		 *
		 * @param bool     $exclude Whether to leave the post out. Default false.
		 * @param int      $post_id Post id.
		 * @param \WP_Post $post    Post.
		 */
		return ! apply_filters( 'ayzeo_llms_exclude_post', false, (int) $post->ID, $post );
	}

	/**
	 * Noindex set on the post, on its post type, or by WooCommerce.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private function is_noindex( \WP_Post $post ) {
		$id      = (int) $post->ID;
		$adapter = Adapters::detect();
		if ( $adapter->is_noindex( $id ) ) {
			return true;
		}
		if ( function_exists( 'wc_get_page_id' ) && in_array( $id, array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) ), true ) ) {
			return true;
		}
		$type = (string) $post->post_type;
		if ( 'product' === $type && self::is_hidden_product( $id ) ) {
			return true;
		}
		if ( ! isset( $this->type_noindex[ $type ] ) ) {
			$this->type_noindex[ $type ] = self::is_type_noindex( $adapter->id(), $type );
		}
		if ( ! $this->type_noindex[ $type ] ) {
			return false;
		}
		// A post can opt back in: Yoast "2", Rank Math "index".
		if ( 'yoast' === $adapter->id() ) {
			return '2' !== (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true );
		}
		if ( 'rankmath' === $adapter->id() ) {
			$robots = get_post_meta( $id, 'rank_math_robots', true );
			return ! ( is_array( $robots ) && in_array( 'index', $robots, true ) );
		}
		return true;
	}

	/**
	 * WooCommerce catalog visibility "hidden".
	 *
	 * @param int $id Product id.
	 * @return bool
	 */
	private static function is_hidden_product( $id ) {
		try {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			return is_object( $product ) && is_callable( array( $product, 'get_catalog_visibility' ) ) && 'hidden' === $product->get_catalog_visibility();
		} catch ( \Throwable $error ) {
			return true;
		}
	}

	/**
	 * Whether the active SEO plugin marks a whole post type noindex. Option
	 * names from the plugins' sources, every read is guarded.
	 *
	 * @param string $plugin Adapter id.
	 * @param string $type   Post type.
	 * @return bool
	 */
	private static function is_type_noindex( $plugin, $type ) {
		switch ( $plugin ) {
			case 'yoast':
				$options = get_option( 'wpseo_titles', array() );
				return is_array( $options ) && ! empty( $options[ 'noindex-' . $type ] );
			case 'rankmath':
				$options = get_option( 'rank-math-options-titles', array() );
				$prefix  = 'pt_' . $type . '_';
				return is_array( $options ) && isset( $options[ $prefix . 'custom_robots' ], $options[ $prefix . 'robots' ] )
					&& in_array( $options[ $prefix . 'custom_robots' ], array( 'on', true ), true )
					&& in_array( 'noindex', (array) $options[ $prefix . 'robots' ], true );
			case 'seopress':
				$options = get_option( 'seopress_titles_option_name', array() );
				return is_array( $options ) && ! empty( $options['seopress_titles_single_titles'][ $type ]['noindex'] );
			case 'aioseo':
				$options = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
				$entry   = isset( $options['searchAppearance']['postTypes'][ $type ] ) ? $options['searchAppearance']['postTypes'][ $type ] : array();
				if ( isset( $entry['show'] ) && ! $entry['show'] ) {
					return true;
				}
				$robots = isset( $entry['advanced']['robotsMeta'] ) ? $entry['advanced']['robotsMeta'] : array();
				return isset( $robots['default'] ) && ! $robots['default'] && ! empty( $robots['noindex'] );
		}
		return false;
	}

	/**
	 * Whether a known membership plugin keeps the post from visitors. This is
	 * best effort, for the draft and for quick removals: other plugins are
	 * caught by Probe. A check that fails counts as restricted.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_restricted( \WP_Post $post ) {
		$id = (int) $post->ID;
		try {
			// Paid Memberships Pro.
			if ( function_exists( 'pmpro_has_membership_access' ) && ! pmpro_has_membership_access( $id, 0 ) ) {
				return true;
			}
			// Restrict Content Pro.
			if ( function_exists( 'rcp_user_can_access' ) && ! rcp_user_can_access( 0, $id ) ) {
				return true;
			}
			// Members.
			if ( function_exists( 'members_can_user_view_post' ) && ! members_can_user_view_post( 0, $id ) ) {
				return true;
			}
			// WooCommerce Memberships.
			if ( function_exists( 'wc_memberships_is_post_content_restricted' ) && wc_memberships_is_post_content_restricted( $id ) ) {
				return true;
			}
			if ( 'product' === $post->post_type && function_exists( 'wc_memberships_is_product_viewing_restricted' ) && wc_memberships_is_product_viewing_restricted( $id ) ) {
				return true;
			}
			// MemberPress.
			if ( class_exists( '\MeprRule' ) && is_callable( array( '\MeprRule', 'is_locked' ) ) && \MeprRule::is_locked( $post ) ) {
				return true;
			}
		} catch ( \Throwable $error ) {
			return true;
		}
		return false;
	}
}
