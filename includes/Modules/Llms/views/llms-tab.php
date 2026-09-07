<?php
/**
 * llms.txt editor tab.
 *
 * @package AyzeoGeoSeo
 * @var array $data content, url, connected, pretty
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().
?>
<div class="ayzeo-grid ayzeo-grid--editor" id="ayzeo-llms">
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Editor', 'ayzeo-geo-seo' ); ?></h2>
			<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $data['url'] ); ?> <?php Icons::render( 'external' ); ?></a>
		</div>
		<?php if ( ! $data['pretty'] ) : ?>
			<div class="ayzeo-notice ayzeo-notice--warning"><?php Icons::render( 'warn' ); ?> <span><?php esc_html_e( 'Pretty permalinks are off, so /llms.txt cannot be served. Enable them under Settings, Permalinks.', 'ayzeo-geo-seo' ); ?></span></div>
		<?php endif; ?>
		<form id="ayzeo-llms-form" method="post">
			<label class="ayzeo-label" for="ayzeo-llms-raw"><?php esc_html_e( 'Markdown content', 'ayzeo-geo-seo' ); ?></label>
			<textarea id="ayzeo-llms-raw" name="llms_txt" class="ayzeo-textarea ayzeo-textarea--code" rows="22" spellcheck="false" placeholder="<?php esc_attr_e( '# Your site name', 'ayzeo-geo-seo' ); ?>"><?php echo esc_textarea( $data['content'] ); ?></textarea>
			<div class="ayzeo-actions">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary" id="ayzeo-llms-save"><?php esc_html_e( 'Save', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-btn ayzeo-btn--secondary" id="ayzeo-llms-generate" <?php disabled( ! $data['connected'] ); ?> data-has-content="<?php echo '' !== trim( $data['content'] ) ? '1' : '0'; ?>"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Generate from analysis', 'ayzeo-geo-seo' ); ?></button>
				<span class="ayzeo-status" id="ayzeo-llms-status" role="status" aria-live="polite"></span>
			</div>
			<?php if ( ! $data['connected'] ) : ?>
				<p class="ayzeo-text-muted ayzeo-mt-8"><?php esc_html_e( 'Connect your Ayzeo project to generate a draft from a platform scan of your home page.', 'ayzeo-geo-seo' ); ?></p>
			<?php else : ?>
				<p class="ayzeo-text-muted ayzeo-mt-8"><?php esc_html_e( 'Generating runs a platform scan of your home page and replaces the content above with the suggested llms.txt.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>
		</form>
	</div>
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Preview', 'ayzeo-geo-seo' ); ?></h2>
		</div>
		<div id="ayzeo-llms-preview" class="ayzeo-prose ayzeo-prose--boxed"></div>
	</div>
</div>
