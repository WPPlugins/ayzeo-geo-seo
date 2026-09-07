<?php
/**
 * Pro GEO section of the Overview: KPI tiles, sentiment, trend chart,
 * top competitors and the prompt snapshot. Server renders the frame with
 * skeletons; assets/js/overview.js fills it from the AJAX proxies.
 *
 * @package AyzeoGeoSeo
 * @var array $data ranges, default_range, deep_links, prompt_count, kpis
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$links = $data['deep_links'];
?>
<section class="ayzeo-geo" id="ayzeo-geo" data-ayzeo-geo data-range="<?php echo esc_attr( $data['default_range'] ); ?>" aria-busy="true">
	<div class="ayzeo-geo__head">
		<div class="ayzeo-geo__heading">
			<h2 class="ayzeo-geo__title"><?php esc_html_e( 'GEO overview', 'ayzeo-geo-seo' ); ?></h2>
			<p class="ayzeo-geo__meta ayzeo-text-muted"><span data-ayzeo-geo-window><?php esc_html_e( 'Loading the latest numbers from Ayzeo.', 'ayzeo-geo-seo' ); ?></span> <span data-ayzeo-geo-updated></span></p>
		</div>
		<div class="ayzeo-geo__controls">
			<div class="ayzeo-geo__ranges" role="group" aria-label="<?php esc_attr_e( 'Time range', 'ayzeo-geo-seo' ); ?>">
				<?php foreach ( $data['ranges'] as $range_key => $range_label ) : ?>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm<?php echo $range_key === $data['default_range'] ? ' is-active' : ''; ?>" data-ayzeo-range="<?php echo esc_attr( $range_key ); ?>" aria-pressed="<?php echo $range_key === $data['default_range'] ? 'true' : 'false'; ?>"><?php echo esc_html( $range_label ); ?></button>
				<?php endforeach; ?>
			</div>
			<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="geo-refresh" aria-label="<?php esc_attr_e( 'Refresh', 'ayzeo-geo-seo' ); ?>" title="<?php esc_attr_e( 'Refresh', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'refresh' ); ?></button>
			<a class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" href="<?php echo esc_url( $links['citationAnalytics'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full analysis on Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
		</div>
	</div>

	<div class="ayzeo-notice ayzeo-notice--error" data-ayzeo-geo-error role="alert" hidden></div>

	<div data-ayzeo-geo-upgrade hidden>
		<?php
		View::partial(
			'upgrade-banner',
			array(
				'title' => __( 'GEO Overview needs the Pro plan', 'ayzeo-geo-seo' ),
				'text'  => __( 'Ayzeo reports that this project is no longer on a Pro plan. Upgrade to keep AI visibility, mention and citation rates, competitor ranking and prompt tracking in WordPress.', 'ayzeo-geo-seo' ),
				'href'  => $links['billing'],
				'label' => __( 'See plans', 'ayzeo-geo-seo' ),
			)
		);
		?>
	</div>

	<div class="ayzeo-geo__body" data-ayzeo-geo-body>
		<p class="ayzeo-notice ayzeo-notice--info ayzeo-geo__basis" data-ayzeo-geo-basis hidden></p>
		<div class="ayzeo-geo__kpis">
			<?php foreach ( $data['kpis'] as $kpi_key => $kpi_label ) : ?>
				<div class="ayzeo-kpi" data-ayzeo-kpi="<?php echo esc_attr( $kpi_key ); ?>">
					<span class="ayzeo-kpi__label"><?php echo esc_html( $kpi_label ); ?></span>
					<div class="ayzeo-kpi__value" data-ayzeo-kpi-value><span class="ayzeo-skeleton ayzeo-skeleton--title"></span></div>
					<span class="ayzeo-kpi__delta" data-ayzeo-kpi-delta hidden></span>
					<span class="ayzeo-kpi__foot" data-ayzeo-kpi-foot><span class="ayzeo-skeleton ayzeo-skeleton--text"></span></span>
				</div>
			<?php endforeach; ?>
			<div class="ayzeo-kpi ayzeo-kpi--sentiment" data-ayzeo-kpi="sentiment">
				<span class="ayzeo-kpi__label"><?php esc_html_e( 'Sentiment', 'ayzeo-geo-seo' ); ?></span>
				<div class="ayzeo-kpi__value" data-ayzeo-kpi-value><span class="ayzeo-skeleton ayzeo-skeleton--title"></span></div>
				<div class="ayzeo-sentiment" data-ayzeo-sentiment-bar></div>
				<span class="ayzeo-kpi__foot" data-ayzeo-kpi-foot><span class="ayzeo-skeleton ayzeo-skeleton--text"></span></span>
			</div>
		</div>

		<div class="ayzeo-stack ayzeo-geo__grid">
			<div class="ayzeo-card ayzeo-geo__trend">
				<div class="ayzeo-card__header">
					<h3 class="ayzeo-card__title"><?php esc_html_e( 'Trend', 'ayzeo-geo-seo' ); ?></h3>
					<span class="ayzeo-text-muted ayzeo-text-small" data-ayzeo-trend-meta></span>
				</div>
				<div class="ayzeo-chart" data-ayzeo-chart-wrap>
					<canvas id="ayzeo-geo-trend" role="img" aria-label="<?php esc_attr_e( 'Visibility, mention and citation rate per day', 'ayzeo-geo-seo' ); ?>"></canvas>
				</div>
				<div class="ayzeo-legend" data-ayzeo-legend></div>
				<div data-ayzeo-trend-empty hidden>
					<?php
					View::partial(
						'empty-state',
						array(
							'icon'  => 'chart',
							'title' => __( 'No prompt runs in the selected range', 'ayzeo-geo-seo' ),
							'text'  => __( 'Choose a longer range or run your prompts on Ayzeo; the trend appears once a day has results.', 'ayzeo-geo-seo' ),
						)
					);
					?>
				</div>
			</div>
			<div class="ayzeo-card ayzeo-geo__competitors">
				<div class="ayzeo-card__header">
					<h3 class="ayzeo-card__title"><?php esc_html_e( 'Top competitors', 'ayzeo-geo-seo' ); ?></h3>
					<a class="ayzeo-link ayzeo-link--external" data-ayzeo-link="competitors" href="<?php echo esc_url( $links['citationAnalytics'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full analysis on Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				</div>
				<div data-ayzeo-competitors>
					<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
					<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
					<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
					<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
				</div>
			</div>
		</div>

		<div class="ayzeo-card ayzeo-geo__prompts">
			<div class="ayzeo-card__header">
				<h3 class="ayzeo-card__title"><?php esc_html_e( 'Prompt snapshot', 'ayzeo-geo-seo' ); ?></h3>
				<div class="ayzeo-row">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="run-all-prompts"><?php esc_html_e( 'Run all prompts', 'ayzeo-geo-seo' ); ?></button>
					<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $links['prompts'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage prompts', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				</div>
			</div>
			<p class="ayzeo-text-muted ayzeo-text-small" data-ayzeo-prompts-meta>
				<?php
				/* translators: %s: number of tracked prompts */
				echo esc_html( sprintf( _n( '%s tracked prompt.', '%s tracked prompts.', (int) $data['prompt_count'], 'ayzeo-geo-seo' ), number_format_i18n( (int) $data['prompt_count'] ) ) );
				?>
			</p>
			<div data-ayzeo-prompts>
				<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
				<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
				<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>
			</div>
			<p class="ayzeo-progress ayzeo-text-muted" role="status" data-ayzeo-run-all-progress hidden><span class="ayzeo-spinner" aria-hidden="true"></span> <span data-ayzeo-run-all-status><?php esc_html_e( 'Running all prompts on Ayzeo. This takes a few minutes.', 'ayzeo-geo-seo' ); ?></span></p>
		</div>
	</div>
</section>
