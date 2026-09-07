<?php
/**
 * Indexing and Crawlers screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data tabs, active, screen
 */

use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

if ( empty( $data['tabs'] ) ) {
	echo '<div class="ayzeo-card">';
	View::partial(
		'empty-state',
		array(
			'icon'  => 'search',
			'title' => __( 'No tools installed yet', 'ayzeo-geo-seo' ),
			'text'  => __( 'IndexNow, the AI crawler helper and the llms.txt editor appear here.', 'ayzeo-geo-seo' ),
		)
	);
	echo '</div>';
	return;
}

$active = $data['tabs'][ $data['active'] ];
?>
<nav class="ayzeo-tabs" aria-label="<?php esc_attr_e( 'Indexing tools', 'ayzeo-geo-seo' ); ?>">
	<?php foreach ( $data['tabs'] as $tab_item ) : ?>
		<a class="ayzeo-tab<?php echo $tab_item['id'] === $data['active'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( $data['screen']->tab_url( $tab_item['id'] ) ); ?>"<?php echo $tab_item['id'] === $data['active'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $tab_item['label'] ); ?></a>
	<?php endforeach; ?>
</nav>
<?php if ( '' !== $active['description'] ) : ?>
	<p class="ayzeo-tabs__desc"><?php echo esc_html( $active['description'] ); ?></p>
<?php endif; ?>
<div class="ayzeo-tab-panel" id="ayzeo-tab-<?php echo esc_attr( $active['id'] ); ?>" data-ayzeo-tab-panel="<?php echo esc_attr( $active['id'] ); ?>">
	<?php call_user_func( $active['render'], $data['screen'] ); ?>
</div>
