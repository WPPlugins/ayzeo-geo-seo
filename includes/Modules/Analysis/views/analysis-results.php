<?php
/**
 * Deep scan results: score, grouped checks with evidence, performance,
 * recommendations and the suggested snippets. Rendered inside the results
 * drawer and reused by the Site Audit page report.
 *
 * @package AyzeoGeoSeo
 * @var array $data see Modules\Analysis\Results::build() plus post_id
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$status_icons     = array(
	'pass' => 'check',
	'fail' => 'fail',
	'warn' => 'warn',
	'info' => 'info',
);
$analysis_post_id = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
?>
<div class="ayzeo-analysis" data-analysis-id="<?php echo esc_attr( $data['id'] ); ?>" data-analysis-url="<?php echo esc_url( $data['url'] ); ?>" data-post-id="<?php echo esc_attr( $analysis_post_id ); ?>">
	<div class="ayzeo-analysis__summary">
		<?php
		View::partial(
			'score-ring',
			array(
				'score' => $data['score'],
				'label' => __( 'Technical readiness', 'ayzeo-geo-seo' ),
				'size'  => 'sm',
			)
		);
		?>
		<div class="ayzeo-analysis__meta">
			<p class="ayzeo-analysis__url"><a href="<?php echo esc_url( $data['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $data['url'] ); ?></a></p>
			<p class="ayzeo-text-muted ayzeo-text-small">
				<?php if ( '' !== $data['created_at'] ) : ?>
					<?php echo esc_html( $data['created_at'] ); ?>
				<?php endif; ?>
				<?php if ( '' !== $data['status'] ) : ?>
					<span class="ayzeo-badge ayzeo-badge--<?php echo 'completed' === $data['status'] ? 'good' : 'neutral'; ?>"><?php echo esc_html( ucfirst( $data['status'] ) ); ?></span>
				<?php endif; ?>
			</p>
			<div class="ayzeo-analysis__counts">
				<?php if ( $data['counts']['total'] > 0 ) : ?>
					<span class="ayzeo-chip ayzeo-chip--score-good">
						<?php
						/* translators: %s: number of passed checks */
						echo esc_html( sprintf( __( '%s passed', 'ayzeo-geo-seo' ), number_format_i18n( $data['counts']['pass'] ) ) );
						?>
					</span>
					<span class="ayzeo-chip ayzeo-chip--<?php echo $data['counts']['fail'] > 0 ? 'high' : 'low'; ?>">
						<?php
						/* translators: %s: number of failed checks */
						echo esc_html( sprintf( __( '%s to fix', 'ayzeo-geo-seo' ), number_format_i18n( $data['counts']['fail'] ) ) );
						?>
					</span>
				<?php endif; ?>
				<?php if ( '' !== $data['dashboard_url'] ) : ?>
					<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['dashboard_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View on Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<figure class="ayzeo-analysis__screenshot" data-ayzeo-screenshot="<?php echo esc_attr( $data['id'] ); ?>" hidden>
		<img src="" alt="<?php esc_attr_e( 'Screenshot of the scanned page', 'ayzeo-geo-seo' ); ?>" loading="lazy" decoding="async">
	</figure>

	<?php if ( empty( $data['groups'] ) && empty( $data['performance'] ) ) : ?>
		<?php
		View::partial(
			'empty-state',
			array(
				'icon'  => 'search',
				'title' => __( 'No check results in this scan', 'ayzeo-geo-seo' ),
				'text'  => __( 'The scan finished without check details. Open it on Ayzeo for the full report.', 'ayzeo-geo-seo' ),
			)
		);
		?>
	<?php endif; ?>

	<?php foreach ( $data['groups'] as $group ) : ?>
		<section class="ayzeo-analysis__group">
			<div class="ayzeo-analysis__group-head">
				<h3 class="ayzeo-card__subtitle"><?php echo esc_html( $group['label'] ); ?></h3>
				<span class="ayzeo-badge ayzeo-badge--<?php echo $group['pass'] === $group['total'] ? 'good' : 'neutral'; ?>">
					<?php
					/* translators: 1: passed checks, 2: total checks */
					echo esc_html( sprintf( __( '%1$s of %2$s passed', 'ayzeo-geo-seo' ), number_format_i18n( $group['pass'] ), number_format_i18n( $group['total'] ) ) );
					?>
				</span>
			</div>
			<div class="ayzeo-analysis__checks">
				<?php foreach ( $group['checks'] as $check ) : ?>
					<div class="ayzeo-check ayzeo-check--<?php echo esc_attr( $check['status'] ); ?>" data-check="<?php echo esc_attr( $check['key'] ); ?>">
						<span class="ayzeo-check__icon" aria-hidden="true"><?php Icons::render( isset( $status_icons[ $check['status'] ] ) ? $status_icons[ $check['status'] ] : 'info' ); ?></span>
						<div class="ayzeo-check__body">
							<div class="ayzeo-check__label"><?php echo esc_html( $check['label'] ); ?> <span class="screen-reader-text"><?php echo 'pass' === $check['status'] ? esc_html__( 'passed', 'ayzeo-geo-seo' ) : ( 'warn' === $check['status'] ? esc_html__( 'partly passed', 'ayzeo-geo-seo' ) : esc_html__( 'failed', 'ayzeo-geo-seo' ) ); ?></span></div>
							<?php if ( '' !== $check['evidence'] ) : ?>
								<div class="ayzeo-check__evidence"><?php echo esc_html( $check['evidence'] ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>

	<?php if ( ! empty( $data['performance'] ) ) : ?>
		<section class="ayzeo-analysis__group">
			<div class="ayzeo-analysis__group-head">
				<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Performance', 'ayzeo-geo-seo' ); ?></h3>
			</div>
			<div class="ayzeo-analysis__perf">
				<?php foreach ( $data['performance'] as $metric ) : ?>
					<div class="ayzeo-analysis__perf-item ayzeo-analysis__perf-item--<?php echo esc_attr( $metric['status'] ); ?>">
						<span class="ayzeo-analysis__perf-label"><?php echo esc_html( $metric['label'] ); ?></span>
						<span class="ayzeo-analysis__perf-value"><?php echo esc_html( $metric['value'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $data['recommendations'] ) ) : ?>
		<section class="ayzeo-analysis__group">
			<div class="ayzeo-analysis__group-head">
				<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Ayzeo recommends', 'ayzeo-geo-seo' ); ?></h3>
			</div>
			<div class="ayzeo-analysis__recos">
				<?php foreach ( $data['recommendations'] as $reco ) : ?>
					<div class="ayzeo-reco">
						<?php if ( '' !== $reco['category'] ) : ?>
							<span class="ayzeo-badge"><?php echo esc_html( $reco['category'] ); ?></span>
						<?php endif; ?>
						<div class="ayzeo-reco__title"><?php echo esc_html( $reco['title'] ); ?></div>
						<?php if ( '' !== $reco['description'] ) : ?>
							<p class="ayzeo-text-muted"><?php echo esc_html( $reco['description'] ); ?></p>
						<?php endif; ?>
						<?php if ( ! empty( $reco['suggestions'] ) ) : ?>
							<ul class="ayzeo-reco__list">
								<?php foreach ( $reco['suggestions'] as $suggestion ) : ?>
									<li><?php echo esc_html( $suggestion ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $data['snippets'] ) ) : ?>
		<section class="ayzeo-analysis__group">
			<div class="ayzeo-analysis__group-head">
				<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Suggested fixes', 'ayzeo-geo-seo' ); ?></h3>
			</div>
			<?php foreach ( $data['snippets'] as $snippet ) : ?>
				<div class="ayzeo-snippet" data-snippet-key="<?php echo esc_attr( $snippet['key'] ); ?>">
					<div class="ayzeo-snippet__head">
						<span class="ayzeo-snippet__label"><?php echo esc_html( $snippet['label'] ); ?></span>
						<span class="ayzeo-snippet__actions">
							<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="copy-snippet" data-snippet="<?php echo esc_attr( $snippet['key'] ); ?>"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy', 'ayzeo-geo-seo' ); ?></button>
							<?php if ( $data['can_apply'] ) : ?>
								<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="apply-snippet" data-snippet="<?php echo esc_attr( $snippet['key'] ); ?>" data-fix-id="<?php echo esc_attr( $snippet['fix_id'] ); ?>"><?php esc_html_e( 'Apply', 'ayzeo-geo-seo' ); ?></button>
							<?php endif; ?>
						</span>
					</div>
					<pre class="ayzeo-code-block" data-ayzeo-snippet="<?php echo esc_attr( $snippet['key'] ); ?>"><?php echo esc_html( $snippet['code'] ); ?></pre>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
</div>
