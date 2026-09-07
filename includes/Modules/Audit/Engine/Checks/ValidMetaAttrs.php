<?php
/**
 * has_valid_meta_attrs: description AND robots AND og:description present.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of analyzerService has_valid_meta_attrs (+ meta_partial in evidence).
 */
final class ValidMetaAttrs implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_valid_meta_attrs';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$flags = MetaFlags::of( $doc );
		$all   = $flags['hasDescription'] && $flags['hasMetaRobots'] && $flags['hasOGDescription'];
		$any   = $flags['hasDescription'] || $flags['hasMetaRobots'] || $flags['hasOGDescription'];
		return Result::of(
			$all,
			array(
				'hasDescription'   => $flags['hasDescription'],
				'hasMetaRobots'    => $flags['hasMetaRobots'],
				'hasOGDescription' => $flags['hasOGDescription'],
				'metaPartial'      => $any,
			),
			array(
				'hasDescription'   => $flags['hasDescription'],
				'hasMetaRobots'    => $flags['hasMetaRobots'],
				'hasOGDescription' => $flags['hasOGDescription'],
			)
		);
	}
}
