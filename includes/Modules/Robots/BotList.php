<?php
/**
 * AI crawler list: bundled JSON plus the platform refresh.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Robots;

use Ayzeo\WP\Api\Client;
use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The bundled includes/Data/ai-crawlers.json is the source of truth for the
 * tokens (it is generated from the platform, so the Site Audit and the helper
 * never disagree). When the site is connected, GET /api/ai-crawlers refreshes
 * vendor and purpose tags once a day through the API client's transient cache;
 * the bundled file is the fallback and every remote entry is validated.
 */
final class BotList {

	const PURPOSE_SEARCH    = 'search';
	const PURPOSE_ASSISTANT = 'assistant';
	const PURPOSE_TRAINING  = 'training';
	const PURPOSE_OTHER     = 'other';

	const TRANSIENT_REMOTE_FAILED = 'ayzeo_robots_remote_failed';

	/**
	 * Parsed bundled file, keyed by path.
	 *
	 * @var array<string,array>
	 */
	private static $bundled_cache = array();

	/**
	 * Path of the bundled list.
	 *
	 * @return string
	 */
	public static function bundled_path() {
		return RobotsTxt::botListPath();
	}

	/**
	 * Bundled list: bots, majors, key bots, version.
	 *
	 * @param string|null $path Path override (tests).
	 * @return array { bots: array[], majors: string[], keyBots: string[], version: string }
	 */
	public static function bundled( $path = null ) {
		$path = null === $path ? self::bundled_path() : $path;
		if ( isset( self::$bundled_cache[ $path ] ) ) {
			return self::$bundled_cache[ $path ];
		}
		$data = array(
			'bots'    => array(),
			'majors'  => array(),
			'keyBots' => array(),
			'version' => '',
		);
		if ( is_readable( $path ) ) {
			$json    = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $decoded ) ) {
				$data = self::normalise( $decoded );
			}
		}
		if ( empty( $data['bots'] ) ) {
			foreach ( RobotsTxt::AI_CRAWLER_BOTS as $token ) {
				$data['bots'][] = array(
					'token'   => $token,
					'vendor'  => '',
					'purpose' => self::PURPOSE_OTHER,
				);
			}
			$data['majors']  = array( 'gptbot', 'claudebot', 'google-extended', 'perplexitybot' );
			$data['keyBots'] = array( 'gptbot', 'claudebot', 'google-extended', 'perplexitybot', 'applebot-extended' );
		}
		self::$bundled_cache[ $path ] = $data;
		return $data;
	}

	/**
	 * Tokens of the bundled list.
	 *
	 * @return string[]
	 */
	public static function bundled_tokens() {
		return array_values( array_map( 'strval', array_column( self::bundled()['bots'], 'token' ) ) );
	}

	/**
	 * Major AI bots: blocking two or more fails the platform check "Allows AI crawlers".
	 *
	 * @return string[]
	 */
	public static function majors() {
		return self::bundled()['majors'];
	}

	/**
	 * Key AI bots: three explicit groups turn "Explicit AI bot policy" green.
	 *
	 * @return string[]
	 */
	public static function key_bots() {
		return self::bundled()['keyBots'];
	}

	/**
	 * Bundled list merged with the platform list when a client is given and
	 * the site is connected. Remote entries add new tokens and refresh vendor
	 * and purpose; nothing bundled is ever removed.
	 *
	 * @param Client|null $client API client, null for bundled only.
	 * @return array[] Each entry: token, vendor, purpose.
	 */
	public static function all( $client = null ) {
		$bots = array();
		foreach ( self::bundled()['bots'] as $bot ) {
			$bots[ $bot['token'] ] = $bot;
		}
		if ( $client instanceof Client && $client->has_token() ) {
			foreach ( self::remote( $client ) as $bot ) {
				$bots[ $bot['token'] ] = $bot;
			}
		}
		return array_values( $bots );
	}

	/**
	 * Remote list from GET /api/ai-crawlers (cached daily by the client).
	 *
	 * @param Client $client API client.
	 * @return array[]
	 */
	public static function remote( Client $client ) {
		if ( get_transient( self::TRANSIENT_REMOTE_FAILED ) ) {
			return array();
		}
		$response = $client->ai_crawlers();
		if ( ! $response->ok ) {
			// Do not ask again for an hour: the endpoint may not exist on older platforms.
			set_transient( self::TRANSIENT_REMOTE_FAILED, time(), HOUR_IN_SECONDS );
			return array();
		}
		$payload = $response->data;
		if ( isset( $payload['data'] ) && is_array( $payload['data'] ) && isset( $payload['data']['bots'] ) ) {
			$payload = $payload['data'];
		}
		$parsed = self::normalise( is_array( $payload ) ? $payload : array() );
		return $parsed['bots'];
	}

	/**
	 * Validates a decoded list in either the file shape or a plain list.
	 *
	 * @param array $decoded Decoded JSON.
	 * @return array { bots, majors, keyBots, version }
	 */
	public static function normalise( array $decoded ) {
		$list = isset( $decoded['bots'] ) && is_array( $decoded['bots'] ) ? $decoded['bots'] : $decoded;
		$bots = array();
		foreach ( $list as $entry ) {
			$token   = is_array( $entry ) && isset( $entry['token'] ) ? $entry['token'] : $entry;
			$vendor  = is_array( $entry ) && isset( $entry['vendor'] ) && is_scalar( $entry['vendor'] ) ? (string) $entry['vendor'] : '';
			$purpose = is_array( $entry ) && isset( $entry['purpose'] ) && is_scalar( $entry['purpose'] ) ? strtolower( (string) $entry['purpose'] ) : self::PURPOSE_OTHER;
			if ( ! is_string( $token ) ) {
				continue;
			}
			$token = strtolower( trim( $token ) );
			if ( '' === $token || ! preg_match( '/^[a-z0-9._-]{2,64}$/', $token ) ) {
				continue;
			}
			if ( ! in_array( $purpose, array( self::PURPOSE_SEARCH, self::PURPOSE_ASSISTANT, self::PURPOSE_TRAINING ), true ) ) {
				$purpose = self::PURPOSE_OTHER;
			}
			$bots[ $token ] = array(
				'token'   => $token,
				'vendor'  => sanitize_text_field( $vendor ),
				'purpose' => $purpose,
			);
		}
		$tokens = function ( $key ) use ( $decoded ) {
			if ( ! isset( $decoded[ $key ] ) || ! is_array( $decoded[ $key ] ) ) {
				return array();
			}
			$out = array();
			foreach ( $decoded[ $key ] as $token ) {
				if ( is_string( $token ) && '' !== trim( $token ) ) {
					$out[] = strtolower( trim( $token ) );
				}
			}
			return array_values( array_unique( $out ) );
		};
		return array(
			'bots'    => array_values( $bots ),
			'majors'  => $tokens( 'majors' ),
			'keyBots' => $tokens( 'keyBots' ),
			'version' => isset( $decoded['version'] ) && is_scalar( $decoded['version'] ) ? sanitize_text_field( (string) $decoded['version'] ) : '',
		);
	}

	/**
	 * Groups bots by purpose in display order: search, assistant, training, other.
	 *
	 * @param array[] $bots Bots.
	 * @return array<string,array[]> purpose => bots (empty groups omitted).
	 */
	public static function group( array $bots ) {
		$groups = array(
			self::PURPOSE_SEARCH    => array(),
			self::PURPOSE_ASSISTANT => array(),
			self::PURPOSE_TRAINING  => array(),
			self::PURPOSE_OTHER     => array(),
		);
		foreach ( $bots as $bot ) {
			$purpose              = isset( $bot['purpose'] ) && isset( $groups[ $bot['purpose'] ] ) ? $bot['purpose'] : self::PURPOSE_OTHER;
			$groups[ $purpose ][] = $bot;
		}
		foreach ( $groups as $purpose => $entries ) {
			if ( empty( $entries ) ) {
				unset( $groups[ $purpose ] );
			} else {
				usort(
					$groups[ $purpose ],
					function ( $a, $b ) {
						return strcmp( $a['vendor'] . $a['token'], $b['vendor'] . $b['token'] );
					}
				);
			}
		}
		return $groups;
	}

	/**
	 * Label and explanation of a purpose.
	 *
	 * @param string $purpose Purpose.
	 * @return array { label: string, text: string }
	 */
	public static function purpose_label( $purpose ) {
		switch ( $purpose ) {
			case self::PURPOSE_SEARCH:
				return array(
					'label' => __( 'Search', 'ayzeo-geo-seo' ),
					'text'  => __( 'Crawlers that build the search index behind AI answers. Blocking them removes you from those answers.', 'ayzeo-geo-seo' ),
				);
			case self::PURPOSE_ASSISTANT:
				return array(
					'label' => __( 'Assistant', 'ayzeo-geo-seo' ),
					'text'  => __( 'Fetchers that open a page when a user asks the assistant about it, with a link back to you.', 'ayzeo-geo-seo' ),
				);
			case self::PURPOSE_TRAINING:
				return array(
					'label' => __( 'Training', 'ayzeo-geo-seo' ),
					'text'  => __( 'Crawlers that collect text for model training. Allowing them is how models learn about your brand.', 'ayzeo-geo-seo' ),
				);
		}
		return array(
			'label' => __( 'Other', 'ayzeo-geo-seo' ),
			'text'  => __( 'Crawlers without a declared purpose.', 'ayzeo-geo-seo' ),
		);
	}
}
