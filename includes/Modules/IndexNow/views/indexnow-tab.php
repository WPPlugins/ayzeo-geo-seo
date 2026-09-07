<?php
/**
 * IndexNow tab on the Indexing and Crawlers screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data state, post_types, rows, statuses, bing_url, cron_off
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$state    = $data['state'];
$stats    = $state['stats'];
$has_conf = ! empty( $state['conflicts'] );
?>
<div class="ayzeo-grid ayzeo-grid--sidebar" id="ayzeo-indexnow" data-ayzeo-indexnow-enabled="<?php echo $state['enabled'] ? '1' : '0'; ?>">
	<div class="ayzeo-stack">
		<form class="ayzeo-card" id="ayzeo-indexnow-form" method="post">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Automatic submission', 'ayzeo-geo-seo' ); ?></h2>
				<span id="ayzeo-indexnow-state-badge">
					<?php if ( $state['enabled'] && $state['paused'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--warn"><?php esc_html_e( 'Paused', 'ayzeo-geo-seo' ); ?></span>
					<?php elseif ( $state['enabled'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--good"><?php esc_html_e( 'On', 'ayzeo-geo-seo' ); ?></span>
					<?php else : ?>
						<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Off', 'ayzeo-geo-seo' ); ?></span>
					<?php endif; ?>
				</span>
			</div>

			<?php if ( $state['enabled'] && $state['paused'] ) : ?>
				<div class="ayzeo-notice ayzeo-notice--error" id="ayzeo-indexnow-paused">
					<?php Icons::render( 'fail' ); ?>
					<span>
						<?php esc_html_e( 'Submissions are paused: the IndexNow endpoint answered 403, which means it could not verify your key file. Check that the key location below resolves, then resume.', 'ayzeo-geo-seo' ); ?>
						<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="indexnow-resume"><?php esc_html_e( 'Verify key and resume', 'ayzeo-geo-seo' ); ?></button>
					</span>
				</div>
			<?php endif; ?>

			<?php if ( ! $state['site_public'] ) : ?>
				<div class="ayzeo-notice ayzeo-notice--warning">
					<?php Icons::render( 'warn' ); ?>
					<span>
						<?php
						printf(
							/* translators: %s: link to Settings, Reading */
							esc_html__( 'Search engine visibility is discouraged under %s, so nothing is submitted until you switch it back on.', 'ayzeo-geo-seo' ),
							'<a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Settings, Reading', 'ayzeo-geo-seo' ) . '</a>'
						);
						?>
					</span>
				</div>
			<?php endif; ?>

			<?php if ( $data['cron_off'] ) : ?>
				<div class="ayzeo-notice ayzeo-notice--info">
					<?php Icons::render( 'info' ); ?>
					<span><?php esc_html_e( 'DISABLE_WP_CRON is set. Submissions go out when your system cron calls wp-cron.php, or when you press "Send pending now".', 'ayzeo-geo-seo' ); ?></span>
				</div>
			<?php endif; ?>

			<div class="ayzeo-notice ayzeo-notice--warning" id="ayzeo-indexnow-conflicts" <?php echo $has_conf ? '' : 'hidden'; ?>>
				<?php Icons::render( 'warn' ); ?>
				<span>
					<strong><?php esc_html_e( 'Another plugin already submits to IndexNow on this site.', 'ayzeo-geo-seo' ); ?></strong>
					<span id="ayzeo-indexnow-conflict-list">
						<?php foreach ( $state['conflicts'] as $conflict ) : ?>
							<span class="ayzeo-indexnow-conflict"><?php echo esc_html( $conflict['label'] ); ?><span class="ayzeo-text-muted"> (<?php echo esc_html( $conflict['reason'] ); ?>)</span></span>
						<?php endforeach; ?>
					</span>
					<?php esc_html_e( 'Two integrations mean two keys; the engine accepts submissions with the losing key and silently drops them. Keep one integration, or enable Ayzeo anyway if you know what you are doing.', 'ayzeo-geo-seo' ); ?>
					<label class="ayzeo-checkbox ayzeo-mt-8"><input type="checkbox" name="override" value="1" <?php checked( $state['coexist_override'] ); ?>> <?php esc_html_e( 'Enable anyway', 'ayzeo-geo-seo' ); ?></label>
				</span>
			</div>

			<div class="ayzeo-field">
				<label class="ayzeo-checkbox ayzeo-indexnow-toggle"><input type="checkbox" name="enabled" value="1" <?php checked( $state['enabled'] ); ?>> <strong><?php esc_html_e( 'Submit URLs to IndexNow automatically', 'ayzeo-geo-seo' ); ?></strong></label>
				<p class="ayzeo-help"><?php esc_html_e( 'Bing, Yandex, Naver, Seznam and Yep share IndexNow submissions. ChatGPT search runs on the Bing index, so fresh pages get a chance to be cited days earlier.', 'ayzeo-geo-seo' ); ?></p>
			</div>

			<div class="ayzeo-field-row">
				<div class="ayzeo-field">
					<span class="ayzeo-label"><?php esc_html_e( 'Post types', 'ayzeo-geo-seo' ); ?></span>
					<input type="hidden" name="form_sent" value="1">
					<?php foreach ( $data['post_types'] as $type_key => $type_label ) : ?>
						<label class="ayzeo-checkbox ayzeo-indexnow-type"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $type_key ); ?>" <?php checked( in_array( $type_key, $state['post_types'], true ) ); ?>> <?php echo esc_html( $type_label ); ?> <code><?php echo esc_html( $type_key ); ?></code></label>
					<?php endforeach; ?>
				</div>
				<div class="ayzeo-field">
					<span class="ayzeo-label"><?php esc_html_e( 'Triggers', 'ayzeo-geo-seo' ); ?></span>
					<label class="ayzeo-checkbox"><input type="checkbox" name="submit_on_update" value="1" <?php checked( $state['submit_on_update'] ); ?>> <?php esc_html_e( 'Submit again when a published page is updated', 'ayzeo-geo-seo' ); ?></label>
					<label class="ayzeo-checkbox"><input type="checkbox" name="submit_on_unpublish" value="1" <?php checked( $state['submit_on_unpublish'] ); ?>> <?php esc_html_e( 'Submit removed URLs (unpublished, trashed, deleted) so engines drop them', 'ayzeo-geo-seo' ); ?></label>
					<p class="ayzeo-help"><?php esc_html_e( 'Publishing always submits. Drafts, private, password protected and noindex pages are never submitted.', 'ayzeo-geo-seo' ); ?></p>
				</div>
			</div>

			<div class="ayzeo-actions ayzeo-mt-16">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary" id="ayzeo-indexnow-save"><?php esc_html_e( 'Save', 'ayzeo-geo-seo' ); ?></button>
				<span class="ayzeo-status" id="ayzeo-indexnow-status" role="status" aria-live="polite"></span>
			</div>
		</form>

		<div class="ayzeo-card" id="ayzeo-indexnow-log-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Submission log', 'ayzeo-geo-seo' ); ?></h2>
				<div class="ayzeo-actions">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary ayzeo-btn--sm" data-ayzeo-action="indexnow-bulk" <?php disabled( ! $state['enabled'] ); ?>><?php esc_html_e( 'Submit all published URLs now', 'ayzeo-geo-seo' ); ?></button>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="indexnow-dispatch" <?php disabled( ! $state['enabled'] ); ?>><?php esc_html_e( 'Send pending now', 'ayzeo-geo-seo' ); ?></button>
				</div>
			</div>

			<div class="ayzeo-grid ayzeo-grid--4 ayzeo-indexnow-stats" id="ayzeo-indexnow-stats">
				<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Sent, 7 days', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value" data-ayzeo-stat="sent"><?php echo esc_html( number_format_i18n( $stats['sent'] ) ); ?></span></div>
				<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Pending', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value" data-ayzeo-stat="pending"><?php echo esc_html( number_format_i18n( $stats['pending'] ) ); ?></span></div>
				<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Failed, 7 days', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value" data-ayzeo-stat="failed"><?php echo esc_html( number_format_i18n( $stats['failed'] ) ); ?></span></div>
				<div class="ayzeo-kpi"><span class="ayzeo-kpi__label"><?php esc_html_e( 'Next dispatch', 'ayzeo-geo-seo' ); ?></span><span class="ayzeo-kpi__value ayzeo-kpi__value--text" data-ayzeo-stat="next_run" title="<?php echo esc_attr( $state['next_run'] ); ?>"><?php echo '' !== $state['next_run_relative'] ? esc_html( $state['next_run_relative'] ) : esc_html__( 'none', 'ayzeo-geo-seo' ); ?></span></div>
			</div>

			<div class="ayzeo-row ayzeo-indexnow-filters">
				<label class="ayzeo-label" for="ayzeo-indexnow-filter-status"><?php esc_html_e( 'Status', 'ayzeo-geo-seo' ); ?></label>
				<select id="ayzeo-indexnow-filter-status" class="ayzeo-select ayzeo-input--short" data-ayzeo-filter="status">
					<option value=""><?php esc_html_e( 'All', 'ayzeo-geo-seo' ); ?></option>
					<?php foreach ( $data['statuses'] as $status_key => $status_label ) : ?>
						<option value="<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( $status_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="ayzeo-label" for="ayzeo-indexnow-filter-action"><?php esc_html_e( 'Action', 'ayzeo-geo-seo' ); ?></label>
				<select id="ayzeo-indexnow-filter-action" class="ayzeo-select ayzeo-input--short" data-ayzeo-filter="action">
					<option value=""><?php esc_html_e( 'All', 'ayzeo-geo-seo' ); ?></option>
					<option value="add"><?php esc_html_e( 'Add', 'ayzeo-geo-seo' ); ?></option>
					<option value="remove"><?php esc_html_e( 'Remove', 'ayzeo-geo-seo' ); ?></option>
				</select>
				<span class="ayzeo-grow"></span>
				<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="indexnow-refresh"><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Refresh', 'ayzeo-geo-seo' ); ?></button>
			</div>

			<div class="ayzeo-table-wrap ayzeo-indexnow-table">
				<table class="ayzeo-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'URL', 'ayzeo-geo-seo' ); ?></th>
							<th><?php esc_html_e( 'Action', 'ayzeo-geo-seo' ); ?></th>
							<th><?php esc_html_e( 'Status', 'ayzeo-geo-seo' ); ?></th>
							<th class="ayzeo-table__num"><?php esc_html_e( 'HTTP', 'ayzeo-geo-seo' ); ?></th>
							<th><?php esc_html_e( 'When', 'ayzeo-geo-seo' ); ?></th>
						</tr>
					</thead>
					<tbody id="ayzeo-indexnow-rows">
						<?php View::render( 'log-rows', array( 'rows' => $data['rows'] ), __DIR__ ); ?>
					</tbody>
				</table>
			</div>

			<details class="ayzeo-indexnow-legend ayzeo-mt-16">
				<summary><?php esc_html_e( 'What the statuses and answers mean', 'ayzeo-geo-seo' ); ?></summary>
				<dl class="ayzeo-dl ayzeo-dl--tight ayzeo-mt-8">
					<?php foreach ( $data['statuses'] as $status_key => $status_label ) : ?>
						<dt><?php echo esc_html( $status_label ); ?></dt>
						<dd><?php echo esc_html( \Ayzeo\WP\Modules\IndexNow\Dispatcher::explain_status( $status_key ) ); ?></dd>
					<?php endforeach; ?>
					<?php foreach ( array( 200, 202, 400, 403, 422, 429, 500, 0 ) as $http_code ) : ?>
						<dt><?php echo 0 === $http_code ? esc_html__( 'No answer', 'ayzeo-geo-seo' ) : esc_html( 'HTTP ' . $http_code ); ?></dt>
						<dd><?php echo esc_html( \Ayzeo\WP\Modules\IndexNow\Dispatcher::explain_http( $http_code ) ); ?></dd>
					<?php endforeach; ?>
				</dl>
			</details>
		</div>
	</div>

	<div class="ayzeo-stack">
		<div class="ayzeo-card" id="ayzeo-indexnow-key-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Key', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<?php if ( '' === $state['key'] ) : ?>
				<p class="ayzeo-text-muted"><?php esc_html_e( 'A key is generated the first time you enable IndexNow. Engines fetch it from your site to prove that you control the domain; it is not a secret.', 'ayzeo-geo-seo' ); ?></p>
			<?php else : ?>
				<dl class="ayzeo-dl">
					<dt><?php esc_html_e( 'Key', 'ayzeo-geo-seo' ); ?></dt>
					<dd><code class="ayzeo-indexnow-key" id="ayzeo-indexnow-key"><?php echo esc_html( $state['key'] ); ?></code></dd>
					<dt><?php esc_html_e( 'Location', 'ayzeo-geo-seo' ); ?></dt>
					<dd><a class="ayzeo-link ayzeo-link--external ayzeo-indexnow-location" id="ayzeo-indexnow-location" href="<?php echo esc_url( $state['key_location'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $state['key_location'] ); ?> <?php Icons::render( 'external' ); ?></a></dd>
					<dt><?php esc_html_e( 'Hosted as', 'ayzeo-geo-seo' ); ?></dt>
					<dd id="ayzeo-indexnow-mode"><?php echo esc_html( $state['key_mode_label'] ); ?></dd>
					<?php if ( '' !== $state['key_created'] ) : ?>
						<dt><?php esc_html_e( 'Created', 'ayzeo-geo-seo' ); ?></dt>
						<dd><?php echo esc_html( $state['key_created'] ); ?></dd>
					<?php endif; ?>
				</dl>
				<div class="ayzeo-actions ayzeo-mt-16">
					<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="indexnow-verify"><?php Icons::render( 'shield' ); ?> <?php esc_html_e( 'Verify key file', 'ayzeo-geo-seo' ); ?></button>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-action="indexnow-rotate"><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Generate new key', 'ayzeo-geo-seo' ); ?></button>
				</div>
				<div id="ayzeo-indexnow-verify-result" class="ayzeo-notice ayzeo-mt-16" role="status" aria-live="polite" hidden></div>
			<?php endif; ?>
		</div>

		<div class="ayzeo-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Bing Webmaster Tools', 'ayzeo-geo-seo' ); ?></h2>
				<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['bing_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
			</div>
			<p class="ayzeo-text-muted"><?php esc_html_e( 'Three steps to see your submissions arrive:', 'ayzeo-geo-seo' ); ?></p>
			<ol class="ayzeo-steps ayzeo-steps--compact">
				<li class="ayzeo-step"><span class="ayzeo-step__num">1</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Enable IndexNow here and press "Verify key file".', 'ayzeo-geo-seo' ); ?></strong></div></li>
				<li class="ayzeo-step"><span class="ayzeo-step__num">2</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Add and verify your site in Bing Webmaster Tools (import from Google Search Console takes one click).', 'ayzeo-geo-seo' ); ?></strong></div></li>
				<li class="ayzeo-step"><span class="ayzeo-step__num">3</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Open "IndexNow" in the left menu: submitted URLs appear there within minutes of the first dispatch.', 'ayzeo-geo-seo' ); ?></strong></div></li>
			</ol>
		</div>
	</div>
</div>
