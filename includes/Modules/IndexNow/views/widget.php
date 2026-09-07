<?php
/**
 * "Ayzeo" widget on the WordPress dashboard.
 *
 * @package AyzeoGeoSeo
 * @var array $data state, tab_url, overview_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$state = $data['state'];
$stats = $state['stats'];
$last  = $state['last'];
?>
<div class="ayzeo-wrap ayzeo-widget">
	<div class="ayzeo-widget__rows">
		<div class="ayzeo-widget__row">
			<span class="ayzeo-widget__label"><?php esc_html_e( 'IndexNow', 'ayzeo-geo-seo' ); ?></span>
			<span class="ayzeo-widget__value">
				<?php if ( ! $state['enabled'] ) : ?>
					<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Off', 'ayzeo-geo-seo' ); ?></span>
					<a href="<?php echo esc_url( $data['tab_url'] ); ?>"><?php esc_html_e( 'Enable', 'ayzeo-geo-seo' ); ?></a>
				<?php else : ?>
					<?php
					printf(
						/* translators: %s: number of URLs */
						esc_html( _n( '%s URL submitted in the last 7 days', '%s URLs submitted in the last 7 days', $stats['sent'], 'ayzeo-geo-seo' ) ),
						esc_html( number_format_i18n( $stats['sent'] ) )
					);
					?>
					<?php if ( $state['paused'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--warn"><?php esc_html_e( 'Paused', 'ayzeo-geo-seo' ); ?></span>
					<?php elseif ( $last ) : ?>
						<span class="ayzeo-badge ayzeo-badge--<?php echo esc_attr( $last['badge'] ); ?>" title="<?php echo esc_attr( $last['explanation'] ); ?>">
							<?php
							/* translators: %s: HTTP status or status label of the last submission */
							echo esc_html( sprintf( __( 'last status %s', 'ayzeo-geo-seo' ), null !== $last['http'] ? 'HTTP ' . $last['http'] : $last['status_label'] ) );
							?>
						</span>
					<?php endif; ?>
					<a href="<?php echo esc_url( $data['tab_url'] ); ?>"><?php esc_html_e( 'Log', 'ayzeo-geo-seo' ); ?></a>
				<?php endif; ?>
			</span>
		</div>
		<?php
		/**
		 * Lets other modules add rows to the dashboard widget. Echo
		 * <div class="ayzeo-widget__row"> elements.
		 *
		 * @param array $context state of the IndexNow module and the overview URL.
		 */
		do_action( 'ayzeo_dashboard_widget_rows', array( 'overview_url' => $data['overview_url'] ) );
		?>
	</div>
	<p class="ayzeo-widget__footer"><a href="<?php echo esc_url( $data['overview_url'] ); ?>"><?php esc_html_e( 'Open the Ayzeo overview', 'ayzeo-geo-seo' ); ?></a></p>
</div>
