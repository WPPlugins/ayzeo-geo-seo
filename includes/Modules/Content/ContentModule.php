<?php
/**
 * AI query and content generation module.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Content;

use Ayzeo\WP\Admin\Ajax;
use Ayzeo\WP\Admin\AjaxError;
use Ayzeo\WP\Admin\Request;
use Ayzeo\WP\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX: ayzeo_run_ai_query (query), ayzeo_generate_content (query),
 * ayzeo_create_post (title, content, content_html, status, post_type,
 * include_seo, seo_html, content_id; capability edit_posts).
 */
final class ContentModule extends Module {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Module id.
	 *
	 * @return string
	 */
	public function id() {
		return 'content';
	}

	/**
	 * Store instance.
	 *
	 * @return Store
	 */
	public function store() {
		if ( null === $this->store ) {
			$this->store = new Store();
		}
		return $this->store;
	}

	/**
	 * Tables.
	 *
	 * @return string[]
	 */
	public function install_tables() {
		return Store::schema();
	}

	/**
	 * Table names.
	 *
	 * @return string[]
	 */
	public function table_names() {
		return array( Store::TABLE_QUERIES, Store::TABLE_CONTENT );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Ajax::register( 'ayzeo_run_ai_query', array( $this, 'ajax_run_ai_query' ) );
		Ajax::register( 'ayzeo_generate_content', array( $this, 'ajax_generate_content' ) );
		Ajax::register( 'ayzeo_create_post', array( $this, 'ajax_create_post' ), 'edit_posts' );
	}

	/**
	 * Runs an AI visibility query.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_run_ai_query( Request $request ) {
		$query = $request->text( 'query' );
		if ( '' === $query ) {
			throw new AjaxError( esc_html__( 'Enter a question first.', 'ayzeo-geo-seo' ) );
		}
		$this->require_connection();

		$model    = $request->key( 'model' );
		$response = $this->api()->run_ai_query( $query, '' !== $model ? $model : null );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}

		$ai_query = (array) $response->get( 'aiQuery', array() );
		$this->store()->save_query( $ai_query );
		$this->api()->cache()->forget_prefix( 'project_info' );

		return array(
			'message' => __( 'AI query completed.', 'ayzeo-geo-seo' ),
			'data'    => self::query_for_browser( $ai_query ),
		);
	}

	/**
	 * Generates a content page.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_generate_content( Request $request ) {
		$query = $request->text( 'query' );
		if ( '' === $query ) {
			throw new AjaxError( esc_html__( 'Enter a topic first.', 'ayzeo-geo-seo' ) );
		}
		$this->require_connection();

		$response = $this->api()->create_content_page( $query );
		if ( ! $response->ok ) {
			Ajax::fail_with( $response );
		}

		$page = (array) $response->get( 'contentPage', array() );
		$this->store()->save_content_page( $page );

		return array(
			'message' => __( 'Content generated.', 'ayzeo-geo-seo' ),
			'data'    => self::content_for_browser( $page ),
			'warning' => $response->get( 'warning' ) ? sanitize_text_field( (string) $response->get( 'warning' ) ) : '',
		);
	}

	/**
	 * Creates a post or page from generated content.
	 *
	 * @param Request $request Request.
	 * @return array
	 */
	public function ajax_create_post( Request $request ) {
		$title        = $request->text( 'title' );
		$markdown     = $request->html( 'content' );
		$content_html = $request->html( 'content_html' );
		$status       = $request->key( 'status', 'draft' );
		$post_type    = $request->key( 'post_type', 'post' );
		$include_seo  = $request->bool( 'include_seo' );
		$seo_html     = self::sanitize_head_html( $request->plain_text( 'seo_html' ) );
		$content_id   = $request->text( 'content_id' );

		if ( '' === $title || ( '' === $markdown && '' === $content_html ) ) {
			throw new AjaxError( esc_html__( 'Title and content are required.', 'ayzeo-geo-seo' ) );
		}

		$post_type = in_array( $post_type, array( 'post', 'page' ), true ) ? $post_type : 'post';
		$status    = in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft';

		$type_object = get_post_type_object( $post_type );
		if ( ! $type_object || ! current_user_can( $type_object->cap->create_posts ) ) {
			throw new AjaxError( esc_html__( 'You are not allowed to create this type of content.', 'ayzeo-geo-seo' ), 'forbidden', 403 );
		}
		if ( 'publish' === $status && ! current_user_can( $type_object->cap->publish_posts ) ) {
			$status = 'draft';
		}

		$final_content = '' !== $content_html ? $content_html : Markdown::to_html( $markdown );

		$post_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => $final_content,
				'post_status'  => $status,
				'post_type'    => $post_type,
				'meta_input'   => array(
					'_ayzeo_generated'  => true,
					'_ayzeo_content_id' => $content_id,
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			throw new AjaxError( esc_html( $post_id->get_error_message() ), 'server_error', 500 );
		}

		if ( $include_seo && '' !== $seo_html ) {
			update_post_meta( $post_id, '_ayzeo_seo_html', $seo_html );
		}

		return array(
			/* translators: %d: post id */
			'message'  => sprintf( __( 'Created. Post ID: %d', 'ayzeo-geo-seo' ), $post_id ),
			'post_id'  => $post_id,
			'edit_url' => get_edit_post_link( $post_id, 'raw' ),
			'view_url' => get_permalink( $post_id ),
		);
	}

