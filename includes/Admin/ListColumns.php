<?php
/**
 * List table column registry.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Admin;

use Ayzeo\WP\Plugin;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modules register columns once; the registry wires manage_{type}_posts_columns
 * and manage_{type}_posts_custom_column for posts, pages and public custom
 * post types. Renderers echo escaped markup for one post.
 *
 * Usage inside Module::register() (runs before init, so pass the label as a
 * callable that translates lazily):
 *   ListColumns::register( 'audit', function () { return __( 'Ayzeo', 'ayzeo-geo-seo' ); }, array( $this, 'render_column' ) );
 * The renderer signature is function ( int $post_id, string $key ): void.
 */
final class ListColumns {

	/**
	 * Registered columns keyed by column key.
	 *
	 * @var array<string,array{label:string,renderer:callable,post_types:string[]|null}>
	 */
	private static $columns = array();

	/**
	 * Whether hooks were wired.
	 *
	 * @var bool
	 */
	private static $wired = false;

	/**
	 * Registers a column.
	 *
	 * @param string          $key        Column key without prefix, e.g. "audit".
	 * @param string|callable $label      Column heading, or a callable returning it.
	 * @param callable      $renderer   function ( $post_id, $key ) that echoes escaped markup.
	 * @param string[]|null $post_types Post types, null for every public post type.
	 * @return void
	 */
	public static function register( $key, $label, $renderer, $post_types = null ) {
		self::$columns[ sanitize_key( $key ) ] = array(
			'label'      => $label,
			'renderer'   => $renderer,
			'post_types' => is_array( $post_types ) ? array_map( 'sanitize_key', $post_types ) : null,
		);
	}

	/**
	 * Registered columns.
	 *
	 * @return array
	 */
	public static function registered() {
		return self::$columns;
	}

	/**
	 * Hooks the registry into WordPress.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_init', array( __CLASS__, 'wire' ) );
	}

	/**
	 * Adds the list table filters for every public post type.
	 *
	 * @return void
	 */
	public static function wire() {
		if ( self::$wired || empty( self::$columns ) ) {
			return;
		}
		self::$wired = true;

		$plugin = Plugin::instance();
		if ( $plugin && ! $plugin->get( Settings::class )->get( 'columns_enabled', true ) ) {
			return;
		}

		foreach ( self::post_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'add_headings' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'render_cell' ), 10, 2 );
		}
	}

	/**
	 * Adds headings for the current post type.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function add_headings( $columns ) {
		$type = self::current_type();
		foreach ( self::$columns as $key => $column ) {
			if ( null !== $column['post_types'] && ! in_array( $type, $column['post_types'], true ) ) {
				continue;
			}
			$columns[ 'ayzeo_' . $key ] = is_callable( $column['label'] ) ? (string) call_user_func( $column['label'] ) : (string) $column['label'];
		}
		return $columns;
	}

	/**
	 * Renders one cell.
	 *
	 * @param string $column_key Column key with prefix.
	 * @param int    $post_id    Post id.
	 * @return void
	 */
	public static function render_cell( $column_key, $post_id ) {
		if ( 0 !== strpos( $column_key, 'ayzeo_' ) ) {
			return;
		}
		$key = substr( $column_key, 6 );
		if ( ! isset( self::$columns[ $key ] ) ) {
			return;
		}
		echo '<div class="ayzeo-wrap ayzeo-cell">';
		call_user_func( self::$columns[ $key ]['renderer'], (int) $post_id, $key );
		echo '</div>';
	}

	/**
	 * Public post types.
	 *
	 * @return string[]
	 */
	private static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		/**
		 * Filters the post types that receive the plugin columns.
		 *
		 * @param string[] $types Post type names.
		 */
		return apply_filters( 'ayzeo_list_column_post_types', array_values( $types ) );
	}

	/**
	 * Post type of the current list table.
	 *
	 * @return string
	 */
	private static function current_type() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ! empty( $screen->post_type ) ) {
			return $screen->post_type;
		}
		return 'post';
	}
}
