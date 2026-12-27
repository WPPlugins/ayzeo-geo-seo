<?php
/**
 * Maps API failures to translated copy.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Error codes and their user-facing messages. The platform's standard envelope
 * is { success: false, code, error, upgradeUrl? }; older endpoints only send
 * { success: false, error } and are inferred from the HTTP status.
 */
final class ErrorMapper {

	const PLAN_REQUIRED    = 'plan_required';
	const DAILY_LIMIT      = 'daily_limit_reached';
	const DOMAIN_MISMATCH  = 'domain_mismatch';
	const NOT_FOUND        = 'not_found';
	const VALIDATION       = 'validation';
	const UPSTREAM         = 'upstream';
	const UNAUTHORIZED     = 'unauthorized';
	const NO_TOKEN         = 'no_token';
	const NETWORK          = 'network';
	const RATE_LIMITED     = 'rate_limited';
	const BUDGET_EXHAUSTED = 'budget_exhausted';
	const INVALID_RESPONSE = 'invalid_response';
	const SERVER_ERROR     = 'server_error';
	const CONFLICT         = 'conflict';

	// POST /ai-instructions-draft.
	const PAGE_UNREADABLE   = 'page_unreadable';
	const FREE_BUDGET       = 'free_budget_reached';
	const DRAFT_FAILED      = 'draft_failed';
	const DRAFT_IN_PROGRESS = 'draft_in_progress';
	const EMAIL_UNVERIFIED  = 'email_unverified';

	/**
	 * Codes the platform may send in its envelope.
	 *
	 * @var string[]
	 */
	private static $platform_codes = array(
		self::PLAN_REQUIRED,
		self::DAILY_LIMIT,
		self::DOMAIN_MISMATCH,
		self::NOT_FOUND,
		self::VALIDATION,
		self::UPSTREAM,
		self::PAGE_UNREADABLE,
		self::FREE_BUDGET,
		self::DRAFT_FAILED,
		self::DRAFT_IN_PROGRESS,
		self::EMAIL_UNVERIFIED,
	);

	/**
	 * Determines the error code from the HTTP status and the decoded body.
	 *
	 * @param int   $status HTTP status.
	 * @param array $body   Decoded body, may be empty.
	 * @return string
	 */
	public static function infer_code( $status, array $body ) {
		if ( isset( $body['code'] ) && is_string( $body['code'] ) && in_array( $body['code'], self::$platform_codes, true ) ) {
			return $body['code'];
		}

		$error = isset( $body['error'] ) && is_string( $body['error'] ) ? strtolower( $body['error'] ) : '';

		switch ( (int) $status ) {
			case 400:
				return self::VALIDATION;
			case 401:
				return self::UNAUTHORIZED;
			case 402:
				return self::PLAN_REQUIRED;
			case 403:
				if ( false !== strpos( $error, 'domain' ) ) {
					return self::DOMAIN_MISMATCH;
				}
				if ( false !== strpos( $error, 'plan' ) || false !== strpos( $error, 'subscription' ) ) {
					return self::PLAN_REQUIRED;
				}
				return self::UNAUTHORIZED;
			case 404:
				return self::NOT_FOUND;
			case 409:
				return self::CONFLICT;
			case 429:
				if ( isset( $body['limit'] ) || false !== strpos( $error, 'daily' ) || false !== strpos( $error, 'limit reached' ) ) {
					return self::DAILY_LIMIT;
				}
				return self::RATE_LIMITED;
			case 502:
			case 503:
			case 504:
				return self::UPSTREAM;
		}

		if ( $status >= 500 ) {
			return self::SERVER_ERROR;
		}

		return self::VALIDATION;
	}

	/**
	 * Translated message for a failed response.
	 *
	 * @param Response $response Failed response.
	 * @return string
	 */
	public static function message( Response $response ) {
		if ( $response->ok ) {
			return '';
		}
		return self::message_for_code( $response->code );
	}

