<?php
/**
 * Site Audit screen shell.
 *
 * @package AyzeoGeoSeo
 * @var array $data installed, screen
 */

use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

if ( $data['installed'] ) {
	/**
	 * Renders the Site Audit screen body.
	 *
	 * @param \Ayzeo\WP\Admin\Screen $screen The Audit screen.
	 */
	do_action( 'ayzeo_audit_screen', $data['screen'] );
	return;
}
?>
<div class="ayzeo-card">
	<?php
	View::partial(
		'empty-state',
		array(
			'icon'  => 'shield',
			'title' => __( 'Site Audit is being installed', 'ayzeo-geo-seo' ),
			'text'  => __( 'The local audit of your most important pages ships with the next plugin update. Nothing to configure yet.', 'ayzeo-geo-seo' ),
		)
	);
	?>
</div>
