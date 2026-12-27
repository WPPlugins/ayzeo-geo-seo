<?php
/**
 * "Connect Ayzeo" card for the not-connected state.
 *
 * @package AyzeoGeoSeo
 * @var array $data settings_url, trial_url, intro (optional)
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-card ayzeo-card--accent ayzeo-connect">
	<div class="ayzeo-connect__icon" aria-hidden="true"><?php Icons::render( 'plug' ); ?></div>
	<h2 class="ayzeo-card__title"><?php esc_html_e( 'Connect your Ayzeo project', 'ayzeo-geo-seo' ); ?></h2>
	<p><?php echo esc_html( ! empty( $data['intro'] ) ? $data['intro'] : __( 'Everything on this side runs on your server. Connecting adds the Ayzeo platform on top:', 'ayzeo-geo-seo' ) ); ?></p>
	<ul class="ayzeo-checklist">
		<li><?php Icons::render( 'check' ); ?> <?php esc_html_e( 'Deep scans with AI checks and suggested fixes for meta tags, structured data and llms.txt', 'ayzeo-geo-seo' ); ?></li>
		<li><?php Icons::render( 'check' ); ?> <?php esc_html_e( 'AI visibility: see how ChatGPT, Gemini, Claude and Perplexity answer questions about your market', 'ayzeo-geo-seo' ); ?></li>
		<li><?php Icons::render( 'check' ); ?> <?php esc_html_e( 'AI-optimised content pages you can publish as posts', 'ayzeo-geo-seo' ); ?></li>
	</ul>
	<div class="ayzeo-actions">
		<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Add API token', 'ayzeo-geo-seo' ); ?></a>
		<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['trial_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
	</div>
	<p class="ayzeo-text-muted ayzeo-mt-8"><?php esc_html_e( 'A free account is enough for the AI draft of your AI instructions page. Deep scans, AI queries and content pages need a paid plan or the free trial.', 'ayzeo-geo-seo' ); ?> <?php esc_html_e( 'Tokens are created under Project settings, API tokens on ayzeo.com.', 'ayzeo-geo-seo' ); ?></p>
</div>
