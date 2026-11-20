<?php
/**
 * Fix engine module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Assets;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Admin\View;
use Ayzeo\WP\Module;
use Ayzeo\WP\Modules\Audit\PlatformResults;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Previews, applies and reverts fixes for failing audit checks (guide 9).
 *
 * AJAX: ayzeo_fix_preview, ayzeo_fix_apply, ayzeo_fix_revert (fix_id,
 * check_id, post_id, url). Capability: edit_post on the post for post fixes,
 * manage_options for site-wide fixes and the home page.
 * Hooks consumed: ayzeo_audit_fix_for_check (offers a fix per failing check),
 * ayzeo_audit_applied_fix_for_check (the applied fix of a check, for revert),
 * ayzeo_audit_page_analyzed (per-page JSON-LD suppression), ayzeo_fix_request
 * plus ayzeo_fix_request_result (Apply buttons of the Analysis results view).
 * Front-end output lives in Output (wp_head, pre_get_document_title).
 * Options: ayzeo_fix_structured_data, ayzeo_fix_open_graph,
 * ayzeo_fix_home_description, ayzeo_fix_log,
 * ayzeo_jsonld_suppressed_home. Post meta: _ayzeo_fix_log, _ayzeo_jsonld,
 * _ayzeo_jsonld_suppressed, _ayzeo_meta_title, _ayzeo_meta_description.
 */
final class FixesModule extends Module {

	const STYLE_HANDLE = 'ayzeo-fixes';

	/**
	 * Fix ids the Analysis module sends => fix ids of this module.
	 */
	const REQUEST_MAP = array(
		'apply_meta_tags' => 'apply_suggested_meta',
		'apply_json_ld'   => 'apply_suggested_jsonld',
		'apply_llms_txt'  => 'apply_llms_txt',
	);

	/**
	 * Registry.
	 *
	 * @var Registry|null
	 */
	private $registry = null;

	/**
	 * Log.
	 *
	 * @var Log|null
	 */
	private $log = null;

	/**
	 * Output.
	 *
	 * @var Output|null
	 */
	private $output = null;

	/**
	 * Result of the last ayzeo_fix_request handled in this request.
	 *
	 * @var array|null
	 */
	private $last_request_result = null;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'fixes';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Ajax::register( 'ayzeo_fix_preview', array( $this, 'ajax_preview' ), 'edit_posts' );
		Ajax::register( 'ayzeo_fix_apply', array( $this, 'ajax_apply' ), 'edit_posts' );
		Ajax::register( 'ayzeo_fix_revert', array( $this, 'ajax_revert' ), 'edit_posts' );

		add_filter( 'ayzeo_audit_fix_for_check', array( $this, 'fix_for_check' ), 10, 4 );
		add_filter( 'ayzeo_audit_applied_fix_for_check', array( $this, 'applied_fix_for_check' ), 10, 3 );
		add_action( 'ayzeo_audit_page_analyzed', array( $this, 'on_page_analyzed' ), 10, 3 );
		add_action( 'ayzeo_fix_request', array( $this, 'on_fix_request' ), 10, 2 );
		add_filter( 'ayzeo_fix_request_result', array( $this, 'fix_request_result' ), 10, 3 );
		add_action( 'ayzeo_screen_enqueue', array( $this, 'enqueue' ), 10, 3 );

