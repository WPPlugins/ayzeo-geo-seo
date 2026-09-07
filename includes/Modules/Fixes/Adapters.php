<?php
/**
 * SEO plugin detection.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

use Ayzeo\WP\Modules\Fixes\Adapters\Aioseo;
use Ayzeo\WP\Modules\Fixes\Adapters\Native;
use Ayzeo\WP\Modules\Fixes\Adapters\RankMath;
use Ayzeo\WP\Modules\Fixes\Adapters\SeoPluginAdapter;
use Ayzeo\WP\Modules\Fixes\Adapters\SeoPress;
use Ayzeo\WP\Modules\Fixes\Adapters\Yoast;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the adapter of the active SEO plugin, or the Native fallback.
 */
final class Adapters {

	/**
	 * Detected adapter for this request.
	 *
	 * @var SeoPluginAdapter|null
	 */
	private static $detected = null;

	/**
	 * Adapter override for tests.
	 *
	 * @var SeoPluginAdapter|null
	 */
	private static $override = null;

	/**
	 * Candidates in detection order.
	 *
	 * @return SeoPluginAdapter[]
	 */
	public static function candidates() {
		return array( new Yoast(), new RankMath(), new SeoPress(), new Aioseo() );
	}

	/**
	 * The active adapter.
	 *
	 * @return SeoPluginAdapter
	 */
	public static function detect() {
		if ( null !== self::$override ) {
			return self::$override;
		}
		if ( null === self::$detected ) {
			self::$detected = self::pick( self::candidates() );
		}
		return self::$detected;
	}

	/**
	 * First active candidate, else Native.
	 *
	 * @param SeoPluginAdapter[] $candidates Candidates.
	 * @return SeoPluginAdapter
	 */
	public static function pick( array $candidates ) {
		foreach ( $candidates as $candidate ) {
			if ( $candidate instanceof SeoPluginAdapter && $candidate->is_active() ) {
				return $candidate;
			}
		}
		return new Native();
	}

	/**
	 * Whether a third-party SEO plugin is active.
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		return 'native' !== self::detect()->id();
	}

	/**
	 * Forces an adapter (tests) or clears the override with null.
	 *
	 * @param SeoPluginAdapter|null $adapter Adapter.
	 * @return void
	 */
	public static function override( $adapter ) {
		self::$override = $adapter instanceof SeoPluginAdapter ? $adapter : null;
		self::$detected = null;
	}
}
