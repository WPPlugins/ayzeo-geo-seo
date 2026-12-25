<?php
/**
 * Check catalogue: labels, groups, severities, recommendations and fix ids.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Audit;

use Ayzeo\WP\Modules\Audit\Engine\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every check id the engine or the platform can produce, with the copy the
 * plugin shows for it. Labels follow the platform's CHECK_GROUPS
 * (utils/previewViewModel.js), recommendation titles follow
 * analyzerService.generateDetailedRecommendations, severities follow the
 * analysis-details view (Critical / Important; "minor" for informational and
 * partial-credit checks that carry no severity badge on the platform).
 *
 * Every method that returns copy translates lazily; never call them from
 * Module::register().
 */
final class Catalogue {

	const GROUP_SEO        = 'seo';
	const GROUP_STRUCTURED = 'structured';
	const GROUP_AI         = 'ai';
	const GROUP_TECHNICAL  = 'technical';

	/**
	 * Platform help article of the AI instructions page check (config/analysisChecks.js learnMore).
	 */
	const AI_INSTRUCTIONS_HELP_URL = 'https://ayzeo.com/help/seo-concepts/ai-instructions-page';

	const SEVERITY_CRITICAL  = 'critical';
	const SEVERITY_IMPORTANT = 'important';
	const SEVERITY_MINOR     = 'minor';

	/**
	 * Check ids that the platform computes and the local engine never does.
	 */
	const PLATFORM_ONLY = array(
		'has_ai_links',
		'valuable_unique_content',
		'seo_optimized',
		'search_enginge_relevance',
		'llm_chatbot_relevant',
		'is_llmstxt_valid',
		'perf_rating',
	);

	/**
	 * Check ids evaluated once per run for the whole site.
	 */
	const SITE_CHECKS = array(
		'robots_allows_search_engines',
		'robots_allows_ai_crawlers',
		'has_explicit_ai_bot_policy',
		'sitemap_exists',
		'has_valid_sitemap',
		'sitemap_declared_in_robots',
		'https_enforced',
		'has_security_headers',
		'security_headers_score',
		'has_clean_redirects',
		'has_no_broken_links',
		'has_ai_llmstxt',
		'ai_files',
		'has_ai_instructions_page',
	);

