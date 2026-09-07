<?php
/**
 * Local storage of AI queries and content pages.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tables {prefix}ayzeo_ai_queries and {prefix}ayzeo_content_pages.
 */
final class Store {

	const TABLE_QUERIES = 'ayzeo_ai_queries';
	const TABLE_CONTENT = 'ayzeo_content_pages';
	const CACHE_GROUP   = 'ayzeo';

	/**
	 * CREATE TABLE statements for dbDelta.
	 *
	 * @return string[]
	 */
	public static function schema() {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();
		$queries = $wpdb->prefix . self::TABLE_QUERIES;
		$content = $wpdb->prefix . self::TABLE_CONTENT;
		return array(
			"CREATE TABLE $queries (
				id mediumint(9) NOT NULL AUTO_INCREMENT,
				ayzeo_id varchar(255) NOT NULL,
				query text NOT NULL,
				status varchar(50) NOT NULL,
				iframe_url text,
				search_term_used varchar(255),
				chat_result_markdown longtext,
				search_result_links longtext,
				created_at datetime DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (id),
				UNIQUE KEY ayzeo_id (ayzeo_id)
			) $collate;",
			"CREATE TABLE $content (
				id mediumint(9) NOT NULL AUTO_INCREMENT,
				ayzeo_id varchar(255) NOT NULL,
				query text NOT NULL,
				iframe_url text,
				content_markdown longtext,
				seo_html longtext,
				advice_markdown longtext,
				search_results longtext,
				created_at datetime DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (id),
				UNIQUE KEY ayzeo_id (ayzeo_id)
			) $collate;",
		);
	}

	/**
	 * Stores an AI query object from the platform.
	 *
	 * @param array $query aiQuery object.
	 * @return void
	 */
	public function save_query( array $query ) {
		global $wpdb;
		if ( empty( $query['id'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$wpdb->prefix . self::TABLE_QUERIES,
			array(
				'ayzeo_id'             => sanitize_text_field( (string) $query['id'] ),
				'query'                => isset( $query['query'] ) ? sanitize_text_field( (string) $query['query'] ) : '',
				'status'               => isset( $query['status'] ) ? sanitize_text_field( (string) $query['status'] ) : '',
				'iframe_url'           => isset( $query['iframeUrl'] ) ? esc_url_raw( (string) $query['iframeUrl'] ) : '',
				'search_term_used'     => isset( $query['searchTermUsed'] ) ? sanitize_text_field( (string) $query['searchTermUsed'] ) : '',
				'chat_result_markdown' => isset( $query['chatResultMarkdown'] ) ? ContentModule::clean_markdown( $query['chatResultMarkdown'] ) : '',
				'search_result_links'  => wp_json_encode( isset( $query['searchResultLinks'] ) ? $query['searchResultLinks'] : array() ),
				'created_at'           => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		wp_cache_delete( 'recent_ai_queries', self::CACHE_GROUP );
	}

	/**
	 * Stores a content page object from the platform.
	 *
	 * @param array $page contentPage object.
	 * @return void
	 */
	public function save_content_page( array $page ) {
		global $wpdb;
		if ( empty( $page['id'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$wpdb->prefix . self::TABLE_CONTENT,
			array(
				'ayzeo_id'         => sanitize_text_field( (string) $page['id'] ),
				'query'            => isset( $page['query'] ) ? sanitize_text_field( (string) $page['query'] ) : '',
				'iframe_url'       => isset( $page['iframeUrl'] ) ? esc_url_raw( (string) $page['iframeUrl'] ) : '',
				'content_markdown' => isset( $page['contentMarkdown'] ) ? ContentModule::clean_markdown( $page['contentMarkdown'] ) : '',
				'seo_html'         => isset( $page['seoHtml'] ) ? ContentModule::sanitize_head_html( $page['seoHtml'] ) : '',
				'advice_markdown'  => isset( $page['adviceMarkdown'] ) ? ContentModule::clean_markdown( $page['adviceMarkdown'] ) : '',
				'search_results'   => wp_json_encode( isset( $page['searchResults'] ) ? $page['searchResults'] : array() ),
				'created_at'       => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		wp_cache_delete( 'recent_content_pages', self::CACHE_GROUP );
	}

	/**
	 * Recent AI queries, newest first.
	 *
	 * @param int $limit Rows.
	 * @return array[]
	 */
	public function recent_queries( $limit = 5 ) {
		return $this->recent( self::TABLE_QUERIES, 'recent_ai_queries', $limit );
	}

	/**
	 * Recent content pages, newest first.
	 *
	 * @param int $limit Rows.
	 * @return array[]
	 */
	public function recent_content_pages( $limit = 10 ) {
		return $this->recent( self::TABLE_CONTENT, 'recent_content_pages', $limit );
	}

	/**
	 * Cached SELECT of the newest rows.
	 *
	 * @param string $table     Table name without prefix.
	 * @param string $cache_key Cache key.
	 * @param int    $limit     Rows.
	 * @return array[]
	 */
	private function recent( $table, $cache_key, $limit ) {
		global $wpdb;

		$limit  = max( 1, min( 50, (int) $limit ) );
		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) && count( $cached ) >= $limit ) {
			return array_slice( $cached, 0, $limit );
		}

		$name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$name} ORDER BY created_at DESC, id DESC LIMIT %d", max( $limit, 10 ) ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, 300 );
		return array_slice( $rows, 0, $limit );
	}
}
