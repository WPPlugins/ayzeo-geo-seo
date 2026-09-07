<?php
/**
 * URL helpers approximating the WHATWG URL parser semantics used by the platform.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Pure URL utilities (no WordPress dependencies).
 */
final class Url {

	/**
	 * Hostnames the platform never fetches (SSRF guard, utils/httpChecker.js).
	 */
	const BLOCKED_HOSTNAMES = array( 'localhost', 'metadata.google.internal', 'instance-data' );

	/**
	 * Parse an absolute URL into its normalised parts.
	 *
	 * Returns null when the URL has no scheme or, for http(s), no host, which is
	 * where `new URL()` throws on the platform.
	 *
	 * @param string $url Absolute URL.
	 * @return array|null { scheme, host, hostname, port, pathname, query, fragment, origin, href }
	 */
	public static function parse( string $url ) {
		$url = Str::trim( $url );
		if ( '' === $url ) {
			return null;
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure engine, no WP.
		if ( false === $parts || empty( $parts['scheme'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = isset( $parts['host'] ) ? strtolower( rtrim( $parts['host'], '.' ) ) : '';
		if ( ( 'http' === $scheme || 'https' === $scheme ) && '' === $host ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		if ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) {
			$port = null;
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		if ( '' === $path && '' !== $host ) {
			$path = '/';
		}
		$hostPort  = $host . ( null !== $port ? ':' . $port : '' );
		$authority = '' !== $host ? '//' . $hostPort : '';
		$origin    = '' !== $host ? $scheme . '://' . $hostPort : 'null';
		$query     = isset( $parts['query'] ) ? $parts['query'] : null;
		$fragment  = isset( $parts['fragment'] ) ? $parts['fragment'] : null;

		return array(
			'scheme'   => $scheme,
			'protocol' => $scheme . ':',
			'host'     => $hostPort,
			'hostname' => $host,
			'port'     => $port,
			'pathname' => $path,
			'query'    => $query,
			'fragment' => $fragment,
			'origin'   => $origin,
			'href'     => $scheme . ':' . $authority . $path . ( null !== $query ? '?' . $query : '' ) . ( null !== $fragment ? '#' . $fragment : '' ),
		);
	}

	/**
	 * Hostname of a URL (lowercased), or null when unparsable.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	public static function hostname( string $url ) {
		$parsed = self::parse( $url );
		return null === $parsed ? null : $parsed['hostname'];
	}

	/**
	 * browserlessClient.extractDomain: hostname, with a crude fallback.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function extractDomain( string $url ): string {
		$host = self::hostname( $url );
		if ( null !== $host && '' !== $host ) {
			return $host;
		}
		$stripped = preg_replace( '#^https?://#i', '', $url );
		$parts    = explode( '/', (string) $stripped );
		return $parts[0];
	}

	/**
	 * Whether a string starts with http:// or https:// (case-sensitive, as the platform).
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function isHttpString( string $value ): bool {
		return Str::startsWith( $value, 'http://' ) || Str::startsWith( $value, 'https://' );
	}

	/**
	 * Strip a leading "www." from a host.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function stripWww( string $host ): string {
		return (string) preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Canonical comparison key (analyzerService.computeHtmlDerivedChecks normKey).
	 *
	 * protocol + '//' + hostname without www + path without trailing slashes ('' => '/').
	 *
	 * @param array $parsed Result of self::parse().
	 * @return string
	 */
	public static function normKey( array $parsed ): string {
		return $parsed['protocol'] . '//' . self::stripWww( strtolower( $parsed['hostname'] ) ) . self::normPath( $parsed['pathname'] );
	}

	/**
	 * Path without trailing slashes, '' becomes '/'.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function normPath( string $path ): string {
		$stripped = rtrim( $path, '/' );
		return '' === $stripped ? '/' : $stripped;
	}

	/**
	 * Whether a host is an IP literal (v4 or v6).
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function isIp( string $host ): bool {
		$bare = trim( $host, '[]' );
		return false !== filter_var( $bare, FILTER_VALIDATE_IP );
	}

	/**
	 * httpChecker.isAllowedUrl: http(s), no IP literals, no internal hostnames.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function isAllowedUrl( string $url ): bool {
		$parsed = self::parse( $url );
		if ( null === $parsed ) {
			return false;
		}
		if ( 'http' !== $parsed['scheme'] && 'https' !== $parsed['scheme'] ) {
			return false;
		}
		if ( self::isIp( $parsed['hostname'] ) ) {
			return false;
		}
		$host = $parsed['hostname'];
		if ( in_array( $host, self::BLOCKED_HOSTNAMES, true ) ) {
			return false;
		}
		if ( Str::endsWith( $host, '.internal' ) || Str::endsWith( $host, '.local' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Resolve a (possibly relative) reference against a base URL, like `new URL(href, base)`.
	 *
	 * @param string $href Reference.
	 * @param string $base Absolute base URL.
	 * @return string|null Absolute URL, or null when unresolvable.
	 */
	public static function resolve( string $href, string $base ) {
		$href = Str::trim( $href );
		if ( preg_match( '#^[a-zA-Z][a-zA-Z0-9+.-]*:#', $href ) ) {
			$abs = self::parse( $href );
			return null === $abs ? null : $abs['href'];
		}
		$b = self::parse( $base );
		if ( null === $b ) {
			return null;
		}
		if ( Str::startsWith( $href, '//' ) ) {
			return self::resolve( $b['scheme'] . ':' . $href, $base );
		}
		$fragment = null;
		$hashPos  = strpos( $href, '#' );
		if ( false !== $hashPos ) {
			$fragment = substr( $href, $hashPos + 1 );
			$href     = substr( $href, 0, $hashPos );
		}
		$query    = null;
		$queryPos = strpos( $href, '?' );
		if ( false !== $queryPos ) {
			$query = substr( $href, $queryPos + 1 );
			$href  = substr( $href, 0, $queryPos );
		}
		if ( '' === $href ) {
			$path = $b['pathname'];
			if ( null === $query ) {
				$query = $b['query'];
			}
		} elseif ( '/' === $href[0] ) {
			$path = self::removeDotSegments( $href );
		} else {
			$dir  = substr( $b['pathname'], 0, (int) strrpos( $b['pathname'], '/' ) + 1 );
			$path = self::removeDotSegments( $dir . $href );
		}
		return $b['origin'] . $path . ( null !== $query ? '?' . $query : '' ) . ( null !== $fragment ? '#' . $fragment : '' );
	}

	/**
	 * RFC 3986 remove_dot_segments.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function removeDotSegments( string $path ): string {
		$segments = explode( '/', $path );
		$output   = array();
		$count    = count( $segments );
		foreach ( $segments as $i => $segment ) {
			if ( '.' === $segment ) {
				if ( $i === $count - 1 ) {
					$output[] = '';
				}
				continue;
			}
			if ( '..' === $segment ) {
				if ( count( $output ) > 1 ) {
					array_pop( $output );
				}
				if ( $i === $count - 1 ) {
					$output[] = '';
				}
				continue;
			}
			$output[] = $segment;
		}
		$joined = implode( '/', $output );
		return '' === $joined || '/' !== $joined[0] ? '/' . ltrim( $joined, '/' ) : $joined;
	}
}
