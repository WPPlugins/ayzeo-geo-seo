<?php
/**
 * IndexNow card on the Overview.
 *
 * @package AyzeoGeoSeo
 * @var array $data state, tab_url, bing_url
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$state = $data['state'];
$stats = $state['stats'];
$last  = $state['last'];
?>
<div class="ayzeo-card" id="ayzeo-indexnow-card" data-ayzeo-card="indexnow">
	<div class="ayzeo-card__header">
		<h2 class="ayzeo-card__title"><?php esc_html_e( 'IndexNow', 'ayzeo-geo-seo' ); ?></h2>
		<a class="ayzeo-link" href="<?php echo esc_url( $data['tab_url'] ); ?>"><?php esc_html_e( 'Open IndexNow', 'ayzeo-geo-seo' ); ?></a>
	</div>

	<?php if ( ! $state['enabled'] ) : ?>
		<p class="ayzeo-score-row__lead"><?php esc_html_e( 'Off. Bing and the other IndexNow engines learn about new pages only when they crawl again.', 'ayzeo-geo-seo' ); ?></p>
		<p class="ayzeo-text-muted"><?php esc_html_e( 'Enabling generates a key, hosts it on your site and submits every published, updated or removed URL within about a minute.', 'ayzeo-geo-seo' ); ?></p>
		<?php if ( ! empty( $state['conflicts'] ) ) : ?>
			<p class="ayzeo-text-muted">
				<?php
				printf(
					/* translators: %s: plugin names */
					esc_html__( 'Detected another IndexNow integration: %s. Decide on the IndexNow tab whether to run both.', 'ayzeo-geo-seo' ),
					esc_html( implode( ', ', array_column( $state['conflicts'], 'label' ) ) )
				);
				?>
			</p>
			<div class="ayzeo-actions">
				<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['tab_url'] ); ?>"><?php esc_html_e( 'Review and enable', 'ayzeo-geo-seo' ); ?></a>
			</div>
		<?php else : ?>
			<div class="ayzeo-actions">
				<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="indexnow-enable"><?php Icons::render( 'bolt' ); ?> <?php esc_html_e( 'Enable IndexNow', 'ayzeo-geo-seo' ); ?></button>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<div class="ayzeo-grid ayzeo-grid--3 ayzeo-indexnow-stats">
			<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Submitted, 7 days', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value"><?php echo esc_html( number_format_i18n( $stats['sent'] ) ); ?></span></div>
			<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Pending', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value"><?php echo esc_html( number_format_i18n( $stats['pending'] ) ); ?></span></div>
			<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Next dispatch', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value ayzeo-kpi__value--text" title="<?php echo esc_attr( $state['next_run'] ); ?>"><?php echo '' !== $state['next_run_relative'] ? esc_html( $state['next_run_relative'] ) : esc_html__( 'none', 'ayzeo-geo-seo' ); ?></span></div>
		</div>
		<p class="ayzeo-text-muted ayzeo-mt-16">
			<?php if ( $state['paused'] ) : ?>
				<span class="ayzeo-badge ayzeo-badge--warn"><?php esc_html_e( 'Paused', 'ayzeo-geo-seo' ); ?></span>
				<?php esc_html_e( 'The endpoint could not verify the key file. Check it on the IndexNow tab and resume.', 'ayzeo-geo-seo' ); ?>
			<?php elseif ( $last ) : ?>
				<?php esc_html_e( 'Last answer:', 'ayzeo-geo-seo' ); ?>
				<span class="ayzeo-badge ayzeo-badge--<?php echo esc_attr( $last['badge'] ); ?>"><?php echo esc_html( $last['status_label'] ); ?></span>
				<?php echo null !== $last['http'] ? esc_html( 'HTTP ' . $last['http'] . ', ' ) : ''; ?><?php echo esc_html( $last['when_relative'] ); ?>. <?php echo esc_html( $last['explanation'] ); ?>
			<?php else : ?>
				<?php esc_html_e( 'No answer from the endpoint yet. Publish a post or submit all published URLs from the IndexNow tab.', 'ayzeo-geo-seo' ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<p class="ayzeo-text-muted ayzeo-text-small ayzeo-mt-8">
		<?php
		printf(
			/* translators: %s: link to Bing Webmaster Tools */
			esc_html__( 'See submissions arrive in %s: verify your site there, then open "IndexNow" in the left menu.', 'ayzeo-geo-seo' ),
			'<a href="' . esc_url( $data['bing_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Bing Webmaster Tools', 'ayzeo-geo-seo' ) . '</a>'
		);
		?>
	</p>
</div>
