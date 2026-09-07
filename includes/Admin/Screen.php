<?php
/**
 * Base class for admin screens.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

use Ayzeo\WP\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A screen is one submenu entry. render() prints the shared page header and
 * the template includes/Admin/views/<slug>.php with $data from data().
 * Per-screen assets come from script() (assets/js/<name>.js) and enqueue().
 */
abstract class Screen {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Page slug, e.g. "ayzeo-settings".
	 *
	 * @return string
	 */
	abstract public function slug();

	/**
	 * Page title, translated.
	 *
	 * @return string
	 */
	abstract public function title();

	/**
	 * Menu label, defaults to the title.
	 *
	 * @return string
	 */
	public function menu_title() {
		return $this->title();
	}

	/**
	 * One-line description under the title.
	 *
	 * @return string
	 */
	public function description() {
		return '';
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function capability() {
		return Ajax::capability();
	}

	/**
	 * Nonce action for a form on this screen.
	 *
	 * @param string $action Optional action suffix.
	 * @return string
	 */
	public function nonce_action( $action = '' ) {
		return 'ayzeo_' . $this->slug() . ( '' !== $action ? '_' . $action : '' );
	}

	/**
	 * Adds hooks that must exist outside the screen request (AJAX and
	 * admin-post handlers). Runs on init in every admin context.
	 *
	 * @return void
	 */
	public function register() {}

	/**
	 * Base name of the per-screen script in assets/js, empty for none.
	 *
	 * @return string
	 */
	public function script() {
		return '';
	}

	/**
	 * Extra script handles the per-screen script depends on, e.g. array( 'ayzeo-marked' ).
	 *
	 * @return string[]
	 */
	public function script_deps() {
		return array();
	}

	/**
	 * Extra keys merged into window.ayzeoConfig on this screen.
	 *
	 * @return array
	 */
	public function script_config() {
		return array();
	}

	/**
	 * Enqueues additional assets (vendor scripts, extra styles).
	 *
	 * @return void
	 */
	public function enqueue() {}

	/**
	 * Header buttons: list of array( label, href, primary?, external?, id?, icon? ).
	 *
	 * @return array
	 */
	public function header_actions() {
		return array();
	}

	/**
	 * Data for the template.
	 *
	 * @return array
	 */
	protected function data() {
		return array();
	}

	/**
	 * Prints the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ayzeo-geo-seo' ), 403 );
		}

		$project = $this->project();
		$data    = $this->data();

		echo '<div class="wrap ayzeo-wrap" data-ayzeo-screen="' . esc_attr( $this->slug() ) . '">';
		View::partial(
			'header',
			array(
				'title'       => $this->title(),
				'description' => $this->description(),
				'actions'     => $this->header_actions(),
				'connected'   => $project->is_connected(),
				'domain'      => $project->domain(),
				'plan_label'  => $project->plan_label(),
				'is_pro'      => $project->is_pro(),
			)
		);
		echo '<hr class="wp-header-end">';
		View::render( $this->slug(), $data );
		echo '</div>';
	}

	/**
	 * Stores the hook suffix.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function set_hook_suffix( $hook_suffix ) {
		$this->hook_suffix = (string) $hook_suffix;
	}

	/**
	 * Hook suffix.
	 *
	 * @return string
	 */
	public function hook_suffix() {
		return $this->hook_suffix;
	}

	/**
	 * URL of this screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public function url( array $args = array() ) {
		return Menu::url( $this->slug(), $args );
	}

	/**
	 * Project info shortcut.
	 *
	 * @return \Ayzeo\WP\Api\ProjectInfo
	 */
	protected function project() {
		return $this->plugin->get( \Ayzeo\WP\Api\ProjectInfo::class );
	}

	/**
	 * API client shortcut.
	 *
	 * @return \Ayzeo\WP\Api\Client
	 */
	protected function api() {
		return $this->plugin->get( \Ayzeo\WP\Api\Client::class );
	}

	/**
	 * Settings shortcut.
	 *
	 * @return \Ayzeo\WP\Settings
	 */
	protected function settings() {
		return $this->plugin->get( \Ayzeo\WP\Settings::class );
	}
}
