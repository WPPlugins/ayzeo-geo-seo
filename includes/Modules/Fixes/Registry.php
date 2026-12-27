<?php
/**
 * Fix registry.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

use Ayzeo\WP\Admin\Menu;
use Ayzeo\WP\Modules\Audit\Catalogue;
use Ayzeo\WP\Modules\Audit\PlatformResults;
use Ayzeo\WP\Modules\Fixes\Connected\ApplyLlmsTxt;
use Ayzeo\WP\Modules\Fixes\Connected\ApplySuggestedJsonLd;
use Ayzeo\WP\Modules\Fixes\Connected\ApplySuggestedMeta;
use Ayzeo\WP\Modules\Fixes\Local\Advice;
use Ayzeo\WP\Modules\Fixes\Local\AltTextHelper;
use Ayzeo\WP\Modules\Fixes\Local\CanonicalAdvice;
use Ayzeo\WP\Modules\Fixes\Local\MetaDescriptionFallback;
use Ayzeo\WP\Modules\Fixes\Local\OpenGraphFallback;
use Ayzeo\WP\Modules\Fixes\Local\StructuredDataFallback;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds every fix once and resolves the fix for a failing check: the first
 * available fix among the ids the Catalogue prefers, else the first available
 * fix that applies to the check in registry order (connected fixes first,
 * local fixes, then advice).
 */
final class Registry {

	/**
	 * Fixes keyed by id.
	 *
	 * @var Fix[]|null
	 */
	private $fixes = null;

	/**
	 * Log.
	 *
	 * @var Log
	 */
	private $log;

	/**
	 * Platform reader.
	 *
	 * @var PlatformResults
	 */
	private $platform;

	/**
	 * Constructor.
	 *
	 * @param Log             $log      Log.
	 * @param PlatformResults $platform Platform reader.
	 */
	public function __construct( Log $log, PlatformResults $platform ) {
		$this->log      = $log;
		$this->platform = $platform;
	}

	/**
	 * All fixes keyed by id.
	 *
	 * @return Fix[]
	 */
	public function all() {
		if ( null !== $this->fixes ) {
			return $this->fixes;
		}
		$list = array(
			new ApplySuggestedMeta( $this->log, $this->platform ),
			new ApplySuggestedJsonLd( $this->log, $this->platform ),
			new ApplyLlmsTxt( $this->log, $this->platform ),
			new StructuredDataFallback( $this->log ),
			new MetaDescriptionFallback( $this->log ),
			new OpenGraphFallback( $this->log ),
			new AltTextHelper( $this->log ),
			new CanonicalAdvice( $this->log ),
		);
		foreach ( $this->advice_definitions() as $id => $definition ) {
			$list[] = new Advice( $this->log, $id, $definition['checks'], $definition['builder'] );
		}

		/**
		 * Filters the fix instances. Add objects implementing Fix.
		 *
		 * @param Fix[] $list Fixes.
		 */
		$list = apply_filters( 'ayzeo_fixes', $list );

		$this->fixes = array();
		foreach ( $list as $fix ) {
			if ( $fix instanceof Fix ) {
				$this->fixes[ $fix->id() ] = $fix;
			}
		}
		return $this->fixes;
	}

