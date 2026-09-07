<?php
/**
 * Help screen.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Screen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Getting started, external services and support.
 */
final class Help extends Screen {

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-help';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Help', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Getting started, the services this plugin talks to, and where to get support.', 'ayzeo-geo-seo' );
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		$project = $this->project();
		return array(
			'connected'    => $project->is_connected(),
			'settings_url' => Menu::url( 'ayzeo-settings' ),
			'overview_url' => Menu::url( 'ayzeo-overview' ),
			'trial_url'    => $project->deep_link( 'trial' ),
			'version'      => AYZEO_PLUGIN_VERSION,
		);
	}
}
