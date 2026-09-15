<?php
/**
 * Site robots checks: robots_allows_search_engines, robots_allows_ai_crawlers, has_explicit_ai_bot_policy.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\SiteChecks;

use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;
use Ayzeo\WP\Modules\Audit\Engine\Rules;

/**
 * Pure evaluator over robots.txt content.
 */
final class RobotsCheck {

	/**
	 * Evaluate.
	 *
	 * @param string|null $robotsContent Raw robots.txt ('' when the site has none); null = not fetched.
	 * @param Rules       $rules         Rules.
	 * @return array { checks: array, evidence: array, details: array, analysis: array|null, robots: RobotsTxt|null }
	 */
	public static function evaluate( $robotsContent, Rules $rules ): array {
		if ( ! is_string( $robotsContent ) ) {
			return array(
				'checks'   => array(
					'robots_allows_search_engines' => null,
					'robots_allows_ai_crawlers'    => null,
					'has_explicit_ai_bot_policy'   => null,
				),
				'evidence' => array(),
				'details'  => array( 'robots' => null ),
				'analysis' => null,
				'robots'   => null,
			);
		}
		$robots   = new RobotsTxt( $robotsContent, $rules );
		$analysis = $robots->analyze();
		$search   = $analysis['details']['searchEngines'];
		$ai       = $analysis['details']['aiCrawlers'];
		$decl     = $analysis['aiBotDeclarations'];
		return array(
			'checks'   => array(
				'robots_allows_search_engines' => $analysis['allowsSearchEngines'],
				'robots_allows_ai_crawlers'    => $analysis['allowsAiCrawlers'],
				'has_explicit_ai_bot_policy'   => $decl['hasExplicitPolicy'],
			),
			'evidence' => array(
				'robots_allows_search_engines' => array(
					'exists'      => $analysis['exists'],
					'blockedBots' => $search['blockedBots'],
				),
				'robots_allows_ai_crawlers'    => array(
					'exists'       => $analysis['exists'],
					'blockedBots'  => $ai['blockedBots'],
					'majorBlocked' => $ai['majorBlocked'],
					'allowedCount' => count( $ai['allowedBots'] ),
				),
				'has_explicit_ai_bot_policy'   => array(
					'explicitCount'     => $decl['explicitCount'],
					'wildcardOnlyCount' => $decl['wildcardOnlyCount'],
					'notAddressedCount' => $decl['notAddressedCount'],
					'keyBotsExplicit'   => $decl['keyBotsExplicit'],
				),
			),
			'details'  => array(
				'robots'            => array(
					'exists'        => $analysis['exists'],
					'sitemapUrls'   => $analysis['sitemapUrls'],
					'searchEngines' => $search,
					'aiCrawlers'    => $ai,
				),
				'aiBotDeclarations' => $decl,
			),
			'analysis' => $analysis,
			// The parsed file, so path-level checks (AiInstructionsPageCheck) do not parse it a second time.
			'robots'   => $robots,
		);
	}
}