	/**
	 * One fix by id.
	 *
	 * @param string $id Fix id.
	 * @return Fix|null
	 */
	public function get( $id ) {
		$all = $this->all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Descriptor of the fix to offer for a failing check, or null.
	 *
	 * @param string   $check_id  Check id.
	 * @param array    $context   post_id, url.
	 * @param string[] $preferred Fix ids in priority order (from the Catalogue).
	 * @return array|null id, label, kind, available
	 */
	public function for_check( $check_id, array $context, array $preferred = array() ) {
		$context['check'] = $check_id;
		$candidates       = array();
		foreach ( $preferred as $id ) {
			$fix = $this->get( $id );
			if ( $fix && in_array( $check_id, $fix->applies_to(), true ) ) {
				$candidates[ $id ] = $fix;
			}
		}
		foreach ( $this->all() as $id => $fix ) {
			if ( ! isset( $candidates[ $id ] ) && in_array( $check_id, $fix->applies_to(), true ) ) {
				$candidates[ $id ] = $fix;
			}
		}
		foreach ( $candidates as $fix ) {
			if ( $fix->is_available( $context ) ) {
				return self::describe( $fix, true );
			}
		}
		return null;
	}

	/**
	 * Descriptor of a fix that is applied in the scope of the context and has
	 * this check as its main check (the first id of applies_to()), or null.
	 * The report shows it next to the check, whatever its status, so an applied
	 * fix can always be reviewed and reverted, also once the check passes or
	 * when for_check() moved on to another fix.
	 *
	 * @param string $check_id Check id.
	 * @param array  $context  post_id, url.
	 * @return array|null id, label, kind, site_wide, available, applied
	 */
	public function applied_for_check( $check_id, array $context ) {
		$post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
		foreach ( $this->all() as $fix ) {
			$checks = $fix->applies_to();
			if ( Fix::KIND_APPLY !== $fix->kind() || empty( $checks ) || reset( $checks ) !== $check_id ) {
				continue;
			}
			if ( $this->log->has( $fix->is_site_wide() ? 0 : $post_id, $fix->id() ) ) {
				$descriptor            = self::describe( $fix, true );
				$descriptor['applied'] = true;
				return $descriptor;
			}
		}
		return null;
	}

	/**
	 * Descriptor array.
	 *
	 * @param Fix  $fix       Fix.
	 * @param bool $available Availability.
	 * @return array
	 */
	public static function describe( Fix $fix, $available ) {
		return array(
			'id'        => $fix->id(),
			'label'     => $fix->label(),
			'kind'      => $fix->kind(),
			'site_wide' => $fix->is_site_wide(),
			'available' => (bool) $available,
		);
	}

	/**
	 * Advice definitions: id => checks + builder.
	 *
	 * @return array
	 */
	private function advice_definitions() {
		$editor   = static function ( array $context ) {
			$post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
			$link    = $post_id > 0 ? get_edit_post_link( $post_id, 'raw' ) : '';
			return is_string( $link ) ? $link : '';
		};
		$indexing = static function ( $tab ) {
			return Menu::url( 'ayzeo-indexing', array( 'tab' => $tab ) );
		};
		$docs     = 'https://ayzeo.com/wordpress';

		return array(
			'title_advice'            => array(
				'checks'  => array( 'has_valid_title' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'The page needs a title tag of 30 to 60 characters.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'WordPress builds the title tag from the post title and the site name. Shorten or lengthen the post title in the editor, or set an SEO title in your SEO plugin. Lead with the topic, end with the brand.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'meta_description_advice' => array(
				'checks'  => array( 'has_valid_meta_attrs', 'meta_partial' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'The page needs a meta description, a robots meta tag and an og:description.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'The evidence lists which of the three is missing. The meta description comes from your SEO plugin; while none is active, this plugin prints one from the excerpt of the page, or from the tagline under Settings, General on the home page. og:description comes from the SEO plugin or the Open Graph fallback of this plugin, and WordPress prints the robots meta tag itself. Fill in the missing source, then scan the page again.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Edit page', 'ayzeo-geo-seo' )         => $editor( $context ),
							__( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ),
						),
					);
				},
			),
			'open_graph_advice'       => array(
				'checks'  => array( 'has_valid_og_meta_attrs' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'The page needs an og:description.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'og:description comes from your SEO plugin or from the Open Graph fallback of this plugin. The fallback takes the text from the meta description, the excerpt or the content of the page, and from the tagline under Settings, General on the home page; a page without any of them gets no og:description. Write an excerpt or set a tagline, then scan the page again.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Edit page', 'ayzeo-geo-seo' )         => $editor( $context ),
							__( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ),
						),
					);
				},
			),
			'robots_meta_advice'      => array(
				'checks'  => array( 'has_valid_meta_robots_attrs' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Add an explicit robots meta tag.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'WordPress prints a robots meta tag with max-image-preview:large on public pages; an SEO plugin prints index, follow. If neither appears, a plugin or the theme removes wp_robots from wp_head. Check Settings, Reading, Search engine visibility as well: when it is ticked, every page carries noindex.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Settings, Reading', 'ayzeo-geo-seo' ) => admin_url( 'options-reading.php' ),
							__( 'Edit page', 'ayzeo-geo-seo' )        => $editor( $context ),
						),
					);
				},
			),
			'lengths_advice'          => array(
				'checks'  => array( 'has_valid_meta_lengths' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Keep the title between 30 and 60 characters and the description under 160.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Edit the post title (or the SEO title in your SEO plugin) and the meta description or excerpt. Put the main topic first; search results and AI previews cut the rest.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'duplicate_meta_advice'   => array(
				'checks'  => array( 'has_no_duplicate_meta' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Only one title, description and robots tag may exist per page.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Two sources print the same tag: usually an SEO plugin plus the theme (a hard-coded title tag or meta description in header.php), or two SEO plugins. Keep one source: enable title-tag support in the theme and remove hard-coded tags, or deactivate the second SEO plugin.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Installed plugins', 'ayzeo-geo-seo' ) => admin_url( 'plugins.php' ) ),
					);
				},
			),
			'headings_advice'         => array(
				'checks'  => array( 'has_valid_heading_hierarchy' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Use exactly one H1 and do not skip heading levels.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'The theme usually prints the post title as the H1, so headings inside the content should start at H2 and go down one level at a time. Change the heading levels in the block editor (Heading block, level control). Extra H1s often come from the site title in the header, a widget or a page builder section.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'freshness_advice'        => array(
				'checks'  => array( 'has_content_freshness' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Show a modified date from the last 180 days.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Review and update the content, then save: WordPress bumps the modified date. Make sure the theme or your SEO plugin exposes it (dateModified in JSON-LD, article:modified_time or a time element); the structured data fallback of this plugin adds both dates when no SEO plugin is active.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'author_advice'           => array(
				'checks'  => array( 'has_author_attribution' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Show who wrote the page.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Display the author byline in the theme (most themes have a setting for it), fill in the display name and bio of the author account, and expose Person schema through your SEO plugin or the structured data fallback. AI systems weigh named authors when choosing sources.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Users', 'ayzeo-geo-seo' ) => admin_url( 'users.php' ),
							__( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ),
						),
					);
				},
			),
			'jsonld_advice'           => array(
				'checks'  => array( 'has_valid_json_ld', 'json_ld_exists' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'The structured data on this page is missing or does not parse.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Structured data comes from your SEO plugin, the theme or a page builder. Validate the page with the Schema Markup Validator and fix the block that fails to parse; every block needs @context and @type. When no plugin prints JSON-LD, turn on the structured data fallback of this plugin.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Schema Markup Validator', 'ayzeo-geo-seo' ) => 'https://validator.schema.org/' ),
					);
				},
			),
			'jsonld_urls_advice'      => array(
				'checks'  => array( 'has_valid_jsonld_urls' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'URLs in the structured data point to another host.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'This usually follows a domain change or a staging copy: the SEO plugin or the theme still carries the old domain in its organisation, logo or sameAs settings. Update those settings, or run a search and replace for the old domain in the database.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ) ),
					);
				},
			),
			'product_schema_advice'   => array(
				'checks'  => array( 'has_complete_product_schema' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Complete the Product schema.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Fill in SKU, GTIN or MPN, description, category, brand, several images, ratings and reviews on the product. WooCommerce prints them from the product data; other shops need the fields in their schema settings.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'og_type_advice'          => array(
				'checks'  => array( 'has_og_type_match' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Set og:type to "product" on product pages.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Your SEO plugin or shop plugin sets the Open Graph type. Change it to product for this page type so social and AI previews match the Product structured data.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'sameas_advice'           => array(
				'checks'  => array( 'has_sameas_consistency' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Declare every linked social profile in sameAs.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Add the social profile URLs linked on the page to the organisation or person settings of your SEO plugin (Yoast: Site representation, Rank Math: Social meta, SEOPress: Knowledge graph). Remove stale profiles from the page.', 'ayzeo-geo-seo' ),
						'links'   => array(),
					);
				},
			),
			'search_engines_advice'   => array(
				'checks'  => array( 'robots_allows_search_engines' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'robots.txt blocks Googlebot or Bingbot.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Untick Settings, Reading, Discourage search engines from indexing this site. If a physical robots.txt exists in the web root, remove the Disallow rules for Googlebot, Bingbot or the wildcard.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Settings, Reading', 'ayzeo-geo-seo' ) => admin_url( 'options-reading.php' ) ),
					);
				},
			),
			'ai_crawlers_advice'      => array(
				'checks'  => array( 'robots_allows_ai_crawlers', 'has_explicit_ai_bot_policy' ),
				'builder' => static function () use ( $indexing ) {
					return array(
						'summary' => __( 'Allow the major AI crawlers and give them explicit rules.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'The AI crawlers helper under Indexing and Crawlers adds one User-agent block per bot to the virtual robots.txt. Allow GPTBot, ClaudeBot, Google-Extended and PerplexityBot; with at least three explicit blocks the explicit policy check passes. A physical robots.txt in the web root has to be edited by hand; the helper shows the block to paste.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'AI crawlers helper', 'ayzeo-geo-seo' ) => $indexing( 'robots' ) ),
					);
				},
			),
			'sitemap_advice'          => array(
				'checks'  => array( 'sitemap_exists', 'has_valid_sitemap', 'sitemap_declared_in_robots' ),
				'builder' => static function () use ( $indexing ) {
					return array(
						'summary' => __( 'Publish a valid XML sitemap and declare it in robots.txt.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'WordPress serves /wp-sitemap.xml and declares it in the virtual robots.txt unless an SEO plugin replaces it (Yoast, Rank Math and SEOPress have their own sitemap switch) or a plugin disabled core sitemaps. Make sure exactly one sitemap is enabled, that it lists your published pages with lastmod dates, and that robots.txt carries a Sitemap: line with its URL.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Open /wp-sitemap.xml', 'ayzeo-geo-seo' ) => home_url( '/wp-sitemap.xml' ),
							__( 'robots.txt helper', 'ayzeo-geo-seo' )   => $indexing( 'robots' ),
							__( 'Settings, Reading', 'ayzeo-geo-seo' )   => admin_url( 'options-reading.php' ),
						),
					);
				},
			),
			'llms_txt_advice'         => array(
				'checks'  => array( 'has_ai_llmstxt', 'ai_files' ),
				'builder' => static function () use ( $indexing ) {
					return array(
						'summary' => __( 'Serve an llms.txt at the site root.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Write the file under Indexing and Crawlers, llms.txt: a title line, a short summary of what the site offers and grouped links with one-line descriptions. The button "Generate from this site" on that tab drafts it from your published content, without an account. When Ayzeo is connected, a deep scan of the home page generates a draft too.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'llms.txt editor', 'ayzeo-geo-seo' ) => $indexing( 'llms' ) ),
					);
				},
			),
			'ai_instructions_advice'  => array(
				'checks'  => array( 'has_ai_instructions_page' ),
				'builder' => static function () use ( $indexing ) {
					return array(
						'summary' => __( 'Publish an AI instructions page at /ai-instructions.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Create the page under Indexing and Crawlers, AI instructions page: answer a few questions, and the plugin builds the text and creates a page draft with the slug ai-instructions, without an account. With a connected Ayzeo project, a free one included, Ayzeo can write a first draft from your home page. Fill in every bracketed placeholder and publish the page in WordPress. Keep it public and indexable (no noindex, not blocked in robots.txt), and link it from the footer and from llms.txt.', 'ayzeo-geo-seo' ),
						'links'   => array(
							__( 'Create the AI instructions page', 'ayzeo-geo-seo' ) => $indexing( 'ai-instructions' ),
							__( 'AI instructions pages explained', 'ayzeo-geo-seo' ) => Catalogue::AI_INSTRUCTIONS_HELP_URL,
						),
					);
				},
			),
			'security_headers_advice' => array(
				'checks'  => array( 'has_security_headers', 'security_headers_score' ),
				'builder' => static function () use ( $docs ) {
					return array(
						'summary' => __( 'Send at least four security headers.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Security headers are set by the web server or the host, not by WordPress. Add Strict-Transport-Security, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy and a Content-Security-Policy in the server configuration (.htaccess on Apache, the server block on nginx) or in the security settings of your host or CDN.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Ayzeo WordPress guide', 'ayzeo-geo-seo' ) => $docs ),
					);
				},
			),
			'https_advice'            => array(
				'checks'  => array( 'https_enforced' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Redirect every http:// request to https://.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Set the WordPress Address and Site Address under Settings, General to https, then add a permanent redirect from http to https at the host, the CDN or in .htaccess. Most hosts offer a one-click "force HTTPS" switch.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ) ),
					);
				},
			),
			'redirects_advice'        => array(
				'checks'  => array( 'has_clean_redirects' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Redirect each host variant to the final URL in one or two hops.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Chains appear when http redirects to https on the wrong host first, or when a CDN and the server both redirect. Point http://, http://www, https:// and https://www straight at the canonical https host in the server or CDN configuration.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ) ),
					);
				},
			),
			'mixed_content_advice'    => array(
				'checks'  => array( 'has_no_mixed_content' ),
				'builder' => static function ( array $context ) use ( $editor ) {
					return array(
						'summary' => __( 'Load every script, style and image over https.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Replace http:// URLs in the content, widgets and theme settings with https://, or run a search and replace for http://your-domain in the database after an https migration.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Edit page', 'ayzeo-geo-seo' ) => $editor( $context ) ),
					);
				},
			),
			'render_blocking_advice'  => array(
				'checks'  => array( 'has_no_render_blocking' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Defer scripts and non-critical styles in the head.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'Add defer or async to head scripts (WordPress 6.3 supports a strategy when scripts are registered) and let a performance plugin inline critical CSS and delay the rest. Check which plugins add the blocking files and whether they are needed on every page.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Installed plugins', 'ayzeo-geo-seo' ) => admin_url( 'plugins.php' ) ),
					);
				},
			),
			'broken_links_advice'     => array(
				'checks'  => array( 'has_no_broken_links' ),
				'builder' => static function () {
					return array(
						'summary' => __( 'Fix or remove the internal links that answer with an error.', 'ayzeo-geo-seo' ),
						'advice'  => __( 'The evidence lists the failing URLs. Update the link target, restore the missing page or add a redirect for the old address.', 'ayzeo-geo-seo' ),
						'links'   => array( __( 'Pages', 'ayzeo-geo-seo' ) => admin_url( 'edit.php?post_type=page' ) ),
					);
				},
			),
		);
	}
}