	/**
	 * Fields of an AI query the browser renders.
	 *
	 * @param array $query aiQuery object or table row.
	 * @return array
	 */
	public static function query_for_browser( array $query ) {
		$links = array();
		$raw   = isset( $query['searchResultLinks'] ) ? $query['searchResultLinks'] : ( isset( $query['search_result_links'] ) ? $query['search_result_links'] : array() );
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		foreach ( (array) $raw as $link ) {
			if ( is_string( $link ) ) {
				$links[] = array(
					'url'   => esc_url_raw( $link ),
					'title' => '',
				);
			} elseif ( is_array( $link ) && ! empty( $link['url'] ) ) {
				$links[] = array(
					'url'   => esc_url_raw( (string) $link['url'] ),
					'title' => isset( $link['title'] ) ? sanitize_text_field( (string) $link['title'] ) : '',
				);
			}
		}

		return array(
			'id'             => sanitize_text_field( (string) ( isset( $query['id'] ) ? $query['id'] : ( isset( $query['ayzeo_id'] ) ? $query['ayzeo_id'] : '' ) ) ),
			'query'          => sanitize_text_field( (string) ( isset( $query['query'] ) ? $query['query'] : '' ) ),
			'status'         => sanitize_text_field( (string) ( isset( $query['status'] ) ? $query['status'] : '' ) ),
			'iframeUrl'      => esc_url_raw( (string) ( isset( $query['iframeUrl'] ) ? $query['iframeUrl'] : ( isset( $query['iframe_url'] ) ? $query['iframe_url'] : '' ) ) ),
			'searchTermUsed' => sanitize_text_field( (string) ( isset( $query['searchTermUsed'] ) ? $query['searchTermUsed'] : ( isset( $query['search_term_used'] ) ? $query['search_term_used'] : '' ) ) ),
			'markdown'       => self::clean_markdown( isset( $query['chatResultMarkdown'] ) ? $query['chatResultMarkdown'] : ( isset( $query['chat_result_markdown'] ) ? $query['chat_result_markdown'] : '' ) ),
			'links'          => $links,
			'createdAt'      => sanitize_text_field( (string) ( isset( $query['createdAt'] ) ? $query['createdAt'] : ( isset( $query['created_at'] ) ? $query['created_at'] : '' ) ) ),
		);
	}

