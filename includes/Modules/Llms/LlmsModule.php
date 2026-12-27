<?php
/**
 * llms.txt module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Api\UrlNormalizer;
use Ayzeo\WP\Module;
use Ayzeo\WP\Modules\Analysis\AnalysisModule;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves /llms.txt from the ayzeo_llms_txt_content option and, when the owner
 * publishes it, /llms-full.txt from its stored copy. Provides the editor tab
 * on the Indexing and Crawlers screen. A public request only reads options;
 * files are built by cron events (Rebuild), a draft by the button on the tab.
 *
 * AJAX: ayzeo_save_llms_txt (llms_txt), ayzeo_run_llms_txt_analysis
 * (platform scan of the home URL, stores suggested_llmstxt_content),
 * ayzeo_llms_generate (local draft, not stored), ayzeo_llms_settings
 * (setting, on), ayzeo_llms_resume, ayzeo_llms_rebuild_full, ayzeo_llms_status.
 */
final class LlmsModule extends Module {

	const OPTION         = State::OPTION_FILE;
	const QUERY_VAR      = 'ayzeo_llms_txt';
	const FULL_QUERY_VAR = 'ayzeo_llms_full_txt';
	const RULE           = '^llms\.txt$';
	const FULL_RULE      = '^llms-full\.txt$';

	/**
	 * Stored state.
	 *
	 * @var State|null
	 */
	private $state = null;

	/**
	 * Scheduler.
	 *
	 * @var Scheduler|null
	 */
	private $scheduler = null;

