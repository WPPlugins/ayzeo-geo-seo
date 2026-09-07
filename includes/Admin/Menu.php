<?php
/**
 * Admin menu.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

use Ayzeo\WP\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the top-level "Ayzeo" menu and one submenu per screen.
 */
final class Menu {

	const PARENT      = 'ayzeo-overview';
	const LEGACY_SLUG = 'ayzeo-dashboard';

	/**
	 * 1.x slugs and where they live now: slug => array( new slug, query args ).
	 *
	 * @var array<string,array>
	 */
	private static $legacy_slugs = array(
		'ayzeo-dashboard' => array( 'ayzeo-overview', array() ),
		'ayzeo-llms-txt'  => array( 'ayzeo-indexing', array( 'tab' => 'llms' ) ),
	);

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Screens keyed by slug.
	 *
	 * @var Screen[]
	 */
	private $screens = array();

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
		add_action( 'init', array( $this, 'register_screens' ) );
		add_action( 'admin_menu', array( $this, 'add_pages' ) );
		add_filter( 'plugin_action_links_' . AYZEO_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Screen instances in menu order.
	 *
	 * @return Screen[]
	 */
	public function screens() {
		if ( empty( $this->screens ) ) {
			$classes = array(
				Screens\Overview::class,
				Screens\Audit::class,
				Screens\Indexing::class,
				Screens\Content::class,
				Screens\Settings::class,
				Screens\Help::class,
			);

			/**
			 * Filters the screen classes in menu order.
			 *
			 * @param string[] $classes Fully qualified class names extending Screen.
			 */
			$classes = apply_filters( 'ayzeo_screens', $classes );

			foreach ( $classes as $class ) {
				if ( ! class_exists( $class ) ) {
					continue;
				}
				$screen = new $class( $this->plugin );
				if ( $screen instanceof Screen ) {
					$this->screens[ $screen->slug() ] = $screen;
				}
			}
		}
		return $this->screens;
	}

	/**
	 * Lets every screen add its AJAX and admin-post hooks.
	 *
	 * @return void
	 */
	public function register_screens() {
		foreach ( $this->screens() as $screen ) {
			$screen->register();
		}
	}

	/**
	 * Returns a screen by slug.
	 *
	 * @param string $slug Slug.
	 * @return Screen|null
	 */
	public function screen( $slug ) {
		$screens = $this->screens();
		return isset( $screens[ $slug ] ) ? $screens[ $slug ] : null;
	}

	/**
	 * Returns the screen for an admin page hook suffix.
	 *
	 * @param string $hook_suffix Hook suffix from admin_enqueue_scripts.
	 * @return Screen|null
	 */
	public function screen_for_hook( $hook_suffix ) {
		foreach ( $this->screens() as $screen ) {
			if ( '' !== $screen->hook_suffix() && $screen->hook_suffix() === $hook_suffix ) {
				return $screen;
			}
		}
		return null;
	}

	/**
	 * Registers menu entries.
	 *
	 * @return void
	 */
	public function add_pages() {
		$this->maybe_redirect_legacy();

		$screens    = $this->screens();
		$overview   = isset( $screens[ self::PARENT ] ) ? $screens[ self::PARENT ] : reset( $screens );
		$capability = Ajax::capability();

		add_menu_page(
			__( 'Ayzeo', 'ayzeo-geo-seo' ),
			__( 'Ayzeo', 'ayzeo-geo-seo' ),
			$capability,
			self::PARENT,
			array( $overview, 'render' ),
			self::icon(),
			30
		);

		foreach ( $screens as $screen ) {
			$hook = add_submenu_page(
				self::PARENT,
				$screen->title(),
				$screen->menu_title(),
				$screen->capability(),
				$screen->slug(),
				array( $screen, 'render' )
			);
			if ( $hook ) {
				$screen->set_hook_suffix( $hook );
			}
		}
	}

	/**
	 * Redirects the 1.x slug "ayzeo-dashboard" to the Overview. Runs inside
	 * admin_menu, which fires before WordPress validates the requested page
	 * and before any output, so old bookmarks keep working.
	 *
	 * @return void
	 */
	private function maybe_redirect_legacy() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing, no state change.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page || ! isset( self::$legacy_slugs[ $page ] ) ) {
			return;
		}
		wp_safe_redirect( self::url( self::$legacy_slugs[ $page ][0], self::$legacy_slugs[ $page ][1] ) );
		exit;
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function plugin_action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url( 'ayzeo-settings' ) ) . '">' . esc_html__( 'Settings', 'ayzeo-geo-seo' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Admin URL of a plugin screen.
	 *
	 * @param string $slug Screen slug.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $slug, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Base64 SVG for the menu. WordPress repaints fill="" values to match the colour scheme.
	 *
	 * @return string
	 */
	public static function icon() {
		// The Ayzeo brand mark, same path as assets/img/favicon.svg. WordPress
		// recolours the admin menu icon, so it must be a single monochrome
		// shape with fill set to the default icon colour.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 260" fill="#a7aaad"><path d="M131.785 239.023C122.309 238.105 112.031 235.516 102.715 231.34C93.3198 227.164 84.7273 222.738 77.0985 217.393C76.5363 217.059 76.1348 216.558 75.4121 215.973C78.0621 211.297 80.6318 206.703 83.3621 202.193C84.0849 200.941 84.0849 200.273 83.2015 199.103C70.1923 181.064 63.1256 160.937 65.1332 138.305C66.9802 117.76 76.5363 101.559 93.8016 90.7854C94.3638 90.4513 94.9259 90.2008 95.8092 89.7832C93.4804 93.2073 91.1516 96.1303 89.2243 99.3038C80.5515 113.752 76.6166 129.453 77.5 146.489C78.5439 166.449 86.494 183.403 98.3789 198.602C104.161 206.035 115.805 215.222 129.778 220.149C144.955 225.41 164.549 227.916 172.098 225.243C154.19 223.991 137.085 216.976 132.428 214.47C110.585 202.862 101.591 180.396 95.8895 155.091C91.2319 134.63 95.2471 115.756 108.337 99.3038C108.497 99.1368 108.658 98.9698 108.818 98.8027H108.979C99.1017 123.941 103.759 145.821 111.308 162.023C113.637 160.102 115.965 158.432 118.053 156.428C127.369 147.742 133.713 137.052 138.451 125.193C139.655 122.187 141.181 119.431 142.305 116.925C136.844 114.169 131.303 111.33 125.763 108.49C130.661 104.732 134.917 101.058 139.494 97.8841C145.999 93.3743 154.592 93.7084 159.329 102.227C160.293 103.981 161.337 105.734 162.301 107.405C162.301 107.572 162.22 107.822 162.14 107.822C151.62 115.005 147.204 125.861 145.517 138.138C143.51 152.753 146.963 166.115 154.752 178.475C157.884 183.403 160.936 186.326 167.601 184.655C180.208 181.482 193.137 179.561 205.906 177.39C212.41 176.221 218.594 174.383 223.813 169.957C229.274 165.364 231.924 159.1 233.048 152.085C233.209 151.166 233.37 150.331 233.53 149.162C232.567 148.995 231.523 148.911 230.559 148.744C221.886 147.659 214.9 139.725 214.739 130.705C214.739 126.864 214.819 123.022 214.739 119.18C214.739 117.677 215.221 117.259 216.586 117.009C221.163 116.174 225.741 115.172 230.88 114.086C229.997 113.668 229.595 113.501 229.194 113.334C211.206 107.238 193.218 101.141 175.31 94.9611C174.427 94.627 173.383 93.8754 172.901 93.0403C170.331 88.8645 167.922 84.5218 165.433 80.3461C164.951 79.5109 164.067 78.6758 163.264 78.3417C151.701 73.832 140.057 69.5727 127.69 67.986C102.234 64.8124 79.5076 70.5749 61.5998 90.8689C52.0437 101.642 46.583 114.587 44.4148 129.118C41.1224 150.749 45.4588 171.21 53.4089 191.086C54.1316 193.007 55.1755 194.761 56.3801 197.099C36.8663 178.058 19.9222 143.984 33.9753 104.983C31.4859 103.145 28.7556 101.475 26.4268 99.4709C13.7388 88.1964 7.47511 73.999 9.2418 56.3775C11.0888 37.7538 27.2298 22.1366 45.0573 21.385C62.965 20.6333 79.9091 33.411 83.3621 53.7885C83.6834 55.5423 83.6031 57.3796 83.7637 59.3005C87.0561 58.4653 90.188 57.6302 93.3198 56.9621C115.564 52.2853 137.005 55.7929 157.964 63.9773C162.14 65.6476 166.236 67.6519 170.251 69.6562C171.295 70.1573 172.178 71.243 172.821 72.3287C175.792 77.1725 178.683 82.0999 181.574 87.1107C182.377 88.447 183.34 89.2821 184.786 89.7832C189.363 91.2865 193.94 92.8732 198.839 94.5435C197.956 90.0337 196.51 86.2756 194.422 82.768C187.355 70.6584 177.157 62.0564 165.192 55.7093C156.84 51.2831 148.167 47.9425 139.013 45.6876C138.37 45.5206 137.647 45.2701 136.764 45.0195C144.714 35.3319 154.431 30.321 166.557 31.2397C182.939 32.4089 195.948 47.1909 195.306 64.2278C195.145 67.4849 196.028 69.4892 198.116 71.5771C203.818 77.4231 208.074 87.2778 208.475 92.5392C208.877 97.8006 211.607 99.6379 215.462 100.807C227.347 104.565 246.539 107.739 250.715 114.754C252.402 117.51 246.138 147.742 244.05 158.265C240.838 174.216 232.165 185.658 217.63 192.172C209.6 195.763 199 200.607 193.78 203.279C188.56 205.952 180.851 222.487 179.646 234.514C159.249 239.023 141.582 239.775 132.107 238.856L131.785 239.023Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
