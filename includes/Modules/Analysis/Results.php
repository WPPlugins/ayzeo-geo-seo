<?php
/**
 * View model of a platform analysis for the results view.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Analysis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the analysis envelope of GET /analyses/:id (resultsV2: checks,
 * performance, scannerDetails, recommendations, suggestedSnippets) into the
 * arrays views/analysis-results.php renders: checks grouped like the platform
 * (Foundation, AI Readiness, Content Quality from the bundled rulebook, plus
 * Technical for the HTTP-level checks and Performance for Core Web Vitals),
 * evidence sentences from scannerDetails, the recommendations block and the
 * three fix snippets. Legacy envelopes that only carry the flat results map
 * are read the same way.
 */
final class Results {

	/**
	 * Fix ids the snippets map to (consumed by the Fixes module through ayzeo_fix_request).
	 *
	 * @var array<string,string>
	 */
	private static $snippet_fixes = array(
		'metaTags' => 'apply_meta_tags',
		'jsonLd'   => 'apply_json_ld',
		'llmsTxt'  => 'apply_llms_txt',
	);

	/**
	 * Legacy flat map columns of the snippets.
	 *
	 * @var array<string,string>
	 */
	private static $legacy_snippet_columns = array(
		'metaTags' => 'suggested_meta_attr',
		'jsonLd'   => 'json_ld_suggested_content',
		'llmsTxt'  => 'suggested_llmstxt_content',
	);

	/**
	 * Helper fields that only feed evidence of another check.
	 *
	 * @var string[]
	 */
	private static $helper_fields = array( 'meta_partial', 'json_ld_exists', 'sitemap_exists', 'security_headers_score' );

	/**
	 * Performance fields shown in the Performance group.
	 *
	 * @var string[]
	 */
	private static $performance_fields = array( 'perf_rating', 'perf_lcp_ms', 'perf_cls_score', 'perf_tbt_ms', 'perf_dom_nodes' );

	/**
	 * Cached rulebook groups.
	 *
	 * @var array|null
	 */
	private static $rule_groups = null;

	/**
	 * Builds the view model.
	 *
	 * @param array $analysis Analysis object (GET /analyses/:id shape or Store::to_analysis()).
	 * @param array $opts     Options: can_apply (bool).
	 * @return array
	 */
	public static function build( array $analysis, array $opts = array() ) {
		$payload = self::payload( $analysis );
		$checks  = $payload['checks'];
		$details = $payload['scannerDetails'];
		$perf    = $payload['performance'];

		$groups = array();
		$pass   = 0;
		$total  = 0;
		$seen   = array();
		foreach ( self::groups() as $group ) {
			$rows = array();
			foreach ( $group['fields'] as $field ) {
				$seen[ $field ] = true;
				if ( ! array_key_exists( $field, $checks ) || null === $checks[ $field ] ) {
					continue;
				}
				$status = $checks[ $field ] ? 'pass' : 'fail';
				if ( 'fail' === $status && 'has_content_in_source' === $field && 'partial' === self::path( $details, 'contentSource.verdict' ) ) {
					$status = 'warn';
				}
				$rows[] = array(
					'key'      => $field,
					'label'    => self::label( $field ),
					'status'   => $status,
					'evidence' => self::evidence( $field, $checks, $details ),
				);
				++$total;
				if ( 'pass' === $status ) {
					++$pass;
				}
			}
			$group_pass = 0;
			foreach ( $rows as $row ) {
				if ( 'pass' === $row['status'] ) {
					++$group_pass;
				}
			}
			if ( ! empty( $rows ) ) {
				$groups[] = array(
					'key'    => $group['key'],
					'label'  => $group['label'],
					'pass'   => $group_pass,
					'total'  => count( $rows ),
					'checks' => $rows,
				);
			}
		}

		// Checks the rulebook does not know yet: append them to Technical so nothing is silently dropped.
		$extra = array();
		foreach ( $checks as $field => $value ) {
			if ( isset( $seen[ $field ] ) || null === $value || in_array( $field, self::$helper_fields, true ) || ! is_bool( $value ) ) {
				continue;
			}
			$extra[] = array(
				'key'      => $field,
				'label'    => self::label( $field ),
				'status'   => $value ? 'pass' : 'fail',
				'evidence' => '',
			);
			++$total;
			if ( $value ) {
				++$pass;
			}
		}
		if ( ! empty( $extra ) ) {
			$extra_pass = 0;
			foreach ( $extra as $row ) {
				if ( 'pass' === $row['status'] ) {
					++$extra_pass;
				}
			}
			$groups[] = array(
				'key'    => 'other',
				'label'  => __( 'Other checks', 'ayzeo-geo-seo' ),
				'pass'   => $extra_pass,
				'total'  => count( $extra ),
				'checks' => $extra,
			);
		}

		$performance = array();
		foreach ( self::$performance_fields as $field ) {
			if ( ! array_key_exists( $field, $perf ) || null === $perf[ $field ] || '' === $perf[ $field ] ) {
				continue;
			}
			$performance[] = array(
				'key'    => $field,
				'label'  => self::label( $field ),
				'value'  => self::performance_value( $field, $perf[ $field ] ),
				'status' => self::performance_status( $field, $perf[ $field ] ),
			);
		}

		$score = isset( $analysis['scorePercent'] ) && is_numeric( $analysis['scorePercent'] ) ? max( 0, min( 100, (int) $analysis['scorePercent'] ) ) : null;

		return array(
			'id'              => isset( $analysis['id'] ) ? sanitize_text_field( (string) $analysis['id'] ) : '',
			'url'             => isset( $analysis['url'] ) ? esc_url_raw( (string) $analysis['url'] ) : '',
			'score'           => $score,
			'status'          => isset( $analysis['status'] ) ? sanitize_text_field( (string) $analysis['status'] ) : '',
			'created_at'      => self::format_date( isset( $analysis['createdAt'] ) ? $analysis['createdAt'] : '' ),
			'dashboard_url'   => self::dashboard_url( $analysis ),
			'iframe_url'      => isset( $analysis['iframeUrl'] ) ? esc_url_raw( (string) $analysis['iframeUrl'] ) : '',
			'counts'          => array(
				'pass'  => $pass,
				'fail'  => $total - $pass,
				'total' => $total,
			),
			'groups'          => $groups,
			'performance'     => $performance,
			'recommendations' => self::recommendations( $payload['recommendations'] ),
			'snippets'        => self::snippets( $payload['suggestedSnippets'] ),
			'can_apply'       => ! empty( $opts['can_apply'] ),
		);
	}

