<?php
/**
 * Overview screen: three states (not connected, connected, Pro).
 *
 * @package AyzeoGeoSeo
 * @var array $data see Screens\Overview::data()
 */

use Ayzeo\WP\Admin\Icons;
use Ayzeo\WP\Admin\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$project = $data['project'];
$state   = $data['state'];
?>
<?php if ( $data['show_upgrade'] ) : ?>
	<?php
	View::partial(
		'upgrade-banner',
		array(
			'title' => __( 'GEO Overview needs the Pro plan', 'ayzeo-geo-seo' ),
			'text'  => __( 'Pro adds AI visibility share, mention and citation rates, competitor ranking and prompt tracking, right here in WordPress.', 'ayzeo-geo-seo' ),
			'href'  => $data['deep_links']['billing'],
			'label' => __( 'See plans', 'ayzeo-geo-seo' ),
		)
	);
	?>
<?php endif; ?>

<?php if ( 'pro' === $state ) : ?>
	<?php if ( $data['has_geo_section'] ) : ?>
		<?php
		/**
		 * Renders the GEO section (KPIs, trend, competitors, prompts) for Pro projects.
		 *
		 * @param array $context connected, pro, screen.
		 */
		do_action( 'ayzeo_overview_geo', $data['context'] );
		?>
	<?php else : ?>
		<div class="ayzeo-card ayzeo-card--muted">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'GEO Overview', 'ayzeo-geo-seo' ); ?></h2>
				<a class="ayzeo-link ayzeo-link--external" href="<?php echo esc_url( $data['deep_links']['citationAnalytics'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open citation analytics', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
			</div>
			<p class="ayzeo-text-muted"><?php esc_html_e( 'Visibility, mention and citation KPIs arrive in this spot with the next plugin update. Until then the full analysis is on ayzeo.com.', 'ayzeo-geo-seo' ); ?></p>
		</div>
	<?php endif; ?>
<?php endif; ?>

