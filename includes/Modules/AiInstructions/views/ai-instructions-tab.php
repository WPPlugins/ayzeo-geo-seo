<?php
/**
 * AI instructions page tab: questions, page text, Ayzeo draft, preview.
 *
 * @package AyzeoGeoSeo
 * @var array $data answers, links, page, site_public, help_url, connected, domain, per_day, limits_text, settings_url, signup_url
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Modules\AiInstructions\PageDraft;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$answers    = $data['answers'];
$page_state = $data['page']['state'];
$can_save   = $data['page']['can_create'] && in_array( $page_state, array( PageDraft::NONE, PageDraft::DRAFT ), true );
$questions  = array(
	'what'     => array( __( 'What does the company do?', 'ayzeo-geo-seo' ), __( 'One or two plain sentences: what it is and what it sells.', 'ayzeo-geo-seo' ) ),
	'audience' => array( __( 'Who is it for?', 'ayzeo-geo-seo' ), __( 'The customers it fits best. Also say for whom it is not a good fit.', 'ayzeo-geo-seo' ) ),
	'price'    => array( __( 'What does it cost?', 'ayzeo-geo-seo' ), __( 'One plan or product per line, with price and currency. The date of today is added to the prices.', 'ayzeo-geo-seo' ) ),
	'describe' => array( __( 'How should assistants describe it?', 'ayzeo-geo-seo' ), __( 'The exact wording you want them to use.', 'ayzeo-geo-seo' ) ),
	'avoid'    => array( __( 'What should they not say?', 'ayzeo-geo-seo' ), __( 'One full sentence per line, for example: Do not describe us as an agency.', 'ayzeo-geo-seo' ) ),
	'contact'  => array( __( 'How can people get in touch?', 'ayzeo-geo-seo' ), __( 'Email address, phone number or contact page. This text is public once you publish the page.', 'ayzeo-geo-seo' ) ),
);
?>
<div class="ayzeo-card" id="ayzeo-ai-page-state"><?php View::render( 'ai-instructions-state', $data['page'], __DIR__ ); ?></div>
<?php if ( ! $data['site_public'] ) : ?>
	<div class="ayzeo-notice ayzeo-notice--warning ayzeo-mt-16"><?php Icons::render( 'warn' ); ?> <span><?php esc_html_e( 'Search engine visibility is discouraged under Settings, Reading. WordPress then marks every page noindex, and the Site Audit does not accept the page.', 'ayzeo-geo-seo' ); ?></span></div>
<?php endif; ?>
<div class="ayzeo-grid ayzeo-grid--editor ayzeo-mt-24" id="ayzeo-ai-page">
	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Questions', 'ayzeo-geo-seo' ); ?></h2>
			<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['help_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'AI instructions pages explained', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
		</div>
		<p class="ayzeo-text-muted"><?php esc_html_e( 'This runs on your server and needs no account. A question you leave empty adds nothing to the page.', 'ayzeo-geo-seo' ); ?></p>
		<form id="ayzeo-ai-page-form" class="ayzeo-form ayzeo-mt-16" method="post">
			<div class="ayzeo-field">
				<label class="ayzeo-label" for="ayzeo-ai-page-name"><?php esc_html_e( 'Company or brand name', 'ayzeo-geo-seo' ); ?></label>
				<input type="text" class="ayzeo-input" id="ayzeo-ai-page-name" name="name" maxlength="200" value="<?php echo esc_attr( $answers['name'] ); ?>">
			</div>
			<div class="ayzeo-field">
				<label class="ayzeo-label" for="ayzeo-ai-page-summary"><?php esc_html_e( 'In one sentence', 'ayzeo-geo-seo' ); ?></label>
				<input type="text" class="ayzeo-input" id="ayzeo-ai-page-summary" name="summary" maxlength="500" value="<?php echo esc_attr( $answers['summary'] ); ?>" aria-describedby="ayzeo-ai-page-summary-help">
				<p class="ayzeo-help" id="ayzeo-ai-page-summary-help"><?php esc_html_e( 'What the brand is, for whom, and from what price. Starts with your tagline.', 'ayzeo-geo-seo' ); ?></p>
			</div>
			<?php foreach ( $questions as $question_key => $question ) : ?>
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-ai-page-<?php echo esc_attr( $question_key ); ?>"><?php echo esc_html( $question[0] ); ?></label>
					<textarea class="ayzeo-textarea" id="ayzeo-ai-page-<?php echo esc_attr( $question_key ); ?>" name="<?php echo esc_attr( $question_key ); ?>" rows="3" maxlength="<?php echo 'contact' === $question_key ? '2000' : '4000'; ?>" aria-describedby="ayzeo-ai-page-<?php echo esc_attr( $question_key ); ?>-help"><?php echo esc_textarea( $answers[ $question_key ] ); ?></textarea>
					<p class="ayzeo-help" id="ayzeo-ai-page-<?php echo esc_attr( $question_key ); ?>-help"><?php echo esc_html( $question[1] ); ?></p>
				</div>
			<?php endforeach; ?>
			<?php if ( ! empty( $data['links'] ) ) : ?>
				<fieldset class="ayzeo-field">
					<legend class="ayzeo-label"><?php esc_html_e( 'Pages to cite', 'ayzeo-geo-seo' ); ?></legend>
					<p class="ayzeo-help"><?php esc_html_e( 'The main pages of your site. Untick the ones the page should not link.', 'ayzeo-geo-seo' ); ?></p>
					<?php foreach ( $data['links'] as $page_link ) : ?>
						<label class="ayzeo-checkbox"><input type="checkbox" data-ayzeo-ai-page-link value="<?php echo esc_attr( esc_url_raw( $page_link['url'] ) ); ?>" <?php checked( ! in_array( esc_url_raw( $page_link['url'] ), $answers['excluded'], true ) ); ?>> <span><?php echo esc_html( $page_link['title'] ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<div class="ayzeo-actions">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary" id="ayzeo-ai-page-build"><?php esc_html_e( 'Build the text from my answers', 'ayzeo-geo-seo' ); ?></button>
			</div>
		</form>
	</div>
	<div class="ayzeo-stack">
		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Page text', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<label class="ayzeo-label" for="ayzeo-ai-page-text"><?php esc_html_e( 'Markdown content', 'ayzeo-geo-seo' ); ?></label>
			<textarea id="ayzeo-ai-page-text" class="ayzeo-textarea ayzeo-textarea--code" rows="18" spellcheck="false"><?php echo esc_textarea( $answers['text'] ); ?></textarea>
			<div class="ayzeo-notice ayzeo-notice--warning ayzeo-mt-8" id="ayzeo-ai-page-brackets" role="status" hidden><?php Icons::render( 'warn' ); ?> <span><?php esc_html_e( 'The text has placeholders in square brackets. Replace each one with a fact, or delete the line, before you publish the page.', 'ayzeo-geo-seo' ); ?></span></div>
			<div class="ayzeo-actions ayzeo-mt-16">
				<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="ai-page-save" data-label-update="<?php esc_attr_e( 'Update page draft', 'ayzeo-geo-seo' ); ?>" <?php echo $can_save ? '' : 'hidden'; ?>><?php echo PageDraft::DRAFT === $page_state ? esc_html__( 'Update page draft', 'ayzeo-geo-seo' ) : esc_html__( 'Create page draft', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-action="ai-page-copy"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy text', 'ayzeo-geo-seo' ); ?></button>
				<span class="ayzeo-status" id="ayzeo-ai-page-status" role="status" aria-live="polite"></span>
			</div>
			<p class="ayzeo-text-muted ayzeo-mt-8">
				<?php
				if ( $data['page']['pretty'] ) {
					esc_html_e( 'The draft is a normal WordPress page at /ai-instructions. The plugin never publishes it. Changes in this box are kept when you create or update the draft.', 'ayzeo-geo-seo' );
				} else {
					esc_html_e( 'The draft is a normal WordPress page. The plugin never publishes it. Changes in this box are kept when you create or update the draft. Your site uses plain permalinks: choose another structure under Settings, Permalinks, so that the page gets the address /ai-instructions and the Site Audit can find it.', 'ayzeo-geo-seo' );
				}
				?>
			</p>
		</div>
		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'First draft from Ayzeo', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<?php if ( $data['connected'] ) : ?>
				<p>
					<?php
					/* translators: %s: domain */
					echo esc_html( sprintf( __( 'Ayzeo reads the home page of %s and writes a first draft with AI. The draft goes into the text box and is not published. It can contain mistakes, so check every fact.', 'ayzeo-geo-seo' ), $data['domain'] ) );
					?>
				</p>
				<div class="ayzeo-actions">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="ai-page-ayzeo"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Draft with Ayzeo', 'ayzeo-geo-seo' ); ?></button>
				</div>
				<p class="ayzeo-text-muted ayzeo-mt-8" id="ayzeo-ai-page-limits" role="status">
					<?php
					if ( null !== $data['per_day'] && $data['per_day'] > 0 && '' !== $data['limits_text'] ) {
						echo esc_html( $data['limits_text'] );
					} elseif ( null !== $data['per_day'] && $data['per_day'] > 0 ) {
						/* translators: %s: number of drafts */
						echo esc_html( sprintf( _n( 'At most %s new draft per day.', 'At most %s new drafts per day.', (int) $data['per_day'], 'ayzeo-geo-seo' ), number_format_i18n( (int) $data['per_day'] ) ) );
					}
					?>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'Ayzeo can read your home page and write a first draft with AI. A free Ayzeo account is enough. Create the account, add your website as a project, create an API token in the project settings and save it under Ayzeo, Settings.', 'ayzeo-geo-seo' ); ?></p>
				<div class="ayzeo-actions">
					<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Add API token', 'ayzeo-geo-seo' ); ?></a>
					<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $data['signup_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create a free account', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Preview', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<div id="ayzeo-ai-page-preview" class="ayzeo-prose ayzeo-prose--boxed"></div>
		</div>
	</div>
</div>
