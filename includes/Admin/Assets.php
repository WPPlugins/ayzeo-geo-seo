<?php
/**
 * Admin asset registration.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

use Ayzeo\WP\Api\ErrorMapper;
use Ayzeo\WP\Api\ProjectInfo;
use Ayzeo\WP\Plugin;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the stylesheet, the shared scripts and the per-screen script only on
 * plugin screens (plus the list tables for row actions and columns), and
 * passes configuration through window.ayzeoConfig before the shared script.
 *
 * Handles: ayzeo-admin (CSS), ayzeo-api and ayzeo-ui (shared JS, alias
 * ayzeo-shared), ayzeo-marked (vendor), ayzeo-<name> for assets/js/<name>.js.
 */
final class Assets {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Whether handles were registered in this request.
	 *
	 * @var bool
	 */
	private $registered = false;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Adds hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Registers all handles once.
	 *
	 * @return void
	 */
	public function register_handles() {
		if ( $this->registered ) {
			return;
		}
		$this->registered = true;

		wp_register_style( 'ayzeo-admin', AYZEO_PLUGIN_URL . 'assets/css/ayzeo-admin.css', array( 'dashicons' ), AYZEO_PLUGIN_VERSION );
		wp_register_script( 'ayzeo-marked', AYZEO_PLUGIN_URL . 'assets/js/vendor/marked.min.js', array(), '15.0.12', true );
		wp_register_script( 'ayzeo-api', AYZEO_PLUGIN_URL . 'assets/js/shared/api.js', array( 'wp-i18n' ), AYZEO_PLUGIN_VERSION, true );
		wp_register_script( 'ayzeo-ui', AYZEO_PLUGIN_URL . 'assets/js/shared/ui.js', array( 'ayzeo-api', 'wp-i18n' ), AYZEO_PLUGIN_VERSION, true );
		wp_register_script( 'ayzeo-shared', false, array( 'ayzeo-api', 'ayzeo-ui' ), AYZEO_PLUGIN_VERSION, true );
		wp_set_script_translations( 'ayzeo-api', 'ayzeo-geo-seo', AYZEO_PLUGIN_DIR . 'languages' );
		wp_set_script_translations( 'ayzeo-ui', 'ayzeo-geo-seo', AYZEO_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Enqueues assets for the current admin page.
	 *
	 * @param string $hook_suffix Current page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		$menu    = $this->plugin->get( Menu::class );
		$screen  = $menu->screen_for_hook( $hook_suffix );
		$is_list = 'edit.php' === $hook_suffix;

		/**
		 * Filters whether the plugin assets load on a non-plugin admin page.
		 *
		 * @param bool   $load        Default: only list tables.
		 * @param string $hook_suffix Current page hook.
		 */
		$load_elsewhere = apply_filters( 'ayzeo_load_assets', $is_list, $hook_suffix );

		if ( ! $screen && ! $load_elsewhere ) {
			return;
		}
		if ( ! $screen && ! current_user_can( Ajax::capability() ) ) {
			return;
		}

		$this->register_handles();
		wp_enqueue_style( 'ayzeo-admin' );
		wp_enqueue_script( 'ayzeo-shared' );

		$config = $this->config( $screen, $hook_suffix );

		if ( $screen ) {
			$screen->enqueue();
			$name = $screen->script();
			if ( '' !== $name ) {
				$this->enqueue_screen_script( $name, $screen->script_deps() );
			}
			$config = array_merge( $config, $screen->script_config() );
		}

		if ( $is_list ) {
			$this->enqueue_screen_script( 'list-actions' );
		}

		/**
		 * Fires after the shared assets are enqueued on a plugin page or list table.
		 * Modules enqueue their own scripts here (see Assets::enqueue_screen_script()).
		 *
		 * @param string      $slug   Screen slug or the hook suffix for non-plugin pages.
		 * @param Screen|null $screen Screen instance when on a plugin screen.
		 * @param Assets      $assets This instance.
		 */
		do_action( 'ayzeo_screen_enqueue', $screen ? $screen->slug() : $hook_suffix, $screen, $this );

		/**
		 * Filters the configuration passed to the scripts as window.ayzeoConfig.
		 *
		 * @param array  $config Configuration.
		 * @param string $slug   Screen slug or hook suffix.
		 */
		$config = apply_filters( 'ayzeo_script_config', $config, $screen ? $screen->slug() : $hook_suffix );

		wp_add_inline_script( 'ayzeo-api', 'window.ayzeoConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Enqueues assets/js/<name>.js as handle ayzeo-<name> with the shared scripts as dependency.
	 *
	 * @param string   $name Script base name.
	 * @param string[] $deps Extra dependencies (handles).
	 * @return string Handle.
	 */
	public function enqueue_screen_script( $name, array $deps = array() ) {
		$this->register_handles();
		$name   = sanitize_key( $name );
		$handle = 'ayzeo-' . $name;
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, AYZEO_PLUGIN_URL . 'assets/js/' . $name . '.js', array_merge( array( 'ayzeo-shared' ), $deps ), AYZEO_PLUGIN_VERSION, true );
			wp_set_script_translations( $handle, 'ayzeo-geo-seo', AYZEO_PLUGIN_DIR . 'languages' );
		}
		wp_enqueue_script( $handle );
		return $handle;
	}

	/**
	 * Enqueues a vendored script (marked).
	 *
	 * @param string $name Vendor name: "marked".
	 * @return void
	 */
	public function enqueue_vendor( $name ) {
		$this->register_handles();
		if ( 'marked' === $name ) {
			wp_enqueue_script( 'ayzeo-marked' );
		}
	}

	/**
	 * Base configuration for window.ayzeoConfig.
	 *
	 * @param Screen|null $screen      Current screen.
	 * @param string      $hook_suffix Hook suffix.
	 * @return array
	 */
	private function config( $screen, $hook_suffix ) {
		$project  = $this->plugin->get( ProjectInfo::class );
		$settings = $this->plugin->get( Settings::class );
		$info     = $project->get();
		$screens  = array();
		foreach ( $this->plugin->get( Menu::class )->screens() as $slug => $item ) {
			$screens[ $slug ] = Menu::url( $slug );
		}

		return array(
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'nonce'             => Ajax::nonce(),
			'homeUrl'           => home_url( '/' ),
			'adminUrl'          => admin_url(),
			'pluginUrl'         => AYZEO_PLUGIN_URL,
			'version'           => AYZEO_PLUGIN_VERSION,
			'screen'            => $screen ? $screen->slug() : '',
			'screens'           => $screens,
			'connected'         => $project->is_connected(),
			'isPro'             => $project->is_pro(),
			'knowsPlan'         => $project->knows_plan(),
			// Read by shared/ui.js, which refreshes the stored project info.
			'projectStale'      => $project->needs_refresh(),
			'project'           => array(
				'name'      => $info['name'],
				'domain'    => $info['domain'],
				'plan'      => $info['plan'],
				'planLabel' => $project->plan_label(),
			),
			'deepLinks'         => $project->deep_links(),
			'limits'            => $info['limits'],
			'errors'            => ErrorMapper::all_messages(),
			'refreshIntervalMs' => (int) $settings->get( 'refresh_interval', 5 ) * MINUTE_IN_SECONDS * 1000,
			'poll'              => array(
				'jobIntervalMs'    => 10000,
				'jobMaxIntervalMs' => 30000,
			),
		);
	}
}
