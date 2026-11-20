<?php
/**
 * Page report view model.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a stored page row into the grouped report the drawer, the meta box
 * and the list column render: every check with status, evidence text,
 * recommendation and fix, grouped by Catalogue group, plus the platform
 * analysis of the same URL ("Ayzeo says") when the Analysis module stored one.
 */
final class Report {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Platform results reader.
	 *
	 * @var PlatformResults
	 */
	private $platform;

	/**
	 * Constructor.
	 *
	 * @param Store           $store    Store.
	 * @param PlatformResults $platform Platform reader.
	 */
	public function __construct( Store $store, PlatformResults $platform ) {
		$this->store    = $store;
		$this->platform = $platform;
	}

	/**
	 * Full report for a row.
	 *
	 * @param array $row Decoded store row.
	 * @return array
	 */
	public function build( array $row ) {
		$post_id  = (int) $row['post_id'];
		$analysis = $this->platform->latest_for_url( $row['url'] );
		$extra    = $analysis ? PlatformResults::extra_checks( $analysis ) : array();

		$checks   = $row['checks'];
		$evidence = $row['evidence'];
		$page_ids = isset( $row['extras']['page_checks'] ) && is_array( $row['extras']['page_checks'] ) ? $row['extras']['page_checks'] : array_keys( $checks );
		$context  = array(
			'post_id' => $post_id,
			'url'     => $row['url'],
			'row_id'  => (int) $row['id'],
		);

		$groups = array();
		foreach ( Catalogue::groups() as $key => $label ) {
			$groups[ $key ] = array(
				'key'    => $key,
				'label'  => $label,
				'checks' => array(),
				'failed' => 0,
			);
		}

		$ordered = self::ordered_ids( array_keys( $checks ), array_keys( $extra ) );
		foreach ( $ordered as $id ) {
			$is_platform  = array_key_exists( $id, $extra ) && ! array_key_exists( $id, $checks );
			$value        = $is_platform ? $extra[ $id ] : $checks[ $id ];
			$def          = Catalogue::get( $id );
			$group        = $def['group'];
			$item         = $this->check_item( $id, $value, isset( $evidence[ $id ] ) ? $evidence[ $id ] : array(), $row, $is_platform, $context );
			$item['site'] = ! in_array( $id, $page_ids, true ) && ! $is_platform;
			if ( 'fail' === $item['status'] ) {
				++$groups[ $group ]['failed'];
			}
			$groups[ $group ]['checks'][] = $item;
		}

		$groups = array_values(
			array_filter(
				$groups,
				static function ( $group ) {
					return ! empty( $group['checks'] );
				}
			)
		);

		return array(
			'id'           => (int) $row['id'],
			'post_id'      => $post_id,
			'url'          => $row['url'],
			'title'        => self::title_for( $row ),
			'type'         => isset( $row['extras']['post_type'] ) ? (string) $row['extras']['post_type'] : '',
			'score'        => $row['score'],
			'tier'         => self::tier( $row['score'] ),
			'mode'         => $row['mode'],
			'reason'       => isset( $row['extras']['reason'] ) ? (string) $row['extras']['reason'] : '',
			'reason_text'  => self::reason_text( isset( $row['extras']['reason'] ) ? (string) $row['extras']['reason'] : '', isset( $row['extras']['fetch_error'] ) ? (string) $row['extras']['fetch_error'] : '' ),
			'reduced'      => ! empty( $row['extras']['reduced'] ),
			'truncated'    => ! empty( $row['extras']['truncated'] ),
			'computed'     => isset( $row['extras']['computed'] ) ? (int) $row['extras']['computed'] : count( $page_ids ),
			'total_checks' => isset( $row['extras']['total_checks'] ) ? (int) $row['extras']['total_checks'] : count( $page_ids ),
			'http_status'  => $row['http_status'],
			'duration_ms'  => (int) $row['duration_ms'],
			'scanned_at'   => $row['scanned_at'],
			'issues'       => (int) $row['issues_count'],
			'run_id'       => $row['run_id'],
			'groups'       => $groups,
			'top_issues'   => self::top_issues( $row, 3 ),
			'platform'     => $analysis ? array(
				'id'              => $analysis['ayzeo_id'],
				'score'           => $analysis['score'],
				'created_at'      => $analysis['created_at'],
				'iframe_url'      => $analysis['iframe_url'],
				'recommendations' => $analysis['recommendations'],
				'snippets'        => array(
					'metaTags' => null !== $analysis['snippets']['metaTags'],
					'jsonLd'   => null !== $analysis['snippets']['jsonLd'],
					'llmsTxt'  => null !== $analysis['snippets']['llmsTxt'],
				),
				'performance'     => $analysis['performance'],
			) : null,
			'history'      => $post_id > 0 ? $this->store->history_for_post( $post_id, 8 ) : array(),
			'edit_url'     => $post_id > 0 ? get_edit_post_link( $post_id, 'raw' ) : '',
			'word_count'   => isset( $row['extras']['wordCount'] ) ? (int) $row['extras']['wordCount'] : null,
			'extras'       => array(
				'internalLinks' => isset( $row['extras']['internalLinks'] ) ? (int) $row['extras']['internalLinks'] : null,
				'outboundLinks' => isset( $row['extras']['outboundLinks'] ) ? (int) $row['extras']['outboundLinks'] : null,
				'hasViewport'   => isset( $row['extras']['hasViewport'] ) ? (bool) $row['extras']['hasViewport'] : null,
				'lang'          => isset( $row['extras']['lang'] ) ? (string) $row['extras']['lang'] : null,
				'noindex'       => isset( $row['extras']['noindex'] ) ? (bool) $row['extras']['noindex'] : null,
				'imageCount'    => isset( $row['extras']['imageCount'] ) ? (int) $row['extras']['imageCount'] : null,
			),
		);
	}

