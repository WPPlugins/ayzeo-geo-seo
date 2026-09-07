<?php
/**
 * has_explicit_ai_bot_policy: at least explicitPolicyMinKeyBots key AI bots have their own robots.txt group.
 *
 * Site-level signal surfaced per page for parity with computeHtmlDerivedChecks; null when the
 * context carries no robots analysis.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Reads RobotsTxt::analyze()['aiBotDeclarations'].
 */
final class ExplicitAiBotPolicy implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_explicit_ai_bot_policy';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$analysis = $ctx->robotsAnalysis();
		if ( null === $analysis || ! isset( $analysis['aiBotDeclarations'] ) || ! is_array( $analysis['aiBotDeclarations'] ) ) {
			return Result::na( array(), array( 'aiBotDeclarations' => null ) );
		}
		$decl = $analysis['aiBotDeclarations'];
		return Result::of(
			! empty( $decl['hasExplicitPolicy'] ),
			array(
				'explicitCount'     => isset( $decl['explicitCount'] ) ? (int) $decl['explicitCount'] : 0,
				'wildcardOnlyCount' => isset( $decl['wildcardOnlyCount'] ) ? (int) $decl['wildcardOnlyCount'] : 0,
				'notAddressedCount' => isset( $decl['notAddressedCount'] ) ? (int) $decl['notAddressedCount'] : 0,
				'keyBotsExplicit'   => isset( $decl['keyBotsExplicit'] ) ? (int) $decl['keyBotsExplicit'] : 0,
			),
			array( 'aiBotDeclarations' => $decl )
		);
	}
}
