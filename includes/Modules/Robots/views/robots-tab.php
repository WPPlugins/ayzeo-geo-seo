<?php
/**
 * AI crawlers tab on the Indexing and Crawlers screen.
 *
 * @package AyzeoGeoSeo
 * @var array $data see RobotsModule::state()
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Modules\Robots\BotList;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$verdict        = $data['verdict'];
$majors_blocked = array_values( array_intersect( $data['majors'], $data['blocked'] ) );
?>
<div class="ayzeo-grid ayzeo-grid--sidebar" id="ayzeo-robots" data-ayzeo-majors="<?php echo esc_attr( implode( ',', $data['majors'] ) ); ?>">
	<div class="ayzeo-stack">
		<form class="ayzeo-card" id="ayzeo-robots-form" method="post">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Allow AI crawlers', 'ayzeo-geo-seo' ); ?></h2>
				<span id="ayzeo-robots-state-badge">
					<?php if ( $data['enabled'] ) : ?>
						<span class="ayzeo-badge ayzeo-badge--good"><?php esc_html_e( 'On', 'ayzeo-geo-seo' ); ?></span>
					<?php else : ?>
						<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Off', 'ayzeo-geo-seo' ); ?></span>
					<?php endif; ?>
				</span>
			</div>

			<div class="ayzeo-field">
				<label class="ayzeo-checkbox ayzeo-robots-toggle"><input type="checkbox" name="enabled" value="1" <?php checked( $data['enabled'] ); ?>> <strong><?php esc_html_e( 'Declare a policy for every AI crawler in robots.txt', 'ayzeo-geo-seo' ); ?></strong></label>
				<p class="ayzeo-help"><?php esc_html_e( 'Each bot gets its own group: "Allow: /" for bots you leave on, "Disallow: /" for bots you switch off. Your existing rules stay untouched.', 'ayzeo-geo-seo' ); ?></p>
			</div>

			<div class="ayzeo-notice ayzeo-notice--warning" id="ayzeo-robots-major-warning" <?php echo empty( $majors_blocked ) ? 'hidden' : ''; ?>>
				<?php Icons::render( 'warn' ); ?>
				<span><?php esc_html_e( 'Blocking gptbot, claudebot, google-extended or perplexitybot removes you from the answers of ChatGPT, Claude, Gemini and Perplexity. Two or more of them blocked fails the platform check "Allows AI crawlers".', 'ayzeo-geo-seo' ); ?></span>
			</div>

			<?php foreach ( $data['groups'] as $purpose => $bots ) : ?>
				<?php $purpose_info = BotList::purpose_label( $purpose ); ?>
				<h3 class="ayzeo-card__subtitle"><?php echo esc_html( $purpose_info['label'] ); ?></h3>
				<p class="ayzeo-text-muted"><?php echo esc_html( $purpose_info['text'] ); ?></p>
				<div class="ayzeo-bot-grid">
					<?php foreach ( $bots as $bot ) : ?>
						<?php
						$is_major = in_array( $bot['token'], $data['majors'], true );
						$is_key   = in_array( $bot['token'], $data['key_bots'], true );
						$is_on    = ! in_array( $bot['token'], $data['blocked'], true );
						$per_bot  = isset( $verdict['per_bot'][ $bot['token'] ] ) ? $verdict['per_bot'][ $bot['token'] ] : 'not-addressed';
						?>
						<label class="ayzeo-bot<?php echo $is_on ? ' is-on' : ' is-off'; ?>">
							<input type="checkbox" name="allowed_bots[]" value="<?php echo esc_attr( $bot['token'] ); ?>" <?php checked( $is_on ); ?> data-major="<?php echo $is_major ? '1' : '0'; ?>">
							<span class="ayzeo-bot__body">
								<span class="ayzeo-bot__token"><?php echo esc_html( $bot['token'] ); ?></span>
								<span class="ayzeo-bot__vendor"><?php echo esc_html( $bot['vendor'] ); ?></span>
								<?php if ( $is_major ) : ?>
									<span class="ayzeo-badge ayzeo-badge--accent"><?php esc_html_e( 'Major', 'ayzeo-geo-seo' ); ?></span>
								<?php elseif ( $is_key ) : ?>
									<span class="ayzeo-badge ayzeo-badge--neutral"><?php esc_html_e( 'Key bot', 'ayzeo-geo-seo' ); ?></span>
								<?php endif; ?>
								<span class="ayzeo-bot__status ayzeo-text-muted" data-ayzeo-bot-status="<?php echo esc_attr( $bot['token'] ); ?>">
									<?php
									switch ( $per_bot ) {
										case 'explicit-allow':
											esc_html_e( 'explicit allow in robots.txt', 'ayzeo-geo-seo' );
											break;
										case 'explicit-disallow':
											esc_html_e( 'explicit disallow in robots.txt', 'ayzeo-geo-seo' );
											break;
										case 'wildcard-only':
											esc_html_e( 'covered by the * group only', 'ayzeo-geo-seo' );
											break;
										default:
											esc_html_e( 'not mentioned in robots.txt', 'ayzeo-geo-seo' );
									}
									?>
								</span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>

			<div class="ayzeo-actions ayzeo-mt-16">
				<button type="submit" class="ayzeo-btn ayzeo-btn--primary" id="ayzeo-robots-save"><?php esc_html_e( 'Save', 'ayzeo-geo-seo' ); ?></button>
				<span class="ayzeo-status" id="ayzeo-robots-status" role="status" aria-live="polite"></span>
				<span class="ayzeo-grow"></span>
				<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="robots-rerun" data-target="audit"><?php Icons::render( 'refresh' ); ?> <?php esc_html_e( 'Re-run Site Audit', 'ayzeo-geo-seo' ); ?></button>
				<?php if ( $data['health_check'] ) : ?>
					<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-action="robots-rerun" data-target="health"><?php Icons::render( 'spark' ); ?> <?php esc_html_e( 'Re-run Ayzeo health check', 'ayzeo-geo-seo' ); ?></button>
				<?php endif; ?>
			</div>
		</form>
	</div>

	<div class="ayzeo-stack">
		<div class="ayzeo-card" id="ayzeo-robots-preview">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php echo $data['physical'] ? esc_html__( 'Paste into your robots.txt', 'ayzeo-geo-seo' ) : esc_html__( 'Added to your robots.txt', 'ayzeo-geo-seo' ); ?></h2>
				<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['robots_url'] ); ?>" target="_blank" rel="noopener noreferrer">/robots.txt <?php Icons::render( 'external' ); ?></a>
			</div>
			<?php if ( $data['physical'] ) : ?>
				<div class="ayzeo-notice ayzeo-notice--info">
					<?php Icons::render( 'info' ); ?>
					<span>
						<?php
						printf(
							/* translators: %s: file path */
							esc_html__( 'A physical robots.txt exists at %s. Your web server answers /robots.txt directly, so WordPress cannot add the block for you. Copy it and append it to the file.', 'ayzeo-geo-seo' ),
							'<code>' . esc_html( $data['path'] ) . '</code>'
						);
						?>
					</span>
				</div>
			<?php elseif ( ! $data['enabled'] ) : ?>
				<p class="ayzeo-text-muted"><?php esc_html_e( 'The helper is off. Switch it on to add this block to the robots.txt WordPress serves.', 'ayzeo-geo-seo' ); ?></p>
			<?php endif; ?>
			<p class="ayzeo-text-muted" id="ayzeo-robots-block-note" <?php echo '' === $data['block_note'] ? 'hidden' : ''; ?>><?php echo esc_html( $data['block_note'] ); ?></p>
			<textarea id="ayzeo-robots-block" class="ayzeo-textarea ayzeo-textarea--code" rows="14" readonly spellcheck="false"><?php echo esc_textarea( $data['block'] ); ?></textarea>
			<div class="ayzeo-actions ayzeo-mt-8">
				<button type="button" class="ayzeo-btn ayzeo-btn--secondary" data-ayzeo-action="robots-copy"><?php Icons::render( 'copy' ); ?> <?php esc_html_e( 'Copy block', 'ayzeo-geo-seo' ); ?></button>
			</div>
		</div>

		<div class="ayzeo-card" id="ayzeo-robots-verdict">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Platform checks', 'ayzeo-geo-seo' ); ?></h2>
			</div>
			<div class="ayzeo-check ayzeo-check--<?php echo $verdict['allows_ai'] ? 'pass' : 'fail'; ?>" data-ayzeo-verdict="allows_ai">
				<span class="ayzeo-check__icon"><?php Icons::render( $verdict['allows_ai'] ? 'check' : 'fail' ); ?></span>
				<span class="ayzeo-check__body">
					<span class="ayzeo-check__label"><?php esc_html_e( 'Allows AI crawlers', 'ayzeo-geo-seo' ); ?></span>
					<span class="ayzeo-check__evidence" data-ayzeo-verdict-text="allows_ai">
						<?php
						if ( empty( $verdict['major_blocked'] ) ) {
							esc_html_e( 'No major AI crawler is blocked.', 'ayzeo-geo-seo' );
						} else {
							/* translators: %s: bot names */
							printf( esc_html__( 'Blocked majors: %s. More than one blocked fails this check.', 'ayzeo-geo-seo' ), esc_html( implode( ', ', $verdict['major_blocked'] ) ) );
						}
						?>
					</span>
				</span>
			</div>
			<div class="ayzeo-check ayzeo-check--<?php echo $verdict['explicit_policy'] ? 'pass' : 'warn'; ?>" data-ayzeo-verdict="explicit_policy">
				<span class="ayzeo-check__icon"><?php Icons::render( $verdict['explicit_policy'] ? 'check' : 'warn' ); ?></span>
				<span class="ayzeo-check__body">
					<span class="ayzeo-check__label"><?php esc_html_e( 'Explicit AI bot policy', 'ayzeo-geo-seo' ); ?></span>
					<span class="ayzeo-check__evidence" data-ayzeo-verdict-text="explicit_policy">
						<?php
						printf(
							/* translators: 1: number of key bots with their own group, 2: number of bots with their own group */
							esc_html__( '%1$d of 5 key bots and %2$d bots in total have their own group. Three key bots with an explicit rule turn this check green; the helper declares all of them.', 'ayzeo-geo-seo' ),
							(int) $verdict['key_bots_explicit'],
							(int) $verdict['explicit_count']
						);
						?>
					</span>
				</span>
			</div>
			<p class="ayzeo-text-muted ayzeo-text-small ayzeo-mt-16"><?php esc_html_e( 'These are the same rules the Ayzeo scanner applies. Re-run the Site Audit after saving to see them in your score.', 'ayzeo-geo-seo' ); ?></p>
		</div>
	</div>
</div>
