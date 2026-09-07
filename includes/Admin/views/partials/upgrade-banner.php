<?php
/**
 * Upgrade banner.
 *
 * @package AyzeoGeoSeo
 * @var array $data title, text, href, label
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-upgrade">
	<div class="ayzeo-upgrade__icon" aria-hidden="true"><?php Icons::render( 'bolt' ); ?></div>
	<div class="ayzeo-upgrade__body">
		<h2 class="ayzeo-upgrade__title"><?php echo esc_html( $data['title'] ); ?></h2>
		<p class="ayzeo-upgrade__text"><?php echo esc_html( $data['text'] ); ?></p>
	</div>
	<div class="ayzeo-upgrade__actions">
		<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['href'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $data['label'] ); ?> <?php Icons::render( 'external' ); ?></a>
	</div>
</div>
