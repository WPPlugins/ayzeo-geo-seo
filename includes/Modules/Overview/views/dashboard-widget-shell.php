<?php
/**
 * Fallback Dashboard widget body (only when no other Ayzeo widget exists):
 * the shared rows list plus the Overview footer link, same markup as the
 * IndexNow module's widget.
 *
 * @package AyzeoGeoSeo
 * @var array $data overview_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-wrap ayzeo-widget">
	<div class="ayzeo-widget__rows">
		<?php
		/**
		 * Renders the rows of the Ayzeo Dashboard widget. Modules echo
		 * <div class="ayzeo-widget__row"> elements with a __label and a __value.
		 *
		 * @param array $context overview_url.
		 */
		do_action( 'ayzeo_dashboard_widget_rows', array( 'overview_url' => $data['overview_url'] ) );
		?>
	</div>
	<p class="ayzeo-widget__footer"><a href="<?php echo esc_url( $data['overview_url'] ); ?>"><?php esc_html_e( 'Open the Ayzeo overview', 'ayzeo-geo-seo' ); ?></a></p>
</div>