	/**
	 * Normalised payload from resultsV2 or the legacy flat map.
	 *
	 * @param array $analysis Analysis object.
	 * @return array checks, performance, scannerDetails, recommendations, suggestedSnippets.
	 */
	public static function payload( array $analysis ) {
		$out = array(
			'checks'            => array(),
			'performance'       => array(),
			'scannerDetails'    => array(),
			'recommendations'   => array(),
			'suggestedSnippets' => array(),
		);

		if ( isset( $analysis['resultsV2'] ) && is_array( $analysis['resultsV2'] ) ) {
			$v2 = $analysis['resultsV2'];
			foreach ( array( 'checks', 'performance', 'scannerDetails', 'suggestedSnippets' ) as $key ) {
				if ( isset( $v2[ $key ] ) && is_array( $v2[ $key ] ) ) {
					$out[ $key ] = $v2[ $key ];
				}
			}
			$out['recommendations'] = self::decode_list( isset( $v2['recommendations'] ) ? $v2['recommendations'] : ( isset( $v2['detailedRecommendations'] ) ? $v2['detailedRecommendations'] : array() ) );
			// The platform files the render-blocking flag under performance; it is a Foundation check here.
			if ( array_key_exists( 'has_no_render_blocking', $out['performance'] ) && ! array_key_exists( 'has_no_render_blocking', $out['checks'] ) ) {
				$out['checks']['has_no_render_blocking'] = $out['performance']['has_no_render_blocking'];
			}
			return $out;
		}

		$flat = isset( $analysis['results'] ) && is_array( $analysis['results'] ) ? $analysis['results'] : array();
		foreach ( $flat as $key => $value ) {
			if ( 0 === strpos( $key, 'perf_' ) || 'has_no_render_blocking' === $key ) {
				$out['performance'][ $key ] = $value;
				if ( 'has_no_render_blocking' === $key ) {
					$out['checks'][ $key ] = $value;
				}
			} elseif ( is_bool( $value ) || null === $value || 'security_headers_score' === $key ) {
				$out['checks'][ $key ] = $value;
			}
		}
		if ( isset( $flat['scanner_details'] ) ) {
			$out['scannerDetails'] = self::decode_map( $flat['scanner_details'] );
		}
		$out['recommendations'] = self::decode_list( isset( $flat['detailed_recommendations'] ) ? $flat['detailed_recommendations'] : array() );
		foreach ( self::$legacy_snippet_columns as $key => $column ) {
			if ( isset( $flat[ $column ] ) && is_string( $flat[ $column ] ) ) {
				$out['suggestedSnippets'][ $key ] = $flat[ $column ];
			}
		}
		return $out;
	}

	/**
	 * Check groups in display order: the rulebook's groups plus Technical.
	 *
	 * @return array[] key, label, fields.
	 */
	public static function groups() {
		$groups = array();
		$known  = array();
		foreach ( self::rule_groups() as $group ) {
			$fields = array();
			foreach ( $group['fields'] as $field ) {
				if ( ! in_array( $field, self::$helper_fields, true ) ) {
					$fields[]        = $field;
					$known[ $field ] = true;
				}
			}
			if ( 'ai_readiness' === $group['key'] ) {
				foreach ( array( 'has_ai_llmstxt', 'is_llmstxt_valid', 'has_ai_links', 'has_ai_instructions_page', 'has_content_in_source' ) as $field ) {
					if ( ! isset( $known[ $field ] ) ) {
						$fields[]        = $field;
						$known[ $field ] = true;
					}
				}
			}
			$groups[] = array(
				'key'    => $group['key'],
				'label'  => self::group_label( $group['key'], $group['label'] ),
				'fields' => $fields,
			);
		}

		$technical = array();
		foreach ( array( 'has_valid_sitemap', 'sitemap_declared_in_robots', 'https_enforced', 'has_no_mixed_content', 'has_security_headers', 'has_clean_redirects', 'has_no_broken_links', 'has_ai_llmstxt', 'is_llmstxt_valid', 'has_ai_links' ) as $field ) {
			if ( ! isset( $known[ $field ] ) ) {
				$technical[]     = $field;
				$known[ $field ] = true;
			}
		}
		$groups[] = array(
			'key'    => 'technical',
			'label'  => __( 'Technical', 'ayzeo-geo-seo' ),
			'fields' => $technical,
		);
		return $groups;
	}