	/**
	 * Cached definitions for the request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Group order and labels.
	 *
	 * @return array key => label
	 */
	public static function groups() {
		return array(
			self::GROUP_SEO        => __( 'SEO basics', 'ayzeo-geo-seo' ),
			self::GROUP_STRUCTURED => __( 'Structured data', 'ayzeo-geo-seo' ),
			self::GROUP_AI         => __( 'AI readiness', 'ayzeo-geo-seo' ),
			self::GROUP_TECHNICAL  => __( 'Technical', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * Severity labels.
	 *
	 * @return array key => label
	 */
	public static function severities() {
		return array(
			self::SEVERITY_CRITICAL  => __( 'Critical', 'ayzeo-geo-seo' ),
			self::SEVERITY_IMPORTANT => __( 'Important', 'ayzeo-geo-seo' ),
			self::SEVERITY_MINOR     => __( 'Minor', 'ayzeo-geo-seo' ),
		);
	}

	/**
	 * All definitions keyed by check id.
	 *
	 * @return array id => array( label, group, severity, recommendation, description, fixes, site, platform_only, learn_more )
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$d = array();

		// ── SEO basics ──
		$d['has_valid_title']              = self::def( __( 'Valid Title', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_CRITICAL, __( 'Optimize Title Tag', 'ayzeo-geo-seo' ), __( 'Give the page a title tag of 30 to 60 characters that names the topic and your brand.', 'ayzeo-geo-seo' ), array( 'apply_suggested_meta', 'title_advice' ) );
		$d['has_valid_meta_attrs']         = self::def( __( 'Valid Meta Attributes', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_CRITICAL, __( 'Improve Meta Attributes', 'ayzeo-geo-seo' ), __( 'Add a meta description, a robots meta tag and an og:description so search engines and AI assistants get a summary they can quote.', 'ayzeo-geo-seo' ), array( 'apply_suggested_meta', 'meta_description_fallback', 'open_graph_fallback' ) );
		$d['meta_partial']                 = self::def( __( 'Partial Meta Tags', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_MINOR, __( 'Complete the Meta Tags', 'ayzeo-geo-seo' ), __( 'Some of description, robots and og:description are present. The score gives partial credit until all three exist.', 'ayzeo-geo-seo' ), array( 'apply_suggested_meta', 'meta_description_fallback', 'open_graph_fallback' ) );
		$d['has_valid_meta_robots_attrs']  = self::def( __( 'Valid Meta Robots Attributes', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Add Robots Meta Directives', 'ayzeo-geo-seo' ), __( 'Add a robots meta tag (for example index, follow) so crawlers get an explicit instruction for this page.', 'ayzeo-geo-seo' ), array( 'robots_meta_advice' ) );
		$d['has_valid_og_meta_attrs']      = self::def( __( 'Valid Open Graph Attributes', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Add Open Graph Tags', 'ayzeo-geo-seo' ), __( 'Add og:title, og:description, og:type, og:url and og:image so shares and AI previews show the right text and image.', 'ayzeo-geo-seo' ), array( 'open_graph_fallback' ) );
		$d['has_valid_meta_lengths']       = self::def( __( 'Valid Meta Lengths', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Optimize Meta Tag Lengths', 'ayzeo-geo-seo' ), __( 'Keep the title between 30 and 60 characters and the meta description under 160 characters so neither is truncated in results.', 'ayzeo-geo-seo' ), array( 'apply_suggested_meta', 'lengths_advice' ) );
		$d['has_no_duplicate_meta']        = self::def( __( 'No Duplicate Meta', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Remove Duplicate Meta Tags', 'ayzeo-geo-seo' ), __( 'The page has more than one title, description or robots tag. Usually two plugins or the theme and a plugin both print them; keep one source.', 'ayzeo-geo-seo' ), array( 'duplicate_meta_advice' ) );
		$d['has_valid_canonical']          = self::def( __( 'Valid Canonical', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Fix Canonical Tag', 'ayzeo-geo-seo' ), __( 'Every page needs an absolute, self-referencing canonical link. WordPress prints one unless a theme or plugin removed it.', 'ayzeo-geo-seo' ), array( 'canonical_advice' ) );
		$d['has_valid_heading_hierarchy']  = self::def( __( 'Valid Heading Hierarchy', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Fix Heading Hierarchy', 'ayzeo-geo-seo' ), __( 'Use exactly one H1 and do not skip heading levels (H2 before H3). Headings are the outline AI models use to read the page.', 'ayzeo-geo-seo' ), array( 'headings_advice' ) );
		$d['has_image_alt_coverage']       = self::def( __( 'Image Alt Coverage', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Add Image Alt Text', 'ayzeo-geo-seo' ), __( 'At least 80 percent of the images need an alt attribute. Describe non-decorative images and use an empty alt for decorative ones.', 'ayzeo-geo-seo' ), array( 'alt_text_helper' ) );
		$d['robots_allows_search_engines'] = self::def( __( 'Search Engine Access', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_CRITICAL, __( 'Allow Search Engines in robots.txt', 'ayzeo-geo-seo' ), __( 'robots.txt blocks Googlebot or Bingbot from the site root. Check Settings, Reading, and any custom robots.txt rules.', 'ayzeo-geo-seo' ), array( 'search_engines_advice' ), true );
		$d['sitemap_exists']               = self::def( __( 'Sitemap Present', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_MINOR, __( 'Publish an XML Sitemap', 'ayzeo-geo-seo' ), __( 'No sitemap answered at the usual locations. WordPress ships one at /wp-sitemap.xml unless a plugin disabled it.', 'ayzeo-geo-seo' ), array( 'sitemap_advice' ), true );
		$d['has_valid_sitemap']            = self::def( __( 'Valid XML Sitemap', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Add or Improve XML Sitemap', 'ayzeo-geo-seo' ), __( 'The sitemap must be valid XML with URL entries and lastmod dates from the last 180 days.', 'ayzeo-geo-seo' ), array( 'sitemap_advice' ), true );
		$d['sitemap_declared_in_robots']   = self::def( __( 'Sitemap in robots.txt', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Declare the Sitemap in robots.txt', 'ayzeo-geo-seo' ), __( 'Add a Sitemap: line with the sitemap URL to robots.txt so every crawler finds it without guessing.', 'ayzeo-geo-seo' ), array( 'sitemap_advice' ), true );
		$d['seo_optimized']                = self::def( __( 'SEO Optimized', 'ayzeo-geo-seo' ), self::GROUP_SEO, self::SEVERITY_IMPORTANT, __( 'Enhance SEO Optimization', 'ayzeo-geo-seo' ), __( 'Ayzeo rated the page as not optimised for search. Work the target keyword into title, headings and the first paragraph.', 'ayzeo-geo-seo' ), array(), false, true );

		// ── Structured data ──
		$d['has_valid_json_ld']           = self::def( __( 'Valid JSON-LD', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_CRITICAL, __( 'Implement Structured Data (JSON-LD)', 'ayzeo-geo-seo' ), __( 'Add JSON-LD with @context and @type (Organization, WebSite, Article or Product) so machines understand what the page is about.', 'ayzeo-geo-seo' ), array( 'apply_suggested_jsonld', 'structured_data_fallback' ) );
		$d['json_ld_exists']              = self::def( __( 'JSON-LD Present', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_MINOR, __( 'Add a JSON-LD Block', 'ayzeo-geo-seo' ), __( 'No JSON-LD block was found on the page.', 'ayzeo-geo-seo' ), array( 'apply_suggested_jsonld', 'structured_data_fallback' ) );
		$d['has_valid_jsonld_urls']       = self::def( __( 'Valid JSON-LD URLs', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_IMPORTANT, __( 'Fix JSON-LD URL Domains', 'ayzeo-geo-seo' ), __( 'URLs inside the structured data point to another host. Common causes are staging URLs, a migration or a missing TLD.', 'ayzeo-geo-seo' ), array( 'jsonld_urls_advice' ) );
		$d['has_complete_product_schema'] = self::def( __( 'Complete Product Schema', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_IMPORTANT, __( 'Complete the Product Schema', 'ayzeo-geo-seo' ), __( 'Product markup should carry sku, gtin or mpn, description, category, brand, images, aggregateRating and review.', 'ayzeo-geo-seo' ), array( 'product_schema_advice' ) );
		$d['has_og_type_match']           = self::def( __( 'OG Type Match', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_IMPORTANT, __( 'Fix og:type Mismatch', 'ayzeo-geo-seo' ), __( 'The page has Product structured data but og:type is not "product". Align the Open Graph type with the schema.', 'ayzeo-geo-seo' ), array( 'og_type_advice' ) );
		$d['has_sameas_consistency']      = self::def( __( 'sameAs Consistency', 'ayzeo-geo-seo' ), self::GROUP_STRUCTURED, self::SEVERITY_IMPORTANT, __( 'Sync Social Links with sameAs', 'ayzeo-geo-seo' ), __( 'Social profiles linked on the page are missing from the sameAs property of your Organization or Person JSON-LD.', 'ayzeo-geo-seo' ), array( 'sameas_advice' ) );

		// ── AI readiness ──
		$d['robots_allows_ai_crawlers']  = self::def( __( 'AI Crawler Access', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_CRITICAL, __( 'Allow AI Crawlers in robots.txt', 'ayzeo-geo-seo' ), __( 'Two or more of GPTBot, ClaudeBot, Google-Extended and PerplexityBot are blocked. Blocked crawlers cannot cite your pages.', 'ayzeo-geo-seo' ), array( 'ai_crawlers_advice' ), true );
		$d['has_explicit_ai_bot_policy'] = self::def( __( 'Explicit AI Bot Policy', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Add Explicit AI Bot Declarations', 'ayzeo-geo-seo' ), __( 'Give at least three of the key AI bots their own User-agent block in robots.txt. A crawler with its own block reads only that block and ignores your wildcard rules. Without one it follows the wildcard rules, including Disallow lines written for search engines such as /cart/ or /search, and you cannot tune its access separately. A named block states your intent and stays in place when somebody edits the wildcard rules.', 'ayzeo-geo-seo' ), array( 'ai_crawlers_advice' ), true );
		$d['has_ai_llmstxt']             = self::def( __( 'llms.txt Present', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Publish an llms.txt', 'ayzeo-geo-seo' ), __( 'Serve a plain-text llms.txt at the site root that summarises what the site offers and links the most useful pages.', 'ayzeo-geo-seo' ), array( 'apply_llms_txt', 'llms_txt_advice' ), true );
		$d['ai_files']                   = self::def( __( 'AI Files Present', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Add AI Support Files', 'ayzeo-geo-seo' ), __( 'Create a valid llms.txt and address AI crawlers in robots.txt so assistants know how to read the site.', 'ayzeo-geo-seo' ), array( 'apply_llms_txt', 'llms_txt_advice' ), true );
		$d['is_llmstxt_valid']           = self::def( __( 'llms.txt Valid', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Improve the llms.txt', 'ayzeo-geo-seo' ), __( 'Ayzeo found the llms.txt but it does not follow the format: a title line, a short summary and grouped links with descriptions.', 'ayzeo-geo-seo' ), array( 'apply_llms_txt' ), true, true );
		$d['has_ai_instructions_page']   = self::def(
			__( 'AI Instructions Page', 'ayzeo-geo-seo' ),
			self::GROUP_AI,
			self::SEVERITY_IMPORTANT,
			__( 'Publish an AI Instructions Page', 'ayzeo-geo-seo' ),
			__( 'No public page states the brand facts an AI assistant needs: what the company does, who it is for, what it costs, and how to describe it. Publish one at /ai-instructions in short declarative sentences, keep it indexable, add it to the sitemap and link it from the footer and from llms.txt.', 'ayzeo-geo-seo' ),
			array( 'ai_instructions_advice' ),
			true,
			false,
			array(
				'label' => __( 'AI instructions pages explained', 'ayzeo-geo-seo' ),
				'url'   => self::AI_INSTRUCTIONS_HELP_URL,
			)
		);
		$d['has_ai_links']               = self::def( __( 'GEO Content Links', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_CRITICAL, __( 'Add AI Citation Content', 'ayzeo-geo-seo' ), __( 'Ayzeo found no content written for AI citation. Create an answer-first page for the questions your customers ask.', 'ayzeo-geo-seo' ), array(), false, true );
		$d['has_author_attribution']     = self::def( __( 'Author Attribution', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Add Author Attribution', 'ayzeo-geo-seo' ), __( 'Add a visible byline and Person schema with the author so AI systems can judge who stands behind the content.', 'ayzeo-geo-seo' ), array( 'structured_data_fallback', 'author_advice' ) );
		$d['has_content_freshness']      = self::def( __( 'Content Freshness', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Update Content Dates', 'ayzeo-geo-seo' ), __( 'The page carries no modified date from the last 180 days. Update the content and expose dateModified in JSON-LD or a time element.', 'ayzeo-geo-seo' ), array( 'structured_data_fallback', 'freshness_advice' ) );
		$d['valuable_unique_content']    = self::def( __( 'Valuable Unique Content', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Improve Content Value and Uniqueness', 'ayzeo-geo-seo' ), __( 'Ayzeo rated the content as thin or generic. Answer specific questions with your own data and expertise.', 'ayzeo-geo-seo' ), array(), false, true );
		$d['search_enginge_relevance']   = self::def( __( 'Search Engine Relevance', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Improve Search Engine Relevance', 'ayzeo-geo-seo' ), __( 'Ayzeo rated the page as weakly relevant to its topic. Build topic clusters and use a clear heading structure.', 'ayzeo-geo-seo' ), array(), false, true );
		$d['llm_chatbot_relevant']       = self::def( __( 'LLM Chatbot Relevant', 'ayzeo-geo-seo' ), self::GROUP_AI, self::SEVERITY_IMPORTANT, __( 'Enhance LLM and Chatbot Accessibility', 'ayzeo-geo-seo' ), __( 'Ayzeo rated the page as hard for AI assistants to use. Structure the content with clear sections and factual statements.', 'ayzeo-geo-seo' ), array(), false, true );

		// ── Technical ──
		$d['https_enforced']         = self::def( __( 'HTTPS Enforcement', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_CRITICAL, __( 'Redirect HTTP to HTTPS', 'ayzeo-geo-seo' ), __( 'Requests to http:// must redirect to https://. Set the WordPress address to https and add the redirect at the host or in .htaccess.', 'ayzeo-geo-seo' ), array( 'https_advice' ), true );
		$d['has_security_headers']   = self::def( __( 'Security Headers', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_IMPORTANT, __( 'Add Security Headers', 'ayzeo-geo-seo' ), __( 'Send at least four of Strict-Transport-Security, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy and Content-Security-Policy.', 'ayzeo-geo-seo' ), array( 'security_headers_advice' ), true );
		$d['security_headers_score'] = self::def( __( 'Security Headers Count', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_MINOR, __( 'Add Security Headers', 'ayzeo-geo-seo' ), __( 'Number of recommended security headers found on the home response.', 'ayzeo-geo-seo' ), array( 'security_headers_advice' ), true );
		$d['has_no_mixed_content']   = self::def( __( 'No Mixed Content', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_IMPORTANT, __( 'Remove Mixed Content', 'ayzeo-geo-seo' ), __( 'An https page loads scripts, styles or images over http://. Browsers block or warn about them; replace the URLs with https.', 'ayzeo-geo-seo' ), array( 'mixed_content_advice' ) );
		$d['has_clean_redirects']    = self::def( __( 'Redirect Chains', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_IMPORTANT, __( 'Shorten Redirect Chains', 'ayzeo-geo-seo' ), __( 'One of the http, https, www or non-www variants needs more than two hops to reach the final URL. Redirect every variant directly.', 'ayzeo-geo-seo' ), array( 'redirects_advice' ), true );
		$d['has_no_broken_links']    = self::def( __( 'Internal Links', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_IMPORTANT, __( 'Fix Broken Internal Links', 'ayzeo-geo-seo' ), __( 'Internal links answer with an error. Update or remove them so crawlers and readers do not hit dead ends.', 'ayzeo-geo-seo' ), array( 'broken_links_advice' ), true );
		$d['has_no_render_blocking'] = self::def( __( 'No Render-Blocking Resources', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_MINOR, __( 'Defer Render-Blocking Resources', 'ayzeo-geo-seo' ), __( 'Scripts or stylesheets in the head block rendering. Add defer or async to scripts and load non-critical CSS later.', 'ayzeo-geo-seo' ), array( 'render_blocking_advice' ) );
		$d['perf_rating']            = self::def( __( 'Core Web Vitals', 'ayzeo-geo-seo' ), self::GROUP_TECHNICAL, self::SEVERITY_MINOR, __( 'Improve Core Web Vitals', 'ayzeo-geo-seo' ), __( 'Ayzeo measured LCP, CLS and TBT in a real browser. Optimise images, fonts and scripts on the slowest pages.', 'ayzeo-geo-seo' ), array(), false, true );

		self::$cache = $d;
		return $d;
	}

	/**
	 * Definition of one check, or a generic fallback for unknown ids.
	 *
	 * @param string $id Check id.
	 * @return array
	 */
	public static function get( $id ) {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			return $all[ $id ];
		}
		return self::def( ucwords( str_replace( '_', ' ', (string) $id ) ), self::GROUP_TECHNICAL, self::SEVERITY_MINOR, '', '', array() );
	}

	/**
	 * Whether a check id is known.
	 *
	 * @param string $id Check id.
	 * @return bool
	 */
	public static function has( $id ) {
		$all = self::all();
		return isset( $all[ $id ] );
	}

	/**
	 * All known ids.
	 *
	 * @return string[]
	 */
	public static function ids() {
		return array_keys( self::all() );
	}

	/**
	 * Label of a check.
	 *
	 * @param string $id Check id.
	 * @return string
	 */
	public static function label( $id ) {
		$def = self::get( $id );
		return $def['label'];
	}

	/**
	 * Severity key of a check.
	 *
	 * @param string $id Check id.
	 * @return string
	 */
	public static function severity( $id ) {
		$def = self::get( $id );
		return $def['severity'];
	}

	/**
	 * Group key of a check.
	 *
	 * @param string $id Check id.
	 * @return string
	 */
	public static function group( $id ) {
		$def = self::get( $id );
		return $def['group'];
	}

	/**
	 * Whether the check is evaluated once per site.
	 *
	 * @param string $id Check id.
	 * @return bool
	 */
	public static function is_site_check( $id ) {
		return in_array( (string) $id, self::SITE_CHECKS, true );
	}

	/**
	 * Whether only the platform computes the check.
	 *
	 * @param string $id Check id.
	 * @return bool
	 */
	public static function is_platform_only( $id ) {
		return in_array( (string) $id, self::PLATFORM_ONLY, true );
	}

	/**
	 * Check ids the rules file lists in its check groups (platform catalogue).
	 *
	 * @return string[]
	 */
	public static function rule_ids() {
		$ids = array();
		foreach ( Rules::load()->checkGroups() as $group ) {
			if ( isset( $group['fields'] ) && is_array( $group['fields'] ) ) {
				foreach ( $group['fields'] as $field ) {
					$ids[] = (string) $field;
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Partial-credit flags and the check they belong to. A partial flag is
	 * false exactly when its parent fails completely, so it is not counted as
	 * a second issue.
	 */
	const PARTIAL_OF = array(
		'meta_partial'   => 'has_valid_meta_attrs',
		'json_ld_exists' => 'has_valid_json_ld',
		'sitemap_exists' => 'has_valid_sitemap',
	);

	/**
	 * Ids of the failing checks among $ids, without partial flags whose parent
	 * already fails.
	 *
	 * @param array         $checks id => value.
	 * @param string[]|null $ids    Ids to consider, default every key of $checks.
	 * @return string[]
	 */
	public static function failing_ids( array $checks, $ids = null ) {
		$ids = is_array( $ids ) ? $ids : array_keys( $checks );
		$out = array();
		foreach ( $ids as $id ) {
			if ( ! array_key_exists( $id, $checks ) || false !== $checks[ $id ] ) {
				continue;
			}
			if ( isset( self::PARTIAL_OF[ $id ] ) && array_key_exists( self::PARTIAL_OF[ $id ], $checks ) && false === $checks[ self::PARTIAL_OF[ $id ] ] ) {
				continue;
			}
			$out[] = $id;
		}
		return $out;
	}

	/**
	 * Counts failing checks by severity.
	 *
	 * @param array $issues_by_check id => count.
	 * @return array critical, important, minor (ints)
	 */
	public static function severity_counts( array $issues_by_check ) {
		$out = array(
			self::SEVERITY_CRITICAL  => 0,
			self::SEVERITY_IMPORTANT => 0,
			self::SEVERITY_MINOR     => 0,
		);
		foreach ( $issues_by_check as $id => $count ) {
			$severity          = self::severity( $id );
			$out[ $severity ] += (int) $count;
		}
		return $out;
	}

	/**
	 * Builds a definition array.
	 *
	 * @param string   $label          Label.
	 * @param string   $group          Group key.
	 * @param string   $severity       Severity key.
	 * @param string   $recommendation Recommendation title (platform wording).
	 * @param string   $description    One-sentence recommendation body.
	 * @param string[] $fixes          Fix ids in priority order.
	 * @param bool     $site           Site-level check.
	 * @param bool     $platform_only  Only the platform computes it.
	 * @param array    $learn_more     Optional array( label, url ) of the platform help article.
	 * @return array
	 */
	private static function def( $label, $group, $severity, $recommendation, $description, array $fixes, $site = false, $platform_only = false, $learn_more = null ) {
		return array(
			'label'          => $label,
			'group'          => $group,
			'severity'       => $severity,
			'recommendation' => $recommendation,
			'description'    => $description,
			'fixes'          => $fixes,
			'site'           => (bool) $site,
			'platform_only'  => (bool) $platform_only,
			'learn_more'     => is_array( $learn_more ) && ! empty( $learn_more['url'] ) && ! empty( $learn_more['label'] ) ? $learn_more : null,
		);
	}
}
