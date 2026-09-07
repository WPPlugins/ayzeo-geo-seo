<?php
/**
 * URL normalisation against the project domain.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The platform only scans URLs whose host equals the project domain or a
 * subdomain of it (www. is ignored). Local URLs that already match are sent
 * as they are; any other host (staging, localhost) is replaced by the project
 * domain while path and query are kept.
 */
final class UrlNormalizer {

	/**
	 * Rewrites a URL so the platform accepts it for the project.
	 *
	 * @param string $url            URL to normalise.
	 * @param string $project_domain Project domain, with or without scheme.
	 * @return string
	 */
	public static function to_project_domain( $url, $project_domain ) {
		$url            = trim( (string) $url );
		$project_domain = trim( (string) $project_domain );
		if ( '' === $url || '' === $project_domain ) {
			return $url;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return $url;
		}

		$target = self::host_of( $project_domain );
		if ( '' === $target ) {
			return $url;
		}

		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		if ( '' !== $host && self::host_matches( $host, $target ) ) {
			return $url;
		}

		$scheme = 'https';
		if ( false !== strpos( $project_domain, '://' ) ) {
			$project_parts = wp_parse_url( $project_domain );
			if ( is_array( $project_parts ) && ! empty( $project_parts['scheme'] ) ) {
				$scheme = strtolower( $project_parts['scheme'] );
			}
		}

		$path  = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';
		$query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';

		return $scheme . '://' . $target . $path . $query;
	}

	/**
	 * Extracts the lowercase host from a domain or URL string.
	 *
	 * @param string $domain Domain or URL.
	 * @return string
	 */
	public static function host_of( $domain ) {
		$domain = strtolower( trim( (string) $domain ) );
		if ( '' === $domain ) {
			return '';
		}
		if ( false === strpos( $domain, '://' ) ) {
			$domain = 'https://' . $domain;
		}
		$parts = wp_parse_url( $domain );
		return is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
	}

	/**
	 * Whether a host belongs to the project domain (equal or subdomain, www. ignored).
	 *
	 * @param string $host         Host from the URL.
	 * @param string $project_host Project host.
	 * @return bool
	 */
	public static function host_matches( $host, $project_host ) {
		$host         = self::strip_www( $host );
		$project_host = self::strip_www( $project_host );
		if ( '' === $host || '' === $project_host ) {
			return false;
		}
		if ( $host === $project_host ) {
			return true;
		}
		$suffix = '.' . $project_host;
		return substr( $host, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Removes a leading www. label.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function strip_www( $host ) {
		$host = strtolower( trim( (string) $host ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}