	/**
	 * Translated label of a check, matching the platform's English titles.
	 *
	 * @param string $field Check id.
	 * @return string
	 */
	public static function label( $field ) {
		$labels = array(
			'valuable_unique_content'      => __( 'Valuable unique content', 'ayzeo-geo-seo' ),
			'seo_optimized'                => __( 'SEO optimized', 'ayzeo-geo-seo' ),
			'search_enginge_relevance'     => __( 'Search engine relevance', 'ayzeo-geo-seo' ),
			'llm_chatbot_relevant'         => __( 'LLM and chatbot relevance', 'ayzeo-geo-seo' ),
			'has_valid_title'              => __( 'Valid title', 'ayzeo-geo-seo' ),
			'has_valid_meta_attrs'         => __( 'Valid meta attributes', 'ayzeo-geo-seo' ),
			'has_valid_json_ld'            => __( 'Valid JSON-LD', 'ayzeo-geo-seo' ),
			'ai_files'                     => __( 'AI files present', 'ayzeo-geo-seo' ),
			'has_ai_links'                 => __( 'AI comparison page linked', 'ayzeo-geo-seo' ),
			'has_valid_meta_robots_attrs'  => __( 'Valid meta robots attributes', 'ayzeo-geo-seo' ),
			'has_valid_og_meta_attrs'      => __( 'Valid Open Graph attributes', 'ayzeo-geo-seo' ),
			'has_ai_llmstxt'               => __( 'llms.txt present', 'ayzeo-geo-seo' ),
			'is_llmstxt_valid'             => __( 'Valid llms.txt', 'ayzeo-geo-seo' ),
			'has_ai_instructions_page'     => __( 'AI instructions page', 'ayzeo-geo-seo' ),
			'has_content_in_source'        => __( 'Content in Page Source', 'ayzeo-geo-seo' ),
			'robots_allows_search_engines' => __( 'Search engine access', 'ayzeo-geo-seo' ),
			'robots_allows_ai_crawlers'    => __( 'AI crawler access', 'ayzeo-geo-seo' ),
			'has_valid_sitemap'            => __( 'Valid sitemap', 'ayzeo-geo-seo' ),
			'sitemap_declared_in_robots'   => __( 'Sitemap declared in robots.txt', 'ayzeo-geo-seo' ),
			'has_valid_jsonld_urls'        => __( 'Valid JSON-LD URLs', 'ayzeo-geo-seo' ),
			'has_complete_product_schema'  => __( 'Complete product schema', 'ayzeo-geo-seo' ),
			'has_og_type_match'            => __( 'OG type match', 'ayzeo-geo-seo' ),
			'has_sameas_consistency'       => __( 'sameAs consistency', 'ayzeo-geo-seo' ),
			'has_author_attribution'       => __( 'Author attribution', 'ayzeo-geo-seo' ),
			'has_no_duplicate_meta'        => __( 'No duplicate meta', 'ayzeo-geo-seo' ),
			'has_valid_canonical'          => __( 'Valid canonical', 'ayzeo-geo-seo' ),
			'has_valid_heading_hierarchy'  => __( 'Valid heading hierarchy', 'ayzeo-geo-seo' ),
			'has_valid_meta_lengths'       => __( 'Valid meta lengths', 'ayzeo-geo-seo' ),
			'has_image_alt_coverage'       => __( 'Image alt coverage', 'ayzeo-geo-seo' ),
			'has_content_freshness'        => __( 'Content freshness', 'ayzeo-geo-seo' ),
			'has_explicit_ai_bot_policy'   => __( 'Explicit AI bot policy', 'ayzeo-geo-seo' ),
			'https_enforced'               => __( 'HTTPS enforced', 'ayzeo-geo-seo' ),
			'has_no_mixed_content'         => __( 'No mixed content', 'ayzeo-geo-seo' ),
			'has_security_headers'         => __( 'Security headers', 'ayzeo-geo-seo' ),
			'has_no_broken_links'          => __( 'No broken links', 'ayzeo-geo-seo' ),
			'has_clean_redirects'          => __( 'Clean redirects', 'ayzeo-geo-seo' ),
			'has_no_render_blocking'       => __( 'No render-blocking resources', 'ayzeo-geo-seo' ),
			'perf_rating'                  => __( 'Performance rating', 'ayzeo-geo-seo' ),
			'perf_lcp_ms'                  => __( 'Largest Contentful Paint', 'ayzeo-geo-seo' ),
			'perf_cls_score'               => __( 'Cumulative Layout Shift', 'ayzeo-geo-seo' ),
			'perf_tbt_ms'                  => __( 'Total Blocking Time', 'ayzeo-geo-seo' ),
			'perf_dom_nodes'               => __( 'DOM nodes', 'ayzeo-geo-seo' ),
		);
		if ( isset( $labels[ $field ] ) ) {
			return $labels[ $field ];
		}
		return ucfirst( str_replace( '_', ' ', preg_replace( '/^has_/', '', (string) $field ) ) );
	}

	/**
	 * Translated group label, falling back to the rulebook's English label.
	 *
	 * @param string $key   Group key.
	 * @param string $label Rulebook label.
	 * @return string
	 */
	private static function group_label( $key, $label ) {
		switch ( $key ) {
			case 'foundation':
				return __( 'Foundation', 'ayzeo-geo-seo' );
			case 'ai_readiness':
				return __( 'AI readiness', 'ayzeo-geo-seo' );
			case 'content_quality':
				return __( 'Content quality', 'ayzeo-geo-seo' );
		}
		return (string) $label;
	}

