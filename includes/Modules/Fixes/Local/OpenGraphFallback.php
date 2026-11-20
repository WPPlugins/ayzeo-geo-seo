<?php
/**
 * Open Graph fallback fix.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;
use Ayzeo\WP\Modules\Fixes\Adapters;
use Ayzeo\WP\Modules\Fixes\Output;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site option ayzeo_fix_open_graph: Output prints og:title, og:description,
 * og:type, og:url, og:image and twitter:card while no SEO plugin is active.
 */
final class OpenGraphFallback extends AbstractFix {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'open_graph_fallback';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Add Open Graph tags', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return array( 'has_valid_og_meta_attrs', 'has_valid_meta_attrs', 'meta_partial' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_site_wide() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available( array $context ) {
		if ( Adapters::seo_plugin_active() ) {
			return false;
		}
		// Once the fallback is on it has added all it can. A check that still
		// fails needs something else (a meta description, an excerpt), so
		// offering the applied switch again would loop; the report shows it
		// as the applied fix instead (Registry::applied_for_check()).
		return ! get_option( Output::OPTION_OPEN_GRAPH, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		$post    = self::post( $context );
		$enabled = (bool) get_option( Output::OPTION_OPEN_GRAPH, false );
		$tags    = Output::open_graph_tags( $post, null === $post );
		$lines   = array();
		foreach ( $tags as $property => $content ) {
			$lines[] = ( 0 === strpos( $property, 'twitter:' ) ? '<meta name="' : '<meta property="' ) . $property . '" content="' . $content . '">';
		}
		return $this->preview_shape(
			array(
				'summary'    => $enabled
					? __( 'The Open Graph fallback is on. This is what this page emits.', 'ayzeo-geo-seo' )
					: __( 'Turn on Open Graph and Twitter Card tags built from the title, excerpt and featured image of every page. Preview for this page:', 'ayzeo-geo-seo' ),
				'before'     => $enabled ? implode( "\n", $lines ) : __( '(no Open Graph tags emitted by Ayzeo)', 'ayzeo-geo-seo' ),
				'after'      => implode( "\n", $lines ),
				'notes'      => array( __( 'Applies to every page. An SEO plugin installed later takes over automatically.', 'ayzeo-geo-seo' ) ),
				'can_apply'  => ! $enabled,
				'applied'    => $enabled,
				'can_revert' => $enabled,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( array $context ) {
		$before = array( 'enabled' => (bool) get_option( Output::OPTION_OPEN_GRAPH, false ) );
		update_option( Output::OPTION_OPEN_GRAPH, true, false );
		$after = array( 'enabled' => true );
		$this->log->record( 0, $this->id(), $before, $after );
		return array(
			'message' => __( 'Open Graph fallback turned on.', 'ayzeo-geo-seo' ),
			'before'  => $before,
			'after'   => $after,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function revert( array $context ) {
		$last = $this->log->last( 0, $this->id() );
		update_option( Output::OPTION_OPEN_GRAPH, $last && ! empty( $last['before']['enabled'] ), false );
		$this->log->forget( 0, $this->id() );
		return array( 'message' => __( 'Open Graph fallback turned off.', 'ayzeo-geo-seo' ) );
	}
}
