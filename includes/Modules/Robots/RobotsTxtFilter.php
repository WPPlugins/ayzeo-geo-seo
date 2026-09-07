<?php
/**
 * Appends AI crawler groups to the virtual robots.txt.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Robots;

use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One "User-agent: <token>" group per bot with "Allow: /" for allowed bots
 * and "Disallow: /" for bots the user switched off. Existing output is kept
 * untouched and a bot that already has its own group (from another plugin or
 * an earlier pass) is skipped, so applying the filter twice yields the same
 * file.
 */
final class RobotsTxtFilter {

	const MARKER = '# Ayzeo GEO + SEO: AI crawler policy';

	/**
	 * Builds the block for a set of bots.
	 *
	 * @param string[] $allowed Allowed tokens.
	 * @param string[] $blocked Blocked tokens.
	 * @param bool     $marker  Prepend the comment marker.
	 * @return string Block ending with a newline, empty when there is nothing to add.
	 */
	public static function block( array $allowed, array $blocked = array(), $marker = true ) {
		$groups = array();
		foreach ( self::clean( $allowed ) as $token ) {
			$groups[ $token ] = "User-agent: {$token}\nAllow: /\n";
		}
		foreach ( self::clean( $blocked ) as $token ) {
			if ( ! isset( $groups[ $token ] ) ) {
				$groups[ $token ] = "User-agent: {$token}\nDisallow: /\n";
			}
		}
		if ( empty( $groups ) ) {
			return '';
		}
		$block = $marker ? self::MARKER . "\n" : '';
		return $block . implode( "\n", $groups );
	}

	/**
	 * Appends the missing groups to existing robots.txt output.
	 *
	 * @param string   $output  Existing robots.txt output.
	 * @param string[] $allowed Allowed tokens.
	 * @param string[] $blocked Blocked tokens.
	 * @return string
	 */
	public static function apply( $output, array $allowed, array $blocked = array() ) {
		$output   = (string) $output;
		$existing = RobotsTxt::parse( $output );
		$rules    = $existing['rules'];

		$allowed = array_values(
			array_filter(
				self::clean( $allowed ),
				function ( $token ) use ( $rules ) {
					return ! isset( $rules[ $token ] );
				}
			)
		);
		$blocked = array_values(
			array_filter(
				self::clean( $blocked ),
				function ( $token ) use ( $rules ) {
					return ! isset( $rules[ $token ] );
				}
			)
		);

		$has_marker = false !== strpos( $output, self::MARKER );
		$block      = self::block( $allowed, $blocked, ! $has_marker );
		if ( '' === $block ) {
			return $output;
		}

		if ( '' !== $output && "\n" !== substr( $output, -1 ) ) {
			$output .= "\n";
		}
		if ( '' !== $output && "\n\n" !== substr( $output, -2 ) ) {
			$output .= "\n";
		}
		return $output . $block;
	}

	/**
	 * Lowercased, unique, valid tokens.
	 *
	 * @param string[] $tokens Tokens.
	 * @return string[]
	 */
	private static function clean( array $tokens ) {
		$clean = array();
		foreach ( $tokens as $token ) {
			if ( ! is_string( $token ) ) {
				continue;
			}
			$token = strtolower( trim( $token ) );
			if ( '' !== $token && preg_match( '/^[a-z0-9._-]{2,64}$/', $token ) && ! in_array( $token, $clean, true ) ) {
				$clean[] = $token;
			}
		}
		return $clean;
	}
}