<div class="ayzeo-grid ayzeo-grid--2">
	<?php if ( 'disconnected' === $state ) : ?>
		<?php
		View::partial(
			'connect-card',
			array(
				'settings_url' => $data['settings_url'],
				'trial_url'    => $data['deep_links']['trial'],
				'intro'        => __( 'Everything on this side runs on your server. Connecting adds the Ayzeo platform on top: AI checks with suggested fixes, one-click fixes and AI visibility.', 'ayzeo-geo-seo' ),
			)
		);
		?>
	<?php else : ?>
		<div class="ayzeo-card" id="ayzeo-project-card">
			<div class="ayzeo-card__header">
				<h2 class="ayzeo-card__title"><?php esc_html_e( 'Connected project', 'ayzeo-geo-seo' ); ?></h2>
				<a class="ayzeo-link" href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Manage connection', 'ayzeo-geo-seo' ); ?></a>
			</div>
			<dl class="ayzeo-dl">
				<dt><?php esc_html_e( 'Project', 'ayzeo-geo-seo' ); ?></dt>
				<dd><strong><?php echo esc_html( $project['name'] ); ?></strong></dd>
				<dt><?php esc_html_e( 'Domain', 'ayzeo-geo-seo' ); ?></dt>
				<dd><code><?php echo esc_html( $project['domain'] ); ?></code></dd>
				<dt><?php esc_html_e( 'Plan', 'ayzeo-geo-seo' ); ?></dt>
				<dd><span class="ayzeo-badge ayzeo-badge--accent"><?php echo esc_html( $data['plan_label'] ); ?></span></dd>
				<?php if ( ! empty( $project['enabledModels'] ) ) : ?>
					<dt><?php esc_html_e( 'AI models', 'ayzeo-geo-seo' ); ?></dt>
					<dd><?php echo esc_html( implode( ', ', array_map( 'ucfirst', $project['enabledModels'] ) ) ); ?></dd>
				<?php endif; ?>
				<dt><?php esc_html_e( 'Tracked prompts', 'ayzeo-geo-seo' ); ?></dt>
				<dd>
					<?php echo esc_html( number_format_i18n( (int) $project['promptCount'] ) ); ?>
					<a class="ayzeo-link ayzeo-link--external ayzeo-ml-16" href="<?php echo esc_url( $data['deep_links']['prompts'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				</dd>
			</dl>
			<div class="ayzeo-actions ayzeo-mt-16">
				<a class="ayzeo-btn ayzeo-btn--secondary" href="<?php echo esc_url( $data['deep_links']['dashboard'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Dashboard', 'ayzeo-geo-seo' ); ?> <?php Icons::render( 'external' ); ?></a>
				<a class="ayzeo-btn ayzeo-btn--ghost" href="<?php echo esc_url( $data['content_url'] ); ?>"><?php esc_html_e( 'AI Content', 'ayzeo-geo-seo' ); ?></a>
			</div>
		</div>
	<?php endif; ?>

	<?php
	/**
	 * Renders cards on the Overview grid. Echo one or more <div class="ayzeo-card">.
	 *
	 * @param array $context connected, pro, screen.
	 */
	do_action( 'ayzeo_overview_cards', $data['context'] );
	?>

	<div class="ayzeo-card">
		<div class="ayzeo-card__header">
			<h2 class="ayzeo-card__title"><?php esc_html_e( 'Next steps', 'ayzeo-geo-seo' ); ?></h2>
		</div>
		<ol class="ayzeo-steps ayzeo-steps--compact">
			<li class="ayzeo-step">
				<span class="ayzeo-step__num">1</span>
				<div class="ayzeo-step__body">
					<a href="<?php echo esc_url( $data['indexing_url'] ); ?>"><?php esc_html_e( 'Publish an llms.txt', 'ayzeo-geo-seo' ); ?></a>
					<p><?php esc_html_e( 'Tell AI assistants what your site is about in plain text.', 'ayzeo-geo-seo' ); ?></p>
				</div>
			</li>
			<li class="ayzeo-step">
				<span class="ayzeo-step__num">2</span>
				<div class="ayzeo-step__body">
					<a href="<?php echo esc_url( $data['audit_url'] ); ?>"><?php esc_html_e( 'Run the Site Audit', 'ayzeo-geo-seo' ); ?></a>
					<p><?php esc_html_e( 'Check titles, structured data, headings and crawler access of your key pages.', 'ayzeo-geo-seo' ); ?></p>
				</div>
			</li>
			<li class="ayzeo-step">
				<span class="ayzeo-step__num">3</span>
				<div class="ayzeo-step__body">
					<?php if ( 'disconnected' === $state ) : ?>
						<a href="<?php echo esc_url( $data['settings_url'] ); ?>"><?php esc_html_e( 'Connect Ayzeo for AI checks', 'ayzeo-geo-seo' ); ?></a>
						<p><?php esc_html_e( 'Deep scans, AI visibility queries and content pages need a connected project.', 'ayzeo-geo-seo' ); ?></p>
					<?php elseif ( 'pro' === $state ) : ?>
						<a href="<?php echo esc_url( $data['deep_links']['prompts'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Track the prompts your customers ask', 'ayzeo-geo-seo' ); ?></a>
						<p><?php esc_html_e( 'More tracked prompts make the visibility, mention and citation rates above more reliable.', 'ayzeo-geo-seo' ); ?></p>
					<?php elseif ( $data['is_free'] ) : ?>
						<a href="<?php echo esc_url( $data['ai_page_url'] ); ?>"><?php esc_html_e( 'Create your AI instructions page', 'ayzeo-geo-seo' ); ?></a>
						<p><?php esc_html_e( 'Ayzeo writes a first draft from your home page. Your free account includes it.', 'ayzeo-geo-seo' ); ?></p>
					<?php else : ?>
						<a href="<?php echo esc_url( $data['content_url'] ); ?>"><?php esc_html_e( 'Ask an AI model about your market', 'ayzeo-geo-seo' ); ?></a>
						<p><?php esc_html_e( 'See whether your site shows up in the answer and where the sources point.', 'ayzeo-geo-seo' ); ?></p>
					<?php endif; ?>
				</div>
			</li>
		</ol>
	</div>
</div>
