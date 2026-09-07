<?php
/**
 * Deep scan results drawer (printed once per screen in the admin footer).
 *
 * @package AyzeoGeoSeo
 * @var array $data unused
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-wrap ayzeo-layer">
	<div class="ayzeo-drawer ayzeo-analysis-drawer" id="ayzeo-analysis-drawer" hidden>
		<div class="ayzeo-drawer__backdrop" data-ayzeo-close></div>
		<div class="ayzeo-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ayzeo-analysis-drawer-title">
			<div class="ayzeo-drawer__header">
				<div class="ayzeo-drawer__heading">
					<h2 class="ayzeo-drawer__title" id="ayzeo-analysis-drawer-title" data-ayzeo-analysis-title><?php esc_html_e( 'Deep scan results', 'ayzeo-geo-seo' ); ?></h2>
					<p class="ayzeo-drawer__subtitle" data-ayzeo-analysis-subtitle></p>
				</div>
				<button type="button" class="ayzeo-drawer__close" data-ayzeo-close aria-label="<?php esc_attr_e( 'Close', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button>
			</div>
			<div class="ayzeo-drawer__body" data-ayzeo-analysis-body>
				<div class="ayzeo-skeleton ayzeo-skeleton--title"></div>
				<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
				<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
				<div class="ayzeo-skeleton ayzeo-skeleton--block"></div>
			</div>
		</div>
	</div>
</div>
