<?php
/**
 * Site Audit card on the Overview.
 *
 * @package AyzeoGeoSeo
 * @var array $data summary, severity, site_issues, last_run, running, audit_url
 */

use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$summary = $data['summary'];
$has_run = (int) $summary['pages'] > 0;
?>
<div class="ayzeo-card" id="ayzeo-audit-card" data-ayzeo-card="audit">
	<div class="ayzeo-card__header">
		<h2 class="ayzeo-card__title"><?php esc_html_e( 'Site Audit', 'ayzeo-geo-seo' ); ?></h2>
		<a class="ayzeo-link" href="<?php echo esc_url( $data['audit_url'] ); ?>"><?php esc_html_e( 'Open Site Audit', 'ayzeo-geo-seo' ); ?></a>
	</div>
	<div class="ayzeo-score-row">
		<?php
		View::partial(
			'score-ring',
			array(
				'score' => $has_run ? $summary['score'] : null,
				'label' => __( 'Site score', 'ayzeo-geo-seo' ),
			)
		);
		?>
		<div class="ayzeo-score-row__body">
			<?php if ( $has_run ) : ?>
				<p class="ayzeo-score-row__lead">
					<?php
					/* translators: 1: pages scanned, 2: page issues, 3: site issues */
					echo esc_html( sprintf( __( '%1$d pages scanned, %2$d page issues, %3$d site issues.', 'ayzeo-geo-seo' ), (int) $summary['pages'], (int) $summary['page_issues'], (int) $data['site_issues'] ) );
					?>
				</p>
				<p class="ayzeo-audit-severities">
					<span class="ayzeo-chip ayzeo-chip--high"><?php echo esc_html( number_format_i18n( (int) $data['severity']['critical'] ) ); ?> <?php esc_html_e( 'critical', 'ayzeo-geo-seo' ); ?></span>
					<span class="ayzeo-chip ayzeo-chip--medium"><?php echo esc_html( number_format_i18n( (int) $data['severity']['important'] ) ); ?> <?php esc_html_e( 'important', 'ayzeo-geo-seo' ); ?></span>
					<span class="ayzeo-chip ayzeo-chip--low"><?php echo esc_html( number_format_i18n( (int) $data['severity']['minor'] ) ); ?> <?php esc_html_e( 'minor', 'ayzeo-geo-seo' ); ?></span>
				</p>
				<p class="ayzeo-text-muted">
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Last run %s', 'ayzeo-geo-seo' ), $data['last_run'] ) );
					?>
					<?php if ( $data['running'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--accent"><?php esc_html_e( 'Running', 'ayzeo-geo-seo' ); ?></span>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<p class="ayzeo-score-row__lead"><?php esc_html_e( 'No local audit yet.', 'ayzeo-geo-seo' ); ?></p>
				<p class="ayzeo-text-muted"><?php esc_html_e( 'The audit checks your most important pages on this server: meta tags, structured data, headings, images, robots.txt, sitemap, https and security headers.', 'ayzeo-geo-seo' ); ?></p>
				<div class="ayzeo-actions">
					<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['audit_url'] ); ?>"><?php esc_html_e( 'Run the Site Audit', 'ayzeo-geo-seo' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
