<?php
/**
 * Asks this site for a page the way a stranger does.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Modules\Audit\Fetcher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One loopback GET without cookies, login data or redirects, through the
 * fetcher of the Site Audit. Whatever keeps a page from visitors (a login
 * wall, a membership plugin, maintenance mode) answers here as it answers
 * them, so nothing has to know the plugin that does it.
 *
 * A verdict is one of three things: the page passed, the page turned the
 * visitor away, or the server gave no answer (is_no_answer()). The last one
 * says nothing about the page.
 */
final class Probe {

	/**
	 * Seconds to wait for a page.
	 */
	const TIMEOUT = 8;

	/**
	 * Request headers. Everything other plugins add is dropped.
	 */
	const HEADERS = array(
		'Accept'        => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5',
		'Cache-Control' => 'no-cache',
	);

	/**
	 * Fetches a page and judges it.
	 *
	 * @param string $url     URL.
	 * @param int    $timeout Seconds to wait, at most TIMEOUT.
	 * @return array passed (bool), reason ('' when passed, else unreachable, busy, off_site, redirect, login, status, not_html, empty, noindex, paid), page (PageDocument|null), target (absolute URL of a redirect, else ''), status (HTTP status for the reason status, else 0)
	 */
	public function check( $url, $timeout = self::TIMEOUT ) {
		if ( ! self::is_on_site( $url ) ) {
			return self::verdict( 'off_site' );
		}
		// A fetcher remembers an address that refused a connection once and fails all later requests at once, so each page gets its own.
		$fetcher = new Fetcher();
		add_filter( 'http_request_args', array( __CLASS__, 'anonymous' ), PHP_INT_MAX );
		try {
			$answer = $fetcher->fetch(
				$url,
				array(
					'timeout'     => max( 1, min( self::TIMEOUT, (int) $timeout ) ),
					'redirection' => 0,
				)
			);
		} finally {
			remove_filter( 'http_request_args', array( __CLASS__, 'anonymous' ), PHP_INT_MAX );
		}

		$status = (int) $answer['status'];
		if ( '' !== (string) $answer['error'] || 0 === $status ) {
			return self::verdict( 'unreachable' );
		}
		if ( $status >= 300 && $status < 400 ) {
			$location = isset( $answer['headers']['location'] ) ? (string) $answer['headers']['location'] : '';
			$target   = HtmlToText::absolute( $location );
			return self::verdict( self::is_login( $location ) ? 'login' : 'redirect', null, '' !== $target ? $target : $location );
		}
		if ( in_array( $status, array( 408, 425, 429 ), true ) || $status >= 500 ) {
			return self::verdict( 'busy' );
		}
		if ( 200 !== $status ) {
			return self::verdict( 'status', null, '', $status );
		}
		if ( ! self::is_on_site( $answer['final_url'] ) ) {
			return self::verdict( 'off_site' );
		}
		$type = isset( $answer['headers']['content-type'] ) ? strtolower( (string) $answer['headers']['content-type'] ) : '';
		if ( 1 !== preg_match( '#^\s*(text/html|application/xhtml\+xml)\b#', $type ) ) {
			return self::verdict( 'not_html' );
		}
		$page = new PageDocument( (string) $answer['body'] );
		if ( $page->is_noindex() || ( isset( $answer['headers']['x-robots-tag'] ) && PageDocument::says_noindex( $answer['headers']['x-robots-tag'] ) ) ) {
			return self::verdict( 'noindex' );
		}
		if ( ! $page->is_readable() ) {
			return self::verdict( 'empty' );
		}
		if ( $page->is_paid() ) {
			return self::verdict( 'paid' );
		}
		return self::verdict( '', $page );
	}

	/**
	 * Whether a reason says that the server gave no real answer (connection
	 * error, timeout, request limit, server error), instead of turning the
	 * visitor away.
	 *
	 * @param string $reason Reason.
	 * @return bool
	 */
	public static function is_no_answer( $reason ) {
		return in_array( $reason, array( 'unreachable', 'busy' ), true );
	}

	/**
	 * Makes the request the one of a stranger, whatever other plugins added.
	 *
	 * @param array $args Request arguments.
	 * @return array
	 */
	public static function anonymous( $args ) {
		$args['cookies']     = array();
		$args['headers']     = self::HEADERS;
		$args['redirection'] = 0;
		return $args;
	}

	/**
	 * Whether a URL belongs to this site: host, port and folder of the site
	 * address, and WordPress allows the URL. On the default ports http and
	 * https are the same site: with an address stored with http, home_url()
	 * takes the scheme of the request it is called in.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_on_site( $url ) {
		// Permalinks are made from home_url(). WPML and Polylang can put a language into its path, so the folder is the stored one.
		$home   = self::parts( home_url( '/' ) );
		$stored = self::parts( (string) get_option( 'home', home_url( '/' ) ) );
		$parts  = self::parts( $url );
		if ( '' === $parts['host'] || $parts['host'] !== $home['host'] || 0 !== strpos( $parts['path'], $stored['path'] ) ) {
			return false;
		}
		$same    = $parts['scheme'] === $home['scheme'] && $parts['port'] === $home['port'];
		$default = $parts['default_port'] && $home['default_port'];
		return ( $same || $default ) && false !== wp_http_validate_url( (string) $url );
	}

	/**
	 * Parts of a URL, ready to compare.
	 *
	 * @param string $url URL.
	 * @return array scheme, host, port, default_port (whether http is on 80 or https on 443), path (with a slash at the end)
	 */
	private static function parts( $url ) {
		$parts  = wp_parse_url( (string) $url );
		$parts  = is_array( $parts ) ? $parts : array();
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		$usual  = 'https' === $scheme ? 443 : 80;
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : $usual;
		return array(
			'scheme'       => $scheme,
			'host'         => isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '',
			'port'         => $port,
			'default_port' => $port === $usual,
			'path'         => trailingslashit( isset( $parts['path'] ) ? $parts['path'] : '' ),
		);
	}

	/**
	 * Whether a redirect leads to the login form.
	 *
	 * @param string $location Location header.
	 * @return bool
	 */
	private static function is_login( $location ) {
		return 1 === preg_match( '#/wp-login\.php|[?&]redirect_to=#i', $location );
	}

	/**
	 * Shapes a verdict.
	 *
	 * @param string            $reason Reason, '' when passed.
	 * @param PageDocument|null $page   Page.
	 * @param string            $target Target of a redirect.
	 * @param int               $status HTTP status that turned the visitor away.
	 * @return array
	 */
	private static function verdict( $reason, $page = null, $target = '', $status = 0 ) {
		return array(
			'passed' => '' === $reason,
			'reason' => $reason,
			'page'   => $page,
			'target' => $target,
			'status' => $status,
		);
	}
}
