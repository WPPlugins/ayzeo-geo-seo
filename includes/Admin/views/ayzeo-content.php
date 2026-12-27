<?php
/**
 * AI Content screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data see Screens\Content::data()
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Modules\Content\ContentModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

if ( ! $data['connected'] ) {
	echo '<div class="ayzeo-grid ayzeo-grid--2">';
	View::partial(
		'connect-card',
		array(
			'settings_url' => $data['settings_url'],
			'trial_url'    => $data['trial_url'],
			'intro'        => __( 'AI visibility queries and content generation run on the Ayzeo platform. Connecting adds:', 'ayzeo-geo-seo' ),
		)
	);
	echo '</div>';
	return;
}

if ( $data['is_free'] ) {
	View::partial(
		'upgrade-banner',
		array(
			'title' => __( 'AI queries and content pages need a paid plan', 'ayzeo-geo-seo' ),
			'text'  => __( 'Your free Ayzeo account includes the AI draft of your AI instructions page, under Indexing and Crawlers. AI visibility queries and content pages need a paid plan or the free trial. Already upgraded? Press "Refresh info" under Settings.', 'ayzeo-geo-seo' ),
			'href'  => $data['billing_url'],
			'label' => __( 'See plans', 'ayzeo-geo-seo' ),
		)
	);
}

if ( '' !== $data['ai_limit_text'] ) {
	/* translators: %s: limit summary such as "3 of 20 used today" or "Unlimited" */
	$limit_text = sprintf( __( 'AI queries: %s.', 'ayzeo-geo-seo' ), $data['ai_limit_text'] );
} else {
	$limit_text = __( 'Limited to 5 queries per day.', 'ayzeo-geo-seo' );
}
?>
<div class="ayzeo-grid<?php echo $data['is_free'] ? '' : ' ayzeo-grid--2'; ?>">
	<div class="ayzeo-card" id="ayzeo-ai-query-card">
		<?php if ( ! $data['is_free'] ) : ?>
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'AI Visibility Query', 'ayzeo-geo-seo' ); ?></h2>
			<span class="ayzeo-text-muted"><?php echo esc_html( $limit_text ); ?></span>
		</div>
		<p><?php esc_html_e( 'Ask a question the way your customers would and see how the AI answers, which sources it opens and whether your site is among them.', 'ayzeo-geo-seo' ); ?></p>
		<form id="ayzeo-ai-query-form" class="ayzeo-form">
			<div class="ayzeo-field">
				<label class="ayzeo-label" for="ayzeo-ai-query"><?php esc_html_e( 'Your question', 'ayzeo-geo-seo' ); ?></label>
				<div class="ayzeo-input-group">
					<input type="text" id="ayzeo-ai-query" name="query" class="ayzeo-input" maxlength="500" required placeholder="<?php esc_attr_e( 'Which tools help small shops get cited by AI assistants?', 'ayzeo-geo-seo' ); ?>">
					<button type="submit" class="ayzeo-btn ayzeo-btn--primary"><?php esc_html_e( 'Run query', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
			<p class="ayzeo-progress ayzeo-text-muted" data-ayzeo-progress hidden><span class="ayzeo-spinner" aria-hidden="true"></span> <?php esc_html_e( 'Asking the AI model. This can take up to a minute.', 'ayzeo-geo-seo' ); ?></p>
		</form>
		<div id="ayzeo-ai-query-result" class="ayzeo-result" hidden></div>
		<?php endif; ?>

		<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Recent queries', 'ayzeo-geo-seo' ); ?></h3>
		<?php if ( empty( $data['recent_queries'] ) ) : ?>
			<p class="ayzeo-text-muted"><?php $data['is_free'] ? esc_html_e( 'No queries are stored on this site.', 'ayzeo-geo-seo' ) : esc_html_e( 'No queries yet. Run your first one above.', 'ayzeo-geo-seo' ); ?></p>
		<?php else : ?>
			<ul class="ayzeo-list" id="ayzeo-recent-queries">
				<?php foreach ( $data['recent_queries'] as $row ) : ?>
					<?php $item = ContentModule::query_for_browser( $row ); ?>
					<li class="ayzeo-list__item">
						<div class="ayzeo-list__body">
							<strong class="ayzeo-list__title"><?php echo esc_html( $item['query'] ); ?></strong>
							<span class="ayzeo-list__meta">
								<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['created_at'] ) ) ); ?>
								<?php if ( '' !== $item['searchTermUsed'] ) : ?>
									<?php
									/* translators: %s: search term */
									echo esc_html( sprintf( __( 'Search term: %s', 'ayzeo-geo-seo' ), $item['searchTermUsed'] ) );
									?>
								<?php endif; ?>
							</span>
						</div>
						<div class="ayzeo-list__actions">
							<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="view-query" data-result="<?php echo esc_attr( wp_json_encode( $item ) ); ?>"><?php esc_html_e( 'View answer', 'ayzeo-geo-seo' ); ?></button>
							<?php if ( '' !== $item['iframeUrl'] ) : ?>
								<a class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" href="<?php echo esc_url( $item['iframeUrl'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<?php if ( ! $data['is_free'] ) : ?>
	<div class="ayzeo-card" id="ayzeo-content-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Generate AI content', 'ayzeo-geo-seo' ); ?></h2>
			<span class="ayzeo-text-muted"><?php esc_html_e( 'Limited to 3 pages per day.', 'ayzeo-geo-seo' ); ?></span>
		</div>
		<p><?php esc_html_e( 'Ayzeo researches the topic, writes a page optimised for search engines and AI models and adds meta tags and advice. You review it and publish it as a post or page.', 'ayzeo-geo-seo' ); ?></p>
		<form id="ayzeo-content-form" class="ayzeo-form">
			<div class="ayzeo-field">
				<label class="ayzeo-label" for="ayzeo-content-query"><?php esc_html_e( 'Topic or keywords', 'ayzeo-geo-seo' ); ?></label>
				<div class="ayzeo-input-group">
					<input type="text" id="ayzeo-content-query" name="query" class="ayzeo-input" maxlength="300" required placeholder="<?php esc_attr_e( 'best WordPress plugins for AI visibility', 'ayzeo-geo-seo' ); ?>">
					<button type="submit" class="ayzeo-btn ayzeo-btn--primary"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Generate', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
			<p class="ayzeo-progress ayzeo-text-muted" data-ayzeo-progress hidden><span class="ayzeo-spinner" aria-hidden="true"></span> <?php esc_html_e( 'Researching and writing. This takes one to three minutes, please keep this tab open.', 'ayzeo-geo-seo' ); ?></p>
		</form>
		<div class="ayzeo-notice ayzeo-notice--info ayzeo-mt-16"><?php Icons::render( 'info' ); ?> <span><?php esc_html_e( 'Generated pages are drafts of Ayzeo. Check facts and tone before you publish.', 'ayzeo-geo-seo' ); ?></span></div>
	</div>
	<?php endif; ?>
</div>

<div class="ayzeo-card" id="ayzeo-content-list">
	<div class="ayzeo-card__header">
		<h2 class="ayzeo-card__title"><?php esc_html_e( 'Content pages', 'ayzeo-geo-seo' ); ?></h2>
	</div>
	<?php if ( empty( $data['recent_content'] ) ) : ?>
		<?php
		View::partial(
			'empty-state',
			array(
				'icon'  => 'file',
				'title' => __( 'No content pages yet', 'ayzeo-geo-seo' ),
				'text'  => $data['is_free'] ? '' : __( 'Generate your first page above. It appears here with its markdown, SEO tags and advice.', 'ayzeo-geo-seo' ),
			)
		);
		?>
	<?php else : ?>
		<div class="ayzeo-table-wrap">
			<table class="ayzeo-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Topic', 'ayzeo-geo-seo' ); ?></th>
						<th><?php esc_html_e( 'Created', 'ayzeo-geo-seo' ); ?></th>
						<th class="ayzeo-table__actions"><?php esc_html_e( 'Actions', 'ayzeo-geo-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['recent_content'] as $row ) : ?>
						<?php $item = ContentModule::content_for_browser( $row ); ?>
						<tr>
							<td><strong><?php echo esc_html( $item['query'] ); ?></strong></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['created_at'] ) ) ); ?></td>
							<td class="ayzeo-table__actions">
								<div class="ayzeo-actions ayzeo-actions--end">
									<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="view-content" data-content="<?php echo esc_attr( wp_json_encode( $item ) ); ?>"><?php esc_html_e( 'View details', 'ayzeo-geo-seo' ); ?></button>
									<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="copy-content" data-content="<?php echo esc_attr( wp_json_encode( $item ) ); ?>"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy markdown', 'ayzeo-geo-seo' ); ?></button>
									<button type="button" class="ayzeo-btn ayzeo-btn--primary ayzeo-btn--sm" data-ayzeo-action="create-post" data-content="<?php echo esc_attr( wp_json_encode( $item ) ); ?>"><?php esc_html_e( 'Create post', 'ayzeo-geo-seo' ); ?></button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>

