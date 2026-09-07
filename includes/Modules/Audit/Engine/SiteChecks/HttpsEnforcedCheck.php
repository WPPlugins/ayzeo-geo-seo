<?php
/**
 * https_enforced: an http:// request to the host answers with a redirect to https://.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Str;

/**
 * Port of httpChecker.checkHttpsEnforcement (data in, no network).
 */
final class HttpsEnforcedCheck {

	/**
	 * Evaluate a HEAD probe of http://host (redirects NOT followed).
	 *
	 * @param array|null $probe { statusCode: int|null, location: string|null, error: string|null }; null = not run.
	 * @return array { checks: { https_enforced }, evidence: array, details: array }
	 */
	public static function evaluate( $probe ): array {
		if ( ! is_array( $probe ) ) {
			return array(
				'checks'   => array( 'https_enforced' => null ),
				'evidence' => array(),
				'details'  => array( 'httpsEnforcement' => null ),
			);
		}
		$error = isset( $probe['error'] ) && '' !== (string) $probe['error'] ? (string) $probe['error'] : null;
		if ( null !== $error ) {
			$block = array(
				'enforced' => false,
				'details'  => 'error: ' . $error,
			);
			return array(
				'checks'   => array( 'https_enforced' => false ),
				'evidence' => array(
					'error'      => $error,
					'statusCode' => isset( $probe['statusCode'] ) ? $probe['statusCode'] : null,
				),
				'details'  => array( 'httpsEnforcement' => $block ),
			);
		}
		$location = isset( $probe['location'] ) ? $probe['location'] : '';
		if ( is_array( $location ) ) {
			$location = reset( $location );
		}
		$location = is_string( $location ) ? $location : '';
		$enforced = Str::startsWith( strtolower( $location ), 'https://' );
		$block    = array(
			'enforced'         => $enforced,
			'redirectsToHttps' => $enforced,
			'statusCode'       => isset( $probe['statusCode'] ) ? $probe['statusCode'] : null,
			'redirectUrl'      => '' === $location ? null : $location,
			'details'          => $enforced ? 'HTTP redirects to HTTPS' : 'HTTP does not redirect to HTTPS',
		);
		return array(
			'checks'   => array( 'https_enforced' => $enforced ),
			'evidence' => array(
				'statusCode'  => $block['statusCode'],
				'redirectUrl' => $block['redirectUrl'],
			),
			'details'  => array( 'httpsEnforcement' => $block ),
		);
	}
}
