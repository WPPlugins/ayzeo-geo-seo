<?php
/**
 * llms.txt editor tab.
 *
 * @package AyzeoGeoSeo
 * @var array $data content, url, full_url, connected (the Ayzeo draft is available), free, billing_url, pretty, status, site_public, other_files (sentences), multilingual, cron_off
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$file_status = $data['status'];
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
		<?php if ( ! $data['site_public'] ) : ?>
			<div class="ayzeo-notice ayzeo-notice--warning"><?php Icons::render( 'warn' ); ?> <span><?php esc_html_e( 'Search engine visibility is discouraged under Settings, Reading, so there are no pages to list.', 'ayzeo-geo-seo' ); ?></span></div>
		<?php endif; ?>
		<?php foreach ( $data['other_files'] as $sentence ) : ?>
			<div class="ayzeo-notice ayzeo-notice--warning"><?php Icons::render( 'warn' ); ?> <span><?php echo esc_html( $sentence ); ?></span></div>
		<?php endforeach; ?>
		<?php if ( $data['multilingual'] ) : ?>
			<div class="ayzeo-notice ayzeo-notice--info"><?php Icons::render( 'info' ); ?> <span><?php esc_html_e( 'This site has several languages. Files generated from this site list the pages of the default language only.', 'ayzeo-geo-seo' ); ?></span></div>
		<?php endif; ?>
		<div class="ayzeo-notice ayzeo-notice--info" id="ayzeo-llms-summary-hint" hidden><?php Icons::render( 'info' ); ?> <span><?php esc_html_e( 'Your site has no tagline, so the line that starts with ">" is a neutral sentence. Replace it with one sentence about what the site offers, or set a tagline under Settings, General and generate again.', 'ayzeo-geo-seo' ); ?></span></div>
		<form id="ayzeo-llms-form" method="post">
			<label class="ayzeo-label" for="ayzeo-llms-raw"><?php esc_html_e( 'Markdown content', 'ayzeo-geo-seo' ); ?></label>
			<textarea id="ayzeo-llms-raw" name="llms_txt" class="ayzeo-textarea ayzeo-textarea--code" rows="22" spellcheck="false" placeholder="<?php esc_attr_e( '# Your site name', 'ayzeo-geo-seo' ); ?>"><?php echo esc_textarea( $data['content'] ); ?></textarea>
			<div class="ayzeo-actions">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary" id="ayzeo-llms-save"><?php esc_html_e( 'Save', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-btn ayzeo-btn--secondary" id="ayzeo-llms-local"><?php Icons::render( 'file' ); ?> <?php esc_html_e( 'Generate from this site', 'ayzeo-geo-seo' ); ?></button>
				<?php if ( $data['connected'] ) : ?>
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary" id="ayzeo-llms-generate" data-has-content="<?php echo '' !== trim( $data['content'] ) ? '1' : '0'; ?>"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Get the Ayzeo draft', 'ayzeo-geo-seo' ); ?></button>
				<?php endif; ?>
				<span class="ayzeo-status" id="ayzeo-llms-status" role="status" aria-live="polite"></span>
			</div>
			<p class="ayzeo-text-muted ayzeo-mt-8"><?php esc_html_e( '"Generate from this site" lists your most important pages and newest posts in the editor. For about ten seconds at most it opens them one after another as a visitor who is not logged in, takes the descriptions from what it sees and leaves out pages that are not public. An excerpt that the opened page does not show is not used. Pages it does not get to are listed with the description from your SEO plugin or the excerpt. Check the list and the descriptions before you save: a page that only members can open may be in it, and a description can say more than its page shows. It runs on your server, needs no account and publishes nothing until you press Save.', 'ayzeo-geo-seo' ); ?></p>
			<?php if ( $data['connected'] ) : ?>
				<p class="ayzeo-text-muted ayzeo-mt-8"><?php esc_html_e( '"Get the Ayzeo draft" runs a platform scan of your home page, replaces the content above with the llms.txt Ayzeo suggests and saves it at once.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>
			<?php
			if ( $data['free'] ) {
				View::partial(
					'plan-note',
					array(
						'text' => __( 'The llms.txt draft from Ayzeo comes from a deep scan and needs a paid plan or the free trial.', 'ayzeo-geo-seo' ),
						'href' => $data['billing_url'],
					)
				);
			}
			?>
		</form>
	</div>
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Preview', 'ayzeo-geo-seo' ); ?></h2>
		</div>
		<div id="ayzeo-llms-preview" class="ayzeo-prose ayzeo-prose--boxed"></div>
	</div>
</div>
<div class="ayzeo-grid ayzeo-grid--2 ayzeo-mt-24" id="ayzeo-llms-options" data-ayzeo-busy="<?php echo $file_status['busy'] ? '1' : '0'; ?>">
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Automatic updates', 'ayzeo-geo-seo' ); ?></h2>
		</div>
		<label class="ayzeo-checkbox"><input type="checkbox" id="ayzeo-llms-keep" data-ayzeo-llms-setting="keep_updated" <?php checked( $file_status['keep_updated'] ); ?>> <strong><?php esc_html_e( 'Keep llms.txt up to date', 'ayzeo-geo-seo' ); ?></strong></label>
		<p class="ayzeo-help"><?php esc_html_e( 'Rebuilds the file from this site after a listed page is published, updated, unpublished or deleted, at most once every five minutes, and once a day. Only pages that answer a visitor who is not logged in are listed. A file you edited by hand is never overwritten.', 'ayzeo-geo-seo' ); ?></p>
		<div class="ayzeo-notice ayzeo-notice--warning ayzeo-mt-8" id="ayzeo-llms-paused" <?php echo $file_status['paused'] ? '' : 'hidden'; ?>>
			<?php Icons::render( 'warn' ); ?>
			<div>
				<p><?php esc_html_e( 'Automatic updates are paused, because the current llms.txt is not the version generated last. Resume to replace it with a generated one, or switch automatic updates off and keep your text.', 'ayzeo-geo-seo' ); ?></p>
				<div class="ayzeo-actions">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="llms-resume"><?php esc_html_e( 'Resume and replace the file', 'ayzeo-geo-seo' ); ?></button>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="llms-keep-off"><?php esc_html_e( 'Switch automatic updates off', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
		</div>
		<p class="ayzeo-text-muted ayzeo-mt-8" id="ayzeo-llms-auto-message" role="status"><?php echo esc_html( $file_status['auto_message'] ); ?></p>
		<?php if ( $data['cron_off'] ) : ?>
			<div class="ayzeo-notice ayzeo-notice--info ayzeo-mt-8"><?php Icons::render( 'info' ); ?> <span><?php esc_html_e( 'DISABLE_WP_CRON is set. Files are built when your system cron calls wp-cron.php.', 'ayzeo-geo-seo' ); ?></span></div>
		<?php endif; ?>
	</div>
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'llms-full.txt', 'ayzeo-geo-seo' ); ?></h2>
			<a class="ayzeo-link ayzeo-link--external" id="ayzeo-llms-full-link" href="<?php echo esc_url( $data['full_url'] ); ?>" target="_blank" rel="noopener noreferrer" <?php echo $file_status['full_ready'] ? '' : 'hidden'; ?>><?php echo esc_html( $data['full_url'] ); ?> <?php Icons::render( 'external' ); ?></a>
		</div>
		<label class="ayzeo-checkbox"><input type="checkbox" id="ayzeo-llms-full" data-ayzeo-llms-setting="publish_full" <?php checked( $file_status['publish_full'] ); ?>> <strong><?php esc_html_e( 'Publish llms-full.txt', 'ayzeo-geo-seo' ); ?></strong></label>
		<p class="ayzeo-help"><?php esc_html_e( 'One file with the full text of the pages a generated llms.txt lists. Your server opens each page as a visitor who is not logged in and copies the main text it gets. Once a day it opens them all again and rebuilds the file, so pages that are no longer public leave it. With automatic updates it also follows your changes. The file cannot be edited.', 'ayzeo-geo-seo' ); ?></p>
		<p class="ayzeo-help"><?php esc_html_e( 'If pages are open only to certain IP addresses, your server\'s own address must not be one of them, because the plugin would then copy them. You can exclude single pages with the filter ayzeo_llms_exclude_post.', 'ayzeo-geo-seo' ); ?></p>
		<p class="ayzeo-text-muted ayzeo-mt-8" id="ayzeo-llms-full-message" role="status"><?php echo esc_html( $file_status['full_message'] ); ?></p>
		<div class="ayzeo-actions ayzeo-mt-8">
			<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="llms-rebuild-full" <?php echo $file_status['publish_full'] ? '' : 'hidden'; ?>><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Rebuild now', 'ayzeo-geo-seo' ); ?></button>
		</div>
	</div>
</div>