	/**
	 * Evidence sentence for a check from scannerDetails.
	 *
	 * @param string $field   Check id.
	 * @param array  $checks  Checks map.
	 * @param array  $details scannerDetails.
	 * @return string
	 */
	public static function evidence( $field, array $checks, array $details ) {
		$seo     = isset( $details['technicalSeo'] ) && is_array( $details['technicalSeo'] ) ? $details['technicalSeo'] : array();
		$sd      = isset( $details['structuredData'] ) && is_array( $details['structuredData'] ) ? $details['structuredData'] : array();
		$content = isset( $details['contentAnalysis'] ) && is_array( $details['contentAnalysis'] ) ? $details['contentAnalysis'] : array();
		$phase2  = isset( $details['phase2'] ) && is_array( $details['phase2'] ) ? $details['phase2'] : array();

		switch ( $field ) {
			case 'has_valid_title':
				$title = self::path( $details, 'title.title' );
				if ( is_string( $title ) && '' !== $title ) {
					return sprintf( '"%s"', self::truncate( $title, 90 ) );
				}
				return empty( $checks[ $field ] ) ? __( 'No title tag found.', 'ayzeo-geo-seo' ) : '';
			case 'has_valid_meta_attrs':
				$meta = isset( $details['meta'] ) && is_array( $details['meta'] ) ? $details['meta'] : array();
				if ( empty( $meta ) ) {
					return '';
				}
				return sprintf(
					/* translators: 1: yes or no, 2: yes or no, 3: yes or no */
					__( 'Description: %1$s, robots: %2$s, og:description: %3$s', 'ayzeo-geo-seo' ),
					self::yes_no( ! empty( $meta['hasDescription'] ) ),
					self::yes_no( ! empty( $meta['hasMetaRobots'] ) ),
					self::yes_no( ! empty( $meta['hasOGDescription'] ) )
				);
			case 'has_valid_meta_lengths':
				$lengths = isset( $seo['metaLengths'] ) && is_array( $seo['metaLengths'] ) ? $seo['metaLengths'] : array();
				if ( empty( $lengths ) ) {
					return '';
				}
				return sprintf(
					/* translators: 1: title length, 2: description length */
					__( 'Title %1$s characters (30 to 60), description %2$s characters (max. 160)', 'ayzeo-geo-seo' ),
					self::number_or_dash( isset( $lengths['titleLength'] ) ? $lengths['titleLength'] : null ),
					self::number_or_dash( isset( $lengths['descriptionLength'] ) ? $lengths['descriptionLength'] : null )
				);
			case 'has_no_duplicate_meta':
				$dup = isset( $seo['duplicates'] ) && is_array( $seo['duplicates'] ) ? $seo['duplicates'] : array();
				if ( empty( $dup ) ) {
					return '';
				}
				return sprintf(
					/* translators: 1: title tag count, 2: description tag count, 3: robots tag count */
					__( '%1$s title, %2$s description and %3$s robots tags', 'ayzeo-geo-seo' ),
					self::number_or_dash( isset( $dup['titleCount'] ) ? $dup['titleCount'] : null ),
					self::number_or_dash( isset( $dup['descriptionCount'] ) ? $dup['descriptionCount'] : null ),
					self::number_or_dash( isset( $dup['robotsMetaCount'] ) ? $dup['robotsMetaCount'] : null )
				);
			case 'has_valid_canonical':
				$href = self::path( $seo, 'canonical.href' );
				if ( is_string( $href ) && '' !== $href ) {
					return self::truncate( $href, 120 );
				}
				return empty( $checks[ $field ] ) ? __( 'No canonical link found.', 'ayzeo-geo-seo' ) : '';
			case 'has_valid_heading_hierarchy':
				$headings = isset( $seo['headings'] ) && is_array( $seo['headings'] ) ? $seo['headings'] : array();
				if ( empty( $headings ) ) {
					return '';
				}
				$skipped = isset( $headings['skippedLevels'] ) && is_array( $headings['skippedLevels'] ) ? count( $headings['skippedLevels'] ) : 0;
				return sprintf(
					/* translators: 1: number of H1 headings, 2: number of skipped heading levels */
					__( '%1$s H1, %2$s skipped levels', 'ayzeo-geo-seo' ),
					self::number_or_dash( isset( $headings['h1Count'] ) ? $headings['h1Count'] : null ),
					number_format_i18n( $skipped )
				);
			case 'has_image_alt_coverage':
				$images = isset( $seo['images'] ) && is_array( $seo['images'] ) ? $seo['images'] : array();
				if ( empty( $images ) ) {
					return '';
				}
				return sprintf(
					/* translators: 1: number of images, 2: images without alt attribute, 3: coverage in percent */
					__( '%1$s images, %2$s without alt, %3$s%% covered', 'ayzeo-geo-seo' ),
					self::number_or_dash( isset( $images['totalCount'] ) ? $images['totalCount'] : null ),
					self::number_or_dash( isset( $images['missingAltCount'] ) ? $images['missingAltCount'] : null ),
					self::number_or_dash( isset( $images['altCoveragePercent'] ) ? $images['altCoveragePercent'] : null )
				);
			case 'has_no_render_blocking':
				$rb = isset( $details['renderBlocking'] ) && is_array( $details['renderBlocking'] ) ? $details['renderBlocking'] : array();
				if ( empty( $rb ) ) {
					return '';
				}
				return sprintf(
					/* translators: 1: blocking scripts, 2: blocking stylesheets */
					__( '%1$s blocking scripts, %2$s blocking stylesheets in the head', 'ayzeo-geo-seo' ),
					self::number_or_dash( isset( $rb['blockingScripts'] ) ? $rb['blockingScripts'] : null ),
					self::number_or_dash( isset( $rb['blockingStylesheets'] ) ? $rb['blockingStylesheets'] : null )
				);
			case 'has_valid_json_ld':
				$count = isset( $sd['jsonLdCount'] ) ? (int) $sd['jsonLdCount'] : null;
				$types = isset( $sd['jsonLdTypes'] ) && is_array( $sd['jsonLdTypes'] ) ? self::scalar_strings( $sd['jsonLdTypes'] ) : array();
				if ( null === $count ) {
					return '';
				}
				/* translators: 1: number of JSON-LD blocks, 2: comma separated types */
				return sprintf( __( '%1$s JSON-LD blocks: %2$s', 'ayzeo-geo-seo' ), number_format_i18n( $count ), ! empty( $types ) ? self::join_list( $types ) : __( 'no types', 'ayzeo-geo-seo' ) );
			case 'has_valid_jsonld_urls':
				$mismatches = isset( $details['jsonLdDomainMismatches'] ) && is_array( $details['jsonLdDomainMismatches'] ) ? $details['jsonLdDomainMismatches'] : array();
				if ( ! empty( $mismatches ) ) {
					/* translators: %s: comma separated URLs */
					return sprintf( __( 'Pointing to another host: %s', 'ayzeo-geo-seo' ), self::join_list( self::scalar_strings( $mismatches ) ) );
				}
				$urls = isset( $sd['jsonLdUrls'] ) && is_array( $sd['jsonLdUrls'] ) ? count( $sd['jsonLdUrls'] ) : null;
				/* translators: %s: number of URLs */
				return null === $urls ? '' : sprintf( __( '%s URLs in structured data', 'ayzeo-geo-seo' ), number_format_i18n( $urls ) );
			case 'has_og_type_match':
				$og = isset( $sd['ogType'] ) && is_string( $sd['ogType'] ) ? $sd['ogType'] : '';
				if ( '' !== $og ) {
					/* translators: %s: og:type value */
					return sprintf( __( 'og:type is "%s"', 'ayzeo-geo-seo' ), $og );
				}
				return empty( $checks[ $field ] ) ? __( 'No og:type tag.', 'ayzeo-geo-seo' ) : '';
			case 'has_sameas_consistency':
				$missing = isset( $sd['sameAsMissingFromJsonLd'] ) && is_array( $sd['sameAsMissingFromJsonLd'] ) ? $sd['sameAsMissingFromJsonLd'] : array();
				if ( ! empty( $missing ) ) {
					/* translators: %s: comma separated profile URLs */
					return sprintf( __( 'Missing from sameAs: %s', 'ayzeo-geo-seo' ), self::join_list( self::scalar_strings( $missing ) ) );
				}
				$social = isset( $sd['socialLinks'] ) && is_array( $sd['socialLinks'] ) ? count( $sd['socialLinks'] ) : 0;
				/* translators: %s: number of social profile links */
				return sprintf( __( '%s social profile links found', 'ayzeo-geo-seo' ), number_format_i18n( $social ) );
			case 'has_content_freshness':
				$fresh = isset( $content['freshness'] ) && is_array( $content['freshness'] ) ? $content['freshness'] : array();
				if ( empty( $fresh ) ) {
					return '';
				}
				$date = isset( $fresh['dateModified'] ) && is_scalar( $fresh['dateModified'] ) && '' !== (string) $fresh['dateModified'] ? $fresh['dateModified'] : ( isset( $fresh['datePublished'] ) && is_scalar( $fresh['datePublished'] ) ? $fresh['datePublished'] : null );
				if ( ! $date ) {
					return __( 'No publication or modification date found.', 'ayzeo-geo-seo' );
				}
				/* translators: 1: date, 2: days since modification */
				return sprintf( __( 'Last modified %1$s (%2$s days ago)', 'ayzeo-geo-seo' ), self::truncate( (string) $date, 24 ), self::number_or_dash( isset( $fresh['daysSinceModified'] ) ? $fresh['daysSinceModified'] : null ) );
			case 'has_security_headers':
				$score = isset( $checks['security_headers_score'] ) && is_numeric( $checks['security_headers_score'] ) ? (int) $checks['security_headers_score'] : null;
				/* translators: %s: number of security headers */
				return null === $score ? self::summarize( isset( $phase2['securityHeaders'] ) ? $phase2['securityHeaders'] : null ) : sprintf( __( '%s of 6 recommended headers present', 'ayzeo-geo-seo' ), number_format_i18n( $score ) );
			case 'has_valid_sitemap':
				$sitemap = isset( $details['sitemap'] ) && is_array( $details['sitemap'] ) ? $details['sitemap'] : array();
				if ( empty( $sitemap ) ) {
					return '';
				}
				if ( empty( $sitemap['exists'] ) ) {
					return __( 'No sitemap found.', 'ayzeo-geo-seo' );
				}
				return self::summarize( $sitemap );
			case 'https_enforced':
				return self::summarize( isset( $phase2['httpsEnforcement'] ) ? $phase2['httpsEnforcement'] : null );
			case 'has_no_mixed_content':
				return self::summarize( isset( $phase2['mixedContent'] ) ? $phase2['mixedContent'] : null );
			case 'has_no_broken_links':
				return self::summarize( isset( $phase2['brokenLinks'] ) ? $phase2['brokenLinks'] : null );
			case 'has_clean_redirects':
				return self::summarize( isset( $phase2['redirectChains'] ) ? $phase2['redirectChains'] : null );
			case 'sitemap_declared_in_robots':
				return self::summarize( isset( $phase2['sitemapRobotsConsistency'] ) ? $phase2['sitemapRobotsConsistency'] : null );
			case 'has_complete_product_schema':
				return self::summarize( isset( $sd['productCompleteness'] ) ? $sd['productCompleteness'] : null );
			case 'has_author_attribution':
				return self::summarize( isset( $sd['authorAttribution'] ) ? $sd['authorAttribution'] : null );
			case 'has_ai_instructions_page':
				$passed = isset( $checks[ $field ] ) ? $checks[ $field ] : null;
				$url    = self::path( $details, 'aiInstructionsPage.finalUrl' );
				$reason = self::path( $details, 'aiInstructionsPage.details' );
				if ( true === $passed ) {
					/* translators: %s: URL of the AI instructions page */
					return is_string( $url ) && '' !== $url ? sprintf( __( 'Found at %s', 'ayzeo-geo-seo' ), self::truncate( $url, 120 ) ) : '';
				}
				if ( false === $passed ) {
					// The reason is the platform's own untranslated string, as in Audit\Report::evidence_text().
					/* translators: %s: reason */
					return sprintf( __( 'No AI instructions page (%s)', 'ayzeo-geo-seo' ), is_string( $reason ) && '' !== $reason ? self::truncate( $reason, 120 ) : __( 'not found', 'ayzeo-geo-seo' ) );
				}
				return '';
			case 'has_content_in_source':
				return self::content_source_evidence( isset( $details['contentSource'] ) && is_array( $details['contentSource'] ) ? $details['contentSource'] : array() );
		}
		return '';
	}

