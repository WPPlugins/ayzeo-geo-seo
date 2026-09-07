<?php
/**
 * Site Audit screen shell.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Screen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin shell: the Audit module renders the screen through the
 * ayzeo_audit_screen action and enqueues its script on ayzeo_screen_enqueue.
 */
final class Audit extends Screen {

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-audit';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Site Audit', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Technical checks of your most important pages, run on your own server.', 'ayzeo-geo-seo' );
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		return array(
			'installed' => has_action( 'ayzeo_audit_screen' ),
			'screen'    => $this,
		);
	}
}
