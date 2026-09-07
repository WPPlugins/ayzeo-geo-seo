<?php
/**
 * Canonical link advice.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;
use Ayzeo\WP\Modules\Fixes\Adapters;
use Ayzeo\WP\Modules\Fixes\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Explains where the canonical link comes from: WordPress prints one through
 * rel_canonical on wp_head unless a theme or plugin removed it, and SEO
 * plugins replace it with their own.
 */
final class CanonicalAdvice extends AbstractFix {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'canonical_advice';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'How to fix', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function kind() {
		return Fix::KIND_ADVICE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return array( 'has_valid_canonical' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available( array $context ) {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		$hooked  = false !== has_action( 'wp_head', 'rel_canonical' );
		$adapter = Adapters::detect();
		$notes   = array();
		if ( Adapters::seo_plugin_active() ) {
			/* translators: %s: SEO plugin name */
			$notes[] = sprintf( __( '%s manages the canonical link. Check the canonical URL field of this page in its settings; it must point to the page itself, as an absolute https URL.', 'ayzeo-geo-seo' ), $adapter->name() );
		} elseif ( $hooked ) {
			$notes[] = __( 'WordPress prints the canonical link through rel_canonical on wp_head, so the tag exists on singular pages. If the audit still fails, the printed URL differs from the page URL: compare the WordPress Address and Site Address under Settings, General (scheme and www must match the public URL), or the page was reached through a redirect.', 'ayzeo-geo-seo' );
		} else {
			$notes[] = __( 'rel_canonical is not hooked on wp_head: the theme or a plugin removed it (remove_action). Restore it in the theme, or install an SEO plugin that prints its own canonical link.', 'ayzeo-geo-seo' );
		}
		$notes[] = __( 'Archives and the posts index do not carry a canonical link in WordPress core; only singular pages do.', 'ayzeo-geo-seo' );
		return $this->preview_shape(
			array(
				'summary'   => __( 'Every page needs an absolute, self-referencing canonical link.', 'ayzeo-geo-seo' ),
				'advice'    => implode( "\n\n", $notes ),
				'links'     => array_filter(
					array(
						__( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ),
						__( 'Edit page', 'ayzeo-geo-seo' ) => self::edit_link( $context ),
					)
				),
				'can_apply' => false,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( array $context ) {
		return array( 'message' => __( 'This is advice only; nothing was changed.', 'ayzeo-geo-seo' ) );
	}
}