	/**
	 * Evidence of the page source check, worded like the platform report:
	 * verdict with the share, both word counts, what the source lacks.
	 *
	 * @param array $source scannerDetails.contentSource.
	 * @return string Empty without a comparison (verdict unknown or no block).
	 */
	private static function content_source_evidence( array $source ) {
		$share = self::number_or_dash( isset( $source['sharePercent'] ) ? $source['sharePercent'] : null );
		switch ( isset( $source['verdict'] ) ? $source['verdict'] : '' ) {
			case 'server':
				/* translators: %s: share of the text in percent */
				$parts = array( sprintf( __( 'In the page source (%s%% of the text).', 'ayzeo-geo-seo' ), $share ) );
				break;
			case 'partial':
				/* translators: %s: share of the text in percent */
				$parts = array( sprintf( __( 'Partly loaded by JavaScript: %s%% of the text is in the page source.', 'ayzeo-geo-seo' ), $share ) );
				break;
			case 'client':
				/* translators: %s: share of the text in percent */
				$parts = array( sprintf( __( 'Loaded by JavaScript only: %s%% of the text is in the page source.', 'ayzeo-geo-seo' ), $share ) );
				break;
			default:
				return '';
		}

		if ( isset( $source['sourceWords'], $source['renderedWords'] ) ) {
			$parts[] = sprintf(
				/* translators: 1: words in the page source, 2: words after JavaScript ran */
				__( 'Words of main text: %1$s in the page source, %2$s after JavaScript ran.', 'ayzeo-geo-seo' ),
				self::number_or_dash( $source['sourceWords'] ),
				self::number_or_dash( $source['renderedWords'] )
			);
		}

		// Placeholders are named in a sentence of their own below.
		$labels  = array(
			'h1'       => 'H1',
			'headings' => __( 'headings', 'ayzeo-geo-seo' ),
			'faq'      => 'FAQ',
			'prices'   => __( 'prices', 'ayzeo-geo-seo' ),
			'json_ld'  => 'JSON-LD',
		);
		$missing = isset( $source['missingInSource'] ) && is_array( $source['missingInSource'] ) ? self::scalar_strings( $source['missingInSource'] ) : array();
		$missing = array_values( array_intersect_key( $labels, array_flip( $missing ) ) );
		if ( ! empty( $missing ) ) {
			/* translators: %s: comma separated page parts, for example H1, headings, FAQ */
			$parts[] = sprintf( __( 'Missing in the page source: %s.', 'ayzeo-geo-seo' ), implode( ', ', $missing ) );
		}

		$placeholders = isset( $source['placeholders'] ) && is_array( $source['placeholders'] ) ? self::scalar_strings( $source['placeholders'] ) : array();
		if ( ! empty( $placeholders ) ) {
			/* translators: %s: comma separated template placeholders, for example {{price}} */
			$parts[] = sprintf( __( 'Unfilled in the page source: %s.', 'ayzeo-geo-seo' ), self::join_list( $placeholders ) );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Short human readable summary of an unknown detail block: scalars as
	 * "key: value" pairs, lists as counts. Empty for nothing useful.
	 *
	 * @param mixed $value Detail block.
	 * @return string
	 */
	public static function summarize( $value ) {
		if ( is_bool( $value ) ) {
			return self::yes_no( $value );
		}
		if ( is_scalar( $value ) ) {
			return self::truncate( (string) $value, 120 );
		}
		if ( ! is_array( $value ) || empty( $value ) ) {
			return '';
		}
		$parts = array();
		foreach ( $value as $key => $item ) {
			if ( count( $parts ) >= 4 ) {
				break;
			}
			if ( is_int( $key ) ) {
				continue;
			}
			$name = self::humanize( $key );
			if ( is_bool( $item ) ) {
				$parts[] = $name . ': ' . self::yes_no( $item );
			} elseif ( is_scalar( $item ) && '' !== (string) $item ) {
				$parts[] = $name . ': ' . self::truncate( (string) $item, 60 );
			} elseif ( is_array( $item ) && ! empty( $item ) && self::is_list( $item ) ) {
				/* translators: %s: number of items */
				$parts[] = $name . ': ' . sprintf( _n( '%s item', '%s items', count( $item ), 'ayzeo-geo-seo' ), number_format_i18n( count( $item ) ) );
			}
		}
		if ( empty( $parts ) && self::is_list( $value ) ) {
			$scalars = array_filter(
				$value,
				function ( $item ) {
					return is_scalar( $item );
				}
			);
			return self::join_list( array_map( 'strval', $scalars ) );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Recommendations block, sanitised.
	 *
	 * @param array $raw Parsed recommendations.
	 * @return array[]
	 */
	private static function recommendations( array $raw ) {
		$out = array();
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) || empty( $item['title'] ) || ! is_scalar( $item['title'] ) ) {
				continue;
			}
			$suggestions = array();
			if ( isset( $item['suggestions'] ) && is_array( $item['suggestions'] ) ) {
				foreach ( $item['suggestions'] as $suggestion ) {
					if ( is_scalar( $suggestion ) && '' !== trim( (string) $suggestion ) ) {
						$suggestions[] = sanitize_text_field( (string) $suggestion );
					}
				}
			}
			$out[] = array(
				'category'    => isset( $item['category'] ) && is_scalar( $item['category'] ) ? sanitize_text_field( (string) $item['category'] ) : '',
				'title'       => sanitize_text_field( (string) $item['title'] ),
				'description' => isset( $item['description'] ) && is_scalar( $item['description'] ) ? sanitize_text_field( (string) $item['description'] ) : '',
				'suggestions' => $suggestions,
			);
		}
		return $out;
	}

	/**
	 * Snippets with labels and fix ids, only the non-empty ones.
	 *
	 * @param array $raw suggestedSnippets map.
	 * @return array[]
	 */
	private static function snippets( array $raw ) {
		$labels = array(
			'metaTags' => __( 'Suggested meta tags', 'ayzeo-geo-seo' ),
			'jsonLd'   => __( 'Suggested JSON-LD', 'ayzeo-geo-seo' ),
			'llmsTxt'  => __( 'Suggested llms.txt', 'ayzeo-geo-seo' ),
		);
		$out    = array();
		foreach ( self::$snippet_fixes as $key => $fix_id ) {
			if ( empty( $raw[ $key ] ) || ! is_string( $raw[ $key ] ) ) {
				continue;
			}
			$code = wp_kses_no_null( wp_check_invalid_utf8( $raw[ $key ] ) );
			if ( '' === trim( $code ) ) {
				continue;
			}
			$out[] = array(
				'key'    => $key,
				'label'  => $labels[ $key ],
				'code'   => $code,
				'fix_id' => $fix_id,
			);
		}
		return $out;
	}

	/**
	 * Snippet text of one key from a stored payload (for the apply flow).
	 *
	 * @param array  $analysis Analysis object.
	 * @param string $fix_id   Fix id.
	 * @return string|null Snippet text, null when unknown or empty.
	 */
	public static function snippet_for_fix( array $analysis, $fix_id ) {
		$key = array_search( (string) $fix_id, self::$snippet_fixes, true );
		if ( false === $key ) {
			return null;
		}
		$payload = self::payload( $analysis );
		$snippet = isset( $payload['suggestedSnippets'][ $key ] ) ? $payload['suggestedSnippets'][ $key ] : null;
		return is_string( $snippet ) && '' !== trim( $snippet ) ? wp_kses_no_null( wp_check_invalid_utf8( $snippet ) ) : null;
	}

	/**
	 * Fix ids the snippets map to.
	 *
	 * @return string[]
	 */
	public static function fix_ids() {
		return array_values( self::$snippet_fixes );
	}

	/**
	 * Display value of a performance metric.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 * @return string
	 */
	private static function performance_value( $field, $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		switch ( $field ) {
			case 'perf_lcp_ms':
			case 'perf_tbt_ms':
				/* translators: %s: milliseconds */
				return is_numeric( $value ) ? sprintf( __( '%s ms', 'ayzeo-geo-seo' ), number_format_i18n( (float) $value ) ) : (string) $value;
			case 'perf_cls_score':
				return is_numeric( $value ) ? number_format_i18n( (float) $value, 3 ) : (string) $value;
			case 'perf_dom_nodes':
				return is_numeric( $value ) ? number_format_i18n( (float) $value ) : (string) $value;
			case 'perf_rating':
				return self::rating_label( (string) $value );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Status of a performance row: only the rating is judged.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 * @return string pass, warn, fail or info.
	 */
	private static function performance_status( $field, $value ) {
		if ( 'perf_rating' !== $field ) {
			return 'info';
		}
		switch ( strtolower( (string) $value ) ) {
			case 'good':
				return 'pass';
			case 'needs-improvement':
				return 'warn';
			case 'poor':
				return 'fail';
		}
		return 'info';
	}

	/**
	 * Translated Core Web Vitals rating.
	 *
	 * @param string $value Rating.
	 * @return string
	 */
	private static function rating_label( $value ) {
		switch ( strtolower( $value ) ) {
			case 'good':
				return __( 'Good', 'ayzeo-geo-seo' );
			case 'needs-improvement':
				return __( 'Needs improvement', 'ayzeo-geo-seo' );
			case 'poor':
				return __( 'Poor', 'ayzeo-geo-seo' );
		}
		return $value;
	}

	/**
	 * Rulebook groups from includes/Data/scanner-rules.json with a built-in fallback.
	 *
	 * @return array[]
	 */
	private static function rule_groups() {
		if ( null !== self::$rule_groups ) {
			return self::$rule_groups;
		}
		$groups = array();
		$file   = dirname( __DIR__, 2 ) . '/Data/scanner-rules.json';
		if ( is_readable( $file ) ) {
			$json    = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $decoded ) && isset( $decoded['checkGroups'] ) && is_array( $decoded['checkGroups'] ) ) {
				foreach ( $decoded['checkGroups'] as $group ) {
					if ( ! is_array( $group ) || empty( $group['key'] ) || empty( $group['fields'] ) || ! is_array( $group['fields'] ) ) {
						continue;
					}
					$groups[] = array(
						'key'    => sanitize_key( $group['key'] ),
						'label'  => isset( $group['label'] ) ? (string) $group['label'] : (string) $group['key'],
						'fields' => array_values( array_filter( array_map( 'strval', $group['fields'] ) ) ),
					);
				}
			}
		}
		if ( empty( $groups ) ) {
			$groups = array(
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
			);
		}
		self::$rule_groups = $groups;
		return $groups;
	}

	/**
	 * Dashboard deep link of the analysis.
	 *
	 * @param array $analysis Analysis object.
	 * @return string
	 */
	private static function dashboard_url( array $analysis ) {
		if ( ! empty( $analysis['dashboardUrl'] ) && is_string( $analysis['dashboardUrl'] ) ) {
			return esc_url_raw( $analysis['dashboardUrl'] );
		}
		if ( ! empty( $analysis['iframeUrl'] ) && is_string( $analysis['iframeUrl'] ) ) {
			return esc_url_raw( preg_replace( '/\?api=1$/', '', $analysis['iframeUrl'] ) );
		}
		return '';
	}

	/**
	 * Localised date and time for a platform timestamp or a stored MySQL datetime.
	 *
	 * @param mixed $value Timestamp string.
	 * @return string
	 */
	public static function format_date( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
			return date_i18n( $format, strtotime( $value ) );
		}
		$timestamp = strtotime( $value );
		return $timestamp ? wp_date( $format, $timestamp ) : '';
	}

