<?php
/**
 * Fix preview (modal body).
 *
 * @package AyzeoGeoSeo
 * @var array $data fix (id, label, kind, site_wide, available), preview (title, summary, before, after, advice, links, notes, can_apply, applied, can_revert, kind), context
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$fix_preview = $data['preview'];
$fix         = $data['fix'];
?>
<div class="ayzeo-fix" data-ayzeo-fix-preview data-fix-id="<?php echo esc_attr( $fix['id'] ); ?>" data-kind="<?php echo esc_attr( $fix['kind'] ); ?>">
	<?php if ( ! empty( $fix_preview['applied'] ) ) : ?>
		<p class="ayzeo-notice ayzeo-notice--success"><?php Icons::render( 'check' ); ?> <?php esc_html_e( 'This fix is applied. You can revert it below.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $fix['site_wide'] ) ) : ?>
		<p class="ayzeo-text-muted ayzeo-text-small"><?php esc_html_e( 'Site-wide setting: applies to every page.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $fix_preview['summary'] ) : ?>
		<p class="ayzeo-fix__summary"><?php echo esc_html( $fix_preview['summary'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== (string) $fix_preview['advice'] ) : ?>
		<div class="ayzeo-fix__advice">
			<?php foreach ( preg_split( '/\n\s*\n/', (string) $fix_preview['advice'] ) as $paragraph ) : ?>
				<?php if ( '' !== trim( $paragraph ) ) : ?>
					<p><?php echo esc_html( trim( $paragraph ) ); ?></p>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== (string) $fix_preview['before'] || '' !== (string) $fix_preview['after'] ) : ?>
		<div class="ayzeo-fix__diff">
			<?php if ( '' !== (string) $fix_preview['before'] ) : ?>
				<div class="ayzeo-fix__column">
					<span class="ayzeo-label"><?php esc_html_e( 'Before', 'ayzeo-geo-seo' ); ?></span>
					<pre class="ayzeo-fix__block ayzeo-fix__block--before"><?php echo esc_html( (string) $fix_preview['before'] ); ?></pre>
				</div>
			<?php endif; ?>
			<?php if ( '' !== (string) $fix_preview['after'] ) : ?>
				<div class="ayzeo-fix__column">
					<span class="ayzeo-label"><?php esc_html_e( 'After', 'ayzeo-geo-seo' ); ?></span>
					<pre class="ayzeo-fix__block ayzeo-fix__block--after"><?php echo esc_html( (string) $fix_preview['after'] ); ?></pre>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $fix_preview['notes'] ) ) : ?>
		<ul class="ayzeo-fix__notes">
			<?php foreach ( $fix_preview['notes'] as $note ) : ?>
				<li><?php echo esc_html( $note ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $fix_preview['links'] ) ) : ?>
		<p class="ayzeo-fix__links">
			<?php foreach ( $fix_preview['links'] as $label => $href ) : ?>
				<?php $external = 0 !== strpos( (string) $href, admin_url() ) && 0 !== strpos( (string) $href, home_url() ); ?>
				<a class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" href="<?php echo esc_url( $href ); ?>"<?php echo $external ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $label ); ?> <?php echo $external ? Icons::svg( 'external' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG from Icons. ?></a>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>
</div>
