<?php
/**
 * meta_partial: at least one of description / robots / og:description present (partial credit flag).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of analyzerService meta_partial.
 */
final class MetaPartial implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'meta_partial';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$flags = MetaFlags::of( $doc );
		return Result::of(
			$flags['hasDescription'] || $flags['hasMetaRobots'] || $flags['hasOGDescription'],
			array(
				'hasDescription'   => $flags['hasDescription'],
				'hasMetaRobots'    => $flags['hasMetaRobots'],
				'hasOGDescription' => $flags['hasOGDescription'],
			)
		);
	}
}