	/**
	 * Decodes a list that may arrive as JSON text.
	 *
	 * @param mixed $raw List or JSON string.
	 * @return array
	 */
	private static function decode_list( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return array();
	}

	/**
	 * Decodes a map that may arrive as JSON text.
	 *
	 * @param mixed $raw Map or JSON string.
	 * @return array
	 */
	private static function decode_map( $raw ) {
		$decoded = self::decode_list( $raw );
		return self::is_list( $decoded ) && ! empty( $decoded ) ? array() : $decoded;
	}

	/**
	 * Dot path lookup.
	 *
	 * @param array  $data Data.
	 * @param string $path Dot path.
	 * @return mixed|null
	 */
	private static function path( array $data, $path ) {
		$value = $data;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return null;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	/**
	 * Whether an array is a plain list.
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * "yes" or "no".
	 *
	 * @param bool $value Value.
	 * @return string
	 */
	private static function yes_no( $value ) {
		return $value ? __( 'yes', 'ayzeo-geo-seo' ) : __( 'no', 'ayzeo-geo-seo' );
	}

	/**
	 * Formatted number or a dash.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function number_or_dash( $value ) {
		return is_numeric( $value ) ? number_format_i18n( (float) $value ) : '-';
	}

	/**
	 * camelCase or snake_case key to words.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function humanize( $key ) {
		$key = preg_replace( '/([a-z0-9])([A-Z])/', '$1 $2', (string) $key );
		return ucfirst( strtolower( str_replace( '_', ' ', $key ) ) );
	}

	/**
	 * Scalar items of a list as trimmed strings (nested arrays are dropped).
	 *
	 * @param array $items Items.
	 * @return string[]
	 */
	private static function scalar_strings( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$out[] = trim( (string) $item );
			}
		}
		return $out;
	}

	/**
	 * Joins up to three items and counts the rest.
	 *
	 * @param string[] $items Items.
	 * @return string
	 */
	private static function join_list( array $items ) {
		$items = array_values( array_filter( array_map( 'trim', $items ) ) );
		$shown = array_slice( $items, 0, 3 );
		$text  = implode( ', ', array_map( array( __CLASS__, 'shorten' ), $shown ) );
		if ( count( $items ) > 3 ) {
			/* translators: %s: number of further items */
			$text .= ' ' . sprintf( __( 'and %s more', 'ayzeo-geo-seo' ), number_format_i18n( count( $items ) - 3 ) );
		}
		return $text;
	}

	/**
	 * Truncates to 60 characters (list items).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function shorten( $text ) {
		return self::truncate( $text, 60 );
	}

	/**
	 * Truncates text with an ellipsis.
	 *
	 * @param string $text   Text.
	 * @param int    $length Maximum length.
	 * @return string
	 */
	private static function truncate( $text, $length ) {
		$text = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $text, 'UTF-8' ) > $length ? mb_substr( $text, 0, $length - 1, 'UTF-8' ) . '…' : $text;
		}
		if ( strlen( $text ) > $length ) {
			return substr( $text, 0, $length - 1 ) . '…';
		}
		return $text;
	}
}
