<?php
/**
 * Template loader.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Includes PHP templates with a $data array in scope. Templates live in
 * includes/Admin/views (screens and partials) or in a module's views folder.
 */
final class View {

	/**
	 * Renders a template.
	 *
	 * @param string      $name Template name without extension, e.g. "ayzeo-settings" or "partials/card".
	 * @param array       $data Data available as $data inside the template.
	 * @param string|null $base Directory, defaults to includes/Admin/views.
	 * @return void
	 */
	public static function render( $name, array $data = array(), $base = null ) {
		$base = null === $base ? AYZEO_PLUGIN_DIR . 'includes/Admin/views' : rtrim( $base, '/' );
		$file = $base . '/' . $name . '.php';
		if ( ! is_readable( $file ) ) {
			return;
		}
		self::load( $file, $data );
	}

	/**
	 * Renders a template to a string.
	 *
	 * @param string      $name Template name.
	 * @param array       $data Data.
	 * @param string|null $base Directory.
	 * @return string
	 */
	public static function capture( $name, array $data = array(), $base = null ) {
		ob_start();
		self::render( $name, $data, $base );
		return (string) ob_get_clean();
	}

	/**
	 * Renders a partial from includes/Admin/views/partials.
	 *
	 * @param string $name Partial name.
	 * @param array  $data Data.
	 * @return void
	 */
	public static function partial( $name, array $data = array() ) {
		self::render( 'partials/' . $name, $data );
	}

	/**
	 * Includes the file in an isolated scope.
	 *
	 * @param string $file Absolute path.
	 * @param array  $data Data.
	 * @return void
	 */
	private static function load( $file, array $data ) {
		include $file;
	}
}
