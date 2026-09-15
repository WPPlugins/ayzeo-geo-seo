<?php
/**
 * Combines the site-level check inputs (fetched by the WordPress layer) into one result.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Runner;

use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\AiInstructionsPageCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\BrokenLinksCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\CleanRedirectsCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\HttpsEnforcedCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\LlmsTxtCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\RobotsCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\SecurityHeadersCheck;
use Ayzeo\WP\Modules\Audit\Engine\SiteChecks\SitemapCheck;

/**
 * Site-level analysis over pre-fetched data (no network, no WordPress).
 */
final class SiteAnalyzer {

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param Rules|null $rules Rules (default Rules::load()).
	 */
	public function __construct( $rules = null ) {
		$this->rules = $rules instanceof Rules ? $rules : Rules::load();
	}

	/**
	 * Analyse.
	 *
	 * Every input is optional; a missing input yields null for its fields (not computed).
	 *
	 * @param array $inputs {
	 *     @type string|null $robotsTxt      Raw robots.txt ('' when the site has none).
	 *     @type array|null  $sitemap        SitemapCheck::analyze() result.
	 *     @type array|null  $httpsProbe     { statusCode, location, error } of HEAD http://host (no redirects followed).
	 *     @type array|null  $homeHeaders    Response headers of https://host.
	 *     @type array|null  $redirects      CleanRedirectsCheck::analyze() result, or list of chains / hop counts.
	 *     @type array|null  $linkStatuses   List of { url, statusCode, error } for checked internal links.
	 *     @type int|null    $linkTotal      Total internal link candidates (evidence only).
	 *     @type array|null  $llmsTxt        { statusCode, body } of GET https://host/llms.txt.
	 *     @type bool|null   $llmsTxtValid   Platform is_llmstxt_valid verdict when known (sets ai_files).
	 *     @type array|null  $aiInstructionsPage AiInstructionsPageCheck probe (SiteContext::ai_instructions_page()).
	 * }
	 * @return SiteResult
	 */
	public function analyze( array $inputs ): SiteResult {
		$get = function ( string $key ) use ( $inputs ) {
			return array_key_exists( $key, $inputs ) ? $inputs[ $key ] : null;
		};

		$robots  = RobotsCheck::evaluate( $get( 'robotsTxt' ), $this->rules );
		$sitemap = SitemapCheck::evaluate( $get( 'sitemap' ), null === $robots['analysis'] ? null : $robots['analysis']['sitemapUrls'] );
		$https   = HttpsEnforcedCheck::evaluate( $get( 'httpsProbe' ) );
		$headers = SecurityHeadersCheck::evaluate( $get( 'homeHeaders' ), $this->rules );
		$redir   = CleanRedirectsCheck::evaluate( $get( 'redirects' ), $this->rules );
		$links   = BrokenLinksCheck::evaluate( $get( 'linkStatuses' ), $this->rules, $get( 'linkTotal' ) );
		$llms    = LlmsTxtCheck::evaluate( $get( 'llmsTxt' ), is_bool( $get( 'llmsTxtValid' ) ) ? $get( 'llmsTxtValid' ) : null );
		$aiPage  = AiInstructionsPageCheck::evaluate( $get( 'aiInstructionsPage' ), $robots['robots'] );

		$checks                    = array_merge( $robots['checks'], $sitemap['checks'], $https['checks'], $headers['checks'], $redir['checks'], $links['checks'], $llms['checks'], $aiPage['checks'] );
		$evidence                  = array_merge(
			$robots['evidence'],
			$sitemap['evidence'],
			array(
				'https_enforced'           => $https['evidence'],
				'has_security_headers'     => $headers['evidence'],
				'has_clean_redirects'      => $redir['evidence'],
				'has_no_broken_links'      => $links['evidence'],
				'has_ai_llmstxt'           => $llms['evidence'],
				'has_ai_instructions_page' => $aiPage['evidence'],
			)
		);
		$details                   = array_merge( $robots['details'], $sitemap['details'], $https['details'], $headers['details'], $redir['details'], $links['details'], $llms['details'], $aiPage['details'] );
		$details['llmsTxtContent'] = $llms['content'];

		return new SiteResult( $checks, $evidence, $details, $robots['analysis'] );
	}
}
