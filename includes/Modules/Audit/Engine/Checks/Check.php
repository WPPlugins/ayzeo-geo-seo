<?php
/**
 * Contract for a portable page check.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Checks;

use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;

/**
 * One class per check; the id is the platform field name.
 */
interface Check {

	/**
	 * Platform field name (e.g. has_valid_title).
	 *
	 * @return string
	 */
	public static function id(): string;

	/**
	 * Run the check.
	 *
	 * @param HtmlDocument $doc Parsed document.
	 * @param Context      $ctx Page context.
	 * @return Result
	 */
	public static function run( HtmlDocument $doc, Context $ctx ): Result;
}
