<?php
/**
 * Detection of other IndexNow integrations on the same site.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two IndexNow integrations create two keys; submissions with the losing key
 * are accepted with 202 and silently discarded. Every check below is written
 * so that a wrong assumption about a third-party option name never fatals:
 * class and function existence is tested first, property access is guarded,
 * and the whole probe runs inside a Throwable catch.
 */
final class Coexistence {

	/**
	 * Detected integrations.
	 *
	 * @return array[] Each entry: array( 'slug' => string, 'label' => string, 'reason' => string ).
	 */
	public static function detect() {
		$found = array();

		$probes = array(
			array( __CLASS__, 'yoast_premium' ),
			array( __CLASS__, 'rank_math' ),
			array( __CLASS__, 'rank_math_instant_indexing' ),
			array( __CLASS__, 'aioseo' ),
			array( __CLASS__, 'seopress' ),
			array( __CLASS__, 'microsoft_indexnow' ),
		);
		foreach ( $probes as $probe ) {
			try {
				$hit = call_user_func( $probe );
			} catch ( \Throwable $throwable ) {
				$hit = null;
			}
			if ( is_array( $hit ) ) {
				$found[] = $hit;
			}
		}

		/**
		 * Filters the list of other IndexNow integrations detected on this site.
		 * Add array( 'slug' => 'x', 'label' => 'X', 'reason' => 'why' ) entries or
		 * slug => label pairs.
		 *
		 * @param array $extra Extra integrations.
		 */
		$extra = apply_filters( 'ayzeo_indexnow_conflicting_integrations', array() );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $slug => $entry ) {
				$normalised = self::normalise( $slug, $entry );
				if ( null !== $normalised ) {
					$found[] = $normalised;
				}
			}
		}

		$unique = array();
		foreach ( $found as $entry ) {
			$unique[ $entry['slug'] ] = $entry;
		}
		return array_values( $unique );
	}

	/**
	 * Normalises a filter entry.
	 *
	 * @param mixed $slug  Array key.
	 * @param mixed $entry Value.
	 * @return array|null
	 */
	private static function normalise( $slug, $entry ) {
		if ( is_array( $entry ) ) {
			$entry_slug = isset( $entry['slug'] ) ? sanitize_key( (string) $entry['slug'] ) : sanitize_key( (string) $slug );
			$label      = isset( $entry['label'] ) ? sanitize_text_field( (string) $entry['label'] ) : $entry_slug;
			$reason     = isset( $entry['reason'] ) ? sanitize_text_field( (string) $entry['reason'] ) : '';
		} elseif ( is_string( $entry ) ) {
			$entry_slug = is_string( $slug ) ? sanitize_key( $slug ) : sanitize_key( $entry );
			$label      = sanitize_text_field( $entry );
			$reason     = '';
		} else {
			return null;
		}
		if ( '' === $entry_slug ) {
			return null;
		}
		return array(
			'slug'   => $entry_slug,
			'label'  => $label,
			'reason' => '' !== $reason ? $reason : __( 'Submits URLs to IndexNow with its own key.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Yoast SEO Premium ships IndexNow, on by default. Verify at implementation:
	 * the option key enable_index_now was taken from the Yoast changelog, not
	 * from the plugin source; an unknown option counts as a conflict.
	 *
	 * @return array|null
	 */
	private static function yoast_premium() {
		if ( ! defined( 'WPSEO_PREMIUM_VERSION' ) ) {
			return null;
		}
		$enabled = true;
		if ( class_exists( '\WPSEO_Options' ) && is_callable( array( '\WPSEO_Options', 'get' ) ) ) {
			$value = \WPSEO_Options::get( 'enable_index_now', null );
			if ( null !== $value ) {
				$enabled = ! empty( $value );
			}
		}
		if ( ! $enabled ) {
			return null;
		}
		return array(
			'slug'   => 'yoast-premium',
			'label'  => 'Yoast SEO Premium',
			'reason' => __( 'Its IndexNow integration is switched on.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Rank Math: IndexNow is part of the Instant Indexing module.
	 *
	 * @return array|null
	 */
	private static function rank_math() {
		$active = null;
		if ( class_exists( '\RankMath\Helper' ) && is_callable( array( '\RankMath\Helper', 'is_module_active' ) ) ) {
			// Pass check_registered = false on purpose. Rank Math's default
			// also requires its module manager to be booted, which it is not in
			// WP-CLI or early in a request, so the default answers false for a
			// module the user has switched on. Verified against Rank Math
			// 1.0.277.2 (includes/helpers/class-conditional.php:45): the option
			// listed instant-indexing while the default call returned false.
			// We only want "did the user enable it", so the option is the truth.
			$active = (bool) \RankMath\Helper::is_module_active( 'instant-indexing', false );
		}
		if ( null === $active ) {
			// Rank Math present but its helper is not loaded yet: read the same
			// option the helper reads, so detection never depends on load order.
			if ( ! defined( 'RANK_MATH_VERSION' ) && ! self::plugin_active( 'seo-by-rank-math/rank-math.php' ) ) {
				return null;
			}
			$modules = get_option( 'rank_math_modules', array() );
			$active  = is_array( $modules ) && in_array( 'instant-indexing', $modules, true );
		}
		if ( ! $active ) {
			return null;
		}
		return array(
			'slug'   => 'rank-math',
			'label'  => 'Rank Math SEO',
			'reason' => __( 'The Instant Indexing module is active.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Instant Indexing by Rank Math (standalone plugin). Verify at
	 * implementation: the main file name fast-indexing-api/instant-indexing.php
	 * comes from the wordpress.org slug, not from the plugin source.
	 *
	 * @return array|null
	 */
	private static function rank_math_instant_indexing() {
		if ( ! self::plugin_active( 'fast-indexing-api/instant-indexing.php' ) ) {
			return null;
		}
		return array(
			'slug'   => 'instant-indexing',
			'label'  => 'Instant Indexing by Rank Math',
			'reason' => __( 'The plugin submits URLs to IndexNow.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * All in One SEO: IndexNow lives in the Pro addon. Verify at
	 * implementation: the addon main file and the options path are assumed;
	 * every property access is guarded.
	 *
	 * @return array|null
	 */
	private static function aioseo() {
		if ( self::plugin_active( 'aioseo-index-now/aioseo-index-now.php' ) ) {
			return array(
				'slug'   => 'aioseo',
				'label'  => 'All in One SEO',
				'reason' => __( 'The IndexNow addon is active.', 'ayzeo-geo-seo' ),
			);
		}
		if ( ! function_exists( 'aioseo' ) ) {
			return null;
		}
		$aioseo = aioseo();
		if ( ! is_object( $aioseo ) || ! isset( $aioseo->options ) || ! is_object( $aioseo->options ) ) {
			return null;
		}
		$enabled = false;
		$options = $aioseo->options;
		if ( isset( $options->searchAppearance ) && is_object( $options->searchAppearance ) // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- third-party property.
			&& isset( $options->searchAppearance->advanced ) && is_object( $options->searchAppearance->advanced ) // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- third-party property.
			&& isset( $options->searchAppearance->advanced->indexNow ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- third-party property.
			$enabled = ! empty( $options->searchAppearance->advanced->indexNow ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- third-party property.
		}
		if ( ! $enabled ) {
			return null;
		}
		return array(
			'slug'   => 'aioseo',
			'label'  => 'All in One SEO',
			'reason' => __( 'Its IndexNow option is switched on.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * SEOPress: Instant Indexing with the Bing engine enabled. Verify at
	 * implementation: option name and keys come from the SEOPress documentation.
	 *
	 * @return array|null
	 */
	private static function seopress() {
		if ( ! defined( 'SEOPRESS_VERSION' ) && ! function_exists( 'seopress_init' ) ) {
			return null;
		}
		$option = get_option( 'seopress_instant_indexing_option_name', array() );
		if ( ! is_array( $option ) ) {
			return null;
		}
		$engines = isset( $option['seopress_instant_indexing_engines'] ) ? $option['seopress_instant_indexing_engines'] : array();
		$bing    = false;
		if ( is_array( $engines ) ) {
			foreach ( $engines as $engine_key => $engine_value ) {
				if ( 'bing' === strtolower( (string) $engine_key ) && ! empty( $engine_value ) ) {
					$bing = true;
				}
				if ( is_string( $engine_value ) && 'bing' === strtolower( $engine_value ) ) {
					$bing = true;
				}
			}
		}
		if ( ! $bing && ! empty( $option['seopress_instant_indexing_bing_api_key'] ) ) {
			$bing = true;
		}
		if ( ! $bing ) {
			return null;
		}
		return array(
			'slug'   => 'seopress',
			'label'  => 'SEOPress',
			'reason' => __( 'Instant Indexing is configured for Bing.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * IndexNow by Microsoft Bing. Verify at implementation: the main file name
	 * indexnow/indexnow-url-submission.php comes from the wordpress.org listing.
	 *
	 * @return array|null
	 */
	private static function microsoft_indexnow() {
		if ( ! self::plugin_active( 'indexnow/indexnow-url-submission.php' ) && ! class_exists( '\IndexNow', false ) ) {
			return null;
		}
		return array(
			'slug'   => 'microsoft-indexnow',
			'label'  => 'IndexNow by Microsoft Bing',
			'reason' => __( 'The official IndexNow plugin is active.', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * is_plugin_active() with the admin include loaded.
	 *
	 * @param string $file Plugin main file relative to the plugins directory.
	 * @return bool
	 */
	private static function plugin_active( $file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			if ( ! defined( 'ABSPATH' ) || ! is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				return false;
			}
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return function_exists( 'is_plugin_active' ) && is_plugin_active( $file );
	}
}