	/**
	 * Fields of a content page the browser renders.
	 *
	 * @param array $page contentPage object or table row.
	 * @return array
	 */
	public static function content_for_browser( array $page ) {
		return array(
			'id'              => sanitize_text_field( (string) ( isset( $page['id'] ) ? $page['id'] : ( isset( $page['ayzeo_id'] ) ? $page['ayzeo_id'] : '' ) ) ),
			'query'           => sanitize_text_field( (string) ( isset( $page['query'] ) ? $page['query'] : '' ) ),
			'iframeUrl'       => esc_url_raw( (string) ( isset( $page['iframeUrl'] ) ? $page['iframeUrl'] : ( isset( $page['iframe_url'] ) ? $page['iframe_url'] : '' ) ) ),
			'contentMarkdown' => self::clean_markdown( isset( $page['contentMarkdown'] ) ? $page['contentMarkdown'] : ( isset( $page['content_markdown'] ) ? $page['content_markdown'] : '' ) ),
			'seoHtml'         => self::sanitize_head_html( isset( $page['seoHtml'] ) ? $page['seoHtml'] : ( isset( $page['seo_html'] ) ? $page['seo_html'] : '' ) ),
			'adviceMarkdown'  => self::clean_markdown( isset( $page['adviceMarkdown'] ) ? $page['adviceMarkdown'] : ( isset( $page['advice_markdown'] ) ? $page['advice_markdown'] : '' ) ),
			'createdAt'       => sanitize_text_field( (string) ( isset( $page['createdAt'] ) ? $page['createdAt'] : ( isset( $page['created_at'] ) ? $page['created_at'] : '' ) ) ),
		);
	}

	/**
	 * Markdown is sanitised where it is rendered (marked plus the client
	 * sanitiser, wp_kses_post when a post is created); here only invalid
	 * UTF-8 and null bytes are removed so code fences and entities survive.
	 *
	 * @param mixed $markdown Markdown text.
	 * @return string
	 */
	public static function clean_markdown( $markdown ) {
		return wp_kses_no_null( wp_check_invalid_utf8( (string) $markdown ) );
	}

	/**
	 * Allows only the head tags a generated SEO block consists of: title,
	 * meta, link and JSON-LD script blocks.
	 *
	 * @param mixed $html HTML from the platform.
	 * @return string
	 */
	public static function sanitize_head_html( $html ) {
		$html = wp_kses_no_null( wp_check_invalid_utf8( (string) $html ) );
		$html = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			function ( $m ) {
				if ( ! preg_match( '#type\s*=\s*["\']application/ld\+json["\']#i', $m[1] ) ) {
					return '';
				}
				return null === json_decode( trim( $m[2] ) ) ? '' : '<script type="application/ld+json">' . trim( $m[2] ) . '</script>';
			},
			$html
		);
		$blocks = array();
		if ( preg_match_all( '#<script type="application/ld\+json">.*?</script>#is', (string) $html, $found ) ) {
			$blocks = $found[0];
		}
		$html = preg_replace( '#<script type="application/ld\+json">.*?</script>#is', '%%AYZEO_LD%%', (string) $html );
		$html = wp_kses(
			$html,
			array(
				'title' => array(),
				'meta'  => array(
					'name'       => true,
					'property'   => true,
					'content'    => true,
					'charset'    => true,
					'http-equiv' => true,
				),
				'link'  => array(
					'rel'      => true,
					'href'     => true,
					'hreflang' => true,
					'type'     => true,
					'sizes'    => true,
				),
			)
		);
		foreach ( $blocks as $block ) {
			$position = strpos( $html, '%%AYZEO_LD%%' );
			if ( false === $position ) {
				break;
			}
			$html = substr_replace( $html, $block, $position, strlen( '%%AYZEO_LD%%' ) );
		}
		return str_replace( '%%AYZEO_LD%%', '', $html );
	}

	/**
	 * Throws when no project is connected.
	 *
	 * @return void
	 */
	private function require_connection() {
		if ( ! $this->project()->is_connected() ) {
			throw new AjaxError( esc_html__( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' ), 'no_token', 400 );
		}
	}
}
