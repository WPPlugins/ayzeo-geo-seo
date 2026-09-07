<?php
/**
 * Dashboard widget rows: site score and, for Pro, the four KPIs. Rows use
 * the shared widget markup (label plus value) of the IndexNow widget.
 *
 * @package AyzeoGeoSeo
 * @var array $data site_score, connected, pro, knows_plan, kpis, placeholder, kpi_labels, overview_url, audit_url, settings_url, billing_url
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$site_score = $data['site_score'];
$score      = $site_score && null !== $site_score['score'] ? (int) $site_score['score'] : null;
?>
<div class="ayzeo-widget__row">
	<span class="ayzeo-widget__label"><?php echo esc_html( $site_score ? $site_score['label'] : __( 'Site score', 'ayzeo-geo-seo' ) ); ?></span>
	<span class="ayzeo-widget__value">
		<?php if ( null !== $score ) : ?>
			<span class="ayzeo-chip ayzeo-chip--score-<?php echo $score >= 80 ? 'good' : ( $score >= 60 ? 'mid' : 'low' ); ?>"><?php echo esc_html( number_format_i18n( $score ) ); ?>%</span>
		<?php else : ?>
			<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Not audited yet', 'ayzeo-geo-seo' ); ?></span>
		<?php endif; ?>
		<span class="ayzeo-widget__meta"><?php echo esc_html( $site_score ? $site_score['meta'] : __( 'Run the Site Audit to score your key pages.', 'ayzeo-geo-seo' ) ); ?></span>
		<a href="<?php echo esc_url( $site_score ? $site_score['url'] : $data['audit_url'] ); ?>"><?php echo $site_score ? esc_html__( 'Details', 'ayzeo-geo-seo' ) : esc_html__( 'Site Audit', 'ayzeo-geo-seo' ); ?></a>
	</span>
</div>
<?php if ( ! $data['connected'] ) : ?>
	<div class="ayzeo-widget__row">
		<span class="ayzeo-widget__label"><?php esc_html_e( 'AI visibility', 'ayzeo-geo-seo' ); ?></span>
		<span class="ayzeo-widget__value">
			<span class="ayzeo-widget__meta"><?php esc_html_e( 'Connect your Ayzeo project to see how AI assistants mention and cite your site.', 'ayzeo-geo-seo' ); ?></span>
			<a href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Connect', 'ayzeo-geo-seo' ); ?></a>
		</span>
	</div>
<?php elseif ( $data['pro'] ) : ?>
	<?php foreach ( $data['kpi_labels'] as $kpi_key => $kpi_label ) : ?>
		<?php
		$tile = null;
		if ( is_array( $data['kpis'] ) ) {
			foreach ( $data['kpis'] as $candidate ) {
				if ( $candidate['key'] === $kpi_key ) {
					$tile = $candidate;
				}
			}
		}
		?>
		<div class="ayzeo-widget__row" data-ayzeo-widget-kpi="<?php echo esc_attr( $kpi_key ); ?>"<?php echo $data['placeholder'] ? ' data-ayzeo-placeholder="1"' : ''; ?>>
			<span class="ayzeo-widget__label"><?php echo esc_html( $kpi_label ); ?></span>
			<span class="ayzeo-widget__value">
				<span class="ayzeo-widget__kpi-value<?php echo $tile && $tile['empty'] ? ' is-empty' : ''; ?>" data-ayzeo-widget-kpi-value>
					<?php if ( $tile ) : ?>
						<?php echo esc_html( $tile['display'] . $tile['unit'] ); ?>
					<?php else : ?>
						<span class="ayzeo-skeleton ayzeo-skeleton--text ayzeo-widget__skeleton"></span>
					<?php endif; ?>
				</span>
				<span class="ayzeo-widget__kpi-delta<?php echo $tile && $tile['delta'] ? ' ayzeo-widget__kpi-delta--' . esc_attr( $tile['delta']['tone'] ) : ''; ?>" data-ayzeo-widget-kpi-delta<?php echo $tile && $tile['delta'] ? ' title="' . esc_attr( $tile['delta']['label'] ) . '"' : ' hidden'; ?>>
					<?php if ( $tile && $tile['delta'] ) : ?>
						<?php echo esc_html( $tile['delta']['display'] ); ?>
					<?php endif; ?>
				</span>
			</span>
		</div>
	<?php endforeach; ?>
<?php else : ?>
	<div class="ayzeo-widget__row">
		<span class="ayzeo-widget__label"><?php esc_html_e( 'AI visibility', 'ayzeo-geo-seo' ); ?></span>
		<span class="ayzeo-widget__value">
			<span class="ayzeo-widget__meta"><?php echo $data['knows_plan'] ? esc_html__( 'Visibility share, mention and citation rates need the Pro plan.', 'ayzeo-geo-seo' ) : esc_html__( 'See your latest deep scan on the Overview.', 'ayzeo-geo-seo' ); ?></span>
			<?php if ( $data['knows_plan'] ) : ?>
				<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['billing_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $data['overview_url'] ); ?>"><?php esc_html_e( 'Overview', 'ayzeo-geo-seo' ); ?></a>
			<?php endif; ?>
		</span>
	</div>
<?php endif; ?>
