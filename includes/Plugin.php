<?php
/**
 * Plugin container.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton container: boots modules, owns shared services and wires the
 * WordPress lifecycle hooks.
 */
final class Plugin {

	/**
	 * Option that stores the last installed plugin version.
	 */
	const OPTION_VERSION = 'ayzeo_plugin_version';

	/**
	 * Single cron event that refreshes the stored project info after an upgrade.
	 */
	const CRON_REFRESH_PROJECT = 'ayzeo_refresh_project_info';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Main plugin file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Module instances keyed by id.
	 *
	 * @var Module[]
	 */
	private $modules = array();

	/**
	 * Lazily built shared services keyed by class name.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * Boots the plugin once.
	 *
	 * @param string $file Main plugin file.
	 * @return Plugin
	 */
	public static function boot( $file ) {
		if ( null === self::$instance ) {
			self::$instance = new self( $file );
			self::$instance->run();
		}
		return self::$instance;
	}

	/**
	 * Returns the booted instance.
	 *
	 * @return Plugin|null
	 */
	public static function instance() {
		return self::$instance;
	}

	/**
	 * Activation hook target.
	 *
	 * @return void
	 */
	public static function activate() {
		$plugin = self::$instance;
		if ( null === $plugin ) {
			return;
		}
		Upgrade::run( $plugin, true );
		foreach ( $plugin->modules() as $module ) {
			$module->activate();
		}
		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook target.
	 *
	 * @return void
	 */
	public static function deactivate() {
		$plugin = self::$instance;
		if ( null === $plugin ) {
			return;
		}
		foreach ( $plugin->modules() as $module ) {
			foreach ( array_keys( $module->cron_events() ) as $hook ) {
				wp_clear_scheduled_hook( $hook );
			}
			$module->deactivate();
		}
		flush_rewrite_rules();
	}

	/**
	 * Constructor.
	 *
	 * @param string $file Main plugin file.
	 */
	private function __construct( $file ) {
		$this->file = $file;
	}

	/**
	 * Module classes shipped with the plugin: the core list plus every
	 * includes/Modules/<Name>/<Name>Module.php found on disk (class
	 * Ayzeo\WP\Modules\<Name>\<Name>Module), so adding a module needs no
	 * edit here. The ayzeo_modules filter runs on top of this list.
	 *
	 * @return string[]
	 */
	private function default_modules() {
		$classes = array(
			Modules\Analysis\AnalysisModule::class,
			Modules\Content\ContentModule::class,
			Modules\Llms\LlmsModule::class,
		);

		$directories = glob( AYZEO_PLUGIN_DIR . 'includes/Modules/*', GLOB_ONLYDIR );
		foreach ( (array) $directories as $directory ) {
			$name = basename( $directory );
			if ( preg_match( '/^[A-Z][A-Za-z0-9]*$/', $name ) && is_readable( $directory . '/' . $name . 'Module.php' ) ) {
				$classes[] = 'Ayzeo\\WP\\Modules\\' . $name . '\\' . $name . 'Module';
			}
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Registers modules and lifecycle hooks.
	 *
	 * @return void
	 */
	private function run() {
		/**
		 * Filters the list of module classes the plugin boots (array of fully
		 * qualified class names extending Ayzeo\WP\Module). Modules inside the
		 * plugin are discovered by file name (see default_modules()); this
		 * filter runs when the plugin file loads, so mu-plugins and
		 * wp-config.php can add or remove classes, regular plugins cannot.
		 *
		 * @param string[] $classes Fully qualified class names extending Ayzeo\WP\Module.
		 */
		$classes = apply_filters( 'ayzeo_modules', $this->default_modules() );
		foreach ( $classes as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$module = new $class( $this );
			if ( $module instanceof Module ) {
				$this->modules[ $module->id() ] = $module;
			}
		}

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'on_init' ) );
		add_action( 'admin_init', array( $this, 'on_admin_init' ) );
		add_action( self::CRON_REFRESH_PROJECT, array( $this, 'refresh_project_info' ) );

		foreach ( $this->modules as $module ) {
			$module->register();
		}

		if ( is_admin() ) {
			$this->get( Admin\Menu::class )->register();
			$this->get( Admin\Assets::class )->register();
			$this->get( Admin\Notices::class )->register();
			Admin\ListColumns::boot();
		}
	}

	/**
	 * Loads translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'ayzeo-geo-seo', false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}

	/**
	 * Fires the plugin init action.
	 *
	 * @return void
	 */
	public function on_init() {
		/**
		 * Fires after the plugin has booted, on WordPress init.
		 *
		 * @param Plugin $plugin Plugin container.
		 */
		do_action( 'ayzeo_init', $this );
	}

	/**
	 * Runs the upgrade routine when the stored version differs.
	 *
	 * @return void
	 */
	public function on_admin_init() {
		if ( get_option( self::OPTION_VERSION ) !== AYZEO_PLUGIN_VERSION ) {
			Upgrade::run( $this );
		}
		Upgrade::ensure_tables( $this );
	}

	/**
	 * Cron target: refreshes the stored project information when a token exists.
	 *
	 * @return void
	 */
	public function refresh_project_info() {
		$client = $this->get( Api\Client::class );
		if ( $client->has_token() ) {
			$client->refresh_project_info();
		}
	}

	/**
	 * Returns a shared service, building it on first use.
	 *
	 * @param string $class Fully qualified class name.
	 * @return object
	 */
	public function get( $class ) {
		if ( ! isset( $this->services[ $class ] ) ) {
			$this->services[ $class ] = $this->make( $class );
		}
		return $this->services[ $class ];
	}

	/**
	 * Builds a service with its dependencies.
	 *
	 * @param string $class Fully qualified class name.
	 * @return object
	 */
	private function make( $class ) {
		switch ( $class ) {
			case Api\Client::class:
				return new Api\Client(
					$this->get( Api\Cache::class ),
					$this->get( Api\RequestBudget::class ),
					$this->get( Api\ProjectInfo::class )
				);
			case Admin\Menu::class:
			case Admin\Assets::class:
				return new $class( $this );
			default:
				return new $class();
		}
	}

	/**
	 * Returns a module by id.
	 *
	 * @param string $id Module id.
	 * @return Module|null
	 */
	public function module( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}

	/**
	 * Returns all modules.
	 *
	 * @return Module[]
	 */
	public function modules() {
		return $this->modules;
	}

	/**
	 * Main plugin file path.
	 *
	 * @return string
	 */
	public function file() {
		return $this->file;
	}
}
