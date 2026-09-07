<?php
/**
 * Inline SVG icon set.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small set of 16px stroke icons. Dashicons cover everything else.
 */
final class Icons {

	/**
	 * Icon paths keyed by name (viewBox 0 0 24 24, stroke based).
	 *
	 * @var array<string,string>
	 */
	private static $paths = array(
		'external'   => '<path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/>',
		'check'      => '<path d="m5 12 5 5L20 7"/>',
		'close'      => '<path d="M6 6l12 12"/><path d="M18 6 6 18"/>',
		'warn'       => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
		'fail'       => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6"/><path d="m15 9-6 6"/>',
		'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>',
		'spark'      => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
		'arrow-up'   => '<path d="M12 19V5"/><path d="m5 12 7-7 7 7"/>',
		'arrow-down' => '<path d="M12 5v14"/><path d="m19 12-7 7-7-7"/>',
		'copy'       => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
		'refresh'    => '<path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/>',
		'plug'       => '<path d="M9 2v6"/><path d="M15 2v6"/><path d="M6 8h12v4a6 6 0 0 1-12 0z"/><path d="M12 18v4"/>',
		'chart'      => '<path d="M3 3v18h18"/><path d="m7 15 4-5 4 3 5-7"/>',
		'shield'     => '<path d="M12 3 4 6v6c0 5 3.5 8.5 8 9 4.5-.5 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
		'file'       => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
		'search'     => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'bolt'       => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
	);

	/**
	 * Echoes an icon.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Extra CSS classes.
	 * @return void
	 */
	public static function render( $name, $class = '' ) {
		echo wp_kses( self::svg( $name, $class ), self::allowed_html() );
	}

	/**
	 * Returns the SVG markup.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Extra CSS classes.
	 * @return string
	 */
	public static function svg( $name, $class = '' ) {
		if ( ! isset( self::$paths[ $name ] ) ) {
			return '';
		}
		$classes = trim( 'ayzeo-icon ayzeo-icon--' . $name . ' ' . $class );
		return '<svg class="' . esc_attr( $classes ) . '" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::$paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed SVG tags and attributes for wp_kses.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$presentation = array(
			'd'                 => true,
			'cx'                => true,
			'cy'                => true,
			'r'                 => true,
			'x'                 => true,
			'y'                 => true,
			'rx'                => true,
			'width'             => true,
			'height'            => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'transform'         => true,
			'class'             => true,
		);
		return array(
			'svg'    => array_merge(
				$presentation,
				array(
					'viewbox'     => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'role'        => true,
				)
			),
			'path'   => $presentation,
			'circle' => $presentation,
			'rect'   => $presentation,
			'line'   => array_merge(
				$presentation,
				array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				)
			),
			'g'      => $presentation,
		);
	}
}
