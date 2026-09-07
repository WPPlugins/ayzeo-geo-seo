<?php
/**
 * has_no_duplicate_meta: at most one <title>, meta description and meta robots.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * Port of htmlChecker technicalSeo.duplicates.
 */
final class NoDuplicateMeta implements Check {

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return 'has_no_duplicate_meta';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result {
		$counts = $doc->counts();
		$block  = array(
			'titleCount'       => $counts['title'],
			'descriptionCount' => $counts['description'],
			'robotsMetaCount'  => $counts['robots'],
			'hasDuplicates'    => $counts['title'] > 1 || $counts['description'] > 1 || $counts['robots'] > 1,
		);
		return Result::of( ! $block['hasDuplicates'], $block, $block );
	}
}
