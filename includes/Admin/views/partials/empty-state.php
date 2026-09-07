<?php
/**
 * Empty state.
 *
 * @package AyzeoGeoSeo
 * @var array $data icon, title, text
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-empty">
	<div class="ayzeo-empty__icon" aria-hidden="true"><?php Icons::render( ! empty( $data['icon'] ) ? $data['icon'] : 'info' ); ?></div>
	<p class="ayzeo-empty__title"><?php echo esc_html( $data['title'] ); ?></p>
	<?php if ( ! empty( $data['text'] ) ) : ?>
		<p class="ayzeo-empty__text"><?php echo esc_html( $data['text'] ); ?></p>
	<?php endif; ?>
</div>
