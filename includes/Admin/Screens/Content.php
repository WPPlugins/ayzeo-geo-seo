<?php
/**
 * AI Content screen.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Screen;
use Ayzeo\WP\Modules\Content\ContentModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI visibility query, content generation and post creation. The AJAX
 * handlers live in Modules\Content\ContentModule.
 */
final class Content extends Screen {

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-content';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'AI Content', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Ask AI models about your market and turn the answers into optimised pages.', 'ayzeo-geo-seo' );
	}

	/**
	 * Script.
	 *
	 * @return string
	 */
	public function script() {
		return 'content';
	}

	/**
	 * Vendor scripts.
	 *
	 * @return void
	 */
	public function enqueue() {
		$this->plugin->get( Assets::class )->enqueue_vendor( 'marked' );
	}

	/**
	 * marked must load before content.js.
	 *
	 * @return string[]
	 */
	public function script_deps() {
		return array( 'ayzeo-marked' );
	}

	/**
	 * Header actions.
	 *
	 * @return array
	 */
	public function header_actions() {
		$project = $this->project();
		if ( ! $project->is_connected() ) {
			return array();
		}
		return array(
			array(
				'label'    => __( 'Open on Ayzeo', 'ayzeo-geo-seo' ),
				'href'     => $project->deep_link( 'dashboard' ),
				'external' => true,
			),
		);
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		$project = $this->project();
		$data    = array(
			'connected'      => $project->is_connected(),
			'is_free'        => $project->is_free(),
			'billing_url'    => $project->deep_link( 'billing' ),
			'settings_url'   => Menu::url( 'ayzeo-settings' ),
			'trial_url'      => $project->deep_link( 'trial' ),
			'dashboard_url'  => $project->deep_link( 'dashboard' ),
			'recent_queries' => array(),
			'recent_content' => array(),
			'ai_limit_text'  => $project->limit_summary( 'aiQueriesPerDay', 'aiQueriesUsedToday' ),
			'post_types'     => array(
				'post' => __( 'Post', 'ayzeo-geo-seo' ),
				'page' => __( 'Page', 'ayzeo-geo-seo' ),
			),
		);

		$module = $this->plugin->module( 'content' );
		if ( $data['connected'] && $module instanceof ContentModule ) {
			$data['recent_queries'] = $module->store()->recent_queries( 5 );
			$data['recent_content'] = $module->store()->recent_content_pages( 10 );
		}

		return $data;
	}
}
