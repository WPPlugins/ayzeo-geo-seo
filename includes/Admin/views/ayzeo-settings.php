<?php
/**
 * Settings screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data see Screens\Settings::data()
 */

use Ayzeo\WP\Admin\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$project  = $data['project'];
$settings = $data['settings'];
$diag     = $data['diagnostics'];
?>
<div class="ayzeo-grid ayzeo-grid--sidebar">
	<div class="ayzeo-stack">
		<div class="ayzeo-card" id="ayzeo-connection">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Connection', 'ayzeo-geo-seo' ); ?></h2>
				<?php if ( $data['connected'] ) : ?>
					<span class="ayzeo-badge ayzeo-badge--good"><?php esc_html_e( 'Connected', 'ayzeo-geo-seo' ); ?></span>
				<?php else : ?>
					<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Not connected', 'ayzeo-geo-seo' ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( $data['connected'] ) : ?>
				<dl class="ayzeo-dl">
					<dt><?php esc_html_e( 'Project', 'ayzeo-geo-seo' ); ?></dt>
					<dd><strong><?php echo esc_html( $project['name'] ); ?></strong></dd>
					<dt><?php esc_html_e( 'Domain', 'ayzeo-geo-seo' ); ?></dt>
					<dd><code><?php echo esc_html( $project['domain'] ); ?></code></dd>
					<dt><?php esc_html_e( 'Plan', 'ayzeo-geo-seo' ); ?></dt>
					<dd><span class="ayzeo-badge ayzeo-badge--accent"><?php echo esc_html( $data['plan_label'] ); ?></span>
					<?php
					if ( $data['is_pro'] ) :
						?>
						<span class="ayzeo-text-muted"><?php esc_html_e( 'GEO dashboard included', 'ayzeo-geo-seo' ); ?></span><?php endif; ?></dd>
					<?php if ( '' !== $data['connected_at'] ) : ?>
						<dt><?php esc_html_e( 'Connected since', 'ayzeo-geo-seo' ); ?></dt>
						<dd><?php echo esc_html( $data['connected_at'] ); ?></dd>
					<?php endif; ?>
					<?php if ( '' !== $data['updated_at'] ) : ?>
						<dt><?php esc_html_e( 'Project info refreshed', 'ayzeo-geo-seo' ); ?></dt>
						<dd><?php echo esc_html( $data['updated_at'] ); ?></dd>
					<?php endif; ?>
					<?php if ( '' !== $data['limits']['ai_queries'] || '' !== $data['limits']['scans'] ) : ?>
						<dt><?php esc_html_e( 'Daily limits', 'ayzeo-geo-seo' ); ?></dt>
						<dd>
							<?php if ( '' !== $data['limits']['ai_queries'] ) : ?>
								<span class="ayzeo-text-muted"><?php esc_html_e( 'AI queries:', 'ayzeo-geo-seo' ); ?></span> <?php echo esc_html( $data['limits']['ai_queries'] ); ?><br>
							<?php endif; ?>
							<?php if ( '' !== $data['limits']['scans'] ) : ?>
								<span class="ayzeo-text-muted"><?php esc_html_e( 'Platform scans:', 'ayzeo-geo-seo' ); ?></span> <?php echo esc_html( $data['limits']['scans'] ); ?>
							<?php endif; ?>
							<?php if ( '' !== $data['limits']['drafts'] ) : ?>
								<br><span class="ayzeo-text-muted"><?php esc_html_e( 'AI instructions page drafts:', 'ayzeo-geo-seo' ); ?></span> <?php echo esc_html( $data['limits']['drafts'] ); ?>
							<?php endif; ?>
						</dd>
					<?php endif; ?>
					<?php if ( ! empty( $data['models']['enabled'] ) ) : ?>
						<dt><?php esc_html_e( 'AI models', 'ayzeo-geo-seo' ); ?></dt>
						<dd>
							<?php echo esc_html( implode( ', ', $data['models']['enabled'] ) ); ?>
							<?php if ( $data['models']['runnable'] !== $data['models']['enabled'] ) : ?>
								<br><span class="ayzeo-text-muted">
									<?php
									/* translators: %s: comma separated model keys */
									echo esc_html( sprintf( __( 'Available for AI queries: %s', 'ayzeo-geo-seo' ), empty( $data['models']['runnable'] ) ? __( 'none', 'ayzeo-geo-seo' ) : implode( ', ', $data['models']['runnable'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</dd>
					<?php endif; ?>
					<dt><?php esc_html_e( 'Last API call', 'ayzeo-geo-seo' ); ?></dt>
					<dd><?php echo '' !== $data['last_call'] ? esc_html( $data['last_call'] ) : esc_html__( 'None yet', 'ayzeo-geo-seo' ); ?></dd>
					<dt><?php esc_html_e( 'Token', 'ayzeo-geo-seo' ); ?></dt>
					<dd><code>****<?php echo esc_html( $data['token_hint'] ); ?></code></dd>
				</dl>
				<div class="ayzeo-actions ayzeo-mt-16">
					<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['deep_links']['dashboard'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Dashboard', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
					<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $data['deep_links']['apiTokens'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'API tokens', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
					<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $data['deep_links']['billing'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Billing', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
					<span class="ayzeo-grow"></span>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-action="refresh-project"><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Refresh info', 'ayzeo-geo-seo' ); ?></button>
					<button type="button" class="ayzeo-btn ayzeo-btn--danger" data-ayzeo-action="disconnect"><?php esc_html_e( 'Disconnect', 'ayzeo-geo-seo' ); ?></button>
				</div>
				<hr class="ayzeo-hr">
			<?php else : ?>
				<ol class="ayzeo-steps ayzeo-steps--compact">
					<li class="ayzeo-step"><span class="ayzeo-step__num">1</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Create an account on ayzeo.com and add your website as a project.', 'ayzeo-geo-seo' ); ?></strong><p><?php esc_html_e( 'A free account is enough for the AI draft of your AI instructions page. Deep scans, AI queries and content pages need a paid plan or the free trial.', 'ayzeo-geo-seo' ); ?></p></div></li>
					<li class="ayzeo-step"><span class="ayzeo-step__num">2</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Open Project settings, API tokens and create a token.', 'ayzeo-geo-seo' ); ?></strong></div></li>
					<li class="ayzeo-step"><span class="ayzeo-step__num">3</span><div class="ayzeo-step__body"><strong><?php esc_html_e( 'Paste the token below, test it and save.', 'ayzeo-geo-seo' ); ?></strong></div></li>
				</ol>
			<?php endif; ?>

			<form id="ayzeo-token-form" class="ayzeo-form" autocomplete="off">
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-token"><?php echo $data['connected'] ? esc_html__( 'Replace API token', 'ayzeo-geo-seo' ) : esc_html__( 'API token', 'ayzeo-geo-seo' ); ?></label>
					<div class="ayzeo-input-group">
						<input type="password" id="ayzeo-token" name="token" class="ayzeo-input ayzeo-input--code" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Paste your Ayzeo API token', 'ayzeo-geo-seo' ); ?>">
						<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="test-token"><?php esc_html_e( 'Test token', 'ayzeo-geo-seo' ); ?></button>
						<button type="submit" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="save-token"><?php esc_html_e( 'Save and connect', 'ayzeo-geo-seo' ); ?></button>
					</div>
					<p class="ayzeo-help"><?php esc_html_e( 'The token is stored in your WordPress database and only sent to ayzeo.com.', 'ayzeo-geo-seo' ); ?></p>
				</div>
				<div id="ayzeo-token-status" class="ayzeo-notice" role="status" aria-live="polite" hidden></div>
			</form>
		</div>

		<form class="ayzeo-card" id="ayzeo-preferences" method="post" action="<?php echo esc_url( $data['save_action'] ); ?>">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Preferences', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<input type="hidden" name="action" value="ayzeo_save_settings">
			<?php wp_nonce_field( $data['nonce_action'] ); ?>

			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Site Audit', 'ayzeo-geo-seo' ); ?></h3>
			<div class="ayzeo-field-row">
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-audit-page-count"><?php esc_html_e( 'Pages per audit', 'ayzeo-geo-seo' ); ?></label>
					<input type="number" id="ayzeo-audit-page-count" name="ayzeo[audit_page_count]" class="ayzeo-input ayzeo-input--short" min="5" max="100" step="1" value="<?php echo esc_attr( $settings['audit_page_count'] ); ?>">
					<p class="ayzeo-help"><?php esc_html_e( '5 to 100. The audit picks your most important pages first.', 'ayzeo-geo-seo' ); ?></p>
				</div>
				<div class="ayzeo-field">
					<span class="ayzeo-label"><?php esc_html_e( 'Schedule', 'ayzeo-geo-seo' ); ?></span>
					<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[weekly_audit]" value="1" <?php checked( ! empty( $settings['weekly_audit'] ) ); ?>> <?php esc_html_e( 'Run the audit once a week', 'ayzeo-geo-seo' ); ?></label>
				</div>
			</div>

			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Bing and IndexNow', 'ayzeo-geo-seo' ); ?></h3>
			<?php if ( $data['has_sections'] ) : ?>
				<?php
				/**
				 * Renders extra settings sections inside the preferences form.
				 * Field names must use the ayzeo[<key>] shape.
				 *
				 * @param array                  $settings Current settings.
				 * @param \Ayzeo\WP\Admin\Screen $screen   Settings screen.
				 */
				do_action( 'ayzeo_settings_sections', $settings, $data['screen'] );
				?>
			<?php else : ?>
				<p class="ayzeo-text-muted"><?php esc_html_e( 'IndexNow submission settings appear here once the IndexNow module is installed.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>

			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Display', 'ayzeo-geo-seo' ); ?></h3>
			<div class="ayzeo-field-row">
				<div class="ayzeo-field">
					<span class="ayzeo-label"><?php esc_html_e( 'List tables', 'ayzeo-geo-seo' ); ?></span>
					<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[columns_enabled]" value="1" <?php checked( ! empty( $settings['columns_enabled'] ) ); ?>> <?php esc_html_e( 'Show Ayzeo columns on Posts and Pages', 'ayzeo-geo-seo' ); ?></label>
				</div>
				<div class="ayzeo-field">
					<label class="ayzeo-label" for="ayzeo-refresh-interval"><?php esc_html_e( 'Refresh Overview data every', 'ayzeo-geo-seo' ); ?></label>
					<select id="ayzeo-refresh-interval" name="ayzeo[refresh_interval]" class="ayzeo-select ayzeo-input--short">
						<?php foreach ( array( 5, 15, 30, 60 ) as $minutes ) : ?>
							<option value="<?php echo esc_attr( $minutes ); ?>" <?php selected( (int) $settings['refresh_interval'], $minutes ); ?>>
								<?php
								/* translators: %d: minutes */
								echo esc_html( sprintf( _n( '%d minute', '%d minutes', $minutes, 'ayzeo-geo-seo' ), $minutes ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="ayzeo-actions ayzeo-mt-16">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary"><?php esc_html_e( 'Save preferences', 'ayzeo-geo-seo' ); ?></button>
			</div>
		</form>
	</div>

	<div class="ayzeo-stack">
		<div class="ayzeo-card" id="ayzeo-diagnostics">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Diagnostics', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<dl class="ayzeo-dl ayzeo-dl--tight">
				<dt><?php esc_html_e( 'Plugin', 'ayzeo-geo-seo' ); ?></dt>
				<dd><?php echo esc_html( $diag['plugin_version'] ); ?></dd>
				<dt><?php esc_html_e( 'WordPress', 'ayzeo-geo-seo' ); ?></dt>
				<dd><?php echo esc_html( $diag['wp_version'] ); ?>
				<?php
				if ( $diag['multisite'] ) :
					?>
					<span class="ayzeo-badge ayzeo-badge--warn"><?php esc_html_e( 'Multisite: single-site only', 'ayzeo-geo-seo' ); ?></span><?php endif; ?></dd>
				<dt><?php esc_html_e( 'PHP', 'ayzeo-geo-seo' ); ?></dt>
				<dd><?php echo esc_html( $diag['php_version'] ); ?></dd>
				<dt><?php esc_html_e( 'Extensions', 'ayzeo-geo-seo' ); ?></dt>
				<dd>
					<?php foreach ( $diag['extensions'] as $name => $ok ) : ?>
						<span class="ayzeo-badge ayzeo-badge--<?php echo $ok ? 'good' : 'bad'; ?>"><?php echo esc_html( $name ); ?></span>
					<?php endforeach; ?>
				</dd>
				<dt><?php esc_html_e( 'Loopback', 'ayzeo-geo-seo' ); ?></dt>
				<dd id="ayzeo-loopback">
					<?php if ( $diag['loopback'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--<?php echo $diag['loopback']['ok'] ? 'good' : 'bad'; ?>"><?php echo $diag['loopback']['ok'] ? esc_html__( 'OK', 'ayzeo-geo-seo' ) : esc_html__( 'Failed', 'ayzeo-geo-seo' ); ?></span>
						<span class="ayzeo-text-muted">
							<?php
							/* translators: 1: HTTP status, 2: milliseconds */
							echo esc_html( sprintf( __( 'HTTP %1$d, %2$d ms', 'ayzeo-geo-seo' ), (int) $diag['loopback']['status'], (int) $diag['loopback']['ms'] ) );
							?>
							<?php if ( '' !== $diag['loopback']['message'] ) : ?>
								<br><?php echo esc_html( $diag['loopback']['message'] ); ?>
							<?php endif; ?>
						</span>
					<?php else : ?>
						<span class="ayzeo-text-muted"><?php esc_html_e( 'Not tested yet', 'ayzeo-geo-seo' ); ?></span>
					<?php endif; ?>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="loopback-test"><?php esc_html_e( 'Run test', 'ayzeo-geo-seo' ); ?></button>
				</dd>
				<dt><?php esc_html_e( 'WP-Cron', 'ayzeo-geo-seo' ); ?></dt>
				<dd>
					<?php if ( $diag['cron_disabled'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--warn"><?php esc_html_e( 'Disabled', 'ayzeo-geo-seo' ); ?></span>
						<span class="ayzeo-text-muted"><?php esc_html_e( 'DISABLE_WP_CRON is set. Scheduled audits and submissions need a system cron that calls wp-cron.php.', 'ayzeo-geo-seo' ); ?></span>
					<?php else : ?>
						<span class="ayzeo-badge ayzeo-badge--good"><?php esc_html_e( 'Enabled', 'ayzeo-geo-seo' ); ?></span>
					<?php endif; ?>
					<?php if ( empty( $diag['cron_events'] ) ) : ?>
						<span class="ayzeo-text-muted"><?php esc_html_e( 'No plugin events scheduled.', 'ayzeo-geo-seo' ); ?></span>
					<?php else : ?>
						<ul class="ayzeo-plain-list">
							<?php foreach ( $diag['cron_events'] as $hook => $event ) : ?>
								<li><code><?php echo esc_html( $hook ); ?></code> <span class="ayzeo-text-muted"><?php echo '' !== $event['next'] ? esc_html( $event['next'] ) : esc_html__( 'not scheduled', 'ayzeo-geo-seo' ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</dd>
			</dl>
			<h3 class="ayzeo-card__subtitle"><?php esc_html_e( 'Debug info', 'ayzeo-geo-seo' ); ?></h3>
			<textarea id="ayzeo-debug-info" class="ayzeo-textarea ayzeo-textarea--code" rows="10" readonly><?php echo esc_textarea( $data['debug_text'] ); ?></textarea>
			<div class="ayzeo-actions ayzeo-mt-8">
				<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="copy-debug"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy debug info', 'ayzeo-geo-seo' ); ?></button>
			</div>
		</div>
	</div>
</div>