	/**
	 * Background build.
	 *
	 * @var Rebuild|null
	 */
	private $rebuild = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'llms';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'add_query_vars' ) );
		add_filter( 'rewrite_rules_array', array( $this, 'add_rewrite_rules' ) );
		// After the plugins that keep visitors out of the whole site: they decide about these addresses as well.
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), PHP_INT_MAX );
		add_filter( 'redirect_canonical', array( $this, 'prevent_canonical_redirect' ), 10, 2 );
		add_filter( 'ayzeo_indexing_tabs', array( $this, 'add_tab' ) );

		Ajax::register( 'ayzeo_save_llms_txt', array( $this, 'ajax_save' ) );
		Ajax::register( 'ayzeo_run_llms_txt_analysis', array( $this, 'ajax_generate' ) );
		Ajax::register( 'ayzeo_llms_generate', array( $this, 'ajax_generate_local' ) );
		Ajax::register( 'ayzeo_llms_settings', array( $this, 'ajax_settings' ) );
		Ajax::register( 'ayzeo_llms_resume', array( $this, 'ajax_resume' ) );
		Ajax::register( 'ayzeo_llms_rebuild_full', array( $this, 'ajax_rebuild_full' ) );
		Ajax::register( 'ayzeo_llms_status', array( $this, 'status' ) );

		add_action( Scheduler::HOOK_AUTO, array( $this, 'run_auto' ) );
		add_action( Scheduler::HOOK_FULL, array( $this, 'run_full' ) );
		add_action( Scheduler::HOOK_STEP, array( $this, 'run_step' ) );
		add_action( Scheduler::HOOK_CHECK, array( $this, 'run_check' ) );
		add_action( Scheduler::HOOK_CHECK_NEXT, array( $this, 'run_check' ) );
		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
			add_action( $hook . self::OPTION, array( $this, 'on_file_changed' ), 10, 0 );
		}
		add_action( 'update_option_blog_public', array( $this, 'on_visibility_changed' ), 10, 0 );
		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 10, 0 );
		add_action( 'ayzeo_upgraded', array( $this, 'add_default_settings' ) );
		$watcher = new PostWatcher( $this->state(), $this->scheduler(), array( $this, 'visitor_may_read' ) );
		$watcher->register();
	}

	/**
	 * Stored state.
	 *
	 * @return State
	 */
	public function state() {
		if ( null === $this->state ) {
			$this->state = new State();
		}
		return $this->state;
	}

	/**
	 * Scheduler.
	 *
	 * @return Scheduler
	 */
	public function scheduler() {
		if ( null === $this->scheduler ) {
			$this->scheduler = new Scheduler( $this->state() );
		}
		return $this->scheduler;
	}

	/**
	 * Background build.
	 *
	 * @return Rebuild
	 */
	public function rebuild() {
		if ( null === $this->rebuild ) {
			$this->rebuild = new Rebuild( $this->state(), $this->scheduler(), $this->generator() );
		}
		return $this->rebuild;
	}

	/**
	 * Daily check of the published pages.
	 *
	 * @return array<string,string>
	 */
	public function cron_events() {
		return array( Scheduler::HOOK_CHECK => 'daily' );
	}

	/**
	 * Generator.
	 *
	 * @return Generator
	 */
	private function generator() {
		return new Generator( $this->plugin->get( Settings::class ), $this->state() );
	}

	/**
	 * Whether a visitor may read a post (PostWatcher).
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function visitor_may_read( $post_id ) {
		return $this->generator()->allows( $post_id );
	}

	/**
	 * Stores the default switches, so that public requests find them among
	 * the autoloaded options instead of asking the database.
	 *
	 * @return void
	 */
	public function add_default_settings() {
		add_option( State::OPTION_SETTINGS, State::default_settings(), '', true );
	}

	/**
	 * A page can have become private while the plugin was off, so the stored
	 * llms-full.txt goes and both files are built again. Plugin::activate()
	 * writes the rewrite rules afterwards.
	 *
	 * @return void
	 */
	public function activate() {
		if ( $this->state()->publish_full() ) {
			$this->state()->delete_full();
		}
		$this->request_builds();
	}

	/**
	 * Clears the single events, a started run and the lock. Plugin::deactivate()
	 * writes the rewrite rules afterwards, then without the ones added here.
	 *
	 * @return void
	 */
	public function deactivate() {
		remove_filter( 'rewrite_rules_array', array( $this, 'add_rewrite_rules' ) );
		$this->stop_builds();
		$this->scheduler()->cancel( Scheduler::HOOK_CHECK_NEXT );
		delete_option( Scheduler::OPTION_LOCK );
	}

	/**
	 * Asks for a check of the pages and a build of what is switched on, with
	 * the usual pause after the last one.
	 *
	 * @return void
	 */
	private function request_builds() {
		if ( Visibility::site_is_public() && ( $this->state()->publish_full() || $this->state()->keep_updated() ) ) {
			$this->scheduler()->request_check();
		}
	}

	/**
	 * Drops every waiting build.
	 *
	 * @return void
	 */
	private function stop_builds() {
		$this->rebuild()->abort();
		$this->scheduler()->cancel_auto();
		$this->scheduler()->cancel( Scheduler::HOOK_FULL );
	}

	/**
	 * Stored content.
	 *
	 * @return string
	 */
	public function content() {
		return (string) get_option( self::OPTION, '' );
	}

	/**
	 * Public URL of the file.
	 *
	 * @return string
	 */
	public function url() {
		return home_url( '/llms.txt' );
	}

	/**
	 * Public URL of llms-full.txt.
	 *
	 * @return string
	 */
	public function full_url() {
		return home_url( '/llms-full.txt' );
	}

	/**
	 * Registers the query vars.
	 *
	 * @return void
	 */
	public function add_query_vars() {
		add_rewrite_tag( '%' . self::QUERY_VAR . '%', '1' );
		if ( $this->state()->publish_full() ) {
			add_rewrite_tag( '%' . self::FULL_QUERY_VAR . '%', '1' );
		}
	}

	/**
	 * Puts the rules in front when WordPress writes its rules. Each address
	 * has a rule only while there is something to serve, so that it behaves
	 * as if the feature was not there otherwise and another plugin can use it.
	 *
	 * @param array $rules Rules.
	 * @return array
	 */
	public function add_rewrite_rules( $rules ) {
		return array_merge( $this->wanted_rules(), array_diff_key( (array) $rules, $this->wanted_rules() ) );
	}

	/**
	 * Rules for the current state.
	 *
	 * @return array
	 */
	private function wanted_rules() {
		$rules = array();
		if ( $this->has_content() ) {
			$rules[ self::RULE ] = 'index.php?' . self::QUERY_VAR . '=1';
		}
		if ( $this->state()->publish_full() ) {
			$rules[ self::FULL_RULE ] = 'index.php?' . self::FULL_QUERY_VAR . '=1';
		}
		return $rules;
	}

	/**
	 * Has WordPress write its rules again on the next request when ours do
	 * not fit the current state. Without pretty permalinks there are none.
	 * A public request passes true: a missing rule stays missing then, since
	 * another plugin that puts its own in place would have the rules written
	 * again and again.
	 *
	 * @param bool $only_remove Only when a rule of ours has to go.
	 * @return void
	 */
	private function sync_rules( $only_remove = false ) {
		$stored = get_option( 'rewrite_rules' );
		if ( ! is_array( $stored ) ) {
			return;
		}
		$ours = array_intersect( array_intersect_key( $stored, array_flip( array( self::RULE, self::FULL_RULE ) ) ), array( 'index.php?' . self::QUERY_VAR . '=1', 'index.php?' . self::FULL_QUERY_VAR . '=1' ) );
		if ( $only_remove && ! array_diff_key( $ours, $this->wanted_rules() ) ) {
			return;
		}
		if ( $ours != $this->wanted_rules() ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the order does not matter.
			delete_option( 'rewrite_rules' );
		}
	}

	/**
	 * Whether there is an llms.txt to serve.
	 *
	 * @return bool
	 */
	private function has_content() {
		return '' !== trim( $this->content() );
	}

	/**
	 * The live file was written by a save, a fix or the Ayzeo draft.
	 *
	 * @return void
	 */
	public function on_file_changed() {
		$this->sync_rules();
		// A new text has not been released for replacement.
		$this->state()->allow_replace( false );
	}

	/**
	 * Settings, Reading, "Discourage search engines" changed.
	 *
	 * @return void
	 */
	public function on_visibility_changed() {
		if ( Visibility::site_is_public() ) {
			$this->request_builds();
			return;
		}
		// Every page is noindex now.
		$this->stop_builds();
		if ( $this->state()->publish_full() ) {
			$this->state()->delete_full();
		}
	}

	/**
	 * Another plugin was switched on. It can put a login wall around the site
	 * or around single pages, so the published pages are checked again.
	 *
	 * @return void
	 */
	public function on_plugin_activated() {
		$this->request_builds();
	}

	/**
	 * Serves both files as text/plain, or the 404 page of the site while
	 * there is nothing to serve.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( get_query_var( self::QUERY_VAR ) ) {
			$text = $this->has_content() ? $this->content() : '';
			if ( '' === $text ) {
				// A rule from before an update: it goes, and another plugin gets the address.
				$this->sync_rules( true );
			}
		} elseif ( get_query_var( self::FULL_QUERY_VAR ) ) {
			$text = $this->state()->publish_full() ? $this->state()->full_text() : '';
		} else {
			return;
		}
		if ( '' !== $text ) {
			$this->send( $text );
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		self::forbid_caching();
	}

	/**
	 * Asks browsers and page caches not to keep the answer: a page can leave
	 * llms-full.txt at any time, and the file can go offline. Most page cache
	 * plugins read the constant, LiteSpeed Cache listens to the action.
	 *
	 * @return void
	 */
	private static function forbid_caching() {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- constant the page cache plugins share.
		}
		do_action( 'litespeed_control_set_nocache', 'ayzeo llms file' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}

	/**
	 * Sends a text file and ends the request.
	 *
	 * @param string $text File text.
	 * @return void
	 */
	private function send( $text ) {
		self::forbid_caching();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain body with nosniff; HTML escaping would corrupt the file.
		exit;
	}

	/**
	 * Keeps WordPress from redirecting the two files to a permalink.
	 *
	 * @param string $redirect_url  Redirect target.
	 * @param string $requested_url Requested URL.
	 * @return string|false
	 */
	public function prevent_canonical_redirect( $redirect_url, $requested_url ) {
		if ( false !== strpos( (string) $requested_url, '/llms.txt' ) ) {
			return false;
		}
		if ( get_query_var( self::FULL_QUERY_VAR ) ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Adds the llms.txt tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[] = array(
			'id'          => 'llms',
			'label'       => __( 'llms.txt', 'ayzeo-geo-seo' ),
			'description' => __( 'A plain-text summary of your site for AI assistants, served at /llms.txt.', 'ayzeo-geo-seo' ),
			'priority'    => 10,
			'script'      => 'llms',
			'deps'        => array( 'ayzeo-marked' ),
			'enqueue'     => array( $this, 'enqueue' ),
			'render'      => array( $this, 'render_tab' ),
		);
		return $tabs;
	}

	/**
	 * Enqueues marked for the preview.
	 *
	 * @return void
	 */
	public function enqueue() {
		$this->plugin->get( Assets::class )->enqueue_vendor( 'marked' );
	}

	/**
	 * Renders the editor tab.
	 *
	 * @return void
	 */
	public function render_tab() {
		View::render(
			'llms-tab',
			array(
				'content'      => $this->content(),
				'url'          => $this->url(),
				'full_url'     => $this->full_url(),
				'connected'    => $this->project()->is_connected() && ! $this->project()->is_free(),
				'free'         => $this->project()->is_free(),
				'billing_url'  => $this->project()->deep_link( 'billing' ),
				'pretty'       => (bool) get_option( 'permalink_structure' ),
				'status'       => $this->status(),
				'site_public'  => Visibility::site_is_public(),
				'other_files'  => OtherFiles::notices( $this->has_content(), $this->state()->publish_full() ),
				'multilingual' => Languages::is_multilingual(),
				'cron_off'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			),
			__DIR__ . '/views'
		);
	}

	/**
	 * Saves the content.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_save( Request $request ) {
		$content = self::clean( $request->plain_text( 'llms_txt' ) );
		OptionStore::forget( array( self::OPTION ) );
		update_option( self::OPTION, $content );
		$this->state()->on_saved( $content );
		return array(
			'message'  => __( 'llms.txt saved.', 'ayzeo-geo-seo' ),
			'llms_txt' => $content,
			'length'   => strlen( $content ),
			'status'   => $this->status(),
		);
	}

	/**
	 * Keeps the body as typed: the file is served as text/plain with nosniff,
	 * so only invalid UTF-8, null bytes and mixed line endings are removed.
	 *
	 * @param string $text Raw body.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = wp_kses_no_null( wp_check_invalid_utf8( (string) $text ) );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return trim( $text, "\n" );
	}

	/**
	 * Generates content from a platform scan of the home page.
	 *
	 * @return array
	 */
	public function ajax_generate() {
		$project = $this->project();
		if ( ! $project->is_connected() ) {
			throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), 'no_token', 400 );
		}

		$url      = UrlNormalizer::to_project_domain( home_url( '/' ), $project->domain() );
		$response = $this->api()->run_advanced_analysis( $url );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}

		$analysis = (array) $response->get( 'analysis', array() );
		$module   = $this->plugin->module( 'analysis' );
		if ( $module instanceof AnalysisModule ) {
			$module->store()->save( $analysis );
		}

		$suggested = $response->get( 'analysis.results.suggested_llmstxt_content' );
		if ( ! is_string( $suggested ) || '' === trim( $suggested ) ) {
			if ( self::scan_found_valid_file( (array) $response->get( 'analysis.results', array() ) ) ) {
				// The platform writes a draft only for a missing or invalid
				// file, so this is an answer, not a failure: nothing changes.
				return array(
					'message'   => __( 'Ayzeo checked the llms.txt of your site and suggests no changes: the file is valid. Nothing was replaced. To build a new draft from your pages, use "Generate from this site".', 'ayzeo-geo-seo' ),
					'unchanged' => true,
					'status'    => $this->status(),
				);
			}
			throw new AjaxError( esc_html__( 'The scan finished but did not return llms.txt content. Try again later.', 'ayzeo-geo-seo' ), 'invalid_response', 502 );
		}

		$suggested = self::clean( $suggested );
		update_option( self::OPTION, $suggested );

		return array(
			'message'  => __( 'llms.txt generated from the latest scan and saved.', 'ayzeo-geo-seo' ),
			'llms_txt' => $suggested,
			'status'   => $this->status(),
		);
	}

	/**
	 * Whether a scan without an llms.txt draft found a file that needs none.
	 * The platform suggests content only when the file is missing or invalid.
	 *
	 * @param array $results Flat results of the platform scan.
	 * @return bool
	 */
	public static function scan_found_valid_file( array $results ) {
		return isset( $results['has_ai_llmstxt'], $results['is_llmstxt_valid'] )
			&& true === $results['has_ai_llmstxt']
			&& true === $results['is_llmstxt_valid'];
	}

	/* ---------- Local generation ---------- */

	/**
	 * Builds a draft from the content of this site for the editor. Works
	 * without an account, calls no service and stores no live file.
	 *
	 * @return array
	 */
	public function ajax_generate_local() {
		$this->throttle( 'generate' );
		$this->require_public_site();
		$draft = $this->generator()->draft( new Probe() );
		if ( '' !== $draft['refused'] ) {
			throw new AjaxError( esc_html( self::refusal( $draft['refused'], $draft['target'] ) ), 'not_public', 409 );
		}
		$this->state()->remember_draft( $draft['text'] );
		$message = sprintf(
			/* translators: %s: number of links */
			_n( 'Draft with %s link is ready. Check it, then press Save to publish it.', 'Draft with %s links is ready. Check the list, then press Save to publish it.', $draft['links'], 'ayzeo-geo-seo' ),
			number_format_i18n( $draft['links'] )
		);
		if ( $draft['left_out'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %s: number of pages */
				_n( '%s page was left out, because it is not public, is set to noindex or redirects.', '%s pages were left out, because they are not public, are set to noindex or redirect.', $draft['left_out'], 'ayzeo-geo-seo' ),
				number_format_i18n( $draft['left_out'] )
			);
		}
		if ( $draft['firewall'] ) {
			$message .= ' ' . __( 'If these pages are public, a firewall is refusing your server\'s own requests.', 'ayzeo-geo-seo' );
		}
		return array(
			'message'     => $message,
			'llms_txt'    => $draft['text'],
			'has_tagline' => $draft['has_tagline'],
		);
	}

	/**
	 * Why no draft was made.
	 *
	 * @param string $reason Probe reason of the home page, or "same".
	 * @param string $target Target of a redirect.
	 * @return string
	 */
	private static function refusal( $reason, $target ) {
		if ( 'unreachable' === $reason ) {
			return __( 'Your server cannot reach its own home page, so it cannot check what visitors see. Ask your host to allow requests from the server to itself (loopback requests).', 'ayzeo-geo-seo' );
		}
		if ( 'busy' === $reason ) {
			return __( 'Your server is busy, limits requests or answers with an error right now. Wait a few minutes and try again.', 'ayzeo-geo-seo' );
		}
		if ( 'redirect' === $reason ) {
			/* translators: %s: address */
			return sprintf( __( 'Your home page redirects to %s, which is not the address of this site. Correct the address under Settings, General, then try again.', 'ayzeo-geo-seo' ), self::short_url( $target ) );
		}
		if ( 'noindex' === $reason ) {
			return __( 'Your home page is set to noindex, so there is nothing to list.', 'ayzeo-geo-seo' );
		}
		if ( 'same' === $reason ) {
			return __( 'All pages answered with the same text. A coming soon page, a maintenance mode or a firewall can be the reason.', 'ayzeo-geo-seo' );
		}
		return __( 'Your site does not answer public visitors, so there is nothing to list.', 'ayzeo-geo-seo' );
	}

	/**
	 * Sets one of the two switches.
	 *
	 * @param Request $request Request: setting (keep_updated or publish_full), on.
	 * @return array
	 */
	public function ajax_settings( Request $request ) {
		$setting = $request->key( 'setting' );
		$on      = $request->bool( 'on' );
		$check   = $on && Visibility::site_is_public();
		if ( 'keep_updated' === $setting ) {
			$message = $this->switch_keep_updated( $on );
			$check   = $check && ! $this->state()->is_paused();
		} elseif ( 'publish_full' === $setting ) {
			$message = $this->switch_publish_full( $on );
		} else {
			throw new AjaxError( esc_html__( 'Unknown setting.', 'ayzeo-geo-seo' ) );
		}
		return $this->answer( $message, $check );
	}

	/**
	 * Gives an edited file back to the automation: the next build, which is
	 * asked for right away, replaces it. Until then it counts as edited.
	 *
	 * @return array
	 */
	public function ajax_resume() {
		$this->throttle( 'resume' );
		$this->require_public_site();
		if ( ! $this->state()->keep_updated() ) {
			throw new AjaxError( esc_html__( 'Automatic updates are off.', 'ayzeo-geo-seo' ) );
		}
		$this->state()->allow_replace( true );
		$this->scheduler()->request_auto();
		return $this->answer( __( 'Automatic updates resumed. The file is replaced in the background, at most five minutes after the last build. On a site with few visitors it can take longer.', 'ayzeo-geo-seo' ), true );
	}

	/**
	 * Asks for a new llms-full.txt.
	 *
	 * @return array
	 */
	public function ajax_rebuild_full() {
		$this->throttle( 'rebuild_full' );
		$this->require_public_site();
		if ( ! $this->state()->publish_full() ) {
			throw new AjaxError( esc_html__( 'Publish llms-full.txt first.', 'ayzeo-geo-seo' ) );
		}
		$this->scheduler()->request_full();
		return $this->answer( __( 'llms-full.txt is being rebuilt in the background.', 'ayzeo-geo-seo' ), true );
	}

	/**
	 * Answer of a switch or button. When it asked for a build, the home page
	 * is asked for right here: a server that cannot reach itself cannot start
	 * the background task either, and the owner has to be told now.
	 *
	 * @param string $message Message when all is well.
	 * @param bool   $check   Whether a build was asked for.
	 * @return array message, warning (whether the check found a problem), status
	 */
	private function answer( $message, $check ) {
		$warning = false;
		if ( $check ) {
			$probe   = new Probe();
			$home    = $probe->check( $this->generator()->home_url() );
			$problem = Rebuild::home_problem( $home['reason'] );
			$warning = '' !== $problem;
			$this->state()->set_problem( $problem, 'redirect' === $problem ? $home['target'] : '' );
		}
		return array(
			'message' => $warning ? __( 'The check of your home page found a problem. The note below the switch says which.', 'ayzeo-geo-seo' ) : $message,
			'warning' => $warning,
			'status'  => $this->status(),
		);
	}

	/**
	 * State of both files for the tab.
	 *
	 * @return array
	 */
	public function status() {
		$state        = $this->state();
		$values       = $state->all();
		$public       = Visibility::site_is_public();
		$running      = $public && $this->rebuild()->is_running();
		$keep         = $state->keep_updated();
		$paused       = $keep && $state->is_paused();
		$running      = $running || ( $public && $this->scheduler()->is_waiting( Scheduler::HOOK_CHECK_NEXT ) );
		$auto_waiting = $public && $keep && ! $paused && ( $running || $this->scheduler()->is_waiting( Scheduler::HOOK_AUTO ) );
		$full         = $state->publish_full();
		$full_waiting = $public && $full && ( $running || $this->scheduler()->is_waiting( Scheduler::HOOK_FULL ) );
		$full_ready   = $full && '' !== $state->full_text();
		$problem      = self::problem( $values, $auto_waiting || $full_waiting );
		$stuck        = $public && ( $full || ( $keep && ! $paused ) ) ? $this->not_started() : '';
		if ( '' !== $stuck && 'unreachable' !== $values['problem'] ) {
			// The server that cannot reach itself is the better explanation when it is known.
			$problem = $stuck;
		}
		$full_problem = $problem;
		if ( $values['full_dropped'] ) {
			$full_problem = trim( __( 'llms-full.txt was taken offline, because its pages could not be checked for three days in a row. It comes back with the next check that works.', 'ayzeo-geo-seo' ) . ' ' . $problem );
		} elseif ( ! $full_ready && $state->full_checked_at() > 0 ) {
			/* translators: %s: date and time */
			$full_problem = trim( sprintf( __( 'llms-full.txt is offline, because its pages were last checked on %s, more than three days ago. It comes back with the next check that works.', 'ayzeo-geo-seo' ), self::date( $state->full_checked_at() ) ) . ' ' . $problem );
		}

		if ( ! $keep ) {
			$auto_message = __( 'Automatic updates are off. The file changes only when you save it.', 'ayzeo-geo-seo' );
		} elseif ( ! $public ) {
			$auto_message = __( 'The file is not changed while search engine visibility is discouraged under Settings, Reading.', 'ayzeo-geo-seo' );
		} elseif ( $paused ) {
			$auto_message = __( 'Paused. The current file is not changed automatically.', 'ayzeo-geo-seo' );
		} elseif ( '' !== $problem ) {
			$auto_message = $problem;
		} elseif ( $auto_waiting ) {
			$auto_message = __( 'A rebuild is scheduled. It runs in the background once your changes have settled, at most once every five minutes. On a site with few visitors it can take longer.', 'ayzeo-geo-seo' );
		} elseif ( ! $values['generated_at'] ) {
			$auto_message = __( 'The file is rebuilt after the next change to a listed page.', 'ayzeo-geo-seo' );
		} else {
			/* translators: %s: date and time */
			$auto_message = sprintf( __( 'Last generated on %s.', 'ayzeo-geo-seo' ), self::date( $values['generated_at'] ) );
		}

		if ( ! $full ) {
			$full_message = __( 'Not published. The address answers with a 404 page.', 'ayzeo-geo-seo' );
		} elseif ( ! $public ) {
			$full_message = __( 'The file is offline while search engine visibility is discouraged under Settings, Reading.', 'ayzeo-geo-seo' );
		} elseif ( $full_ready ) {
			$pages        = count( $values['full_ids'] );
			$full_message = sprintf(
				/* translators: 1: number of pages, 2: file size, 3: date and time */
				_n( '%1$s page, %2$s, built on %3$s.', '%1$s pages, %2$s, built on %3$s.', $pages, 'ayzeo-geo-seo' ),
				number_format_i18n( $pages ),
				(string) size_format( $values['full_bytes'] ),
				self::date( $values['full_built_at'] )
			);
			if ( $values['full_thin'] > 0 ) {
				/* translators: %s: number of pages */
				$full_message .= ' ' . sprintf( _n( '%s page has little or no readable text.', '%s pages have little or no readable text.', $values['full_thin'], 'ayzeo-geo-seo' ), number_format_i18n( $values['full_thin'] ) );
			}
			if ( '' !== $problem ) {
				$full_message .= ' ' . $problem;
			} elseif ( $full_waiting ) {
				$full_message .= ' ' . __( 'A new version is being built. The current file stays online until it is ready.', 'ayzeo-geo-seo' );
			}
		} elseif ( '' !== $full_problem ) {
			$full_message = $full_problem;
		} elseif ( $full_waiting ) {
			$full_message = __( 'The file is being built in the background. The address answers with a 404 page until it is ready.', 'ayzeo-geo-seo' );
		} else {
			$full_message = __( 'There is no file at the moment. Press "Rebuild now" to build it.', 'ayzeo-geo-seo' );
		}

		return array(
			'keep_updated' => $keep,
			'paused'       => $paused,
			'publish_full' => $full,
			'full_ready'   => $full_ready,
			'busy'         => $auto_waiting || $full_waiting,
			'auto_message' => $auto_message,
			'full_message' => $full_message,
			'llms_txt'     => $this->content(),
		);
	}

	/**
	 * Why nothing happens although something is planned, as a sentence. The
	 * events of WP-Cron stay on the list when nothing starts them.
	 *
	 * @return string '' while all is well.
	 */
	private function not_started() {
		$since = array_filter(
			array(
				$this->scheduler()->overdue_since( Scheduler::HOOK_AUTO ),
				$this->scheduler()->overdue_since( Scheduler::HOOK_FULL ),
				$this->scheduler()->overdue_since( Scheduler::HOOK_STEP ),
				$this->scheduler()->overdue_since( Scheduler::HOOK_CHECK_NEXT ),
				// On a quiet site the daily event waits for the next visitor.
				$this->scheduler()->overdue_since( Scheduler::HOOK_CHECK, DAY_IN_SECONDS ),
			)
		);
		if ( empty( $since ) ) {
			return '';
		}
		/* translators: %s: date and time */
		return sprintf( __( 'The background task was due on %s and has not started. Usually the scheduled tasks of the site (WP-Cron) are not running. Ask your host, or set up a system cron job that calls wp-cron.php.', 'ayzeo-geo-seo' ), self::date( min( $since ) ) );
	}

	/**
	 * What went wrong with the last check or build, as a sentence.
	 *
	 * @param array $values  State::all().
	 * @param bool  $waiting Whether a build is waiting or running.
	 * @return string '' when nothing did.
	 */
	private static function problem( array $values, $waiting ) {
		$date = self::date( $values['problem_at'] );
		$left = '';
		if ( '' !== $values['problem_left_out'] && ! $waiting ) {
			/* translators: 1: date and time, 2: address of a page, or several */
			$left = sprintf( __( 'Left out at the check on %1$s, because the page gave no answer or the check broke off there: %2$s. A later check asks again. If a page stays on this list, repair it or exclude it with the filter ayzeo_llms_exclude_post.', 'ayzeo-geo-seo' ), $date, self::short_url( $values['problem_left_out'] ) );
		}
		// A waiting build will show whether these are still true.
		if ( '' === $values['problem'] || ( $waiting && in_array( $values['problem'], array( 'unfinished', 'blocked', 'empty' ), true ) ) ) {
			return $left;
		}
		return trim( self::explain( $values, $date ) . ' ' . $left );
	}

	/**
	 * Sentence for a problem.
	 *
	 * @param array  $values State::all().
	 * @param string $date   Date and time of the problem.
	 * @return string
	 */
	private static function explain( array $values, $date ) {
		$url  = self::short_url( $values['problem_url'] );
		$note = $values['none_passed'] ? ' ' . __( 'No page passed the check, so llms.txt was not changed.', 'ayzeo-geo-seo' ) : '';
		switch ( $values['problem'] ) {
			case 'unreachable':
			case 'busy':
				if ( '' !== $url ) {
					/* translators: 1: date and time, 2: address of a page */
					return sprintf( __( 'Your server gave no answer on %1$s for the page %2$s (timeout, error or request limit). The files stay as they are for now, and the plugin tries again. If only this page gives no answer, it is left out after a few attempts.', 'ayzeo-geo-seo' ), $date, $url );
				}
				if ( 'busy' === $values['problem'] ) {
					/* translators: %s: date and time */
					return sprintf( __( 'Your server was busy, limited requests or answered with an error on %s, so nothing was changed. The plugin tries again later. If this stays, ask your host whether requests from the server to itself are limited.', 'ayzeo-geo-seo' ), $date );
				}
				/* translators: %s: date and time */
				return sprintf( __( 'Your server got no answer from its own home page on %s, so nothing was changed. Ask your host to allow requests from the server to itself (loopback requests).', 'ayzeo-geo-seo' ), $date );
			case 'refused':
				/* translators: %s: date and time */
				return sprintf( __( 'Your site refused the check on %s: no page answered your server the way it answers a visitor. A firewall, a login wall or a maintenance mode can be the reason. llms.txt was not changed, and llms-full.txt stays offline until a check works.', 'ayzeo-geo-seo' ), $date );
			case 'same':
				/* translators: %s: date and time */
				return sprintf( __( 'All pages answered the check on %s with the same text. A coming soon page, a maintenance mode or a firewall can be the reason. llms.txt was not changed, and llms-full.txt stays offline until a check works.', 'ayzeo-geo-seo' ), $date );
			case 'blocked':
				/* translators: %s: date and time */
				return sprintf( __( 'Your site began to refuse the check after some pages on %s, most likely because of a firewall. llms.txt was not changed, and llms-full.txt holds only the pages that answered.', 'ayzeo-geo-seo' ), $date );
			case 'empty':
				/* translators: %s: date and time */
				return sprintf( __( 'There was no page to list on %s, so nothing was written. Pages set to noindex and pages for members are left out.', 'ayzeo-geo-seo' ), $date );
			case 'redirect':
				/* translators: 1: date and time, 2: address */
				return sprintf( __( 'On %1$s your home page redirected to %2$s, so it is left out. If that is the address of your site, enter it under Settings, General.', 'ayzeo-geo-seo' ), $date, $url ) . $note;
			case 'unfinished':
				/* translators: %s: date and time */
				return sprintf( __( 'The last build did not finish (%s), so the file was not changed. The next change to a page or the daily check starts a new one.', 'ayzeo-geo-seo' ), $date );
			case 'noindex':
				/* translators: %s: date and time */
				return sprintf( __( 'Your home page was set to noindex on %s, so it is left out.', 'ayzeo-geo-seo' ), $date ) . $note;
		}
		/* translators: %s: date and time */
		return sprintf( __( 'Your home page did not answer public visitors on %s. Only pages that did are included.', 'ayzeo-geo-seo' ), $date );
	}

	/**
	 * Address for a message. The query of a redirect can hold a token.
	 *
	 * @param string $url URL, or several.
	 * @return string
	 */
	private static function short_url( $url ) {
		return Text::truncate( Text::collapse( preg_replace( '/\?[^,\s]*/', '', (string) $url ) ), 300 );
	}

	/* ---------- Background builds ---------- */

	/**
	 * Cron: rebuilds after changes. An edited llms.txt is left alone;
	 * llms-full.txt cannot be edited and follows.
	 *
	 * @return void
	 */
	public function run_auto() {
		if ( ! $this->state()->keep_updated() || ! Visibility::site_is_public() ) {
			$this->scheduler()->cancel_auto();
			return;
		}
		if ( $this->scheduler()->auto_due() ) {
			$this->rebuild()->start( Scheduler::HOOK_AUTO );
			$this->sync_rules();
		}
	}

	/**
	 * Cron: builds after the llms-full.txt switch or button asked for it.
	 *
	 * @return void
	 */
	public function run_full() {
		if ( $this->state()->publish_full() && Visibility::site_is_public() ) {
			$this->rebuild()->start( Scheduler::HOOK_FULL );
			$this->sync_rules();
		}
	}

	/**
	 * Cron: next part of a run, or another attempt.
	 *
	 * @return void
	 */
	public function run_step() {
		$this->rebuild()->resume();
		$this->sync_rules();
	}

	/**
	 * Cron, daily and after other plugins were switched on: asks for every
	 * page again and builds both files from the answers. While llms-full.txt
	 * is published this does not depend on "Keep llms.txt up to date": a page
	 * can still answer, but only with a teaser, and its old text has to go.
	 *
	 * @return void
	 */
	public function run_check() {
		if ( ( $this->state()->keep_updated() || $this->state()->publish_full() ) && Visibility::site_is_public() && $this->scheduler()->check_due() ) {
			$this->rebuild()->start( Scheduler::HOOK_CHECK_NEXT );
			$this->sync_rules();
		}
	}

	/* ---------- Helpers ---------- */

	/**
	 * Switches the automation.
	 *
	 * @param bool $on On.
	 * @return string Message.
	 */
	private function switch_keep_updated( $on ) {
		$this->state()->set_setting( 'keep_updated', $on );
		// "Resume and replace" was a decision for the build that was waiting.
		$this->state()->allow_replace( false );
		if ( ! $on ) {
			$this->scheduler()->cancel_auto();
			if ( ! $this->state()->publish_full() ) {
				$this->rebuild()->abort();
			}
			return __( 'Automatic updates are off.', 'ayzeo-geo-seo' );
		}
		if ( ! Visibility::site_is_public() ) {
			return __( 'Automatic updates are on. They start once search engine visibility is no longer discouraged under Settings, Reading.', 'ayzeo-geo-seo' );
		}
		if ( $this->state()->is_paused() ) {
			return __( 'Automatic updates are on, but paused: the current file was not generated from this site.', 'ayzeo-geo-seo' );
		}
		$this->scheduler()->request_auto();
		return __( 'Automatic updates are on. The first version is written in the background. On a site with few visitors it can take a while.', 'ayzeo-geo-seo' );
	}

	/**
	 * Publishes or removes llms-full.txt. The stored copy goes in both cases:
	 * a page in it can have become private since it was built.
	 *
	 * @param bool $on On.
	 * @return string Message.
	 */
	private function switch_publish_full( $on ) {
		if ( $on ) {
			$this->throttle( 'publish_full' );
		}
		$values = $this->state()->all();
		$this->state()->delete_full();
		// A run that began before this moment does not store its llms-full.txt.
		$this->state()->update( array( 'full_epoch' => (int) $values['full_epoch'] + 1 ) );
		$this->state()->set_setting( 'publish_full', $on );
		$this->sync_rules();
		if ( $on ) {
			if ( ! Visibility::site_is_public() ) {
				return __( 'llms-full.txt is switched on. It is built once search engine visibility is no longer discouraged under Settings, Reading.', 'ayzeo-geo-seo' );
			}
			$this->scheduler()->request_full();
			return __( 'llms-full.txt is being built in the background.', 'ayzeo-geo-seo' );
		}
		$this->scheduler()->cancel( Scheduler::HOOK_FULL );
		if ( $this->state()->keep_updated() && ! $this->state()->is_paused() ) {
			$this->scheduler()->mark_changed();
		} elseif ( false !== strpos( $this->content(), '/llms-full.txt' ) ) {
			return __( 'llms-full.txt is no longer published. Your llms.txt still links it, remove that line.', 'ayzeo-geo-seo' );
		}
		return __( 'llms-full.txt is no longer published.', 'ayzeo-geo-seo' );
	}

	/**
	 * Refuses a button that was pressed a moment ago.
	 *
	 * @param string $button Button key.
	 * @return void
	 * @throws AjaxError When pressed again within 15 seconds.
	 */
	private function throttle( $button ) {
		if ( ! $this->scheduler()->press( $button ) ) {
			throw new AjaxError( esc_html__( 'This ran a moment ago. Wait 15 seconds before running it again.', 'ayzeo-geo-seo' ), 'rate_limited', 429 );
		}
	}

	/**
	 * Refuses a build while every page of the site is noindex.
	 *
	 * @return void
	 * @throws AjaxError When search engines are discouraged.
	 */
	private function require_public_site() {
		if ( ! Visibility::site_is_public() ) {
			throw new AjaxError( esc_html__( 'Search engine visibility is discouraged under Settings, Reading, so there are no pages to list.', 'ayzeo-geo-seo' ) );
		}
	}

	/**
	 * Date and time in the format and time zone of the site.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private static function date( $timestamp ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}
}
