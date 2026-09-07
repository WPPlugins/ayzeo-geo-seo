<?php
/**
 * IndexNow key: generation, hosting and verification.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The key is public by design: engines fetch it from the site to prove the
 * submitter controls the host. It is hosted, in this order of preference, as
 * a physical ABSPATH/{key}.txt (nginx setups serve .txt files without ever
 * reaching WordPress), through a rewrite rule answered on template_redirect,
 * or through home_url('/?ayzeo-indexnow-key={key}') answered on init.
 * keyLocation always names the variant that is active.
 */
final class Key {

	const QUERY_VAR  = 'ayzeo_indexnow_key';
	const QUERY_ARG  = 'ayzeo-indexnow-key';
	const REWRITE_RE = '^([a-f0-9]{32})\.txt$';

	const MODE_PHYSICAL = 'physical';
	const MODE_REWRITE  = 'rewrite';
	const MODE_QUERY    = 'query';
	const MODE_NONE     = 'none';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Module settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * A fresh 32 character hexadecimal key.
	 *
	 * @return string
	 */
	public static function generate() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Stored key, empty when none was generated yet.
	 *
	 * @return string
	 */
	public function value() {
		return $this->settings->key();
	}

	/**
	 * Generates and stores a key when none exists, then hosts it.
	 *
	 * @return string The active key.
	 */
	public function ensure() {
		$key = $this->value();
		if ( '' === $key ) {
			$key = self::generate();
			$this->settings->update(
				array(
					'key'            => $key,
					'key_created_at' => current_time( 'mysql', true ),
				)
			);
		}
		$this->serve();
		return $key;
	}

	/**
	 * Replaces the key with a new one and hosts it.
	 *
	 * @return string The new key.
	 */
	public function rotate() {
		$this->remove_physical( $this->value() );
		$this->settings->update(
			array(
				'key'            => self::generate(),
				'key_created_at' => current_time( 'mysql', true ),
				'paused_reason'  => '',
			)
		);
		$this->serve();
		return $this->value();
	}

	/**
	 * Hosts the stored key and returns the mode in use.
	 *
	 * @return string One of the MODE_* constants.
	 */
	public function serve() {
		$key = $this->value();
		if ( '' === $key ) {
			return self::MODE_NONE;
		}
		if ( $this->write_physical( $key ) ) {
			return self::MODE_PHYSICAL;
		}
		if ( $this->pretty_permalinks() ) {
			flush_rewrite_rules();
			return self::MODE_REWRITE;
		}
		return self::MODE_QUERY;
	}

	/**
	 * Mode currently in effect for the stored key.
	 *
	 * @return string One of the MODE_* constants.
	 */
	public function mode() {
		$key = $this->value();
		if ( '' === $key ) {
			return self::MODE_NONE;
		}
		if ( $this->physical_exists( $key ) ) {
			return self::MODE_PHYSICAL;
		}
		return $this->pretty_permalinks() ? self::MODE_REWRITE : self::MODE_QUERY;
	}

	/**
	 * Public URL of the key file, sent as keyLocation with every submission.
	 *
	 * @return string Empty when no key exists.
	 */
	public function key_location() {
		$key = $this->value();
		switch ( $this->mode() ) {
			case self::MODE_PHYSICAL:
				return site_url( '/' . $key . '.txt' );
			case self::MODE_REWRITE:
				return home_url( '/' . $key . '.txt' );
			case self::MODE_QUERY:
				return home_url( '/?' . self::QUERY_ARG . '=' . $key );
		}
		return '';
	}

