<?php
/**
 * Overview screen.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin\Screens;

use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Admin\Screen;
use Ayzeo\WP\Modules\Overview\OverviewModule;
use Ayzeo\WP\Modules\Overview\State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Landing screen with three states (not connected, connected, Pro). Modules
 * add cards through the ayzeo_overview_cards action and the Pro GEO section
 * through ayzeo_overview_geo (Modules\Overview).
 */
final class Overview extends Screen {

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return 'ayzeo-overview';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Overview', 'ayzeo-geo-seo' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Your site at a glance: connection, technical readiness, AI visibility and the next steps.', 'ayzeo-geo-seo' );
	}

	/**
	 * Script.
	 *
	 * @return string
	 */
	public function script() {
		return 'overview';
	}

	/**
	 * The Pro section renders a Chart.js trend; the vendored chart handles are
	 * registered in enqueue() before the screen script is registered.
	 *
	 * @return string[]
	 */
	public function script_deps() {
		if ( 'pro' !== $this->state() || ! class_exists( OverviewModule::class ) ) {
			return array();
		}
		return array( OverviewModule::CHART_DEFAULTS_HANDLE );
	}

	/**
	 * Registers the chart vendor handles and enqueues the module stylesheet.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! class_exists( OverviewModule::class ) ) {
			return;
		}
		OverviewModule::register_chart_assets();
		wp_enqueue_style( OverviewModule::STYLE_HANDLE );
	}

	/**
	 * Header actions.
	 *
	 * @return array
	 */
	public function header_actions() {
		$project = $this->project();
		if ( $project->is_connected() ) {
			return array(
				array(
					'label'    => __( 'Open Ayzeo dashboard', 'ayzeo-geo-seo' ),
					'href'     => $project->deep_link( 'dashboard' ),
					'external' => true,
				),
			);
		}
		return array(
			array(
				'label'   => __( 'Connect Ayzeo', 'ayzeo-geo-seo' ),
				'href'    => Menu::url( 'ayzeo-settings' ),
				'primary' => true,
			),
		);
	}

	/**
	 * Screen state (State constants).
	 *
	 * @return string
	 */
	public function state() {
		$project = $this->project();
		if ( ! class_exists( State::class ) ) {
			return $project->is_connected() ? ( $project->knows_plan() && $project->is_pro() ? 'pro' : 'connected' ) : 'disconnected';
		}
		return State::resolve( $project->is_connected(), $project->knows_plan(), $project->is_pro() );
	}

	/**
	 * Template data.
	 *
	 * @return array
	 */
	protected function data() {
		$project = $this->project();
		$state   = $this->state();
		return array(
			'state'           => $state,
			'connected'       => $project->is_connected(),
			'is_pro'          => 'pro' === $state,
			'is_free'         => $project->is_free(),
			'knows_plan'      => $project->knows_plan(),
			'show_upgrade'    => $project->is_connected() && $project->knows_plan() && ! $project->is_pro(),
			'project'         => $project->get(),
			'plan_label'      => $project->plan_label(),
			'deep_links'      => $project->deep_links(),
			'settings_url'    => Menu::url( 'ayzeo-settings' ),
			'content_url'     => Menu::url( 'ayzeo-content' ),
			'audit_url'       => Menu::url( 'ayzeo-audit' ),
			'indexing_url'    => Menu::url( 'ayzeo-indexing' ),
			'ai_page_url'     => Menu::url( 'ayzeo-indexing', array( 'tab' => 'ai-instructions' ) ),
			'has_geo_section' => has_action( 'ayzeo_overview_geo' ),
			'context'         => array(
				'connected' => $project->is_connected(),
				'pro'       => 'pro' === $state,
				'screen'    => $this,
			),
		);
	}
}
