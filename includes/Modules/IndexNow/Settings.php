<?php
/**
 * IndexNow module settings.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All IndexNow preferences live in the ayzeo_indexnow option as one array.
 * The key file name written to the web root is mirrored in
 * ayzeo_indexnow_key_file so uninstall.php can remove the file.
 */
final class Settings {

	const OPTION          = 'ayzeo_indexnow';
	const OPTION_KEY_FILE = 'ayzeo_indexnow_key_file';

	/**
	 * Cached values for this request.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'enabled'             => false,
			'post_types'          => array( 'post', 'page' ),
			'submit_on_update'    => true,
			'submit_on_unpublish' => true,
			'key'                 => '',
			'key_created_at'      => '',
			'paused_reason'       => '',
			'coexist_override'    => false,
		);
	}

	/**
	 * All values with defaults applied.
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array_merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Reads one value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default when unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Whether submissions are switched on.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return ! empty( $this->get( 'enabled' ) );
	}

	/**
	 * Whether the dispatcher is paused (403 from the endpoint).
	 *
	 * @return bool
	 */
	public function is_paused() {
		return '' !== (string) $this->get( 'paused_reason', '' );
	}

	/**
	 * Stored key, empty until the module was enabled once.
	 *
	 * @return string
	 */
	public function key() {
		$key = (string) $this->get( 'key', '' );
		return preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : '';
	}

	/**
	 * Post types that are submitted.
	 *
	 * @return string[]
	 */
	public function post_types() {
		$types = $this->get( 'post_types', array() );
		return is_array( $types ) ? array_values( array_map( 'sanitize_key', $types ) ) : array();
	}

	/**
	 * Whether a post type is submitted.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	public function includes_post_type( $type ) {
		return in_array( sanitize_key( $type ), $this->post_types(), true );
	}

	/**
	 * Whether edits of published posts are submitted.
	 *
	 * @return bool
	 */
	public function submit_on_update() {
		return ! empty( $this->get( 'submit_on_update' ) );
	}

	/**
	 * Whether unpublished, trashed and deleted posts are submitted for removal.
	 *
	 * @return bool
	 */
	public function submit_on_unpublish() {
		return ! empty( $this->get( 'submit_on_unpublish' ) );
	}

	/**
	 * Sanitises and stores values merged over the current ones.
	 *
	 * @param array $values Partial values.
	 * @return array Stored values.
	 */
	public function update( array $values ) {
		$clean = $this->all();

		if ( array_key_exists( 'enabled', $values ) ) {
			$clean['enabled'] = (bool) $values['enabled'];
		}
		if ( array_key_exists( 'submit_on_update', $values ) ) {
			$clean['submit_on_update'] = (bool) $values['submit_on_update'];
		}
		if ( array_key_exists( 'submit_on_unpublish', $values ) ) {
			$clean['submit_on_unpublish'] = (bool) $values['submit_on_unpublish'];
		}
		if ( array_key_exists( 'coexist_override', $values ) ) {
			$clean['coexist_override'] = (bool) $values['coexist_override'];
		}
		if ( array_key_exists( 'post_types', $values ) ) {
			$clean['post_types'] = self::sanitize_post_types( $values['post_types'] );
		}
		if ( array_key_exists( 'key', $values ) ) {
			$key          = strtolower( (string) $values['key'] );
			$clean['key'] = preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : '';
		}
		if ( array_key_exists( 'key_created_at', $values ) ) {
			$clean['key_created_at'] = sanitize_text_field( (string) $values['key_created_at'] );
		}
		if ( array_key_exists( 'paused_reason', $values ) ) {
			$clean['paused_reason'] = sanitize_key( (string) $values['paused_reason'] );
		}

		update_option( self::OPTION, $clean, false );
		$this->cache = null;
		return $this->all();
	}

	/**
	 * Restricts a post type list to public, viewable types (never attachments).
	 *
	 * @param mixed $types Raw list.
	 * @return string[]
	 */
	public static function sanitize_post_types( $types ) {
		if ( ! is_array( $types ) ) {
			return array();
		}
		$allowed = self::selectable_post_types();
		$clean   = array();
		foreach ( $types as $type ) {
			if ( ! is_scalar( $type ) ) {
				continue;
			}
			$type = sanitize_key( (string) $type );
			if ( isset( $allowed[ $type ] ) && ! in_array( $type, $clean, true ) ) {
				$clean[] = $type;
			}
		}
		return $clean;
	}

	/**
	 * Post types the user can pick: public and viewable, without attachments.
	 *
	 * @return array<string,string> type => label
	 */
	public static function selectable_post_types() {
		$list = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			if ( 'attachment' === $type || ! is_post_type_viewable( $object ) ) {
				continue;
			}
			$list[ $type ] = isset( $object->labels->name ) ? (string) $object->labels->name : $type;
		}
		return $list;
	}
}
