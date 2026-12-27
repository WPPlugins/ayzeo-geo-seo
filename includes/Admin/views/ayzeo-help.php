<?php
/**
 * Help screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data connected, settings_url, overview_url, trial_url, version
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-grid ayzeo-grid--sidebar">
	<div class="ayzeo-stack">
		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Getting started', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<ol class="ayzeo-steps">
				<li class="ayzeo-step">
					<span class="ayzeo-step__num">1</span>
					<div class="ayzeo-step__body">
						<strong><?php esc_html_e( 'Use the free tools', 'ayzeo-geo-seo' ); ?></strong>
						<p><?php esc_html_e( 'The Site Audit, the llms.txt editor, the AI instructions page form and the indexing tools run on your server and need no account.', 'ayzeo-geo-seo' ); ?></p>
					</div>
				</li>
				<li class="ayzeo-step">
					<span class="ayzeo-step__num">2</span>
					<div class="ayzeo-step__body">
						<strong><?php esc_html_e( 'Create an Ayzeo project', 'ayzeo-geo-seo' ); ?></strong>
						<p><?php esc_html_e( 'Sign up on ayzeo.com and add your website as a project.', 'ayzeo-geo-seo' ); ?> <?php esc_html_e( 'A free account is enough for the AI draft of your AI instructions page. Deep scans, AI queries and content pages need a paid plan or the free trial.', 'ayzeo-geo-seo' ); ?></p>
					</div>
				</li>
				<li class="ayzeo-step">
					<span class="ayzeo-step__num">3</span>
					<div class="ayzeo-step__body">
						<strong><?php esc_html_e( 'Create an API token', 'ayzeo-geo-seo' ); ?></strong>
						<p><?php esc_html_e( 'In the project settings on ayzeo.com open API tokens and create a token for this site.', 'ayzeo-geo-seo' ); ?></p>
					</div>
				</li>
				<li class="ayzeo-step">
					<span class="ayzeo-step__num">4</span>
					<div class="ayzeo-step__body">
						<strong><?php esc_html_e( 'Connect the plugin', 'ayzeo-geo-seo' ); ?></strong>
						<p><?php esc_html_e( 'Paste the token under Ayzeo, Settings and save. The Overview then shows your technical score and, on Pro, the GEO dashboard.', 'ayzeo-geo-seo' ); ?></p>
					</div>
				</li>
			</ol>
			<div class="ayzeo-actions">
				<?php if ( $data['connected'] ) : ?>
					<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['overview_url'] ); ?>"><?php esc_html_e( 'Go to Overview', 'ayzeo-geo-seo' ); ?></a>
				<?php else : ?>
					<a class="ayzeo-btn ayzeo-btn--primary" href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Add API token', 'ayzeo-geo-seo' ); ?></a>
					<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['trial_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'External services', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<p><?php esc_html_e( 'This plugin talks to two services. Nothing is sent before you enable the related feature.', 'ayzeo-geo-seo' ); ?></p>
			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Ayzeo API (ayzeo.com)', 'ayzeo-geo-seo' ); ?></h3>
			<p><?php esc_html_e( 'Used only after you save an API token. Sent: the token, the URLs you scan, the questions you ask AI models, the topics you generate content for and your request for an AI draft of the AI instructions page, plus the plugin version and your site address. Ayzeo is a service of Fyrma Inc.', 'ayzeo-geo-seo' ); ?></p>
			<p>
				<a class="ayzeo-link ayzeo-link--external" href="https://ayzeo.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of service', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				<a class="ayzeo-link ayzeo-link--external ayzeo-ml-16" href="https://ayzeo.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
			</p>
			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'IndexNow (api.indexnow.org)', 'ayzeo-geo-seo' ); ?></h3>
			<p><?php esc_html_e( 'Used only when you switch IndexNow on. Sent: the URLs of content you publish, update or remove, your host name and the IndexNow key that verifies your site. Bing and other participating engines receive the same payload.', 'ayzeo-geo-seo' ); ?></p>
			<p><a class="ayzeo-link ayzeo-link--external" href="https://www.indexnow.org/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About IndexNow', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a></p>
		</div>
	</div>

	<div class="ayzeo-stack">
		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Support', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<dl class="ayzeo-dl">
				<dt><?php esc_html_e( 'Email', 'ayzeo-geo-seo' ); ?></dt>
				<dd><a href="mailto:hello@ayzeo.com">hello@ayzeo.com</a></dd>
				<dt><?php esc_html_e( 'FAQ', 'ayzeo-geo-seo' ); ?></dt>
				<dd><a class="ayzeo-link ayzeo-link--external" href="https://ayzeo.com/faq" target="_blank" rel="noopener noreferrer">ayzeo.com/faq <?php Icons::render( 'external' ); ?></a></dd>
				<dt><?php esc_html_e( 'Plugin page', 'ayzeo-geo-seo' ); ?></dt>
				<dd><a class="ayzeo-link ayzeo-link--external" href="https://ayzeo.com/features/wordpress-plugin" target="_blank" rel="noopener noreferrer">ayzeo.com/features/wordpress-plugin <?php Icons::render( 'external' ); ?></a></dd>
				<dt><?php esc_html_e( 'Version', 'ayzeo-geo-seo' ); ?></dt>
				<dd><code><?php echo esc_html( $data['version'] ); ?></code></dd>
			</dl>
			<p class="ayzeo-text-muted ayzeo-mt-16"><?php esc_html_e( 'When you write to support, paste the debug info from Ayzeo, Settings, Diagnostics.', 'ayzeo-geo-seo' ); ?></p>
		</div>
		<div class="ayzeo-card ayzeo-card--muted">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'What is GEO?', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<p><?php esc_html_e( 'Generative Engine Optimisation makes your site the source that AI assistants such as ChatGPT, Gemini, Claude and Perplexity cite when people ask about your market. It builds on classic SEO: crawlable pages, clear structure, structured data and content that answers real questions.', 'ayzeo-geo-seo' ); ?></p>
		</div>
	</div>
</div>