	/**
	 * Translated message for a code.
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function message_for_code( $code ) {
		switch ( $code ) {
			case self::PLAN_REQUIRED:
				return __( 'This needs a paid Ayzeo plan or the free trial. Start a trial or upgrade on ayzeo.com, then try again.', 'ayzeo-geo-seo' );
			case self::DAILY_LIMIT:
				return __( 'The daily limit for this action has been reached. It resets at midnight UTC.', 'ayzeo-geo-seo' );
			case self::DOMAIN_MISMATCH:
				return __( 'This URL does not belong to the domain of the connected Ayzeo project.', 'ayzeo-geo-seo' );
			case self::NOT_FOUND:
				return __( 'Ayzeo could not find this item. It may have been deleted.', 'ayzeo-geo-seo' );
			case self::VALIDATION:
				return __( 'Ayzeo rejected the request. Check the input and try again.', 'ayzeo-geo-seo' );
			case self::UPSTREAM:
				return __( 'Ayzeo could not complete the request because an upstream service failed. Try again in a few minutes.', 'ayzeo-geo-seo' );
			case self::UNAUTHORIZED:
				return __( 'The API token is invalid or was revoked. Create a new token in the Ayzeo project settings.', 'ayzeo-geo-seo' );
			case self::NO_TOKEN:
				return __( 'Connect your Ayzeo project first. Add an API token under Ayzeo, Settings.', 'ayzeo-geo-seo' );
			case self::NETWORK:
				return __( 'Your server could not reach ayzeo.com. Check outgoing connections and try again.', 'ayzeo-geo-seo' );
			case self::RATE_LIMITED:
				return __( 'Too many requests to Ayzeo in a short time. Wait a few minutes and try again.', 'ayzeo-geo-seo' );
			case self::BUDGET_EXHAUSTED:
				return __( 'The plugin paused API calls to stay within the Ayzeo rate limit. Try again in a minute.', 'ayzeo-geo-seo' );
			case self::INVALID_RESPONSE:
				return __( 'Ayzeo returned an unexpected response. Try again later.', 'ayzeo-geo-seo' );
			case self::CONFLICT:
				return __( 'Ayzeo is already working on this. Wait for it to finish and try again.', 'ayzeo-geo-seo' );
			case self::SERVER_ERROR:
				return __( 'Ayzeo answered with a server error. Try again in a few minutes.', 'ayzeo-geo-seo' );
			case self::PAGE_UNREADABLE:
				return __( 'Ayzeo could not read your home page. It may be blocked, empty or behind a login. Check that it opens for everyone, then try again.', 'ayzeo-geo-seo' );
			case self::FREE_BUDGET:
				return __( 'The free drafts for today are used up across all free accounts. Try again after midnight UTC, or build the text from your own answers.', 'ayzeo-geo-seo' );
			case self::DRAFT_FAILED:
				return __( 'Ayzeo could not write the draft. Try again in a few minutes.', 'ayzeo-geo-seo' );
			case self::DRAFT_IN_PROGRESS:
				return __( 'A draft is being written for this project or was interrupted. Try again in a few minutes.', 'ayzeo-geo-seo' );
			case self::EMAIL_UNVERIFIED:
				return __( 'The owner of the Ayzeo account must confirm its email address first. The confirmation link is in the welcome email and can be sent again from ayzeo.com. Then try again.', 'ayzeo-geo-seo' );
		}
		return __( 'The request to Ayzeo failed. Try again later.', 'ayzeo-geo-seo' );
	}

	/**
	 * All codes with their messages, for the JavaScript error map.
	 *
	 * @return array<string,string>
	 */
	public static function all_messages() {
		$codes = array(
			self::PLAN_REQUIRED,
			self::DAILY_LIMIT,
			self::DOMAIN_MISMATCH,
			self::NOT_FOUND,
			self::VALIDATION,
			self::UPSTREAM,
			self::UNAUTHORIZED,
			self::NO_TOKEN,
			self::NETWORK,
			self::RATE_LIMITED,
			self::BUDGET_EXHAUSTED,
			self::INVALID_RESPONSE,
			self::CONFLICT,
			self::SERVER_ERROR,
			self::PAGE_UNREADABLE,
			self::FREE_BUDGET,
			self::DRAFT_FAILED,
			self::DRAFT_IN_PROGRESS,
			self::EMAIL_UNVERIFIED,
		);
		$map   = array();
		foreach ( $codes as $code ) {
			$map[ $code ] = self::message_for_code( $code );
		}
		return $map;
	}
}
