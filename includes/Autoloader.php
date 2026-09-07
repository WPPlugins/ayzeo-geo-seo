<?php
/**
 * PSR-4 style autoloader for the Ayzeo\WP namespace.
 *
 * Maps Ayzeo\WP\Foo\Bar to includes/Foo/Bar.php. PHP 7.4 compatible.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class autoloader.
 */
final class Autoloader {

	/**
	 * Namespace prefix handled by this loader.
	 */
	const PREFIX = 'Ayzeo\\WP\\';

	/**
	 * Registers the loader with SPL.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Loads a class file if it belongs to the plugin namespace.
	 *
	 * @param string $class Fully qualified class name.
	 * @return void
	 */
	public static function load( $class ) {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class, strlen( self::PREFIX ) );
		$file     = AYZEO_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
}
