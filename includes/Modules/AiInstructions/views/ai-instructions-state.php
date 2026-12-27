<?php
/**
 * State of the AI instructions page.
 *
 * @package AyzeoGeoSeo
 * @var array $data see AiInstructionsModule::page_state()
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Modules\AiInstructions\PageDraft;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$badges = array(
	PageDraft::NONE      => array( 'neutral', __( 'No page yet', 'ayzeo-geo-seo' ) ),
	PageDraft::DRAFT     => array( 'warn', __( 'Draft', 'ayzeo-geo-seo' ) ),
	PageDraft::EXISTING  => array( 'warn', __( 'Not published', 'ayzeo-geo-seo' ) ),
	PageDraft::PUBLISHED => array( 'good', __( 'Published', 'ayzeo-geo-seo' ) ),
);
$badge  = $badges[ $data['state'] ];
?>
<div class="ayzeo-card__header">
	<h2 class="ayzeo-card__title"><?php esc_html_e( 'Your page', 'ayzeo-geo-seo' ); ?></h2>
	<span class="ayzeo-badge ayzeo-badge--<?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
</div>
<?php if ( PageDraft::NONE === $data['state'] ) : ?>
	<p><?php esc_html_e( 'Your site has no AI instructions page. Answer the questions, build the text, and create a page draft. You publish it in WordPress when it is right.', 'ayzeo-geo-seo' ); ?></p>
	<?php if ( ! $data['can_create'] ) : ?>
		<p class="ayzeo-text-muted"><?php esc_html_e( 'Your user role may not create pages. Copy the text and give it to someone who may.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
<?php elseif ( PageDraft::DRAFT === $data['state'] ) : ?>
	<p><?php esc_html_e( 'The page draft is waiting in WordPress. Read it, replace anything in square brackets, and publish it there. Until then you can update it from here.', 'ayzeo-geo-seo' ); ?></p>
<?php elseif ( PageDraft::EXISTING === $data['state'] ) : ?>
	<p><?php esc_html_e( 'A page with this address already exists and is not published. The plugin does not change it. Copy the text from here if you want to use it there.', 'ayzeo-geo-seo' ); ?></p>
<?php else : ?>
	<p><?php esc_html_e( 'The page is online. The plugin does not change a published page. Edit it in WordPress, and copy text from here if you need it. Link the page from your footer and from llms.txt.', 'ayzeo-geo-seo' ); ?></p>
	<?php if ( ! $data['recognised'] && ! $data['pretty'] ) : ?>
		<p class="ayzeo-notice ayzeo-notice--warning"><?php esc_html_e( 'Your site uses plain permalinks, so the address of the page does not contain its name and the Site Audit cannot find it. Choose another structure under Settings, Permalinks, then run the audit again.', 'ayzeo-geo-seo' ); ?></p>
	<?php elseif ( ! $data['recognised'] ) : ?>
		<p class="ayzeo-notice ayzeo-notice--warning"><?php esc_html_e( 'The Site Audit does not recognise its address. It looks for a page named ai-instructions, ai-info, llm-info or ai-facts.', 'ayzeo-geo-seo' ); ?></p>
	<?php endif; ?>
	<?php if ( $data['recognised'] || true === $data['audit'] ) : ?>
	<p class="ayzeo-text-muted">
		<?php
		if ( true === $data['audit'] ) {
			/* translators: %s: date and time */
			echo esc_html( sprintf( __( 'Site Audit of %s: the check "AI Instructions Page" passed.', 'ayzeo-geo-seo' ), $data['audit_date'] ) );
		} elseif ( false === $data['audit'] ) {
			/* translators: %s: date and time */
			echo esc_html( sprintf( __( 'Site Audit of %s: the check "AI Instructions Page" did not pass. If you published the page after that, run the audit again.', 'ayzeo-geo-seo' ), $data['audit_date'] ) );
		} else {
			esc_html_e( 'Run the Site Audit to check that AI assistants can read the page.', 'ayzeo-geo-seo' );
		}
		?>
	</p>
	<?php endif; ?>
<?php endif; ?>
<?php if ( PageDraft::PUBLISHED !== $data['state'] && '' !== $data['article'] ) : ?>
	<p class="ayzeo-notice ayzeo-notice--warning">
		<?php
		/* translators: %s: address of a published post */
		echo esc_html( sprintf( __( 'Your site also has an article at %s. The Site Audit reads it as your AI instructions page until you publish a page at /ai-instructions.', 'ayzeo-geo-seo' ), $data['article'] ) );
		?>
	</p>
<?php endif; ?>
<?php if ( PageDraft::NONE !== $data['state'] ) : ?>
	<div class="ayzeo-actions ayzeo-mt-16">
		<?php if ( '' !== $data['view_url'] ) : ?>
			<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['view_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
		<?php endif; ?>
		<?php if ( '' !== $data['edit_url'] ) : ?>
			<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['edit_url'] ); ?>"><?php esc_html_e( 'Edit in WordPress', 'ayzeo-geo-seo' ); ?></a>
		<?php endif; ?>
		<?php if ( PageDraft::PUBLISHED === $data['state'] ) : ?>
			<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $data['audit_url'] ); ?>"><?php esc_html_e( 'Site Audit', 'ayzeo-geo-seo' ); ?></a>
		<?php endif; ?>
	</div>
<?php endif; ?>
