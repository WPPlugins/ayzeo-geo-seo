<?php
/**
 * "Ayzeo" list table cell.
 *
 * @package AyzeoGeoSeo
 * @var array $data post_id, latest (id, score, issues_count, scanned_at, mode) or null, tier, can_run
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$latest = $data['latest'];
?>
<span class="ayzeo-audit-cell" data-ayzeo-audit-cell data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>">
	<?php if ( $latest ) : ?>
		<button type="button" class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( $data['tier'] ); ?> ayzeo-audit-cell__chip" data-ayzeo-action="audit-report" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>" data-row-id="<?php echo esc_attr( $latest['id'] ); ?>" title="<?php esc_attr_e( 'Open the audit report', 'ayzeo-geo-seo' ); ?>">
			<?php echo null === $latest['score'] ? esc_html__( 'n/a', 'ayzeo-geo-seo' ) : esc_html( $latest['score'] ) . '%'; ?>
		</button>
		<span class="ayzeo-text-muted">
			<?php
			/* translators: %d: issues */
			echo esc_html( sprintf( _n( '%d issue', '%d issues', (int) $latest['issues_count'], 'ayzeo-geo-seo' ), (int) $latest['issues_count'] ) );
			?>
		</span>
	<?php else : ?>
		<span class="ayzeo-text-muted"><?php esc_html_e( 'Not audited', 'ayzeo-geo-seo' ); ?></span>
		<?php if ( $data['can_run'] ) : ?>
			<a href="#" class="ayzeo-link ayzeo-audit-link" data-ayzeo-action="audit-page" data-post-id="<?php echo esc_attr( $data['post_id'] ); ?>"><?php esc_html_e( 'Audit', 'ayzeo-geo-seo' ); ?></a>
		<?php endif; ?>
	<?php endif; ?>
</span>
