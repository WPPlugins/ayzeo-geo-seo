<?php
/**
 * Fix contract.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A fix answers one or more failing audit checks (guide section 9). The
 * context array carries post_id (0 for the site or the posts index), url and
 * check (the check id the user clicked). Every apply() is idempotent,
 * previewed first, logged with before and after values and reversible.
 */
interface Fix {

	const KIND_APPLY  = 'apply';
	const KIND_ADVICE = 'advice';

	/**
	 * Unique id (snake_case).
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Button label, translated.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * KIND_APPLY (changes something) or KIND_ADVICE (explains what to do).
	 *
	 * @return string
	 */
	public function kind();

	/**
	 * Check ids this fix answers.
	 *
	 * @return string[]
	 */
	public function applies_to();

	/**
	 * Whether the fix changes a site-wide option (needs manage_options) rather
	 * than a single post (needs edit_post).
	 *
	 * @return bool
	 */
	public function is_site_wide();

	/**
	 * Whether the fix can be offered in this context.
	 *
	 * @param array $context post_id, url, check.
	 * @return bool
	 */
	public function is_available( array $context );

	/**
	 * Human summary plus before/after for the modal.
	 *
	 * @param array $context post_id, url, check.
	 * @return array title, summary, before, after, advice, links (label => href), notes (string[]), can_apply, applied, can_revert
	 */
	public function preview( array $context );

	/**
	 * Applies the fix. Must record the change through Log so revert() works.
	 *
	 * @param array $context post_id, url, check.
	 * @return array message, before, after
	 */
	public function apply( array $context );

	/**
	 * Undoes the last apply() from the log.
	 *
	 * @param array $context post_id, url, check.
	 * @return array message
	 */
	public function revert( array $context );
}