		$this->output()->register();
	}

	/* ---------- Services ---------- */

	/**
	 * Log.
	 *
	 * @return Log
	 */
	public function log() {
		if ( null === $this->log ) {
			$this->log = new Log();
		}
		return $this->log;
	}

	/**
	 * Registry.
	 *
	 * @return Registry
	 */
	public function registry() {
		if ( null === $this->registry ) {
			$this->registry = new Registry( $this->log(), new PlatformResults() );
		}
		return $this->registry;
	}

	/**
	 * Output.
	 *
	 * @return Output
	 */
	public function output() {
		if ( null === $this->output ) {
			$this->output = new Output();
		}
		return $this->output;
	}

	/* ---------- Hooks for the Audit and Analysis modules ---------- */

	/**
	 * Offers a fix for a failing check.
	 *
	 * @param array|null $fix       Fix descriptor set by an earlier filter.
	 * @param string     $check_id  Check id.
	 * @param array      $context   post_id, url, row_id.
	 * @param string[]   $preferred Fix ids the catalogue prefers.
	 * @return array|null
	 */
	public function fix_for_check( $fix, $check_id, $context, $preferred = array() ) {
		if ( is_array( $fix ) && ! empty( $fix['id'] ) ) {
			return $fix;
		}
		return $this->registry()->for_check( (string) $check_id, is_array( $context ) ? $context : array(), is_array( $preferred ) ? $preferred : array() );
	}

	/**
	 * Names the applied fix to show next to a check.
	 *
	 * @param array|null $fix      Fix descriptor set by an earlier filter.
	 * @param string     $check_id Check id.
	 * @param array      $context  post_id, url, row_id.
	 * @return array|null
	 */
	public function applied_fix_for_check( $fix, $check_id, $context ) {
		if ( is_array( $fix ) && ! empty( $fix['id'] ) ) {
			return $fix;
		}
		return $this->registry()->applied_for_check( (string) $check_id, is_array( $context ) ? $context : array() );
	}

	/**
	 * Records whether a page carries foreign JSON-LD so the plugin's blocks
	 * stay off there.
	 *
	 * @param int    $post_id Post id (0 for the posts index).
	 * @param string $url     URL.
	 * @param array  $info    checks, mode, jsonld_blocks, row_id, run_id.
	 * @return void
	 */
	public function on_page_analyzed( $post_id, $url, $info ) {
		if ( ! is_array( $info ) || ( isset( $info['mode'] ) && 'content_only' === $info['mode'] ) ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( 0 === $post_id && untrailingslashit( (string) $url ) !== untrailingslashit( home_url( '/' ) ) ) {
			return;
		}
		$blocks = isset( $info['jsonld_blocks'] ) && is_array( $info['jsonld_blocks'] ) ? $info['jsonld_blocks'] : array();
		Output::set_suppressed( $post_id, Output::has_foreign_jsonld( $post_id, $blocks ) );
	}

	/**
	 * Applies a snippet from the Analysis results view.
	 *
	 * @param string $fix_id  apply_meta_tags, apply_json_ld or apply_llms_txt.
	 * @param array  $context analysis_id, url, post_id, snippet, snippets.
	 * @return void
	 */
	public function on_fix_request( $fix_id, $context ) {
		$fix_id = (string) $fix_id;
		if ( ! isset( self::REQUEST_MAP[ $fix_id ] ) ) {
			return;
		}
		$fix = $this->registry()->get( self::REQUEST_MAP[ $fix_id ] );
		if ( ! $fix ) {
			return;
		}
		$context = is_array( $context ) ? $context : array();
		$context = array(
			'post_id'  => isset( $context['post_id'] ) ? (int) $context['post_id'] : 0,
			'url'      => isset( $context['url'] ) ? (string) $context['url'] : '',
			'check'    => '',
			'snippet'  => isset( $context['snippet'] ) && is_string( $context['snippet'] ) ? $context['snippet'] : '',
			'snippets' => isset( $context['snippets'] ) && is_array( $context['snippets'] ) ? $context['snippets'] : array(),
		);
		if ( 0 === $context['post_id'] && '' !== $context['url'] ) {
			$context['post_id'] = (int) url_to_postid( $context['url'] );
		}
		$this->authorize( $fix, $context );
		$preview = $fix->preview( $context );
		if ( empty( $preview['can_apply'] ) ) {
			throw new AjaxError( esc_html__( 'This suggestion cannot be applied here. Copy the snippet instead.', 'ayzeo-geo-seo' ), 'validation', 400 );
		}
		$result                    = $fix->apply( $context );
		$this->last_request_result = array(
			'message' => isset( $result['message'] ) ? (string) $result['message'] : __( 'Applied.', 'ayzeo-geo-seo' ),
			'fix'     => Registry::describe( $fix, true ),
			'applied' => true,
		);
	}

	/**
	 * Answers the Analysis module with the apply result.
	 *
	 * @param array  $result  Default result.
	 * @param string $fix_id  Fix id.
	 * @param array  $context Context.
	 * @return array
	 */
	public function fix_request_result( $result, $fix_id, $context ) {
		return null !== $this->last_request_result ? $this->last_request_result : $result;
	}

	/* ---------- Assets ---------- */

	/**
	 * Enqueues the fix script and styles next to the audit surfaces.
	 *
	 * @param string                      $slug   Screen slug or hook suffix.
	 * @param \Ayzeo\WP\Admin\Screen|null $screen Screen.
	 * @param Assets                      $assets Assets.
	 * @return void
	 */
	public function enqueue( $slug, $screen, $assets ) {
		if ( ! in_array( $slug, array( 'ayzeo-audit', 'edit.php', 'post.php' ), true ) ) {
			return;
		}
		wp_register_style( self::STYLE_HANDLE, AYZEO_PLUGIN_URL . 'assets/css/modules/fixes.css', array( 'ayzeo-admin' ), AYZEO_PLUGIN_VERSION );
		wp_enqueue_style( self::STYLE_HANDLE );
		if ( $assets instanceof Assets ) {
			$assets->enqueue_screen_script( 'fixes' );
		}
	}

	/* ---------- AJAX ---------- */

	/**
	 * Preview of a fix.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_preview( Request $request ) {
		list( $fix, $context ) = $this->resolve( $request );
		return $this->payload( $fix, $context, __( 'Preview ready.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Applies a fix.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_apply( Request $request ) {
		list( $fix, $context ) = $this->resolve( $request );
		if ( Fix::KIND_APPLY !== $fix->kind() ) {
			throw new AjaxError( esc_html__( 'This is advice only; there is nothing to apply.', 'ayzeo-geo-seo' ) );
		}
		$preview = $fix->preview( $context );
		if ( empty( $preview['can_apply'] ) ) {
			throw new AjaxError( esc_html__( 'This fix cannot be applied here. Open the preview for details.', 'ayzeo-geo-seo' ) );
		}
		$result = $fix->apply( $context );
		return $this->payload( $fix, $context, isset( $result['message'] ) ? (string) $result['message'] : __( 'Fix applied.', 'ayzeo-geo-seo' ), true );
	}

	/**
	 * Reverts a fix.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_revert( Request $request ) {
		list( $fix, $context ) = $this->resolve( $request );
		$scope                 = $fix->is_site_wide() ? 0 : (int) $context['post_id'];
		if ( ! $this->log()->has( $scope, $fix->id() ) ) {
			throw new AjaxError( esc_html__( 'Nothing to revert for this fix.', 'ayzeo-geo-seo' ), 'not_found', 404 );
		}
		$result = $fix->revert( $context );
		return $this->payload( $fix, $context, isset( $result['message'] ) ? (string) $result['message'] : __( 'Fix reverted.', 'ayzeo-geo-seo' ), false, true );
	}

	/* ---------- Helpers ---------- */

	/**
	 * Fix and context from the request, authorised.
	 *
	 * @param Request $request Request.
	 * @return array Fix, context
	 */
	private function resolve( Request $request ) {
		$fix_id = $request->key( 'fix_id' );
		$fix    = '' !== $fix_id ? $this->registry()->get( $fix_id ) : null;
		if ( ! $fix ) {
			throw new AjaxError( esc_html__( 'Unknown fix.', 'ayzeo-geo-seo' ), 'not_found', 404 );
		}
		$post_id = $request->int( 'post_id' );
		$url     = $request->url( 'url' );
		if ( $post_id > 0 ) {
			if ( ! get_post( $post_id ) ) {
				throw new AjaxError( esc_html__( 'The post no longer exists.', 'ayzeo-geo-seo' ), 'not_found', 404 );
			}
			$url = (string) get_permalink( $post_id );
		} elseif ( '' === $url ) {
			$url = home_url( '/' );
		}
		$context = array(
			'post_id' => $post_id,
			'url'     => $url,
			'check'   => $request->key( 'check_id' ),
		);
		$this->authorize( $fix, $context );
		return array( $fix, $context );
	}

	/**
	 * edit_post for post fixes, the plugin capability for site-wide fixes
	 * and the home page.
	 *
	 * @param Fix   $fix     Fix.
	 * @param array $context Context.
	 * @return void
	 */
	private function authorize( Fix $fix, array $context ) {
		$post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
		if ( ! $fix->is_site_wide() && $post_id > 0 ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
		} elseif ( current_user_can( Ajax::capability() ) ) {
			return;
		}
		throw new AjaxError( esc_html__( 'You are not allowed to do this.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
	}

	/**
	 * JSON payload with the rendered preview.
	 *
	 * @param Fix    $fix      Fix.
	 * @param array  $context  Context.
	 * @param string $message  Message.
	 * @param bool   $applied  Whether apply() just ran.
	 * @param bool   $reverted Whether revert() just ran.
	 * @return array
	 */
	private function payload( Fix $fix, array $context, $message, $applied = false, $reverted = false ) {
		$preview = $fix->preview( $context );
		return array(
			'message'  => $message,
			'fix'      => Registry::describe( $fix, $fix->is_available( $context ) ),
			'preview'  => $preview,
			'applied'  => (bool) $applied,
			'reverted' => (bool) $reverted,
			'context'  => array(
				'post_id' => (int) $context['post_id'],
				'url'     => (string) $context['url'],
				'check'   => (string) $context['check'],
			),
			'html'     => View::capture(
				'fixes-preview',
				array(
					'fix'     => Registry::describe( $fix, $fix->is_available( $context ) ),
					'preview' => $preview,
					'context' => $context,
				),
				__DIR__ . '/views'
			),
		);
	}
}
