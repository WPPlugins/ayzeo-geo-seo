<?php
/**
 * Shared meta presence flags (description, robots, og:description).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Str;

/**
 * htmlChecker meta.hasDescription / hasMetaRobots / hasOGDescription.
 */
final class MetaFlags {

	/**
	 * Compute the flags.
	 *
	 * @param HtmlDocument $doc Document.
	 * @return array { hasDescription, hasMetaRobots, hasOGDescription, description, robotsContent, ogDescription }
	 */
	public static function of( HtmlDocument $doc ): array {
		$description = $doc->description();
		$robots      = $doc->robotsMeta();
		$og          = $doc->ogDescription();
		return array(
			'hasDescription'   => null !== $description && '' !== Str::trim( $description ),
			'hasMetaRobots'    => null !== $robots && '' !== Str::trim( $robots ),
			'hasOGDescription' => null !== $og && '' !== Str::trim( $og ),
			'description'      => $description,
			'robotsContent'    => $robots,
			'ogDescription'    => $og,
		);
	}
}
