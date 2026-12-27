<?php
/**
 * Stored project information and connection state.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps the ayzeo_api_token and ayzeo_project_info options. The stored project
 * shape mirrors GET /api/project-info (apiVersion 2): id, name, domain,
 * language, region, plan, subscriptionStatus, features, limits, orgSlug,
 * projectSlug, enabledModels, runnableModels, promptCount, deepLinks. Older
 * platform versions only return id, name, domain and language; every accessor
 * tolerates that.
 *
 * Limits: a key with value null means uncapped, a missing key means unknown,
 * and a null "used today" counter means the platform could not count (never
 * zero). Deep links are used exactly as received; the plugin never builds
 * project routes itself, the only fallbacks are generic entry points.
 */
final class ProjectInfo {

	const OPTION           = 'ayzeo_project_info';
	const OPTION_TOKEN     = 'ayzeo_api_token';
	const OPTION_LAST_CALL = 'ayzeo_api_last_call';

	/**
	 * Transients: a refresh failed a moment ago; the plan was read again
	 * because a call answered plan_required.
	 */
	const RETRY_WAIT   = 'ayzeo_project_retry_wait';
	const PLAN_RECHECK = 'ayzeo_plan_recheck';

	/**
	 * Generic entry points used only when the platform sent no link for a key.
	 * Project routes are never constructed here.
	 *
	 * @var array<string,string>
	 */
	private static $default_links = array(
		'dashboard'         => 'https://ayzeo.com/dashboard',
		'citationAnalytics' => 'https://ayzeo.com/dashboard',
		'prompts'           => 'https://ayzeo.com/dashboard',
		'analyses'          => 'https://ayzeo.com/dashboard',
		'settings'          => 'https://ayzeo.com/dashboard',
		'apiTokens'         => 'https://ayzeo.com/dashboard',
		'billing'           => 'https://ayzeo.com/dashboard/subscription',
		'trial'             => 'https://ayzeo.com/auth/register',
	);

	/**
	 * Returns the stored API token.
	 *
	 * @return string
	 */
	public function token() {
		return (string) get_option( self::OPTION_TOKEN, '' );
	}

	/**
	 * Whether a token is stored.
	 *
	 * @return bool
	 */
	public function has_token() {
		return '' !== trim( $this->token() );
	}

	/**
	 * Stores a token. An empty token disconnects and clears the project.
	 *
	 * @param string $token Raw token.
	 * @return void
	 */
	public function set_token( $token ) {
		$token = sanitize_text_field( (string) $token );
		update_option( self::OPTION_TOKEN, $token );
		if ( '' === $token ) {
			$this->clear();
		}
	}

