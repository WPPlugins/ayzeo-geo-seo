<?php
/**
 * Structured data fallback fix.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;
use Ayzeo\WP\Modules\Fixes\Adapters;
use Ayzeo\WP\Modules\Fixes\Output;
use Ayzeo\WP\Modules\Fixes\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site option ayzeo_fix_structured_data: when on, Output prints the JSON-LD
 * graph built by Schema on every page that carries no foreign JSON-LD (the
 * audit sets the per-page suppression flag when it finds one).
 */
final class StructuredDataFallback extends AbstractFix {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'structured_data_fallback';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Add structured data', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return array( 'has_valid_json_ld', 'json_ld_exists', 'has_author_attribution', 'has_content_freshness' );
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
		if ( Adapters::detect()->outputs_jsonld() ) {
			return false;
		}
		if ( Output::is_suppressed( self::post_id( $context ) ) ) {
			return false;
		}
		// Already on: a check that still fails (stale dates, no author, a broken
		// foreign block) needs the advice, not the applied switch again.
		return ! get_option( Output::OPTION_STRUCTURED_DATA, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		$post    = self::post( $context );
		$enabled = (bool) get_option( Output::OPTION_STRUCTURED_DATA, false );
		$graph   = Schema::build( $post, null === $post || self::is_front( $post ) );
		$notes   = array(
			__( 'Applies to every page of the site: WebSite and Organization on the front page, BlogPosting on posts, Article on other content types, WebPage on pages, BreadcrumbList everywhere.', 'ayzeo-geo-seo' ),
			__( 'Pages where another plugin or the theme prints JSON-LD keep their own markup; the fallback stays off there.', 'ayzeo-geo-seo' ),
		);
		return $this->preview_shape(
			array(
				'summary'    => $enabled
					? __( 'The structured data fallback is on. This is what this page emits.', 'ayzeo-geo-seo' )
					: __( 'Turn on JSON-LD built from your WordPress data. Preview for this page:', 'ayzeo-geo-seo' ),
				'before'     => $enabled ? self::encode( $graph ) : __( '(no structured data emitted by Ayzeo)', 'ayzeo-geo-seo' ),
				'after'      => self::encode( $graph ),
				'notes'      => $notes,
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
		$before = array( 'enabled' => (bool) get_option( Output::OPTION_STRUCTURED_DATA, false ) );
		update_option( Output::OPTION_STRUCTURED_DATA, true, false );
		$after = array( 'enabled' => true );
		$this->log->record( 0, $this->id(), $before, $after );
		return array(
			'message' => __( 'Structured data fallback turned on. Rescan the page to see the new checks.', 'ayzeo-geo-seo' ),
			'before'  => $before,
			'after'   => $after,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function revert( array $context ) {
		$last = $this->log->last( 0, $this->id() );
		update_option( Output::OPTION_STRUCTURED_DATA, $last && ! empty( $last['before']['enabled'] ), false );
		$this->log->forget( 0, $this->id() );
		return array( 'message' => __( 'Structured data fallback turned off.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Whether a post is the static front page.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_front( $post ) {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
	}

	/**
	 * Pretty JSON.
	 *
	 * @param array $graph Graph.
	 * @return string
	 */
	private static function encode( array $graph ) {
		$json = wp_json_encode( $graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '';
	}
}
