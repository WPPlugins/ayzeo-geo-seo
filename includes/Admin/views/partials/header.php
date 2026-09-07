<?php
/**
 * Page header: logo, title, connection pill, actions.
 *
 * @package AyzeoGeoSeo
 * @var array $data title, description, actions, connected, domain, plan_label, is_pro
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-header">
	<div class="ayzeo-header__brand">
		<img class="ayzeo-header__logo" src="<?php echo esc_url( AYZEO_PLUGIN_URL . 'assets/img/favicon.svg' ); ?>" alt="" width="36" height="36">
		<div>
			<h1 class="ayzeo-header__title"><?php echo esc_html( $data['title'] ); ?></h1>
			<?php if ( '' !== $data['description'] ) : ?>
				<p class="ayzeo-header__desc"><?php echo esc_html( $data['description'] ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<div class="ayzeo-header__meta">
		<?php if ( $data['connected'] ) : ?>
			<span class="ayzeo-pill ayzeo-pill--on" title="<?php esc_attr_e( 'Connected to your Ayzeo project', 'ayzeo-geo-seo' ); ?>">
				<span class="ayzeo-pill__dot" aria-hidden="true"></span>
				<?php echo esc_html( $data['domain'] ); ?>
				<span class="ayzeo-pill__plan"><?php echo esc_html( $data['plan_label'] ); ?></span>
			</span>
		<?php else : ?>
			<span class="ayzeo-pill ayzeo-pill--off">
				<span class="ayzeo-pill__dot" aria-hidden="true"></span>
				<?php esc_html_e( 'Not connected', 'ayzeo-geo-seo' ); ?>
			</span>
		<?php endif; ?>
		<?php if ( ! empty( $data['actions'] ) ) : ?>
			<div class="ayzeo-header__actions">
				<?php foreach ( $data['actions'] as $header_action ) : ?>
					<?php
					$btn_classes = 'ayzeo-btn ' . ( ! empty( $header_action['primary'] ) ? 'ayzeo-btn--primary' : 'ayzeo-btn--secondary' );
					$external = ! empty( $header_action['external'] );
					?>
					<?php if ( ! empty( $header_action['action'] ) ) : ?>
						<button type="button" class="<?php echo esc_attr( $btn_classes ); ?>" data-ayzeo-action="<?php echo esc_attr( $header_action['action'] ); ?>"<?php echo ! empty( $header_action['id'] ) ? ' id="' . esc_attr( $header_action['id'] ) . '"' : ''; ?>><?php echo esc_html( $header_action['label'] ); ?></button>
					<?php else : ?>
						<a class="<?php echo esc_attr( $btn_classes ); ?>" href="<?php echo esc_url( $header_action['href'] ); ?>"<?php echo $external ? ' target="_blank" rel="noopener noreferrer"' : ''; ?><?php echo ! empty( $header_action['id'] ) ? ' id="' . esc_attr( $header_action['id'] ) . '"' : ''; ?>><?php echo esc_html( $header_action['label'] ); ?>
						<?php
						if ( $external ) :
							?>
							<?php Icons::render( 'external' ); ?><?php endif; ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
