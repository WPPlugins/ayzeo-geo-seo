<?php
/**
 * Classic meta box on the edit screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data post_id, published, row, summary, pinned, excluded, audit_url
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$summary = $data['summary'];
?>
<div class="ayzeo-wrap ayzeo-audit-metabox" data-ayzeo-audit-metabox data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>">
	<?php if ( ! $data['published'] ) : ?>
		<p class="ayzeo-text-muted"><?php esc_html_e( 'Publish the page to audit it.', 'ayzeo-geo-seo' ); ?></p>
	<?php elseif ( ! $summary ) : ?>
		<p class="ayzeo-text-muted" data-ayzeo-metabox-summary><?php esc_html_e( 'Not audited yet.', 'ayzeo-geo-seo' ); ?></p>
	<?php else : ?>
		<div class="ayzeo-audit-metabox__summary" data-ayzeo-metabox-summary>
			<div class="ayzeo-audit-metabox__score">
				<?php if ( null === $summary['score'] ) : ?>
					<span class="ayzeo-chip ayzeo-chip--low"><?php esc_html_e( 'n/a', 'ayzeo-geo-seo' ); ?></span>
				<?php else : ?>
					<span class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( $summary['tier'] ); ?>"><?php echo esc_html( $summary['score'] ); ?>%</span>
				<?php endif; ?>
				<span class="ayzeo-text-muted ayzeo-text-small">
					<?php
					/* translators: %d: issues */
					echo esc_html( sprintf( _n( '%d issue', '%d issues', (int) $summary['issues'], 'ayzeo-geo-seo' ), (int) $summary['issues'] ) );
					?>
					&middot; <?php echo esc_html( $summary['scanned_at'] ); ?>
				</span>
			</div>
			<?php if ( 'content_only' === $summary['mode'] ) : ?>
				<p class="ayzeo-text-muted ayzeo-text-small"><?php esc_html_e( 'Content-only mode: the page could not be fetched by the server.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $summary['top_issues'] ) ) : ?>
				<ul class="ayzeo-plain-list ayzeo-audit-metabox__issues">
					<?php foreach ( $summary['top_issues'] as $issue ) : ?>
						<li><span class="ayzeo-chip ayzeo-chip--<?php echo 'critical' === $issue['severity'] ? 'high' : ( 'important' === $issue['severity'] ? 'medium' : 'low' ); ?>"><?php echo esc_html( $issue['label'] ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $data['published'] ) : ?>
		<div class="ayzeo-actions ayzeo-mt-8">
			<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="audit-page" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>"><?php Icons::render( 'refresh' ); ?> <?php echo $summary ? esc_html__( 'Rescan', 'ayzeo-geo-seo' ) : esc_html__( 'Audit now', 'ayzeo-geo-seo' ); ?></button>
			<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-report" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>" <?php echo $summary ? '' : 'hidden'; ?>><?php esc_html_e( 'Report', 'ayzeo-geo-seo' ); ?></button>
		</div>
	<?php endif; ?>

	<div class="ayzeo-audit-metabox__flags ayzeo-mt-8">
		<label class="ayzeo-checkbox"><input type="checkbox" data-ayzeo-action="audit-flag" data-flag="pin" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>" <?php checked( $data['pinned'] ); ?>> <?php esc_html_e( 'Always include in the audit', 'ayzeo-geo-seo' ); ?></label>
		<label class="ayzeo-checkbox"><input type="checkbox" data-ayzeo-action="audit-flag" data-flag="exclude" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>" <?php checked( $data['excluded'] ); ?>> <?php esc_html_e( 'Never audit this page', 'ayzeo-geo-seo' ); ?></label>
	</div>
	<p class="ayzeo-text-small ayzeo-mt-8"><a class="ayzeo-link" href="<?php echo esc_url( $data['audit_url'] ); ?>"><?php esc_html_e( 'Open Site Audit', 'ayzeo-geo-seo' ); ?></a></p>
</div>
