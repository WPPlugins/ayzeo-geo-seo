<?php
/**
 * Technical score card (Overview): latest deep scan, async "Run new scan".
 *
 * @package AyzeoGeoSeo
 * @var array $data latest, recent, home, link, pending_job, limits, free, billing_url
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$latest  = $data['latest'];
$pending = ! empty( $data['pending_job'] ) ? $data['pending_job'] : null;
$score   = $latest && '' !== (string) $latest['score_percent'] ? (int) $latest['score_percent'] : null;
$limits  = isset( $data['limits'] ) && is_array( $data['limits'] ) ? $data['limits'] : array();
$per_day = isset( $limits['perDay'] ) && is_numeric( $limits['perDay'] ) ? (int) $limits['perDay'] : null;
$used    = isset( $limits['usedToday'] ) && is_numeric( $limits['usedToday'] ) ? (int) $limits['usedToday'] : null;
?>
<div class="ayzeo-card" id="ayzeo-technical-score" data-ayzeo-card="technical-score" data-ayzeo-scan-url="<?php echo esc_url( $data['home'] ); ?>"<?php echo $pending ? ' data-ayzeo-job-id="' . esc_attr( $pending['id'] ) . '"' : ''; ?>>
	<div class="ayzeo-card__header">
		<h2 class="ayzeo-card__title"><?php esc_html_e( 'Technical score', 'ayzeo-geo-seo' ); ?></h2>
		<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'All analyses', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
	</div>
	<div class="ayzeo-score-row">
		<?php
		View::partial(
			'score-ring',
			array(
				'score' => $score,
				'label' => __( 'Technical readiness', 'ayzeo-geo-seo' ),
			)
		);
		?>
		<div class="ayzeo-score-row__body">
			<?php if ( $latest ) : ?>
				<p class="ayzeo-score-row__lead">
					<?php
					/* translators: %s: analysed URL */
					printf( esc_html__( 'Latest deep scan of %s', 'ayzeo-geo-seo' ), '<code>' . esc_html( $latest['url'] ) . '</code>' );
					?>
				</p>
				<p class="ayzeo-text-muted">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $latest['created_at'] ) ) ); ?>
					<span class="ayzeo-badge ayzeo-badge--<?php echo 'completed' === $latest['status'] ? 'good' : 'neutral'; ?>"><?php echo esc_html( ucfirst( $latest['status'] ) ); ?></span>
				</p>
				<div class="ayzeo-actions">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="view-analysis" data-analysis-id="<?php echo esc_attr( $latest['ayzeo_id'] ); ?>"><?php esc_html_e( 'View results', 'ayzeo-geo-seo' ); ?></button>
					<?php if ( ! $data['free'] ) : ?>
						<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="scan-home" data-url="<?php echo esc_url( $data['home'] ); ?>"<?php echo $pending ? ' disabled' : ''; ?>><?php esc_html_e( 'Run new scan', 'ayzeo-geo-seo' ); ?></button>
					<?php endif; ?>
					<?php if ( ! empty( $latest['iframe_url'] ) ) : ?>
						<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $latest['iframe_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open on Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<p class="ayzeo-score-row__lead"><?php esc_html_e( 'No deep scan stored yet.', 'ayzeo-geo-seo' ); ?></p>
				<p class="ayzeo-text-muted"><?php esc_html_e( 'A deep scan checks SEO basics, structured data, AI readiness and performance of your home page on Ayzeo and suggests fixes. It runs in the background and takes one to a few minutes.', 'ayzeo-geo-seo' ); ?></p>
				<?php if ( ! $data['free'] ) : ?>
					<div class="ayzeo-actions">
						<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="scan-home" data-url="<?php echo esc_url( $data['home'] ); ?>"<?php echo $pending ? ' disabled' : ''; ?>><?php esc_html_e( 'Scan home page', 'ayzeo-geo-seo' ); ?></button>
					</div>
				<?php endif; ?>
			<?php endif; ?>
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
			<p class="ayzeo-progress ayzeo-text-muted" role="status" data-ayzeo-scan-progress<?php echo $pending ? '' : ' hidden'; ?>><span class="ayzeo-spinner" aria-hidden="true"></span> <span data-ayzeo-scan-status><?php esc_html_e( 'Scan in progress on Ayzeo. You can leave this page; the result is stored when it finishes.', 'ayzeo-geo-seo' ); ?></span></p>
			<?php if ( null !== $per_day && ! $data['free'] ) : ?>
				<p class="ayzeo-text-muted ayzeo-text-small ayzeo-mt-8">
					<?php
					/* translators: 1: scans used today, 2: daily scan limit */
					echo esc_html( sprintf( __( '%1$s of %2$s deep scans used today.', 'ayzeo-geo-seo' ), number_format_i18n( null === $used ? 0 : $used ), number_format_i18n( $per_day ) ) );
					?>
				</p>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( count( $data['recent'] ) > 1 ) : ?>
		<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Recent deep scans', 'ayzeo-geo-seo' ); ?></h3>
		<div class="ayzeo-table-wrap">
			<table class="ayzeo-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'URL', 'ayzeo-geo-seo' ); ?></th>
						<th class="ayzeo-table__num"><?php esc_html_e( 'Score', 'ayzeo-geo-seo' ); ?></th>
						<th><?php esc_html_e( 'Date', 'ayzeo-geo-seo' ); ?></th>
						<th class="ayzeo-table__actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ayzeo-geo-seo' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['recent'] as $row ) : ?>
						<?php $row_score = (int) $row['score_percent']; ?>
						<tr>
							<td class="ayzeo-table__truncate" title="<?php echo esc_attr( $row['url'] ); ?>"><?php echo esc_html( $row['url'] ); ?></td>
							<td class="ayzeo-table__num"><span class="ayzeo-chip ayzeo-chip--score-<?php echo $row_score >= 80 ? 'good' : ( $row_score >= 60 ? 'mid' : 'low' ); ?>"><?php echo esc_html( $row_score ); ?>%</span></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['created_at'] ) ) ); ?></td>
							<td class="ayzeo-table__actions">
								<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="view-analysis" data-analysis-id="<?php echo esc_attr( $row['ayzeo_id'] ); ?>"><?php esc_html_e( 'Results', 'ayzeo-geo-seo' ); ?></button>
								<?php if ( ! empty( $row['iframe_url'] ) ) : ?>
									<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $row['iframe_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