	/**
	 * Fetches the key location from the server itself and compares the body.
	 *
	 * @return array { ok: bool, status: int, location: string, message: string }
	 */
	public function verify() {
		$key      = $this->value();
		$location = $this->key_location();
		if ( '' === $key || '' === $location ) {
			return array(
				'ok'       => false,
				'status'   => 0,
				'location' => '',
				'message'  => __( 'No key has been generated yet. Enable IndexNow first.', 'ayzeo-geo-seo' ),
			);
		}

		/** This filter is documented in wp-includes/class-wp-http-streams.php */
		$verify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.

		$response = wp_safe_remote_get(
			$location,
			array(
				'timeout'   => 10,
				'sslverify' => $verify,
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'       => false,
				'status'   => 0,
				'location' => $location,
				/* translators: %s: transport error message */
				'message'  => sprintf( __( 'The key file could not be fetched: %s', 'ayzeo-geo-seo' ), $response->get_error_message() ),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = trim( (string) wp_remote_retrieve_body( $response ) );
		if ( 200 === $status && $body === $key ) {
			return array(
				'ok'       => true,
				'status'   => $status,
				'location' => $location,
				'message'  => __( 'The key file resolves and contains the key.', 'ayzeo-geo-seo' ),
			);
		}
		if ( 200 === $status ) {
			return array(
				'ok'       => false,
				'status'   => $status,
				'location' => $location,
				'message'  => __( 'The URL answers, but the body is not the key. Another file or a cache may sit at that address.', 'ayzeo-geo-seo' ),
			);
		}
		return array(
			'ok'       => false,
			'status'   => $status,
			'location' => $location,
			/* translators: %d: HTTP status */
			'message'  => sprintf( __( 'The key file answered with HTTP %d.', 'ayzeo-geo-seo' ), $status ),
		);
	}

	/**
	 * Registers the rewrite rule and query var. Runs on init on every request
	 * so that the rule survives permalink flushes.
	 *
	 * @return void
	 */
	public function add_rewrite_rule() {
		add_rewrite_rule( self::REWRITE_RE, 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		add_rewrite_tag( '%' . self::QUERY_VAR . '%', '([a-f0-9]{32})' );
	}

	/**
	 * Serves the key for the rewrite variant (template_redirect).
	 *
	 * @return void
	 */
	public function maybe_serve_rewrite() {
		$requested = (string) get_query_var( self::QUERY_VAR, '' );
		if ( '' === $requested ) {
			return;
		}
		$key = $this->value();
		if ( '' === $key || $requested !== $key ) {
			return;
		}
		$this->output( $key );
	}

	/**
	 * Serves the key for the query-string variant (init).
	 *
	 * @return void
	 */
	public function maybe_serve_query() {
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only key file.
			return;
		}
		$requested = strtolower( sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only key file.
		$key       = $this->value();
		if ( '' === $key || $requested !== $key ) {
			return;
		}
		$this->output( $key );
	}

	/**
	 * Prints the key as text/plain and stops the request.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function output( $key ) {
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * Whether pretty permalinks are on, which the rewrite variant needs.
	 *
	 * @return bool
	 */
	private function pretty_permalinks() {
		return '' !== (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * Absolute path of the physical key file.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function physical_path( $key ) {
		return ABSPATH . $key . '.txt';
	}

	/**
	 * Whether the physical file exists and holds the key.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private function physical_exists( $key ) {
		$path = self::physical_path( $key );
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file the plugin wrote.
		return is_string( $body ) && trim( $body ) === $key;
	}

	/**
	 * Writes ABSPATH/{key}.txt when the web root is writable through the
	 * direct filesystem method. Records the file name for uninstall.php.
	 *
	 * @param string $key Key.
	 * @return bool Whether the file exists with the key afterwards.
	 */
	private function write_physical( $key ) {
		if ( $this->physical_exists( $key ) ) {
			update_option( Settings::OPTION_KEY_FILE, $key, false );
			return true;
		}
		if ( ! wp_is_writable( ABSPATH ) ) {
			return false;
		}
		$filesystem = $this->filesystem();
		if ( ! $filesystem ) {
			return false;
		}
		$written = $filesystem->put_contents( self::physical_path( $key ), $key, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
		if ( ! $written || ! $this->physical_exists( $key ) ) {
			return false;
		}
		update_option( Settings::OPTION_KEY_FILE, $key, false );
		return true;
	}

	/**
	 * Deletes a physical key file the plugin wrote.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function remove_physical( $key ) {
		if ( '' === $key || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			return;
		}
		$path = self::physical_path( $key );
		if ( file_exists( $path ) && $this->physical_exists( $key ) ) {
			wp_delete_file( $path );
		}
		if ( (string) get_option( Settings::OPTION_KEY_FILE, '' ) === $key ) {
			delete_option( Settings::OPTION_KEY_FILE );
		}
	}

	/**
	 * Direct WP_Filesystem instance or null when credentials would be needed.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method( array(), ABSPATH, false ) ) {
			return null;
		}
		if ( ! WP_Filesystem( false, ABSPATH ) ) {
			return null;
		}
		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}
}