	/**
	 * Stored project array with defaults applied.
	 *
	 * @return array
	 */
	public function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( $this->defaults(), $stored );
	}

	/**
	 * Default shape.
	 *
	 * @return array
	 */
	private function defaults() {
		return array(
			'id'                 => '',
			'name'               => '',
			'domain'             => '',
			'language'           => '',
			'region'             => '',
			'plan'               => '',
			'subscriptionStatus' => '',
			'features'           => array(),
			'limits'             => array(),
			'orgSlug'            => '',
			'projectSlug'        => '',
			'enabledModels'      => array(),
			'runnableModels'     => array(),
			'promptCount'        => 0,
			'draftsResetAt'      => '',
			'deepLinks'          => array(),
			'apiVersion'         => 1,
			'connected_at'       => '',
			'updated_at'         => '',
		);
	}

	/**
	 * Sanitises and stores the project object from the platform.
	 *
	 * @param array $project  Project object from GET /api/project-info.
	 * @param int   $api_version apiVersion from the envelope.
	 * @return void
	 */
	public function store( array $project, $api_version = 1 ) {
		$previous = $this->get();
		$clean    = $this->defaults();

		foreach ( array( 'id', 'name', 'domain', 'language', 'region', 'plan', 'subscriptionStatus', 'orgSlug', 'projectSlug' ) as $key ) {
			$clean[ $key ] = isset( $project[ $key ] ) && is_scalar( $project[ $key ] ) ? sanitize_text_field( (string) $project[ $key ] ) : '';
		}

		if ( isset( $project['features'] ) && is_array( $project['features'] ) ) {
			foreach ( $project['features'] as $key => $value ) {
				$clean['features'][ self::clean_key( $key ) ] = (bool) $value;
			}
		}
		if ( isset( $project['limits'] ) && is_array( $project['limits'] ) ) {
			foreach ( $project['limits'] as $key => $value ) {
				$clean['limits'][ self::clean_key( $key ) ] = is_numeric( $value ) ? (int) $value : null;
			}
		}
		foreach ( array( 'enabledModels', 'runnableModels' ) as $list ) {
			if ( isset( $project[ $list ] ) && is_array( $project[ $list ] ) ) {
				foreach ( $project[ $list ] as $model ) {
					if ( is_scalar( $model ) ) {
						$clean[ $list ][] = sanitize_key( (string) $model );
					}
				}
			}
		}
		$clean['has_runnable_models'] = isset( $project['runnableModels'] ) && is_array( $project['runnableModels'] );
		if ( isset( $project['deepLinks'] ) && is_array( $project['deepLinks'] ) ) {
			foreach ( $project['deepLinks'] as $key => $url ) {
				if ( is_string( $url ) && '' !== $url ) {
					$clean['deepLinks'][ self::clean_key( $key ) ] = esc_url_raw( $url );
				}
			}
		}

		$clean['draftsResetAt'] = isset( $project['limits']['aiInstructionsDraftsResetsAt'] ) ? self::clean_time( $project['limits']['aiInstructionsDraftsResetsAt'] ) : '';

		$clean['promptCount']  = isset( $project['promptCount'] ) ? (int) $project['promptCount'] : 0;
		$clean['apiVersion']   = max( 1, (int) $api_version );
		$clean['updated_at']   = current_time( 'mysql', true );
		$clean['connected_at'] = ( '' !== $previous['connected_at'] && $previous['id'] === $clean['id'] )
			? $previous['connected_at']
			: current_time( 'mysql', true );

		update_option( self::OPTION, $clean );
	}

	/**
	 * Removes the stored project.
	 *
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * Token stored and project known.
	 *
	 * @return bool
	 */
	public function is_connected() {
		$project = $this->get();
		return $this->has_token() && '' !== $project['id'];
	}

	/**
	 * Whether the GEO dashboard features are available (Pro, Trial, Enterprise).
	 *
	 * @return bool
	 */
	public function is_pro() {
		return $this->feature( 'geoDashboard' );
	}

	/**
	 * Whether the connected project belongs to a free Ayzeo account. Its token
	 * is only good for the project info, the AI crawler list and the AI
	 * instructions page draft; every other route answers 402. Screens ask this
	 * to show the plan message instead of a button that cannot work.
	 *
	 * @return bool
	 */
	public function is_free() {
		return $this->is_connected() && 'free' === $this->plan();
	}

	/**
	 * Whether the platform reported plan and feature flags (apiVersion 2).
	 * Older platform versions only send id, name, domain and language; then
	 * nothing about the plan is known and no upgrade prompt may be shown.
	 *
	 * @return bool
	 */
	public function knows_plan() {
		$project = $this->get();
		return (int) $project['apiVersion'] >= 2 || ! empty( $project['features'] );
	}

	/**
	 * Reads a feature flag.
	 *
	 * @param string $key Feature key as sent by the platform (camelCase).
	 * @return bool
	 */
	public function feature( $key ) {
		$project = $this->get();
		$key     = self::clean_key( $key );
		return ! empty( $project['features'][ $key ] );
	}

	/**
	 * Reads a limit value: an integer cap, or null for uncapped or unknown
	 * (see has_limit() to tell the two apart).
	 *
	 * @param string $key Limit key as sent by the platform (camelCase).
	 * @return int|null
	 */
	public function limit( $key ) {
		$project = $this->get();
		$key     = self::clean_key( $key );
		return isset( $project['limits'][ $key ] ) ? $project['limits'][ $key ] : null;
	}

	/**
	 * Whether the platform reported this limit key at all.
	 *
	 * @param string $key Limit key.
	 * @return bool
	 */
	public function has_limit( $key ) {
		$project = $this->get();
		return array_key_exists( self::clean_key( $key ), $project['limits'] );
	}

	/**
	 * Translated summary of a daily limit, or empty when the platform did not
	 * report it: "Unlimited", "Not included in your plan" for a cap of zero,
	 * "3 of 20 used today", or "20 per day" when the used counter is unknown.
	 *
	 * @param string $per_day_key Limit key, e.g. aiQueriesPerDay.
	 * @param string $used_key    Counter key, e.g. aiQueriesUsedToday.
	 * @return string
	 */
	public function limit_summary( $per_day_key, $used_key ) {
		if ( ! $this->has_limit( $per_day_key ) ) {
			return '';
		}
		$cap = $this->limit( $per_day_key );
		if ( null === $cap ) {
			return __( 'Unlimited', 'ayzeo-geo-seo' );
		}
		if ( 0 === (int) $cap ) {
			return __( 'Not included in your plan', 'ayzeo-geo-seo' );
		}
		$used = $this->has_limit( $used_key ) ? $this->limit( $used_key ) : null;
		if ( null === $used ) {
			/* translators: %d: daily cap */
			return sprintf( __( '%d per day', 'ayzeo-geo-seo' ), (int) $cap );
		}
		/* translators: 1: used today, 2: daily cap */
		return sprintf( __( '%1$d of %2$d used today', 'ayzeo-geo-seo' ), (int) $used, (int) $cap );
	}

	/**
	 * Project id.
	 *
	 * @return string
	 */
	public function id() {
		$project = $this->get();
		return $project['id'];
	}

	/**
	 * Project name.
	 *
	 * @return string
	 */
	public function name() {
		$project = $this->get();
		return $project['name'];
	}

	/**
	 * Project domain.
	 *
	 * @return string
	 */
	public function domain() {
		$project = $this->get();
		return $project['domain'];
	}

	/**
	 * Plan key (free, starter, pro, trial, enterprise, premium) or empty when unknown.
	 *
	 * @return string
	 */
	public function plan() {
		$project = $this->get();
		return strtolower( $project['plan'] );
	}

	/**
	 * Human readable plan name.
	 *
	 * @return string
	 */
	public function plan_label() {
		switch ( $this->plan() ) {
			case 'free':
				return __( 'Free', 'ayzeo-geo-seo' );
			case 'starter':
				return __( 'Starter', 'ayzeo-geo-seo' );
			case 'pro':
				return __( 'Pro', 'ayzeo-geo-seo' );
			case 'trial':
				return __( 'Trial', 'ayzeo-geo-seo' );
			case 'enterprise':
				return __( 'Enterprise', 'ayzeo-geo-seo' );
			case 'premium':
				return __( 'Premium', 'ayzeo-geo-seo' );
			case '':
				return __( 'Connected', 'ayzeo-geo-seo' );
		}
		return ucfirst( $this->plan() );
	}

	/**
	 * Enabled AI models (tracking models, may include ai_overview).
	 *
	 * @return string[]
	 */
	public function enabled_models() {
		$project = $this->get();
		return $project['enabledModels'];
	}

	/**
	 * Models an ad hoc AI query may use (POST /api/ai-query). Falls back to the
	 * enabled models without ai_overview when the platform did not send the list.
	 *
	 * @return string[]
	 */
	public function runnable_models() {
		$project = $this->get();
		if ( ! empty( $project['has_runnable_models'] ) ) {
			return $project['runnableModels'];
		}
		return array_values(
			array_filter(
				$project['enabledModels'],
				function ( $model ) {
					return 'ai_overview' !== $model;
				}
			)
		);
	}

	/**
	 * Number of tracked prompts.
	 *
	 * @return int
	 */
	public function prompt_count() {
		$project = $this->get();
		return (int) $project['promptCount'];
	}

	/**
	 * Whether the platform sent a link for this key (as opposed to the generic fallback).
	 *
	 * @param string $key Link key.
	 * @return bool
	 */
	public function has_deep_link( $key ) {
		$project = $this->get();
		return ! empty( $project['deepLinks'][ self::clean_key( $key ) ] );
	}

	/**
	 * Deep link into the platform, exactly as received; a generic entry point
	 * when the platform sent none for the key.
	 *
	 * @param string $key Link key (dashboard, citationAnalytics, prompts, analyses, settings, apiTokens, billing, trial).
	 * @return string
	 */
	public function deep_link( $key ) {
		$project = $this->get();
		$key     = self::clean_key( $key );
		if ( ! empty( $project['deepLinks'][ $key ] ) ) {
			return $project['deepLinks'][ $key ];
		}
		return isset( self::$default_links[ $key ] ) ? self::$default_links[ $key ] : self::$default_links['dashboard'];
	}

	/**
	 * All deep links with fallbacks.
	 *
	 * @return array<string,string>
	 */
	public function deep_links() {
		$links = array();
		foreach ( array_keys( self::$default_links ) as $key ) {
			$links[ $key ] = $this->deep_link( $key );
		}
		return $links;
	}

	/**
	 * GMT timestamp of the first successful validation for this project.
	 *
	 * @return string MySQL datetime or empty.
	 */
	public function connected_at() {
		$project = $this->get();
		return $project['connected_at'];
	}

	/**
	 * GMT timestamp of the last project info refresh.
	 *
	 * @return string MySQL datetime or empty.
	 */
	public function updated_at() {
		$project = $this->get();
		return $project['updated_at'];
	}

	/**
	 * Whether the stored project info is older than the given number of seconds.
	 *
	 * @param int $max_age Seconds.
	 * @return bool
	 */
	public function is_stale( $max_age = Cache::TTL_PROJECT_INFO ) {
		$updated = $this->updated_at();
		if ( '' === $updated ) {
			return true;
		}
		$timestamp = strtotime( $updated . ' UTC' );
		return ! $timestamp || ( time() - $timestamp ) > $max_age;
	}

	/**
	 * Whether the stored project info should be read again now: after a day,
	 * for a free project after an hour, so that an upgrade unlocks the plugin
	 * soon. A failed refresh is not repeated for five minutes.
	 *
	 * @return bool
	 */
	public function needs_refresh() {
		return $this->is_connected()
			&& $this->is_stale( $this->is_free() ? HOUR_IN_SECONDS : DAY_IN_SECONDS )
			&& ! get_transient( self::RETRY_WAIT );
	}

	/**
	 * Stores the draft limits that came with an AI instructions draft, so
	 * that the counters are right without another call.
	 *
	 * @param mixed $limits limits object of the draft answer (perDay, usedToday, remainingToday, resetsAt).
	 * @return void
	 */
	public function store_draft_limits( $limits ) {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) || ! is_array( $limits ) ) {
			return;
		}
		$keys = array(
			'perDay'         => 'aiInstructionsDraftsPerDay',
			'usedToday'      => 'aiInstructionsDraftsUsedToday',
			'remainingToday' => 'aiInstructionsDraftsRemainingToday',
		);
		foreach ( $keys as $from => $to ) {
			if ( isset( $limits[ $from ] ) && is_numeric( $limits[ $from ] ) ) {
				$stored['limits'][ $to ] = (int) $limits[ $from ];
			}
		}
		if ( isset( $limits['resetsAt'] ) ) {
			$stored['draftsResetAt'] = self::clean_time( $limits['resetsAt'] );
		}
		update_option( self::OPTION, $stored );
	}

	/**
	 * How many AI instructions drafts are left, as last reported.
	 *
	 * @return array remainingToday, resetsAt; empty when unknown or when that time has passed.
	 */
	public function draft_limits() {
		$project = $this->get();
		$left    = $this->limit( 'aiInstructionsDraftsRemainingToday' );
		$reset   = (string) $project['draftsResetAt'];
		if ( null === $left || '' === $reset || strtotime( $reset ) <= time() ) {
			return array();
		}
		return array(
			'remainingToday' => $left,
			'resetsAt'       => $reset,
		);
	}

	/**
	 * An ISO 8601 time from the platform.
	 *
	 * @param mixed $time Time.
	 * @return string '' when it is not a time.
	 */
	private static function clean_time( $time ) {
		return is_string( $time ) && false !== strtotime( $time ) ? sanitize_text_field( $time ) : '';
	}

	/**
	 * Restricts a camelCase key from the platform to letters, digits and underscores.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function clean_key( $key ) {
		return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key );
	}

	/**
	 * Records the last API call for diagnostics.
	 *
	 * @param string $path   Request path.
	 * @param int    $status HTTP status.
	 * @param string $code   Error code, empty on success.
	 * @return void
	 */
	public function record_call( $path, $status, $code = '' ) {
		update_option(
			self::OPTION_LAST_CALL,
			array(
				'path'   => sanitize_text_field( $path ),
				'status' => (int) $status,
				'code'   => sanitize_key( $code ),
				'at'     => current_time( 'mysql', true ),
			),
			false
		);
	}

	/**
	 * Last recorded API call.
	 *
	 * @return array|null
	 */
	public function last_call() {
		$call = get_option( self::OPTION_LAST_CALL, null );
		return is_array( $call ) ? $call : null;
	}
}
