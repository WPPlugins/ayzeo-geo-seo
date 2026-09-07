<?php
/**
 * has_ai_llmstxt: /llms.txt answers 200 with non-empty, non-HTML text (validity stays a platform check).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\Str;

/**
 * Port of browserlessClient.fetchLlmsTxt's existence rule.
 */
final class LlmsTxtCheck {

	/**
	 * Evaluate.
	 *
	 * @param array|null $response { statusCode: int|null, body: string|null }; null = not fetched.
	 * @param bool|null  $valid    Platform verdict is_llmstxt_valid when known (connected deep scan); null = unknown.
	 * @return array { checks: { has_ai_llmstxt, ai_files }, evidence: array, details: array, content: string|null }
	 */
	public static function evaluate( $response, $valid = null ): array {
		if ( ! is_array( $response ) ) {
			return array(
				'checks'   => array(
					'has_ai_llmstxt' => null,
					'ai_files'       => null,
				),
				'evidence' => array(),
				'details'  => array( 'llmsTxt' => null ),
				'content'  => null,
			);
		}
		$status  = isset( $response['statusCode'] ) && null !== $response['statusCode'] ? (int) $response['statusCode'] : null;
		$body    = isset( $response['body'] ) && is_string( $response['body'] ) ? $response['body'] : '';
		$exists  = false;
		$content = null;
		$reason  = null;
		if ( 200 === $status && '' !== $body ) {
			$trimmed = Str::trim( $body );
			if ( '' === $trimmed ) {
				$reason = 'empty';
			} elseif ( Str::startsWith( $trimmed, '<!DOCTYPE' ) || Str::startsWith( $trimmed, '<html' ) ) {
				$reason = 'html';
			} else {
				$exists  = true;
				$content = $trimmed;
			}
		} else {
			$reason = null === $status ? 'unreachable' : 'status ' . $status;
		}
		return array(
			'checks'   => array(
				'has_ai_llmstxt' => $exists,
				// ai_files = exists ? is_llms_valid : false on the platform; validity needs the LLM, so it stays unknown when the file exists.
				'ai_files'       => $exists ? ( is_bool( $valid ) ? $valid : null ) : false,
			),
			'evidence' => array(
				'statusCode' => $status,
				'exists'     => $exists,
				'length'     => null === $content ? 0 : Str::length( $content ),
				'reason'     => $reason,
			),
			'details'  => array(
				'llmsTxt' => array(
					'exists'     => $exists,
					'statusCode' => $status,
					'reason'     => $reason,
				),
			),
			'content'  => $content,
		);
	}
}