	/**
	 * Site checks as report items (site card).
	 *
	 * @param array $site_checks   id => value.
	 * @param array $site_evidence id => evidence.
	 * @return array[] check items
	 */
	public function site_items( array $site_checks, array $site_evidence ) {
		$items   = array();
		$context = array(
			'post_id' => 0,
			'url'     => home_url( '/' ),
			'row_id'  => 0,
		);
		foreach ( Catalogue::SITE_CHECKS as $id ) {
			if ( ! array_key_exists( $id, $site_checks ) ) {
				continue;
			}
			$item         = $this->check_item( $id, $site_checks[ $id ], isset( $site_evidence[ $id ] ) ? $site_evidence[ $id ] : array(), array(), false, $context );
			$item['site'] = true;
			$items[]      = $item;
		}
		return $items;
	}

	/**
	 * The failing page checks of a row, most severe first.
	 *
	 * @param array $row   Decoded row.
	 * @param int   $limit Items.
	 * @return array[] id, label, severity
	 */
	public static function top_issues( array $row, $limit = 3 ) {
		$page_ids = isset( $row['extras']['page_checks'] ) && is_array( $row['extras']['page_checks'] ) ? $row['extras']['page_checks'] : array_keys( $row['checks'] );
		$issues   = array();
		foreach ( $page_ids as $id ) {
			if ( array_key_exists( $id, $row['checks'] ) && false === $row['checks'][ $id ] ) {
				$def      = Catalogue::get( $id );
				$issues[] = array(
					'id'       => $id,
					'label'    => $def['label'],
					'severity' => $def['severity'],
				);
			}
		}
		$rank = array(
			Catalogue::SEVERITY_CRITICAL  => 0,
			Catalogue::SEVERITY_IMPORTANT => 1,
			Catalogue::SEVERITY_MINOR     => 2,
		);
		usort(
			$issues,
			static function ( $a, $b ) use ( $rank ) {
				return $rank[ $a['severity'] ] <=> $rank[ $b['severity'] ];
			}
		);
		return array_slice( $issues, 0, max( 0, (int) $limit ) );
	}

	/**
	 * Score tier for chips and rings.
	 *
	 * @param int|null $score Score.
	 * @return string good, mid, low or none
	 */
	public static function tier( $score ) {
		if ( null === $score ) {
			return 'none';
		}
		$score = (int) $score;
		return $score >= 80 ? 'good' : ( $score >= 60 ? 'mid' : 'low' );
	}

	/**
	 * Display title of a row.
	 *
	 * @param array $row Decoded row.
	 * @return string
	 */
	public static function title_for( array $row ) {
		if ( (int) $row['post_id'] > 0 ) {
			$title = get_the_title( (int) $row['post_id'] );
			if ( '' !== $title ) {
				return $title;
			}
		}
		if ( ! empty( $row['extras']['title'] ) ) {
			return (string) $row['extras']['title'];
		}
		return (string) $row['url'];
	}

