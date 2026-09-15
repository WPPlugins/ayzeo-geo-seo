<?php
/**
 * Scanner rulebook: thresholds, weights, groups and bot subsets.
 *
 * Loaded from includes/Data/scanner-rules.json (generated from the platform by
 * scripts/export-plugin-rules.js) and merged over built-in defaults so a missing
 * key never changes behaviour.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use InvalidArgumentException;

/**
 * Immutable rule set.
 */
final class Rules {

	/**
	 * Merged rule data.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Cached default instance.
	 *
	 * @var Rules|null
	 */
	private static $default = null;

	/**
	 * Constructor.
	 *
	 * @param array $data Rule data (already merged over defaults).
	 */
	private function __construct( array $data ) {
		$this->data = $data;
	}

	/**
	 * Default path of the generated rules file.
	 *
	 * @return string
	 */
	public static function defaultPath(): string {
		return dirname( __DIR__, 3 ) . '/Data/scanner-rules.json';
	}

	/**
	 * Load the rules file (default path when omitted). Falls back to defaults when
	 * the file is missing or unreadable.
	 *
	 * @param string|null $path Path to a rules JSON file.
	 * @return Rules
	 */
	public static function load( $path = null ): Rules {
		if ( null === $path ) {
			if ( null !== self::$default ) {
				return self::$default;
			}
			$path = self::defaultPath();
		}
		$data = array();
		if ( is_readable( $path ) ) {
			$json    = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			}
		}
		$rules = self::fromArray( $data );
		if ( self::defaultPath() === $path ) {
			self::$default = $rules;
		}
		return $rules;
	}

	/**
	 * Build from an array (merged over defaults).
	 *
	 * @param array $data Partial rule data.
	 * @return Rules
	 */
	public static function fromArray( array $data ): Rules {
		$defaults = self::defaults();
		$merged   = $defaults;
		foreach ( $data as $key => $value ) {
			if ( 'thresholds' === $key && is_array( $value ) ) {
				$merged['thresholds'] = array_merge( $defaults['thresholds'], $value );
			} elseif ( 'scoring' === $key && is_array( $value ) ) {
				$merged['scoring'] = array_replace_recursive( $defaults['scoring'], $value );
			} elseif ( in_array( $key, array( 'metrics', 'composites', 'checkGroups', 'majorAiBots', 'keyAiBots', 'majorSearchEngineBots', 'securityHeaders' ), true ) ) {
				if ( is_array( $value ) && count( $value ) > 0 ) {
					$merged[ $key ] = $value;
				}
			} else {
				$merged[ $key ] = $value;
			}
		}
		return new Rules( $merged );
	}

	/**
	 * Built-in defaults: the values in the platform code as of 2026-09-14 (AYZEO-1133 metric table).
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'version'               => 'builtin',
			'generatedAt'           => null,
			'thresholds'            => array(
				'titleMin'                   => 30,
				'titleMax'                   => 60,
				'descriptionMax'             => 160,
				'altCoverageMinPercent'      => 80,
				'freshnessDays'              => 180,
				'securityHeadersMin'         => 4,
				'securityHeadersTotal'       => 6,
				'maxRedirectHops'            => 2,
				'brokenLinksMax'             => 0,
				'productSchemaMinPercent'    => 75,
				'aiCrawlerMajorsBlockedMax'  => 1,
				'explicitPolicyMinKeyBots'   => 3,
				'sitemapFreshnessDays'       => 180,
				// Platform-only: the cross-host sitemap ownership rule (a robots-declared sitemap on
				// another host is accepted when enough of its <loc> entries are on the analyzed
				// domain). The local audit never fetches an off-domain sitemap (SitemapCheck), so
				// these two thresholds are carried for rulebook completeness and read by nothing.
				'sitemapOwnDomainLocPercent' => 80,
				'sitemapMaxSampledLocs'      => 200,
				'maxBrokenLinkCandidates'    => 50,
				'mixedContentMaxUrls'        => 20,
				'productCompletenessChecks'  => 8,
			),
			'partialCredit'         => 0.7,
			'scoring'               => array(
				'compositePassRateSteps' => array(
					'full'    => 1,
					'partial' => 0.5,
				),
				'compositeSpecialCases'  => array(
					'ai_files'    => array(
						'partialPassWhen'  => 'has_ai_llmstxt',
						'partialPassValue' => 0.5,
					),
					'perf_rating' => array(
						'full'             => 'good',
						'partial'          => 'needs-improvement',
						'partialPassValue' => 0.5,
					),
				),
			),
			'metrics'               => array(
				array(
					'field'        => 'has_valid_meta_attrs',
					'weight'       => 15,
					'tier'         => 'high',
					'partialField' => 'meta_partial',
				),
				array(
					'field'        => 'has_valid_json_ld',
					'weight'       => 15,
					'tier'         => 'high',
					'partialField' => 'json_ld_exists',
				),
				array(
					'field'  => 'robots_allows_search_engines',
					'weight' => 15,
					'tier'   => 'high',
				),
				array(
					'field'  => 'has_valid_title',
					'weight' => 10,
					'tier'   => 'medium',
				),
				array(
					'field'        => 'robots_allows_ai_crawlers',
					'weight'       => 10,
					'tier'         => 'medium',
					'advancedOnly' => true,
				),
				array(
					'field'        => 'has_valid_sitemap',
					'weight'       => 10,
					'tier'         => 'medium',
					'advancedOnly' => true,
					'partialField' => 'sitemap_exists',
				),
				array(
					'field'        => 'has_valid_canonical',
					'weight'       => 10,
					'tier'         => 'medium',
					'advancedOnly' => true,
				),
				array(
					'field'        => 'has_valid_heading_hierarchy',
					'weight'       => 10,
					'tier'         => 'medium',
					'advancedOnly' => true,
				),
				array(
					'field'        => 'has_ai_instructions_page',
					'weight'       => 5,
					'tier'         => 'medium',
					'advancedOnly' => true,
				),
			),
			'composites'            => array(
				array(
					'key'     => 'content_quality',
					'weight'  => 5,
					'members' => array( 'valuable_unique_content', 'search_enginge_relevance', 'llm_chatbot_relevant' ),
				),
				array(
					'key'     => 'ai_citation_readiness',
					'weight'  => 8,
					'members' => array( 'has_ai_links', 'ai_files', 'has_explicit_ai_bot_policy', 'has_content_freshness', 'has_author_attribution' ),
				),
				array(
					'key'     => 'technical_detail',
					'weight'  => 5,
					'members' => array( 'has_no_duplicate_meta', 'has_valid_meta_lengths', 'has_image_alt_coverage' ),
				),
				array(
					'key'     => 'structured_data_depth',
					'weight'  => 5,
					'members' => array( 'has_valid_jsonld_urls', 'has_og_type_match', 'has_sameas_consistency' ),
				),
				array(
					'key'     => 'trust_infrastructure',
					'weight'  => 5,
					'members' => array( 'https_enforced', 'has_security_headers', 'has_no_mixed_content', 'has_clean_redirects', 'sitemap_declared_in_robots', 'has_no_render_blocking', 'has_no_broken_links', 'perf_rating' ),
				),
			),
			'checkGroups'           => array(
				array(
					'key'    => 'foundation',
					'label'  => 'Foundation',
					'fields' => array( 'has_valid_title', 'has_valid_meta_attrs', 'robots_allows_search_engines', 'has_valid_canonical', 'has_no_duplicate_meta', 'has_valid_meta_lengths', 'has_valid_heading_hierarchy', 'has_image_alt_coverage', 'has_no_render_blocking', 'has_valid_meta_robots_attrs', 'has_valid_og_meta_attrs' ),
				),
				array(
					'key'    => 'ai_readiness',
					'label'  => 'AI Readiness',
					'fields' => array( 'has_valid_json_ld', 'ai_files', 'robots_allows_ai_crawlers', 'has_valid_jsonld_urls', 'has_complete_product_schema', 'has_og_type_match', 'has_sameas_consistency', 'has_author_attribution', 'has_content_freshness', 'has_explicit_ai_bot_policy' ),
				),
				array(
					'key'    => 'content_quality',
					'label'  => 'Content Quality',
					'fields' => array( 'valuable_unique_content', 'seo_optimized', 'search_enginge_relevance', 'llm_chatbot_relevant' ),
				),
			),
			'majorAiBots'           => array( 'gptbot', 'claudebot', 'google-extended', 'perplexitybot' ),
			'keyAiBots'             => array( 'gptbot', 'claudebot', 'google-extended', 'perplexitybot', 'applebot-extended' ),
			'majorSearchEngineBots' => array( 'googlebot', 'bingbot' ),
			'securityHeaders'       => array(
				'strict-transport-security',
				'x-frame-options',
				'x-content-type-options',
				'referrer-policy',
				'permissions-policy',
				'content-security-policy',
			),
		);
	}

	/**
	 * Rules version string.
	 *
	 * @return string
	 */
	public function version(): string {
		$version = $this->data['version'];
		return is_string( $version ) && '' !== $version ? $version : 'unknown';
	}

	/**
	 * A threshold value (int or float), falling back to the default.
	 *
	 * @param string $key Threshold key.
	 * @return int|float
	 */
	public function threshold( string $key ) {
		if ( isset( $this->data['thresholds'][ $key ] ) && is_numeric( $this->data['thresholds'][ $key ] ) ) {
			return $this->data['thresholds'][ $key ] + 0;
		}
		$defaults = self::defaults();
		if ( ! isset( $defaults['thresholds'][ $key ] ) ) {
			throw new InvalidArgumentException( 'Unknown scanner threshold: ' . $key ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- pure engine (no WordPress); developer-facing message for a code-level key.
		}
		return $defaults['thresholds'][ $key ];
	}

	/**
	 * All thresholds.
	 *
	 * @return array
	 */
	public function thresholds(): array {
		return $this->data['thresholds'];
	}

	/**
	 * Partial credit factor.
	 *
	 * @return float
	 */
	public function partialCredit(): float {
		$value = $this->data['partialCredit'];
		if ( ! is_numeric( $value ) || (float) $value <= 0 || (float) $value > 1 ) {
			return (float) self::defaults()['partialCredit'];
		}
		return (float) $value;
	}

	/**
	 * Direct metrics.
	 *
	 * @return array
	 */
	public function metrics(): array {
		return $this->data['metrics'];
	}

	/**
	 * Composite groups.
	 *
	 * @return array
	 */
	public function composites(): array {
		return $this->data['composites'];
	}

	/**
	 * Check groups (UI catalogue).
	 *
	 * @return array
	 */
	public function checkGroups(): array {
		return $this->data['checkGroups'];
	}

	/**
	 * Major AI bots (lowercase tokens).
	 *
	 * @return array
	 */
	public function majorAiBots(): array {
		return array_map( 'strtolower', $this->data['majorAiBots'] );
	}

	/**
	 * Key AI bots (lowercase tokens).
	 *
	 * @return array
	 */
	public function keyAiBots(): array {
		return array_map( 'strtolower', $this->data['keyAiBots'] );
	}

	/**
	 * Security header names (lowercase).
	 *
	 * @return array
	 */
	public function securityHeaders(): array {
		return array_map( 'strtolower', $this->data['securityHeaders'] );
	}

	/**
	 * Major search engine bots (lowercase tokens).
	 *
	 * @return array
	 */
	public function majorSearchEngineBots(): array {
		return array_map( 'strtolower', $this->data['majorSearchEngineBots'] );
	}

	/**
	 * Scoring block (composite pass-rate steps and special members).
	 *
	 * @return array
	 */
	public function scoring(): array {
		return is_array( $this->data['scoring'] ) ? $this->data['scoring'] : self::defaults()['scoring'];
	}

	/**
	 * Composite pass-rate steps { full, partial }, validated.
	 *
	 * @return array
	 */
	public function compositeSteps(): array {
		$defaults = self::defaults()['scoring']['compositePassRateSteps'];
		$scoring  = $this->scoring();
		$steps    = isset( $scoring['compositePassRateSteps'] ) && is_array( $scoring['compositePassRateSteps'] ) ? $scoring['compositePassRateSteps'] : array();
		$full     = isset( $steps['full'] ) && is_numeric( $steps['full'] ) ? (float) $steps['full'] : (float) $defaults['full'];
		$partial  = isset( $steps['partial'] ) && is_numeric( $steps['partial'] ) ? (float) $steps['partial'] : (float) $defaults['partial'];
		return array(
			'full'    => $full,
			'partial' => $partial,
		);
	}

	/**
	 * Composite special members (member => spec).
	 *
	 * @return array
	 */
	public function compositeSpecialCases(): array {
		$scoring = $this->scoring();
		return isset( $scoring['compositeSpecialCases'] ) && is_array( $scoring['compositeSpecialCases'] ) ? $scoring['compositeSpecialCases'] : self::defaults()['scoring']['compositeSpecialCases'];
	}

	/**
	 * Raw merged data.
	 *
	 * @return array
	 */
	public function toArray(): array {
		return $this->data;
	}
}
