<?php
/**
 * Site Audit screen body.
 *
 * @package AyzeoGeoSeo
 * @var array $data summary, severity, site_items, site_issues, pages, progress, has_rows, last_run, connected, deep_scan, settings, pins, excludes, next_weekly, cron_disabled, issue_labels, screen
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$summary  = $data['summary'];
$progress = $data['progress'];
$severity = $data['severity'];
$running  = ! empty( $progress['is_running'] );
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
?>
<div class="ayzeo-stack" id="ayzeo-audit" data-ayzeo-audit data-run-id="<?php echo esc_attr( $progress['run_id'] ); ?>" data-running="<?php echo $running ? '1' : '0'; ?>">

	<div class="ayzeo-card" id="ayzeo-audit-summary">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Technical readiness', 'ayzeo-geo-seo' ); ?></h2>
			<div class="ayzeo-actions">
				<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-action="audit-cancel" <?php echo $running ? '' : 'hidden'; ?>><?php esc_html_e( 'Cancel', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="audit-run" <?php disabled( $running ); ?>><?php Icons::render( 'refresh' ); ?> <?php echo $data['has_rows'] ? esc_html__( 'Run again', 'ayzeo-geo-seo' ) : esc_html__( 'Run now', 'ayzeo-geo-seo' ); ?></button>
			</div>
		</div>

		<div class="ayzeo-audit-progress" data-ayzeo-audit-progress <?php echo $running ? '' : 'hidden'; ?>>
			<progress class="ayzeo-audit-progress__bar" value="<?php echo esc_attr( (int) $progress['done'] ); ?>" max="<?php echo esc_attr( max( 1, (int) $progress['total'] ) ); ?>" data-ayzeo-progress-bar></progress>
			<p class="ayzeo-text-muted ayzeo-audit-progress__text"><span class="ayzeo-spinner" aria-hidden="true"></span> <span data-ayzeo-progress-text>
				<?php
				/* translators: 1: pages done, 2: pages total */
				echo esc_html( sprintf( __( '%1$d of %2$d pages scanned. The rest run in the background, you can leave this page.', 'ayzeo-geo-seo' ), (int) $progress['done'], (int) $progress['total'] ) );
				?>
			</span></p>
		</div>

		<?php if ( $data['has_rows'] ) : ?>
			<div class="ayzeo-score-row">
				<?php
				View::partial(
					'score-ring',
					array(
						'score' => $summary['score'],
						'label' => __( 'Site score', 'ayzeo-geo-seo' ),
						'size'  => 'lg',
					)
				);
				?>
				<div class="ayzeo-score-row__body">
					<div class="ayzeo-grid ayzeo-grid--4 ayzeo-audit-kpis">
						<div class="ayzeo-kpi">
							<span class="ayzeo-kpi__label"><?php esc_html_e( 'Pages scanned', 'ayzeo-geo-seo' ); ?></span>
							<span class="ayzeo-kpi__value"><?php echo esc_html( number_format_i18n( (int) $summary['pages'] ) ); ?></span>
							<?php if ( (int) $summary['content_only'] > 0 ) : ?>
								<span class="ayzeo-kpi__foot ayzeo-text-muted">
									<?php
									/* translators: %d: pages analysed in content-only mode */
									echo esc_html( sprintf( _n( '%d in content-only mode', '%d in content-only mode', (int) $summary['content_only'], 'ayzeo-geo-seo' ), (int) $summary['content_only'] ) );
									?>
								</span>
							<?php endif; ?>
						</div>
						<div class="ayzeo-kpi">
							<span class="ayzeo-kpi__label"><?php esc_html_e( 'Page issues', 'ayzeo-geo-seo' ); ?></span>
							<span class="ayzeo-kpi__value"><?php echo esc_html( number_format_i18n( (int) $summary['page_issues'] ) ); ?></span>
							<span class="ayzeo-kpi__foot ayzeo-audit-severities">
								<span class="ayzeo-chip ayzeo-chip--high"><?php echo esc_html( number_format_i18n( (int) $severity['critical'] ) ); ?> <?php esc_html_e( 'critical', 'ayzeo-geo-seo' ); ?></span>
								<span class="ayzeo-chip ayzeo-chip--medium"><?php echo esc_html( number_format_i18n( (int) $severity['important'] ) ); ?> <?php esc_html_e( 'important', 'ayzeo-geo-seo' ); ?></span>
								<span class="ayzeo-chip ayzeo-chip--low"><?php echo esc_html( number_format_i18n( (int) $severity['minor'] ) ); ?> <?php esc_html_e( 'minor', 'ayzeo-geo-seo' ); ?></span>
							</span>
						</div>
						<div class="ayzeo-kpi">
							<span class="ayzeo-kpi__label"><?php esc_html_e( 'Site issues', 'ayzeo-geo-seo' ); ?></span>
							<span class="ayzeo-kpi__value"><?php echo esc_html( number_format_i18n( (int) $data['site_issues'] ) ); ?></span>
							<span class="ayzeo-kpi__foot ayzeo-text-muted"><?php esc_html_e( 'robots, sitemap, https, headers', 'ayzeo-geo-seo' ); ?></span>
						</div>
						<div class="ayzeo-kpi">
							<span class="ayzeo-kpi__label"><?php esc_html_e( 'Last run', 'ayzeo-geo-seo' ); ?></span>
							<span class="ayzeo-kpi__value ayzeo-kpi__value--small"><?php echo esc_html( $data['last_run'] ); ?></span>
							<?php if ( '' !== $data['next_weekly'] ) : ?>
								<span class="ayzeo-kpi__foot ayzeo-text-muted">
									<?php
									/* translators: %s: date and time */
									echo esc_html( sprintf( __( 'Next weekly run %s', 'ayzeo-geo-seo' ), $data['next_weekly'] ) );
									?>
								</span>
							<?php endif; ?>
						</div>
					</div>
					<?php if ( ! empty( $data['issue_labels'] ) ) : ?>
						<p class="ayzeo-text-muted ayzeo-audit-top-issues">
							<?php esc_html_e( 'Most frequent:', 'ayzeo-geo-seo' ); ?>
							<?php foreach ( $data['issue_labels'] as $issue ) : ?>
								<span class="ayzeo-chip ayzeo-chip--<?php echo 'critical' === $issue['severity'] ? 'high' : ( 'important' === $issue['severity'] ? 'medium' : 'low' ); ?>"><?php echo esc_html( $issue['label'] ); ?> <?php echo esc_html( number_format_i18n( (int) $issue['count'] ) ); ?></span>
							<?php endforeach; ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		<?php elseif ( ! $running ) : ?>
			<?php
			View::partial(
				'empty-state',
				array(
					'icon'  => 'shield',
					'title' => __( 'No audit yet', 'ayzeo-geo-seo' ),
					'text'  => __( 'Run now scans your most important pages on this server: titles, meta tags, structured data, headings, images, robots.txt, sitemap, https and security headers. No data leaves your site.', 'ayzeo-geo-seo' ),
				)
			);
			?>
		<?php endif; ?>

		<?php if ( $data['cron_disabled'] ) : ?>
			<p class="ayzeo-notice ayzeo-notice--warning ayzeo-mt-16"><?php esc_html_e( 'DISABLE_WP_CRON is set. After the first five pages the audit continues only when wp-cron.php is called by a system cron.', 'ayzeo-geo-seo' ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $progress['errors'] ) && ! $running ) : ?>
			<p class="ayzeo-notice ayzeo-notice--warning ayzeo-mt-16">
				<?php
				/* translators: %d: number of pages that failed */
				echo esc_html( sprintf( _n( '%d page could not be analysed in the last run.', '%d pages could not be analysed in the last run.', (int) $progress['failed'], 'ayzeo-geo-seo' ), (int) $progress['failed'] ) );
				?>
				<?php if ( in_array( 'stalled', $progress['errors'], true ) ) : ?>
					<?php esc_html_e( 'The run stopped before it finished; WP-Cron may not be running on this site.', 'ayzeo-geo-seo' ); ?>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>

	<div class="ayzeo-grid ayzeo-grid--sidebar">
		<div class="ayzeo-stack">
			<div class="ayzeo-card" id="ayzeo-audit-pages">
				<div class="ayzeo-card__header">
					<h2 class="ayzeo-card__title"><?php esc_html_e( 'Pages', 'ayzeo-geo-seo' ); ?></h2>
					<span class="ayzeo-text-muted"><?php esc_html_e( 'Worst pages first', 'ayzeo-geo-seo' ); ?></span>
				</div>
				<?php if ( $data['has_rows'] ) : ?>
					<div class="ayzeo-table-wrap ayzeo-audit-table-wrap">
						<table class="ayzeo-table ayzeo-audit-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Page', 'ayzeo-geo-seo' ); ?></th>
									<th class="ayzeo-table__num"><?php esc_html_e( 'Score', 'ayzeo-geo-seo' ); ?></th>
									<th><?php esc_html_e( 'Top issues', 'ayzeo-geo-seo' ); ?></th>
									<th><?php esc_html_e( 'Scanned', 'ayzeo-geo-seo' ); ?></th>
									<th class="ayzeo-table__actions"></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $data['pages'] as $page_row ) : ?>
									<tr data-ayzeo-audit-row data-post-id="<?php echo esc_attr( $page_row['post_id'] ); ?>" data-row-id="<?php echo esc_attr( $page_row['id'] ); ?>">
										<td>
											<button type="button" class="ayzeo-audit-table__title ayzeo-link" data-ayzeo-action="audit-report" data-row-id="<?php echo esc_attr( $page_row['id'] ); ?>"><?php echo esc_html( $page_row['title'] ); ?></button>
											<span class="ayzeo-text-muted ayzeo-text-small ayzeo-audit-table__meta">
												<?php echo esc_html( $page_row['type'] ); ?>
												<?php if ( 'content_only' === $page_row['mode'] ) : ?>
													<span class="ayzeo-badge ayzeo-badge--warn" title="<?php esc_attr_e( 'The page could not be fetched; the content was analysed from the database.', 'ayzeo-geo-seo' ); ?>"><?php esc_html_e( 'Content only', 'ayzeo-geo-seo' ); ?></span>
												<?php endif; ?>
											</span>
										</td>
										<td class="ayzeo-table__num" data-ayzeo-cell="score">
											<?php if ( null === $page_row['score'] ) : ?>
												<span class="ayzeo-chip ayzeo-chip--low"><?php esc_html_e( 'n/a', 'ayzeo-geo-seo' ); ?></span>
											<?php else : ?>
												<span class="ayzeo-chip ayzeo-chip--score-<?php echo esc_attr( $page_row['tier'] ); ?>"><?php echo esc_html( $page_row['score'] ); ?>%</span>
											<?php endif; ?>
										</td>
										<td data-ayzeo-cell="issues">
											<?php if ( empty( $page_row['top_issues'] ) ) : ?>
												<span class="ayzeo-text-muted"><?php echo null === $page_row['score'] ? esc_html__( 'Not analysed', 'ayzeo-geo-seo' ) : esc_html__( 'No page issues', 'ayzeo-geo-seo' ); ?></span>
											<?php else : ?>
												<?php foreach ( $page_row['top_issues'] as $issue ) : ?>
													<span class="ayzeo-chip ayzeo-chip--<?php echo 'critical' === $issue['severity'] ? 'high' : ( 'important' === $issue['severity'] ? 'medium' : 'low' ); ?>"><?php echo esc_html( $issue['label'] ); ?></span>
												<?php endforeach; ?>
												<?php if ( $page_row['issues'] > count( $page_row['top_issues'] ) ) : ?>
													<span class="ayzeo-text-muted ayzeo-text-small">
														<?php
														/* translators: %d: further issues */
														echo esc_html( sprintf( __( '+%d more', 'ayzeo-geo-seo' ), (int) $page_row['issues'] - count( $page_row['top_issues'] ) ) );
														?>
													</span>
												<?php endif; ?>
											<?php endif; ?>
										</td>
										<td class="ayzeo-text-muted ayzeo-text-small" data-ayzeo-cell="scanned"><?php echo esc_html( $page_row['scanned_at'] ); ?></td>
										<td class="ayzeo-table__actions">
											<div class="ayzeo-audit-table__actions">
												<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-report" data-row-id="<?php echo esc_attr( $page_row['id'] ); ?>"><?php esc_html_e( 'Report', 'ayzeo-geo-seo' ); ?></button>
												<?php if ( $page_row['can_edit'] || 0 === $page_row['post_id'] ) : ?>
													<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-page" data-post-id="<?php echo esc_attr( $page_row['post_id'] ); ?>" data-url="<?php echo esc_url( $page_row['url'] ); ?>"><?php esc_html_e( 'Rescan', 'ayzeo-geo-seo' ); ?></button>
												<?php endif; ?>
												<?php if ( '' !== $page_row['edit_url'] && $page_row['can_edit'] ) : ?>
													<a class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" href="<?php echo esc_url( $page_row['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'ayzeo-geo-seo' ); ?></a>
												<?php endif; ?>
												<a class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" href="<?php echo esc_url( $page_row['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Open page', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'external' ); ?></a>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php else : ?>
					<p class="ayzeo-text-muted"><?php esc_html_e( 'The pages of the first run appear here: front page, menu pages, cornerstone content, recently updated and most discussed posts, plus Search Console top pages when Ayzeo is connected.', 'ayzeo-geo-seo' ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="ayzeo-stack">
			<div class="ayzeo-card" id="ayzeo-audit-site">
				<div class="ayzeo-card__header">
					<h2 class="ayzeo-card__title"><?php esc_html_e( 'Site checks', 'ayzeo-geo-seo' ); ?></h2>
					<?php if ( $data['has_rows'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--<?php echo (int) $data['site_issues'] > 0 ? 'warn' : 'good'; ?>">
							<?php
							/* translators: %d: failing site checks */
							echo esc_html( sprintf( _n( '%d issue', '%d issues', (int) $data['site_issues'], 'ayzeo-geo-seo' ), (int) $data['site_issues'] ) );
							?>
						</span>
					<?php endif; ?>
				</div>
				<?php if ( empty( $data['site_items'] ) ) : ?>
					<p class="ayzeo-text-muted"><?php esc_html_e( 'robots.txt, sitemap, llms.txt, the AI instructions page, https, security headers and redirects are checked once per run.', 'ayzeo-geo-seo' ); ?></p>
				<?php else : ?>
					<div class="ayzeo-checklist">
						<?php foreach ( $data['site_items'] as $item ) : ?>
							<div class="ayzeo-check ayzeo-check--<?php echo esc_attr( $item['status'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>">
								<span class="ayzeo-check__icon" aria-hidden="true"><?php Icons::render( $icon_for( $item['status'] ) ); ?></span>
								<div class="ayzeo-check__body">
									<div class="ayzeo-check__label"><?php echo esc_html( $item['label'] ); ?>
										<?php if ( '' !== $item['severity_label'] ) : ?>
											<span class="ayzeo-chip ayzeo-chip--<?php echo 'critical' === $item['severity'] ? 'high' : ( 'important' === $item['severity'] ? 'medium' : 'low' ); ?>"><?php echo esc_html( $item['severity_label'] ); ?></span>
										<?php endif; ?>
									</div>
									<?php if ( '' !== $item['evidence'] ) : ?>
										<div class="ayzeo-check__evidence"><?php echo esc_html( $item['evidence'] ); ?></div>
									<?php endif; ?>
									<?php if ( '' !== $item['description'] ) : ?>
										<div class="ayzeo-check__evidence ayzeo-audit-recommendation"><strong><?php echo esc_html( $item['recommendation'] ); ?></strong> <?php echo esc_html( $item['description'] ); ?></div>
									<?php endif; ?>
									<?php if ( ! empty( $item['learn_more'] ) ) : ?>
										<div class="ayzeo-check__evidence"><a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $item['learn_more']['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['learn_more']['label'] ); ?> <?php Icons::render( 'external' ); ?></a></div>
									<?php endif; ?>
								</div>
								<?php if ( ! empty( $item['fix'] ) || ! empty( $item['applied_fix'] ) ) : ?>
									<div class="ayzeo-check__action">
										<?php if ( ! empty( $item['fix'] ) ) : ?>
											<button type="button" class="ayzeo-btn ayzeo-btn--<?php echo 'apply' === $item['fix']['kind'] ? 'secondary' : 'ghost'; ?> ayzeo-btn--sm" data-ayzeo-action="fix-preview" data-fix-id="<?php echo esc_attr( $item['fix']['id'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>" data-post-id="0" data-url="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $item['fix']['label'] ); ?></button>
										<?php endif; ?>
										<?php if ( ! empty( $item['applied_fix'] ) ) : ?>
											<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="fix-preview" data-fix-id="<?php echo esc_attr( $item['applied_fix']['id'] ); ?>" data-check-id="<?php echo esc_attr( $item['id'] ); ?>" data-post-id="0" data-url="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Applied fix', 'ayzeo-geo-seo' ); ?></button>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<form class="ayzeo-card" id="ayzeo-audit-settings" data-ayzeo-audit-settings>
				<div class="ayzeo-card__header">
					<h2 class="ayzeo-card__title"><?php esc_html_e( 'Audit settings', 'ayzeo-geo-seo' ); ?></h2>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-audit-count"><?php esc_html_e( 'Pages per audit', 'ayzeo-geo-seo' ); ?></label>
					<input type="number" id="ayzeo-audit-count" name="audit_page_count" class="ayzeo-input ayzeo-input--short" min="5" max="100" step="1" value="<?php echo esc_attr( $data['settings']['audit_page_count'] ); ?>">
					<p class="ayzeo-help"><?php esc_html_e( '5 to 100. Five pages run immediately, the rest one batch per minute in the background.', 'ayzeo-geo-seo' ); ?></p>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-checkbox"><input type="checkbox" name="weekly_audit" value="1" <?php checked( $data['settings']['weekly_audit'] ); ?>> <?php esc_html_e( 'Run the audit once a week', 'ayzeo-geo-seo' ); ?></label>
					<label class="ayzeo-checkbox"><input type="checkbox" name="audit_broken_links" value="1" <?php checked( $data['settings']['audit_broken_links'] ); ?>> <?php esc_html_e( 'Check internal links of the home page for errors (up to 50 requests per run)', 'ayzeo-geo-seo' ); ?></label>
				</div>

				<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Always audit', 'ayzeo-geo-seo' ); ?></h3>
				<ul class="ayzeo-plain-list ayzeo-audit-reflist" data-ayzeo-reflist="pins">
					<?php foreach ( $data['pins'] as $ref ) : ?>
						<li data-post-id="<?php echo esc_attr( $ref['id'] ); ?>"><a href="<?php echo esc_url( $ref['edit_url'] ); ?>"><?php echo esc_html( $ref['title'] ); ?></a> <button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-ref-remove" data-op="unpin" data-post-id="<?php echo esc_attr( $ref['id'] ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button></li>
					<?php endforeach; ?>
				</ul>
				<div class="ayzeo-input-group">
					<input type="text" class="ayzeo-input" name="pin_ref" placeholder="<?php esc_attr_e( 'Post ID or URL', 'ayzeo-geo-seo' ); ?>">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="audit-ref-add" data-op="pin"><?php esc_html_e( 'Pin', 'ayzeo-geo-seo' ); ?></button>
				</div>

				<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Never audit', 'ayzeo-geo-seo' ); ?></h3>
				<ul class="ayzeo-plain-list ayzeo-audit-reflist" data-ayzeo-reflist="excludes">
					<?php foreach ( $data['excludes'] as $ref ) : ?>
						<li data-post-id="<?php echo esc_attr( $ref['id'] ); ?>"><a href="<?php echo esc_url( $ref['edit_url'] ); ?>"><?php echo esc_html( $ref['title'] ); ?></a> <button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-ref-remove" data-op="include" data-post-id="<?php echo esc_attr( $ref['id'] ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button></li>
					<?php endforeach; ?>
				</ul>
				<div class="ayzeo-input-group">
					<input type="text" class="ayzeo-input" name="exclude_ref" placeholder="<?php esc_attr_e( 'Post ID or URL', 'ayzeo-geo-seo' ); ?>">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="audit-ref-add" data-op="exclude"><?php esc_html_e( 'Exclude', 'ayzeo-geo-seo' ); ?></button>
				</div>

				<div class="ayzeo-actions ayzeo-mt-16">
					<button type="submit" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="audit-settings-save"><?php esc_html_e( 'Save audit settings', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="ayzeo-drawer" id="ayzeo-audit-drawer" hidden>
	<div class="ayzeo-drawer__backdrop" data-ayzeo-close></div>
	<div class="ayzeo-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ayzeo-audit-drawer-title">
		<div class="ayzeo-drawer__header">
			<h2 class="ayzeo-drawer__title" id="ayzeo-audit-drawer-title" data-ayzeo-drawer-title><?php esc_html_e( 'Page report', 'ayzeo-geo-seo' ); ?></h2>
			<button type="button" class="ayzeo-drawer__close ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-close aria-label="<?php esc_attr_e( 'Close', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button>
		</div>
		<div class="ayzeo-drawer__body" data-ayzeo-drawer-body></div>
	</div>
</div>