	/**
	 * Human explanation of a content-only reason code.
	 *
	 * @param string $reason Reason code.
	 * @param string $error  Transport error.
	 * @return string
	 */
	public static function reason_text( $reason, $error = '' ) {
		switch ( $reason ) {
			case '':
				return '';
			case 'error':
				/* translators: %s: transport error message */
				return sprintf( __( 'The server could not fetch its own page (%s). Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' ), '' !== $error ? $error : __( 'connection failed', 'ayzeo-geo-seo' ) );
			case 'auth':
				return __( 'The page answered with 401 or 403 (password protection or bot blocking). Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' );
			case 'server_error':
				return __( 'The page answered with a server error. Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' );
			case 'empty':
				return __( 'The page answered with an empty body. Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' );
			case 'not_html':
				return __( 'The URL did not answer with HTML. Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' );
			case 'too_large':
				return __( 'The page is larger than 3 MB, which the audit does not parse. Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' );
			default:
				/* translators: %s: reason code such as http_404 */
				return sprintf( __( 'The page could not be fetched (%s). Head checks were skipped and the content was analysed from the database.', 'ayzeo-geo-seo' ), str_replace( '_', ' ', $reason ) );
		}
	}

	/**
	 * Builds one check item.
	 *
	 * @param string $id          Check id.
	 * @param mixed  $value       Value.
	 * @param mixed  $evidence    Evidence.
	 * @param array  $row         Row (may be empty for site items).
	 * @param bool   $is_platform From the platform analysis.
	 * @param array  $context     post_id, url, row_id.
	 * @return array
	 */
	private function check_item( $id, $value, $evidence, array $row, $is_platform, array $context ) {
		$def      = Catalogue::get( $id );
		$evidence = is_array( $evidence ) ? $evidence : array();
		$status   = self::status_for( $id, $value, $evidence );
		$fix      = null;
		if ( 'fail' === $status || 'warn' === $status ) {
			/**
			 * Filters the fix offered for a failing check. The Fixes module answers
			 * with array( id, label, kind (apply|advice), available, reason ) or null.
			 *
			 * @param array|null $fix      Fix descriptor.
			 * @param string     $check_id Check id.
			 * @param array      $context  post_id, url, row_id.
			 * @param string[]   $fix_ids  Fix ids the catalogue suggests, in priority order.
			 */
			$fix = apply_filters( 'ayzeo_audit_fix_for_check', null, $id, $context, $def['fixes'] );
			if ( ! is_array( $fix ) || empty( $fix['id'] ) ) {
				$fix = null;
			}
		}
		/**
		 * Filters the applied fix shown next to a check, whatever its status, so
		 * it can be reviewed and reverted. Same descriptor shape, or null.
		 *
		 * @param array|null $fix      Fix descriptor.
		 * @param string     $check_id Check id.
		 * @param array      $context  post_id, url, row_id.
		 */
		$applied_fix = apply_filters( 'ayzeo_audit_applied_fix_for_check', null, $id, $context );
		if ( ! is_array( $applied_fix ) || empty( $applied_fix['id'] ) || ( $fix && $fix['id'] === $applied_fix['id'] ) ) {
			$applied_fix = null;
		}
		return array(
			'id'             => $id,
			'label'          => $def['label'],
			'group'          => $def['group'],
			'severity'       => 'fail' === $status ? $def['severity'] : '',
			'severity_label' => 'fail' === $status ? self::severity_label( $def['severity'] ) : '',
			'status'         => $status,
			'value'          => $value,
			'evidence'       => self::evidence_text( $id, $value, $evidence, $row ),
			// Only a finding carries the fix copy: 'info' is a satisfied helper
			// check (sitemap/JSON-LD present, partial meta) and 'na' was not
			// checked, so the "publish a sitemap" advice next to "Found at ..."
			// evidence would contradict itself.
			'recommendation' => in_array( $status, array( 'fail', 'warn' ), true ) ? $def['recommendation'] : '',
			'description'    => in_array( $status, array( 'fail', 'warn' ), true ) ? $def['description'] : '',
			'learn_more'     => in_array( $status, array( 'fail', 'warn' ), true ) && ! empty( $def['learn_more'] ) ? $def['learn_more'] : null,
			'fix'            => $fix,
			'applied_fix'    => $applied_fix,
			'platform'       => (bool) $is_platform,
		);
	}

