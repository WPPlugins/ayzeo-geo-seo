<?php
/**
 * has_security_headers / security_headers_score from the home page response headers.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Rules;

/**
 * Port of httpChecker.checkSecurityHeaders.
 */
final class SecurityHeadersCheck {

	/**
	 * Evaluate.
	 *
	 * @param array|null $headers Response headers (any case; string or list values); null = not fetched.
	 * @param Rules      $rules   Rules (securityHeaders list, securityHeadersMin).
	 * @return array { checks: { has_security_headers, security_headers_score }, evidence: array, details: array }
	 */
	public static function evaluate( $headers, Rules $rules ): array {
		if ( ! is_array( $headers ) ) {
			return array(
				'checks'   => array(
					'has_security_headers'   => null,
					'security_headers_score' => null,
				),
				'evidence' => array(),
				'details'  => array( 'securityHeaders' => null ),
			);
		}
		$map = array();
		foreach ( $headers as $name => $value ) {
			$map[ strtolower( (string) $name ) ] = $value;
		}
		$present = array();
		$missing = array();
		$leaked  = array();
		$details = array();
		foreach ( $rules->securityHeaders() as $header ) {
			$value = self::headerValue( $map, $header );
			if ( null !== $value ) {
				$present[]          = $header;
				$details[ $header ] = substr( $value, 0, 200 );
			} else {
				$missing[] = $header;
			}
		}
		$poweredBy = self::headerValue( $map, 'x-powered-by' );
		if ( null !== $poweredBy ) {
			$leaked[]                = 'x-powered-by';
			$details['x-powered-by'] = $poweredBy;
		}
		$score = count( $present );
		$max   = count( $rules->securityHeaders() );
		$min   = (int) $rules->threshold( 'securityHeadersMin' );
		$block = array(
			'score'    => $score,
			'maxScore' => $max,
			'present'  => $present,
			'missing'  => $missing,
			'leaked'   => $leaked,
			'details'  => $details,
		);
		return array(
			'checks'   => array(
				'has_security_headers'   => $score >= $min,
				'security_headers_score' => $score,
			),
			'evidence' => array(
				'score'    => $score,
				'maxScore' => $max,
				'minScore' => $min,
				'present'  => $present,
				'missing'  => $missing,
				'leaked'   => $leaked,
			),
			'details'  => array( 'securityHeaders' => $block ),
		);
	}

	/**
	 * Non-empty string value of a header, or null.
	 *
	 * @param array  $map  Lowercased header map.
	 * @param string $name Header name.
	 * @return string|null
	 */
	private static function headerValue( array $map, string $name ) {
		if ( ! array_key_exists( $name, $map ) ) {
			return null;
		}
		$value = $map[ $name ];
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) );
		}
		if ( null === $value || false === $value ) {
			return null;
		}
		$value = (string) $value;
		return '' === $value ? null : $value;
	}
}
