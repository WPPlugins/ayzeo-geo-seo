<?php
/**
 * Page report (drawer body).
 *
 * @package AyzeoGeoSeo
 * @var array $data report (Report::build()), deep_scan, connected, free, billing_url, scanned
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$report   = $data['report'];
$icon_for = static function ( $status ) {
	switch ( $status ) {
		case 'pass':
			return 'check';
		case 'fail':
			return 'fail';
		case 'warn':
			return 'warn';
		default:
			return 'info';
	}
};
$chip_for = static function ( $severity ) {
	return 'critical' === $severity ? 'high' : ( 'important' === $severity ? 'medium' : 'low' );
};
?>
<div class="ayzeo-audit-report" data-ayzeo-audit-report data-post-id="<?php echo esc_attr( $report['post_id'] ); ?>" data-row-id="<?php echo esc_attr( $report['id'] ); ?>" data-url="<?php echo esc_url( $report['url'] ); ?>">
	<div class="ayzeo-audit-report__head">
		<?php if ( null === $report['score'] ) : ?>
			<span class="ayzeo-chip ayzeo-chip--low ayzeo-audit-report__score"><?php esc_html_e( 'n/a', 'ayzeo-geo-seo' ); ?></span>
		<?php else : ?>
			<span class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( $report['tier'] ); ?> ayzeo-audit-report__score"><?php echo esc_html( $report['score'] ); ?>%</span>
		<?php endif; ?>
		<div class="ayzeo-audit-report__meta">
			<a class="ayzeo-link ayzeo-link--external ayzeo-audit-report__url" href="<?php echo esc_url( $report['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $report['url'] ); ?> <?php Icons::render( 'external' ); ?></a>
			<span class="ayzeo-text-muted ayzeo-text-small">
				<?php echo esc_html( $data['scanned'] ); ?>
				<?php if ( null !== $report['http_status'] ) : ?>
					&middot; HTTP <?php echo esc_html( $report['http_status'] ); ?>
				<?php endif; ?>
				<?php if ( $report['duration_ms'] > 0 ) : ?>
					&middot; <?php echo esc_html( number_format_i18n( (int) $report['duration_ms'] ) ); ?> ms
				<?php endif; ?>
				<?php if ( null !== $report['word_count'] ) : ?>
					&middot;
					<?php
					/* translators: %s: number of words */
					echo esc_html( sprintf( __( '%s words', 'ayzeo-geo-seo' ), number_format_i18n( (int) $report['word_count'] ) ) );
					?>
				<?php endif; ?>
				<?php if ( null !== $report['extras']['internalLinks'] ) : ?>
					&middot;
					<?php
					/* translators: 1: internal links, 2: outbound links */
					echo esc_html( sprintf( __( '%1$d internal, %2$d outbound links', 'ayzeo-geo-seo' ), (int) $report['extras']['internalLinks'], (int) $report['extras']['outboundLinks'] ) );
					?>
				<?php endif; ?>
			</span>
		</div>
	</div>

	<div class="ayzeo-actions ayzeo-audit-report__actions">
		<?php if ( $report['post_id'] > 0 || '' !== $report['url'] ) : ?>
			<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="audit-page" data-post-id="<?php echo esc_attr( $report['post_id'] ); ?>" data-url="<?php echo esc_url( $report['url'] ); ?>"><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Rescan', 'ayzeo-geo-seo' ); ?></button>
		<?php endif; ?>
		<?php if ( '' !== $report['edit_url'] ) : ?>
			<a class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" href="<?php echo esc_url( $report['edit_url'] ); ?>"><?php esc_html_e( 'Edit page', 'ayzeo-geo-seo' ); ?></a>
		<?php endif; ?>
		<?php if ( $data['deep_scan'] ) : ?>
			<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-deep-scan" data-post-id="<?php echo esc_attr( $report['post_id'] ); ?>" data-url="<?php echo esc_url( $report['url'] ); ?>"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Deep scan with AI checks', 'ayzeo-geo-seo' ); ?></button>
		<?php endif; ?>
	</div>

	<?php if ( 'content_only' === $report['mode'] ) : ?>
		<p class="ayzeo-notice ayzeo-notice--warning">
			<?php echo esc_html( $report['reason_text'] ); ?>
			<?php
			/* translators: 1: checks computed, 2: checks in total */
			echo esc_html( sprintf( __( 'Scored on %1$d of %2$d page checks.', 'ayzeo-geo-seo' ), (int) $report['computed'], (int) $report['total_checks'] ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( $report['truncated'] ) : ?>
		<p class="ayzeo-notice ayzeo-notice--warning"><?php esc_html_e( 'The HTML of this page exceeds 3 MB and was cut off before parsing. Checks on the end of the document may be incomplete.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
	<?php if ( $report['reduced'] ) : ?>
		<p class="ayzeo-notice ayzeo-notice--info"><?php esc_html_e( 'The PHP DOM extension is missing on this server, so the page was parsed in reduced mode. Results may miss some tags.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $report['extras']['noindex'] ) ) : ?>
		<p class="ayzeo-notice ayzeo-notice--info"><?php esc_html_e( 'This page is set to noindex. Search engines and most AI crawlers will not index it.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $report['groups'] as $group ) : ?>
		<section class="ayzeo-audit-group">
			<h3 class="ayzeo-card__subtitle ayzeo-audit-group__title">
				<?php echo esc_html( $group['label'] ); ?>
				<span class="ayzeo-badge ayzeo-badge--<?php echo $group['failed'] > 0 ? 'warn' : 'good'; ?>">
					<?php
					/* translators: %d: failing checks in the group */
					echo esc_html( sprintf( _n( '%d issue', '%d issues', (int) $group['failed'], 'ayzeo-geo-seo' ), (int) $group['failed'] ) );
					?>
				</span>
			</h3>
			<div class="ayzeo-checklist">
				<?php foreach ( $group['checks'] as $item ) : ?>
					<div class="ayzeo-check ayzeo-check--<?php echo esc_attr( $item['status'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>">
						<span class="ayzeo-check__icon" aria-hidden="true"><?php Icons::render( $icon_for( $item['status'] ) ); ?></span>
						<div class="ayzeo-check__body">
							<div class="ayzeo-check__label">
								<?php echo esc_html( $item['label'] ); ?>
								<?php if ( '' !== $item['severity_label'] ) : ?>
									<span class="ayzeo-chip ayzeo-chip--<?php echo esc_attr( $chip_for( $item['severity'] ) ); ?>"><?php echo esc_html( $item['severity_label'] ); ?></span>
								<?php endif; ?>
								<?php if ( $item['site'] ) : ?>
									<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Site', 'ayzeo-geo-seo' ); ?></span>
								<?php endif; ?>
								<?php if ( $item['platform'] ) : ?>
									<span class="ayzeo-badge ayzeo-badge--accent"><?php esc_html_e( 'Ayzeo', 'ayzeo-geo-seo' ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( '' !== $item['evidence'] ) : ?>
								<div class="ayzeo-check__evidence"><?php echo esc_html( $item['evidence'] ); ?></div>
							<?php endif; ?>
							<?php if ( 'na' === $item['status'] && '' === $item['evidence'] ) : ?>
								<div class="ayzeo-check__evidence"><?php esc_html_e( 'Not applicable to this page.', 'ayzeo-geo-seo' ); ?></div>
							<?php endif; ?>
							<?php if ( '' !== $item['recommendation'] && 'na' !== $item['status'] ) : ?>
								<div class="ayzeo-check__evidence ayzeo-audit-recommendation"><strong><?php echo esc_html( $item['recommendation'] ); ?></strong> <?php echo esc_html( $item['description'] ); ?></div>
							<?php endif; ?>
							<?php if ( ! empty( $item['learn_more'] ) ) : ?>
								<div class="ayzeo-check__evidence"><a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $item['learn_more']['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['learn_more']['label'] ); ?> <?php Icons::render( 'external' ); ?></a></div>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $item['fix'] ) || ! empty( $item['applied_fix'] ) ) : ?>
							<div class="ayzeo-check__action">
								<?php if ( ! empty( $item['fix'] ) ) : ?>
									<button type="button" class="ayzeo-btn ayzeo-btn--<?php echo 'apply' === $item['fix']['kind'] ? 'secondary' : 'ghost'; ?> ayzeo-btn--sm" data-ayzeo-action="fix-preview" data-fix-id="<?php echo esc_attr( $item['fix']['id'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>" data-post-id="<?php echo esc_attr( $report['post_id'] ); ?>" data-url="<?php echo esc_url( $report['url'] ); ?>"><?php echo esc_html( $item['fix']['label'] ); ?></button>
								<?php endif; ?>
								<?php if ( ! empty( $item['applied_fix'] ) ) : ?>
									<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="fix-preview" data-fix-id="<?php echo esc_attr( $item['applied_fix']['id'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>" data-post-id="<?php echo esc_attr( $report['post_id'] ); ?>" data-url="<?php echo esc_url( $report['url'] ); ?>"><?php esc_html_e( 'Applied fix', 'ayzeo-geo-seo' ); ?></button>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>

	<?php if ( ! empty( $report['platform'] ) ) : ?>
		<section class="ayzeo-audit-group ayzeo-audit-platform">
			<h3 class="ayzeo-card__subtitle ayzeo-audit-group__title">
				<?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Ayzeo says', 'ayzeo-geo-seo' ); ?>
				<?php if ( null !== $report['platform']['score'] ) : ?>
					<span class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( \Ayzeo\WP\Modules\Audit\Report::tier( $report['platform']['score'] ) ); ?>"><?php echo esc_html( $report['platform']['score'] ); ?>%</span>
				<?php endif; ?>
			</h3>
			<p class="ayzeo-text-muted ayzeo-text-small">
				<?php
				/* translators: %s: date */
				echo esc_html( sprintf( __( 'Platform deep scan of this URL from %s. The AI checks above marked "Ayzeo" come from it.', 'ayzeo-geo-seo' ), $report['platform']['created_at'] ) );
				?>
				<?php if ( '' !== $report['platform']['iframe_url'] ) : ?>
					<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $report['platform']['iframe_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full report', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( ! empty( $report['platform']['recommendations'] ) ) : ?>
				<div class="ayzeo-audit-recommendations">
					<?php foreach ( $report['platform']['recommendations'] as $rec ) : ?>
						<details class="ayzeo-audit-rec">
							<summary class="ayzeo-audit-rec__summary"><span class="ayzeo-badge ayzeo-badge--neutral"><?php echo esc_html( $rec['category'] ); ?></span> <?php echo esc_html( $rec['title'] ); ?></summary>
							<p><?php echo esc_html( $rec['description'] ); ?></p>
							<?php if ( ! empty( $rec['suggestions'] ) ) : ?>
								<ul class="ayzeo-list-bulleted">
									<?php foreach ( $rec['suggestions'] as $suggestion ) : ?>
										<li><?php echo esc_html( $suggestion ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $report['platform']['snippets']['metaTags'] || $report['platform']['snippets']['jsonLd'] || $report['platform']['snippets']['llmsTxt'] ) : ?>
				<p class="ayzeo-text-muted ayzeo-text-small"><?php esc_html_e( 'Ayzeo generated ready-made snippets for this page. Use the fix buttons above to preview and apply them.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>
		</section>
	<?php elseif ( $data['connected'] ) : ?>
		<section class="ayzeo-audit-group ayzeo-audit-platform">
			<h3 class="ayzeo-card__subtitle ayzeo-audit-group__title"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Ayzeo says', 'ayzeo-geo-seo' ); ?></h3>
			<p class="ayzeo-text-muted ayzeo-text-small"><?php esc_html_e( 'No platform scan of this URL is stored yet. A deep scan adds the AI content checks, Core Web Vitals and generated snippets to this report.', 'ayzeo-geo-seo' ); ?></p>
			<?php
			if ( $data['free'] ) {
				View::partial(
					'plan-note',
					array(
						'text' => __( 'Deep scans need a paid plan or the free trial.', 'ayzeo-geo-seo' ),
						'href' => $data['billing_url'],
					)
				);
			}
			?>
		</section>
	<?php endif; ?>

	<?php if ( count( $report['history'] ) > 1 ) : ?>
		<section class="ayzeo-audit-group">
			<h3 class="ayzeo-card__subtitle ayzeo-audit-group__title"><?php esc_html_e( 'History', 'ayzeo-geo-seo' ); ?></h3>
			<ul class="ayzeo-plain-list ayzeo-audit-history">
				<?php foreach ( $report['history'] as $entry ) : ?>
					<li>
						<?php if ( null === $entry['score'] ) : ?>
							<span class="ayzeo-chip ayzeo-chip--low"><?php esc_html_e( 'n/a', 'ayzeo-geo-seo' ); ?></span>
						<?php else : ?>
							<span class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( \Ayzeo\WP\Modules\Audit\Report::tier( $entry['score'] ) ); ?>"><?php echo esc_html( $entry['score'] ); ?>%</span>
						<?php endif; ?>
						<span class="ayzeo-text-muted ayzeo-text-small">
							<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $entry['scanned_at'] . ' UTC' ) ) ); ?>
							&middot;
							<?php
							/* translators: %d: issues */
							echo esc_html( sprintf( _n( '%d issue', '%d issues', (int) $entry['issues_count'], 'ayzeo-geo-seo' ), (int) $entry['issues_count'] ) );
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
</div>
