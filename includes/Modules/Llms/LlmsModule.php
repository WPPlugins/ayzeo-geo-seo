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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves /llms.txt from the ayzeo_llms_txt_content option and provides the
 * editor tab on the Indexing and Crawlers screen.
 *
 * AJAX: ayzeo_save_llms_txt (llms_txt), ayzeo_run_llms_txt_analysis
 * (platform scan of the home URL, stores suggested_llmstxt_content).
 */
final class LlmsModule extends Module {

	const OPTION    = 'ayzeo_llms_txt_content';
	const QUERY_VAR = 'ayzeo_llms_txt';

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
		add_action( 'init', array( $this, 'add_rewrite_rule' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve' ) );
		add_filter( 'redirect_canonical', array( $this, 'prevent_canonical_redirect' ), 10, 2 );
		add_filter( 'ayzeo_indexing_tabs', array( $this, 'add_tab' ) );

		Ajax::register( 'ayzeo_save_llms_txt', array( $this, 'ajax_save' ) );
		Ajax::register( 'ayzeo_run_llms_txt_analysis', array( $this, 'ajax_generate' ) );
	}

	/**
	 * Registers the rewrite rule before Plugin::activate() flushes; init has
	 * already run when the activation request includes this file.
	 *
	 * @return void
	 */
	public function activate() {
		$this->add_rewrite_rule();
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
	 * Registers the rewrite rule and query var.
	 *
	 * @return void
	 */
	public function add_rewrite_rule() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_tag( '%' . self::QUERY_VAR . '%', '1' );
	}

	/**
	 * Serves the file as text/plain.
	 *
	 * @return void
	 */
	public function maybe_serve() {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $this->content(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain body with nosniff; HTML escaping would corrupt the file.
		exit;
	}

	/**
	 * Keeps WordPress from redirecting /llms.txt to a permalink.
	 *
	 * @param string $redirect_url  Redirect target.
	 * @param string $requested_url Requested URL.
	 * @return string|false
	 */
	public function prevent_canonical_redirect( $redirect_url, $requested_url ) {
		if ( false !== strpos( (string) $requested_url, '/llms.txt' ) ) {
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
				'content'   => $this->content(),
				'url'       => $this->url(),
				'connected' => $this->project()->is_connected(),
				'pretty'    => (bool) get_option( 'permalink_structure' ),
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
		update_option( self::OPTION, $content );
		return array(
			'message'  => __( 'llms.txt saved.', 'ayzeo-geo-seo' ),
			'llms_txt' => $content,
			'length'   => strlen( $content ),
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
			throw new AjaxError( esc_html__( 'The scan finished but did not return llms.txt content. Try again later.', 'ayzeo-geo-seo' ), 'invalid_response', 502 );
		}

		$suggested = self::clean( $suggested );
		update_option( self::OPTION, $suggested );

		return array(
			'message'  => __( 'llms.txt generated from the latest scan and saved.', 'ayzeo-geo-seo' ),
			'llms_txt' => $suggested,
		);
	}
}
