<?php
/**
 * AI crawler robots.txt helper module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Robots;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Module;
use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;
use Ayzeo\WP\Modules\IndexNow\SiteRobots;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appends explicit "User-agent: <bot>" groups for the bundled AI crawlers to
 * the virtual robots.txt (Allow: / for allowed bots, Disallow: / for bots the
 * user switched off) and shows the block to paste when a physical robots.txt
 * exists. Option ayzeo_robots (Settings). Tab "AI crawlers" on Indexing and
 * Crawlers (priority 20). AJAX: ayzeo_robots_save, ayzeo_robots_rerun.
 */
final class RobotsModule extends Module {

	const TAB_ID       = 'robots';
	const STYLE_HANDLE = 'ayzeo-robots';

	/**
	 * Settings.
	 *
	 * @var Settings|null
	 */
	private $settings = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'robots';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'robots_txt', array( $this, 'filter_robots' ), 99, 2 );
		add_filter( 'ayzeo_indexing_tabs', array( $this, 'add_tab' ) );

		Ajax::register( 'ayzeo_robots_save', array( $this, 'ajax_save' ) );
		Ajax::register( 'ayzeo_robots_rerun', array( $this, 'ajax_rerun' ) );
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}

	/**
	 * robots_txt filter: appends the AI crawler groups.
	 *
	 * @param string $output Existing output.
	 * @param string $public blog_public value.
	 * @return string
	 */
	public function filter_robots( $output, $public ) {
		// Core passes the raw option ("0"/"1") up to 6.x and a bool from 7.1.
		if ( empty( $public ) || '0' === (string) $public || ! $this->settings()->is_enabled() ) {
			return $output;
		}
		$known = $this->known_tokens();
		return RobotsTxtFilter::apply( $output, $this->allowed_tokens( $known ), $this->blocked_tokens( $known ) );
	}

	/**
	 * Tokens known without touching the platform: bundled plus stored lists.
	 *
	 * @return string[]
	 */
	private function known_tokens() {
		$settings = $this->settings();
		return array_values( array_unique( array_merge( BotList::bundled_tokens(), $settings->allowed_bots(), $settings->blocked_bots() ) ) );
	}

	/**
	 * Allowed tokens among the known ones.
	 *
	 * @param string[] $known Known tokens.
	 * @return string[]
	 */
	private function allowed_tokens( array $known ) {
		$settings = $this->settings();
		return array_values(
			array_filter(
				$known,
				function ( $token ) use ( $settings ) {
					return $settings->is_allowed( $token );
				}
			)
		);
	}

	/**
	 * Blocked tokens among the known ones.
	 *
	 * @param string[] $known Known tokens.
	 * @return string[]
	 */
	private function blocked_tokens( array $known ) {
		$settings = $this->settings();
		return array_values(
			array_filter(
				$known,
				function ( $token ) use ( $settings ) {
					return ! $settings->is_allowed( $token );
				}
			)
		);
	}

	/**
	 * Adds the "AI crawlers" tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[] = array(
			'id'          => self::TAB_ID,
			'label'       => __( 'AI crawlers', 'ayzeo-geo-seo' ),
			'description' => __( 'Declare an explicit policy for every AI crawler in your robots.txt so models and AI search engines can read and cite your site.', 'ayzeo-geo-seo' ),
			'priority'    => 20,
			'script'      => 'robots',
			'enqueue'     => array( $this, 'enqueue_style' ),
			'render'      => array( $this, 'render_tab' ),
		);
		return $tabs;
	}

	/**
	 * Module stylesheet.
	 *
	 * @return void
	 */
	public function enqueue_style() {
		wp_enqueue_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/robots.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public function render_tab() {
		View::render( 'robots-tab', $this->state(), __DIR__ . '/views' );
	}

	/**
	 * Everything the tab and the script need.
	 *
	 * @return array
	 */
	public function state() {
		$settings  = $this->settings();
		$connected = $this->project()->is_connected();
		$bots      = BotList::all( $connected ? $this->api() : null );
		$known     = array_values( array_unique( array_merge( array_column( $bots, 'token' ), $settings->blocked_bots() ) ) );
		$allowed   = $this->allowed_tokens( $known );
		$blocked   = $this->blocked_tokens( $known );
		$physical  = PasteBlock::is_needed();
		$content   = SiteRobots::content();
		$robots    = new RobotsTxt( $content );
		$ai        = $robots->allowsAiCrawlers();
		$decl      = $robots->checkAiBotDeclarations();

		$block = $physical ? PasteBlock::missing( $content, $allowed, $blocked ) : RobotsTxtFilter::block( $allowed, $blocked );
		if ( $physical && '' === $block ) {
			$block_note = __( 'Your robots.txt already declares every bot. Nothing to paste.', 'ayzeo-geo-seo' );
		} else {
			$block_note = '';
		}

		return array(
			'enabled'       => $settings->is_enabled(),
			'groups'        => BotList::group( $bots ),
			'majors'        => BotList::majors(),
			'key_bots'      => BotList::key_bots(),
			'blocked'       => $blocked,
			'allowed'       => $allowed,
			'physical'      => $physical,
			'path'          => PasteBlock::path(),
			'block'         => $block,
			'block_note'    => $block_note,
			'robots_url'    => home_url( '/robots.txt' ),
			'connected'     => $connected,
			'health_check'  => $connected && ! $this->project()->is_free(),
			'refreshed_at'  => (string) $settings->all()['refreshed_at'],
			'verdict'       => array(
				'allows_ai'         => (bool) $ai['allowed'],
				'major_blocked'     => $ai['majorBlocked'],
				'explicit_policy'   => (bool) $decl['hasExplicitPolicy'],
				'explicit_count'    => (int) $decl['explicitCount'],
				'key_bots_explicit' => (int) $decl['keyBotsExplicit'],
				'per_bot'           => $decl['perBotStatus'],
			),
			'audit_hooked'  => has_action( 'ayzeo_audit_request_run' ),
			'health_hooked' => has_action( 'ayzeo_analysis_request_scan' ),
		);
	}

	/**
	 * Saves the toggle and the per-bot selection.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_save( Request $request ) {
		$connected = $this->project()->is_connected();
		$known     = array_column( BotList::all( $connected ? $this->api() : null ), 'token' );
		$allowed   = array_map( 'sanitize_key', $request->text_list( 'allowed_bots' ) );

		$this->settings()->update( $request->bool( 'enabled' ), $allowed, $known );
		$state = $this->state();

		$majors_blocked = array_values( array_intersect( BotList::majors(), $state['blocked'] ) );
		if ( ! $state['enabled'] ) {
			$message = __( 'Saved. The helper is off; robots.txt is left as it is.', 'ayzeo-geo-seo' );
		} elseif ( count( $majors_blocked ) >= 2 ) {
			$message = sprintf(
				/* translators: %s: bot names */
				__( 'Saved. You block %s, so the platform check "Allows AI crawlers" fails for this site.', 'ayzeo-geo-seo' ),
				implode( ', ', $majors_blocked )
			);
		} elseif ( $state['physical'] ) {
			$message = __( 'Saved. Paste the block into your robots.txt file; WordPress cannot edit it for you.', 'ayzeo-geo-seo' );
		} else {
			$message = __( 'Saved. Your robots.txt now declares every AI crawler explicitly.', 'ayzeo-geo-seo' );
		}

		return array(
			'message' => $message,
			'state'   => array(
				'enabled'  => $state['enabled'],
				'blocked'  => $state['blocked'],
				'block'    => $state['block'],
				'physical' => $state['physical'],
				'verdict'  => $state['verdict'],
			),
		);
	}

	/**
	 * Asks the Site Audit or the platform scan to run again.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_rerun( Request $request ) {
		$target = $request->key( 'target' );
		if ( 'audit' === $target ) {
			if ( ! has_action( 'ayzeo_audit_request_run' ) ) {
				throw new AjaxError( esc_html__( 'The Site Audit is not available in this version yet.', 'ayzeo-geo-seo' ), 'not_found', 404 );
			}
			/**
			 * Asks the Site Audit module to run a fresh audit.
			 */
			do_action( 'ayzeo_audit_request_run' );
			return array( 'message' => __( 'Site Audit requested. Open the Site Audit screen to follow it.', 'ayzeo-geo-seo' ) );
		}
		if ( 'health' === $target ) {
			if ( ! $this->project()->is_connected() ) {
				throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), 'no_token', 400 );
			}
			if ( ! has_action( 'ayzeo_analysis_request_scan' ) ) {
				throw new AjaxError( esc_html__( 'The platform health check is not available in this version yet.', 'ayzeo-geo-seo' ), 'not_found', 404 );
			}
			/**
			 * Asks the Analysis module to scan a URL on the platform.
			 *
			 * @param string $url URL to scan.
			 */
			do_action( 'ayzeo_analysis_request_scan', home_url( '/' ) );
			return array( 'message' => __( 'Ayzeo health check requested for your home page. The result appears on the Overview when it is done.', 'ayzeo-geo-seo' ) );
		}
		throw new AjaxError( esc_html__( 'Unknown target.', 'ayzeo-geo-seo' ) );
	}
}