<div class="ayzeo-modal ayzeo-modal--wide" id="ayzeo-content-modal" hidden>
	<div class="ayzeo-modal__backdrop" data-ayzeo-close></div>
	<div class="ayzeo-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ayzeo-content-modal-title">
		<div class="ayzeo-modal__header">
			<h2 class="ayzeo-modal__title" id="ayzeo-content-modal-title"><?php esc_html_e( 'Content details', 'ayzeo-geo-seo' ); ?></h2>
			<button type="button" class="ayzeo-modal__close" data-ayzeo-close aria-label="<?php esc_attr_e( 'Close', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button>
		</div>
		<div class="ayzeo-modal__body">
			<div class="ayzeo-tabs ayzeo-tabs--inline" role="tablist">
				<button type="button" class="ayzeo-tab is-active" role="tab" data-ayzeo-tab="advice" aria-selected="true"><?php esc_html_e( 'Advice', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-tab" role="tab" data-ayzeo-tab="markdown" aria-selected="false"><?php esc_html_e( 'Content', 'ayzeo-geo-seo' ); ?></button>
				<button type="button" class="ayzeo-tab" role="tab" data-ayzeo-tab="seo" aria-selected="false"><?php esc_html_e( 'SEO tags', 'ayzeo-geo-seo' ); ?></button>
			</div>
			<div class="ayzeo-tab-panel" data-ayzeo-tab-panel="advice">
				<div id="ayzeo-content-advice" class="ayzeo-prose ayzeo-prose--boxed"></div>
			</div>
			<div class="ayzeo-tab-panel" data-ayzeo-tab-panel="markdown" hidden>
				<div id="ayzeo-content-preview" class="ayzeo-prose ayzeo-prose--boxed"></div>
				<div class="ayzeo-actions ayzeo-mt-8">
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="copy-field" data-field="contentMarkdown"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy markdown', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
			<div class="ayzeo-tab-panel" data-ayzeo-tab-panel="seo" hidden>
				<pre id="ayzeo-content-seo" class="ayzeo-code-block"></pre>
				<div class="ayzeo-actions ayzeo-mt-8">
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="copy-field" data-field="seoHtml"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy SEO tags', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
		</div>
		<div class="ayzeo-modal__footer">
			<a class="ayzeo-btn ayzeo-btn--ghost" id="ayzeo-content-modal-open" href="#" target="_blank" rel="noopener noreferrer" hidden><?php esc_html_e( 'View on Ayzeo', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
			<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="create-post-from-modal"><?php esc_html_e( 'Create post', 'ayzeo-geo-seo' ); ?></button>
		</div>
	</div>
</div>

<div class="ayzeo-modal ayzeo-modal--wide" id="ayzeo-post-modal" hidden>
	<div class="ayzeo-modal__backdrop" data-ayzeo-close></div>
	<div class="ayzeo-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ayzeo-post-modal-title">
		<div class="ayzeo-modal__header">
			<h2 class="ayzeo-modal__title" id="ayzeo-post-modal-title"><?php esc_html_e( 'Create post', 'ayzeo-geo-seo' ); ?></h2>
			<button type="button" class="ayzeo-modal__close" data-ayzeo-close aria-label="<?php esc_attr_e( 'Close', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button>
		</div>
		<form id="ayzeo-post-form" class="ayzeo-modal__body ayzeo-split">
			<div class="ayzeo-split__side">
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-post-title"><?php esc_html_e( 'Title', 'ayzeo-geo-seo' ); ?></label>
					<input type="text" id="ayzeo-post-title" name="title" class="ayzeo-input" required>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-post-type"><?php esc_html_e( 'Type', 'ayzeo-geo-seo' ); ?></label>
					<select id="ayzeo-post-type" name="post_type" class="ayzeo-select">
						<?php foreach ( $data['post_types'] as $type_key => $type_label ) : ?>
							<option value="<?php echo esc_attr( $type_key ); ?>"><?php echo esc_html( $type_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-post-status"><?php esc_html_e( 'Status', 'ayzeo-geo-seo' ); ?></label>
					<select id="ayzeo-post-status" name="status" class="ayzeo-select">
						<option value="draft"><?php esc_html_e( 'Draft', 'ayzeo-geo-seo' ); ?></option>
						<option value="publish"><?php esc_html_e( 'Published', 'ayzeo-geo-seo' ); ?></option>
					</select>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-checkbox"><input type="checkbox" id="ayzeo-post-seo" name="include_seo" value="1" checked> <?php esc_html_e( 'Store the generated SEO meta tags with the post', 'ayzeo-geo-seo' ); ?></label>
				</div>
				<p class="ayzeo-text-muted" id="ayzeo-post-summary"></p>
				<input type="hidden" name="content_id" id="ayzeo-post-content-id">
				<div class="ayzeo-actions">
					<button type="submit" class="ayzeo-btn ayzeo-btn--primary"><?php esc_html_e( 'Create', 'ayzeo-geo-seo' ); ?></button>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-close><?php esc_html_e( 'Cancel', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>
			<div class="ayzeo-split__main">
				<span class="ayzeo-label"><?php esc_html_e( 'Preview', 'ayzeo-geo-seo' ); ?></span>
				<div id="ayzeo-post-preview" class="ayzeo-prose ayzeo-prose--boxed"></div>
			</div>
		</form>
	</div>
</div>

<div class="ayzeo-modal ayzeo-modal--wide" id="ayzeo-query-modal" hidden>
	<div class="ayzeo-modal__backdrop" data-ayzeo-close></div>
	<div class="ayzeo-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ayzeo-query-modal-title">
		<div class="ayzeo-modal__header">
			<h2 class="ayzeo-modal__title" id="ayzeo-query-modal-title"><?php esc_html_e( 'AI answer', 'ayzeo-geo-seo' ); ?></h2>
			<button type="button" class="ayzeo-modal__close" data-ayzeo-close aria-label="<?php esc_attr_e( 'Close', 'ayzeo-geo-seo' ); ?>"><?php Icons::render( 'close' ); ?></button>
		</div>
		<div class="ayzeo-modal__body" id="ayzeo-query-modal-body"></div>
	</div>
</div>
