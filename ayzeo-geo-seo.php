<?php
/**
 * Plugin Name: Ayzeo GEO + SEO
 * Plugin URI: https://ayzeo.com/features/wordpress-plugin
 * Description: Generative Engine Optimisation for WordPress. Local site audit, llms.txt, indexing tools and, with an Ayzeo project, AI visibility and deep scans.
 * Version: 1.2.0
 * Author: Ayzeo
 * Author URI: https://ayzeo.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ayzeo-geo-seo
 * Domain Path: /languages
 * Requires at least: 6.5
 * Tested up to: 7.1
 * Requires PHP: 7.4
 *
 * @package AyzeoGeoSeo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AYZEO_PLUGIN_VERSION', '1.2.0' );
define( 'AYZEO_PLUGIN_FILE', __FILE__ );
define( 'AYZEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AYZEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AYZEO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

if ( ! defined( 'AYZEO_API_BASE_URL' ) ) {
	define( 'AYZEO_API_BASE_URL', 'https://ayzeo.com/api' );
}

require_once AYZEO_PLUGIN_DIR . 'includes/Autoloader.php';
Ayzeo\WP\Autoloader::register();

register_activation_hook( __FILE__, array( 'Ayzeo\\WP\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ayzeo\\WP\\Plugin', 'deactivate' ) );

Ayzeo\WP\Plugin::boot( __FILE__ );