	/**
	 * pass, fail, warn, info or na.
	 *
	 * @param string $id       Check id.
	 * @param mixed  $value    Value.
	 * @param array  $evidence Evidence.
	 * @return string
	 */
	public static function status_for( $id, $value, array $evidence ) {
		if ( 'security_headers_score' === $id ) {
			return null === $value ? 'na' : 'info';
		}
		if ( 'perf_rating' === $id ) {
			if ( 'good' === $value ) {
				return 'pass';
			}
			if ( 'needs-improvement' === $value ) {
				return 'warn';
			}
			return null === $value || '' === $value ? 'na' : 'fail';
		}
		if ( null === $value ) {
			return 'na';
		}
		if ( 'meta_partial' === $id || 'json_ld_exists' === $id || 'sitemap_exists' === $id ) {
			return $value ? 'info' : 'fail';
		}
		return $value ? 'pass' : 'fail';
	}

	/**
	 * Severity label.
	 *
	 * @param string $severity Key.
	 * @return string
	 */
	public static function severity_label( $severity ) {
		$labels = Catalogue::severities();
		return isset( $labels[ $severity ] ) ? $labels[ $severity ] : '';
	}

	/**
	 * One-line, human evidence for a check.
	 *
	 * @param string $id       Check id.
	 * @param mixed  $value    Value.
	 * @param array  $e        Evidence.
	 * @param array  $row      Row.
	 * @return string
	 */
	public static function evidence_text( $id, $value, array $e, array $row = array() ) {
		if ( isset( $e['skipped'] ) && 'content_only' === $e['skipped'] ) {
			return __( 'Not checked: the page head was not available in content-only mode.', 'ayzeo-geo-seo' );
		}
		if ( isset( $e['error'] ) && is_string( $e['error'] ) && count( $e ) === 1 ) {
			/* translators: %s: error message */
			return sprintf( __( 'Check failed: %s', 'ayzeo-geo-seo' ), $e['error'] );
		}
		switch ( $id ) {
			case 'has_valid_title':
				if ( empty( $e['title'] ) ) {
					return __( 'No title tag found.', 'ayzeo-geo-seo' );
				}
				/* translators: 1: title text, 2: character count */
				return sprintf( __( '"%1$s" (%2$d characters)', 'ayzeo-geo-seo' ), $e['title'], (int) $e['titleLength'] );
			case 'has_valid_meta_attrs':
			case 'meta_partial':
				return self::flags_text(
					array(
						'hasDescription'   => __( 'description', 'ayzeo-geo-seo' ),
						'hasMetaRobots'    => __( 'robots', 'ayzeo-geo-seo' ),
						'hasOGDescription' => __( 'og:description', 'ayzeo-geo-seo' ),
					),
					$e
				);
			case 'has_valid_meta_robots_attrs':
				/* translators: %s: robots meta content */
				return ! empty( $e['robotsContent'] ) ? sprintf( __( 'robots: %s', 'ayzeo-geo-seo' ), $e['robotsContent'] ) : __( 'No robots meta tag.', 'ayzeo-geo-seo' );
			case 'has_valid_og_meta_attrs':
				return ! empty( $e['ogDescription'] ) ? '"' . $e['ogDescription'] . '"' : __( 'No og:description tag.', 'ayzeo-geo-seo' );
			case 'has_valid_meta_lengths':
				$parts = array();
				if ( isset( $e['titleLength'] ) && null !== $e['titleLength'] ) {
					/* translators: %d: characters */
					$parts[] = sprintf( __( 'title %d characters', 'ayzeo-geo-seo' ), (int) $e['titleLength'] ) . ( ! empty( $e['titleTooShort'] ) ? ' (' . __( 'too short', 'ayzeo-geo-seo' ) . ')' : '' ) . ( ! empty( $e['titleTooLong'] ) ? ' (' . __( 'too long', 'ayzeo-geo-seo' ) . ')' : '' );
				}
				if ( isset( $e['descriptionLength'] ) && null !== $e['descriptionLength'] ) {
					/* translators: %d: characters */
					$parts[] = sprintf( __( 'description %d characters', 'ayzeo-geo-seo' ), (int) $e['descriptionLength'] ) . ( ! empty( $e['descriptionTooLong'] ) ? ' (' . __( 'too long', 'ayzeo-geo-seo' ) . ')' : '' );
				}
				return implode( ', ', $parts );
			case 'has_no_duplicate_meta':
				/* translators: 1: title tags, 2: description tags, 3: robots tags */
				return sprintf( __( '%1$d title, %2$d description, %3$d robots tags', 'ayzeo-geo-seo' ), (int) self::num( $e, 'titleCount' ), (int) self::num( $e, 'descriptionCount' ), (int) self::num( $e, 'robotsMetaCount' ) );
			case 'has_valid_canonical':
				if ( empty( $e['exists'] ) ) {
					return __( 'No canonical link found.', 'ayzeo-geo-seo' );
				}
				$state = ! empty( $e['selfReferencing'] ) ? __( 'self-referencing', 'ayzeo-geo-seo' ) : __( 'points elsewhere', 'ayzeo-geo-seo' );
				return (string) $e['href'] . ' (' . $state . ( empty( $e['isAbsolute'] ) ? ', ' . __( 'relative', 'ayzeo-geo-seo' ) : '' ) . ')';
			case 'has_valid_heading_hierarchy':
				$parts = array();
				/* translators: %d: number of H1 headings */
				$parts[] = sprintf( _n( '%d H1', '%d H1s', (int) self::num( $e, 'h1Count' ), 'ayzeo-geo-seo' ), (int) self::num( $e, 'h1Count' ) );
				if ( ! empty( $e['skippedLevels'] ) && is_array( $e['skippedLevels'] ) ) {
					/* translators: %s: comma separated list of skipped heading levels */
					$parts[] = sprintf( __( 'skipped levels: %s', 'ayzeo-geo-seo' ), implode( ', ', array_map( 'strval', array_slice( $e['skippedLevels'], 0, 5 ) ) ) );
				}
				/* translators: %d: number of headings */
				$parts[] = sprintf( _n( '%d heading in total', '%d headings in total', (int) self::num( $e, 'headingCount' ), 'ayzeo-geo-seo' ), (int) self::num( $e, 'headingCount' ) );
				return implode( ', ', $parts );
			case 'has_image_alt_coverage':
				if ( 0 === (int) self::num( $e, 'totalCount' ) ) {
					return __( 'No images on the page.', 'ayzeo-geo-seo' );
				}
				/* translators: 1: percent, 2: images with alt, 3: total images, 4: images without alt attribute */
				return sprintf( __( '%1$d%% coverage: %2$d of %3$d images have an alt attribute, %4$d are missing it', 'ayzeo-geo-seo' ), (int) self::num( $e, 'altCoveragePercent' ), (int) self::num( $e, 'withAltCount' ) + (int) self::num( $e, 'emptyAltCount' ), (int) self::num( $e, 'totalCount' ), (int) self::num( $e, 'missingAltCount' ) );
			case 'has_valid_json_ld':
				if ( empty( $e['exists'] ) ) {
					return __( 'No JSON-LD block found.', 'ayzeo-geo-seo' );
				}
				$types = ! empty( $e['types'] ) && is_array( $e['types'] ) ? implode( ', ', array_slice( $e['types'], 0, 6 ) ) : '';
				/* translators: 1: number of blocks, 2: number of parse errors, 3: list of schema types */
				return sprintf( __( '%1$d blocks, %2$d with errors. Types: %3$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'blockCount' ), (int) self::num( $e, 'errorCount' ), '' !== $types ? $types : __( 'none', 'ayzeo-geo-seo' ) );
			case 'json_ld_exists':
				/* translators: %d: number of JSON-LD blocks */
				return sprintf( _n( '%d block', '%d blocks', (int) self::num( $e, 'blockCount' ), 'ayzeo-geo-seo' ), (int) self::num( $e, 'blockCount' ) );
			case 'has_valid_jsonld_urls':
				if ( (int) self::num( $e, 'mismatchCount' ) > 0 && ! empty( $e['mismatches'] ) ) {
					$urls = array();
					foreach ( array_slice( (array) $e['mismatches'], 0, 3 ) as $mismatch ) {
						$urls[] = is_array( $mismatch ) && isset( $mismatch['url'] ) ? (string) $mismatch['url'] : (string) wp_json_encode( $mismatch );
					}
					/* translators: 1: number of mismatching URLs, 2: examples */
					return sprintf( __( '%1$d URLs point to another host: %2$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'mismatchCount' ), implode( ', ', $urls ) );
				}
				/* translators: %d: number of URLs checked */
				return sprintf( __( '%d URLs checked, all on this host', 'ayzeo-geo-seo' ), (int) self::num( $e, 'urlCount' ) );
			case 'has_complete_product_schema':
				if ( isset( $e['hasProduct'] ) && false === $e['hasProduct'] ) {
					return __( 'No Product schema on this page.', 'ayzeo-geo-seo' );
				}
				$missing = ! empty( $e['missingFields'] ) && is_array( $e['missingFields'] ) ? implode( ', ', $e['missingFields'] ) : '';
				/* translators: 1: percent, 2: missing fields */
				return sprintf( __( '%1$d%% of the key fields present. Missing: %2$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'completenessPercent' ), '' !== $missing ? $missing : __( 'none', 'ayzeo-geo-seo' ) );
			case 'has_og_type_match':
				/* translators: %s: og:type value */
				return sprintf( __( 'og:type is "%s"', 'ayzeo-geo-seo' ), ! empty( $e['ogType'] ) ? $e['ogType'] : __( 'missing', 'ayzeo-geo-seo' ) ) . ( ! empty( $e['primaryIsProduct'] ) ? ', ' . __( 'primary schema is Product', 'ayzeo-geo-seo' ) : '' );
			case 'has_sameas_consistency':
				$missing = ! empty( $e['sameAsMissingFromJsonLd'] ) && is_array( $e['sameAsMissingFromJsonLd'] ) ? implode( ', ', array_slice( $e['sameAsMissingFromJsonLd'], 0, 3 ) ) : '';
				/* translators: 1: social links on the page, 2: sameAs entries, 3: missing profiles */
				return sprintf( __( '%1$d social links on the page, %2$d sameAs entries. Missing: %3$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'socialLinkCount' ), (int) self::num( $e, 'sameAsCount' ), '' !== $missing ? $missing : __( 'none', 'ayzeo-geo-seo' ) );
			case 'has_author_attribution':
				return self::flags_text(
					array(
						'hasPersonSchema'  => __( 'Person schema', 'ayzeo-geo-seo' ),
						'hasAuthorMeta'    => __( 'author meta', 'ayzeo-geo-seo' ),
						'hasVisibleByline' => __( 'visible byline', 'ayzeo-geo-seo' ),
						'hasProfilePage'   => __( 'ProfilePage', 'ayzeo-geo-seo' ),
					),
					$e
				);
			case 'has_content_freshness':
				if ( empty( $e['hasDates'] ) ) {
					return __( 'No published or modified date found on the page.', 'ayzeo-geo-seo' );
				}
				/* translators: 1: modified date, 2: days since */
				return sprintf( __( 'Last modified %1$s (%2$d days ago)', 'ayzeo-geo-seo' ), ! empty( $e['dateModified'] ) ? substr( (string) $e['dateModified'], 0, 10 ) : substr( (string) $e['datePublished'], 0, 10 ), (int) self::num( $e, 'daysSinceModified' ) );
			case 'has_explicit_ai_bot_policy':
				/* translators: 1: bots with explicit rules, 2: bots covered by wildcard only, 3: bots not addressed */
				return sprintf( __( '%1$d bots with their own rules, %2$d covered by the wildcard only, %3$d not addressed', 'ayzeo-geo-seo' ), (int) self::num( $e, 'explicitCount' ), (int) self::num( $e, 'wildcardOnlyCount' ), (int) self::num( $e, 'notAddressedCount' ) );
			case 'has_no_mixed_content':
				if ( empty( $e['hasMixedContent'] ) ) {
					return __( 'No http:// resources on the page.', 'ayzeo-geo-seo' );
				}
				$urls = ! empty( $e['mixedUrls'] ) && is_array( $e['mixedUrls'] ) ? implode( ', ', array_slice( array_map( 'strval', $e['mixedUrls'] ), 0, 3 ) ) : '';
				/* translators: 1: number of http resources, 2: examples */
				return sprintf( __( '%1$d http:// resources: %2$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'count' ), $urls );
			case 'has_no_render_blocking':
				/* translators: 1: blocking scripts, 2: blocking stylesheets */
				return sprintf( __( '%1$d blocking scripts, %2$d blocking stylesheets in the head', 'ayzeo-geo-seo' ), (int) self::num( $e, 'blockingScripts' ), (int) self::num( $e, 'blockingStylesheets' ) );
			case 'robots_allows_search_engines':
				if ( isset( $e['exists'] ) && false === $e['exists'] ) {
					return __( 'No robots.txt: everything is allowed.', 'ayzeo-geo-seo' );
				}
				$blocked = ! empty( $e['blockedBots'] ) && is_array( $e['blockedBots'] ) ? implode( ', ', $e['blockedBots'] ) : '';
				/* translators: %s: blocked bots */
				return '' !== $blocked ? sprintf( __( 'Blocked: %s', 'ayzeo-geo-seo' ), $blocked ) : __( 'Googlebot and Bingbot may fetch the site.', 'ayzeo-geo-seo' );
			case 'robots_allows_ai_crawlers':
				$blocked = ! empty( $e['blockedBots'] ) && is_array( $e['blockedBots'] ) ? implode( ', ', $e['blockedBots'] ) : '';
				/* translators: 1: number of major AI bots blocked, 2: bot names */
				return '' !== $blocked ? sprintf( __( '%1$d major AI bots blocked: %2$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'majorBlocked' ), $blocked ) : __( 'No AI crawler is blocked.', 'ayzeo-geo-seo' );
			case 'sitemap_exists':
				// Presence only: where it was found. Validity is its own row.
				if ( empty( $e['exists'] ) ) {
					return __( 'No sitemap answered at the usual locations.', 'ayzeo-geo-seo' );
				}
				/* translators: %s: sitemap URL */
				return sprintf( __( 'Found at %s', 'ayzeo-geo-seo' ), (string) $e['source'] );
			case 'has_valid_sitemap':
				// Validity only: shape, size and freshness of what was found.
				if ( empty( $e['exists'] ) ) {
					return __( 'No sitemap to validate.', 'ayzeo-geo-seo' );
				}
				$parts   = array();
				$parts[] = ! empty( $e['isSitemapIndex'] ) ? __( 'sitemap index', 'ayzeo-geo-seo' ) : __( 'URL set', 'ayzeo-geo-seo' );
				/* translators: %d: number of URLs */
				$parts[] = sprintf( _n( '%d URL', '%d URLs', (int) self::num( $e, 'urlCount' ), 'ayzeo-geo-seo' ), (int) self::num( $e, 'urlCount' ) );
				$parts[] = ! empty( $e['isFresh'] ) || ! empty( $e['indexIsFresh'] ) ? __( 'recent lastmod', 'ayzeo-geo-seo' ) : ( ! empty( $e['hasLastmod'] ) ? __( 'lastmod older than 180 days', 'ayzeo-geo-seo' ) : __( 'no lastmod', 'ayzeo-geo-seo' ) );
				return implode( ', ', $parts );
			case 'sitemap_declared_in_robots':
				/* translators: %d: number of Sitemap lines in robots.txt */
				return sprintf( _n( '%d Sitemap line in robots.txt', '%d Sitemap lines in robots.txt', (int) self::num( $e, 'declaredCount' ), 'ayzeo-geo-seo' ), (int) self::num( $e, 'declaredCount' ) );
			case 'https_enforced':
				if ( ! empty( $e['error'] ) ) {
					/* translators: %s: error */
					return sprintf( __( 'http:// request failed: %s', 'ayzeo-geo-seo' ), $e['error'] );
				}
				/* translators: 1: HTTP status, 2: redirect target */
				return sprintf( __( 'HTTP %1$s, redirects to %2$s', 'ayzeo-geo-seo' ), (string) self::num( $e, 'statusCode' ), ! empty( $e['redirectUrl'] ) ? $e['redirectUrl'] : __( 'nowhere', 'ayzeo-geo-seo' ) );
			case 'has_security_headers':
			case 'security_headers_score':
				$missing = ! empty( $e['missing'] ) && is_array( $e['missing'] ) ? implode( ', ', $e['missing'] ) : '';
				/* translators: 1: headers present, 2: headers total, 3: missing headers */
				return sprintf( __( '%1$d of %2$d present. Missing: %3$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'score' ), (int) self::num( $e, 'maxScore' ), '' !== $missing ? $missing : __( 'none', 'ayzeo-geo-seo' ) );
			case 'has_clean_redirects':
				/* translators: 1: longest chain, 2: allowed hops, 3: canonical URL */
				return sprintf( __( 'Longest chain %1$d hops (max %2$d). Final URL: %3$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'maxHops' ), (int) self::num( $e, 'maxRedirectHops' ), ! empty( $e['canonical'] ) ? $e['canonical'] : __( 'unknown', 'ayzeo-geo-seo' ) );
			case 'has_no_broken_links':
				$broken = array();
				if ( ! empty( $e['broken'] ) && is_array( $e['broken'] ) ) {
					foreach ( array_slice( $e['broken'], 0, 3 ) as $item ) {
						$broken[] = is_array( $item ) && isset( $item['url'] ) ? $item['url'] . ' (' . ( isset( $item['status'] ) ? (int) $item['status'] : 0 ) . ')' : '';
					}
				}
				/* translators: 1: links checked, 2: broken links, 3: examples */
				return sprintf( __( '%1$d links checked, %2$d broken. %3$s', 'ayzeo-geo-seo' ), (int) self::num( $e, 'checked' ), (int) self::num( $e, 'brokenCount' ), implode( ', ', array_filter( $broken ) ) );
			case 'has_ai_llmstxt':
			case 'ai_files':
				if ( ! empty( $e['exists'] ) ) {
					/* translators: %d: characters */
					return sprintf( __( 'llms.txt found, %d characters', 'ayzeo-geo-seo' ), (int) self::num( $e, 'length' ) );
				}
				/* translators: %s: reason */
				return sprintf( __( 'No llms.txt (%s)', 'ayzeo-geo-seo' ), ! empty( $e['reason'] ) ? $e['reason'] : __( 'not found', 'ayzeo-geo-seo' ) );
			case 'has_ai_instructions_page':
				// Deliberate exception to the "every user-facing string is translatable" rule: the reason
				// ('HTTP 404', 'marked noindex', ...) is the platform's own untranslated string, shown verbatim
				// inside the translated sentence so the plugin report and the platform report read the same
				// (AYZEO-1144 acceptance), exactly like the has_ai_llmstxt reason above.
				$reason = ! empty( $e['details'] ) && is_string( $e['details'] ) ? $e['details'] : '';
				if ( true === $value ) {
					/* translators: %s: URL of the AI instructions page */
					return sprintf( __( 'Found at %s', 'ayzeo-geo-seo' ), ! empty( $e['finalUrl'] ) ? (string) $e['finalUrl'] : ( isset( $e['candidateUrl'] ) ? (string) $e['candidateUrl'] : '' ) );
				}
				if ( null === $value ) {
					/* translators: %s: reason the probe could not be measured */
					return '' !== $reason ? sprintf( __( 'Could not be checked (%s)', 'ayzeo-geo-seo' ), $reason ) : __( 'Could not be checked.', 'ayzeo-geo-seo' );
				}
				/* translators: %s: reason */
				return sprintf( __( 'No AI instructions page (%s)', 'ayzeo-geo-seo' ), '' !== $reason ? $reason : __( 'not found', 'ayzeo-geo-seo' ) );
			case 'perf_rating':
				return is_string( $value ) && '' !== $value ? $value : '';
			default:
				return self::generic_text( $e );
		}
	}

	/**
	 * "present: a, b; missing: c" from boolean flags.
	 *
	 * @param array $labels key => label.
	 * @param array $e      Evidence.
	 * @return string
	 */
	private static function flags_text( array $labels, array $e ) {
		$present = array();
		$missing = array();
		foreach ( $labels as $key => $label ) {
			if ( ! empty( $e[ $key ] ) ) {
				$present[] = $label;
			} else {
				$missing[] = $label;
			}
		}
		$parts = array();
		if ( ! empty( $present ) ) {
			/* translators: %s: list */
			$parts[] = sprintf( __( 'Present: %s', 'ayzeo-geo-seo' ), implode( ', ', $present ) );
		}
		if ( ! empty( $missing ) ) {
			/* translators: %s: list */
			$parts[] = sprintf( __( 'Missing: %s', 'ayzeo-geo-seo' ), implode( ', ', $missing ) );
		}
		return implode( '. ', $parts );
	}

	/**
	 * Numeric evidence value.
	 *
	 * @param array  $e   Evidence.
	 * @param string $key Key.
	 * @return int|string
	 */
	private static function num( array $e, $key ) {
		return isset( $e[ $key ] ) && is_scalar( $e[ $key ] ) ? $e[ $key ] : 0;
	}

	/**
	 * Fallback: scalar evidence as "key: value" pairs.
	 *
	 * @param array $e Evidence.
	 * @return string
	 */
	private static function generic_text( array $e ) {
		$parts = array();
		foreach ( $e as $key => $value ) {
			if ( is_bool( $value ) ) {
				$parts[] = $key . ': ' . ( $value ? 'yes' : 'no' );
			} elseif ( is_scalar( $value ) && '' !== (string) $value ) {
				$parts[] = $key . ': ' . mb_substr( (string) $value, 0, 80 );
			}
			if ( count( $parts ) >= 5 ) {
				break;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Check ids in catalogue order: known ids first in catalogue order, then unknown ones.
	 *
	 * @param string[] $ids       Row check ids.
	 * @param string[] $extra_ids Platform check ids.
	 * @return string[]
	 */
	private static function ordered_ids( array $ids, array $extra_ids ) {
		$present = array_fill_keys( array_merge( $ids, $extra_ids ), true );
		$ordered = array();
		foreach ( Catalogue::ids() as $id ) {
			if ( isset( $present[ $id ] ) ) {
				$ordered[] = $id;
				unset( $present[ $id ] );
			}
		}
		return array_merge( $ordered, array_keys( $present ) );
	}
}
