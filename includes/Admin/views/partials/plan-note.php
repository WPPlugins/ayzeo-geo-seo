<?php
/**
 * One line that says a feature needs a paid plan, with the plans link.
 *
 * @package AyzeoGeoSeo
 * @var array $data text, href
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<p class="ayzeo-text-muted ayzeo-mt-8"><?php echo esc_html( $data['text'] ); ?> <a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['href'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a></p>
