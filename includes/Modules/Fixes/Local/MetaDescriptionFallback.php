<?php
/**
 * Meta description fallback fix.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;
use Ayzeo\WP\Modules\Fixes\Adapters;
use Ayzeo\WP\Modules\Fixes\Adapters\Native;
use Ayzeo\WP\Modules\Fixes\Output;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores a description from the excerpt (or the first 155 characters of the
 * content) in _ayzeo_meta_description; Output prints it while no SEO plugin
 * is active. The posts index used as the home page has no post (post_id 0):
 * there the option ayzeo_fix_home_description makes Output print the site
 * tagline.
 */
final class MetaDescriptionFallback extends AbstractFix {

	const MAX_LENGTH = 155;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'meta_description_fallback';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Add meta description', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return array( 'has_valid_meta_attrs', 'meta_partial' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available( array $context ) {
		if ( Adapters::seo_plugin_active() ) {
			return false;
		}
		if ( self::is_home( $context ) ) {
			return ! get_option( Output::OPTION_HOME_DESCRIPTION, false ) && '' !== Output::home_description();
		}
		$post = self::post( $context );
		if ( ! $post ) {
			return false;
		}
		if ( '' !== (string) get_post_meta( $post->ID, Native::META_DESCRIPTION, true ) ) {
			return false;
		}
		return '' !== self::suggestion( $post );
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		if ( self::is_home( $context ) ) {
			return $this->home_preview( $context );
		}
		$post    = self::post( $context );
		$current = $post ? (string) get_post_meta( $post->ID, Native::META_DESCRIPTION, true ) : '';
		$after   = $post ? self::suggestion( $post ) : '';
		$applied = $this->applied( $context );
		return $this->preview_shape(
			array(
				'summary'    => $post && has_excerpt( $post )
					? __( 'Adds a meta description from the excerpt, trimmed to 155 characters. Printed by Ayzeo while no SEO plugin is active.', 'ayzeo-geo-seo' )
					: __( 'Adds a meta description from the first sentences of the content, trimmed to 155 characters. Printed by Ayzeo while no SEO plugin is active.', 'ayzeo-geo-seo' ),
				'before'     => '' !== $current ? $current : __( '(no meta description)', 'ayzeo-geo-seo' ),
				'after'      => $after,
				'notes'      => array( __( 'Write an excerpt in the editor to control the text. If you later install an SEO plugin, its description takes over.', 'ayzeo-geo-seo' ) ),
				'links'      => '' !== self::edit_link( $context ) ? array( __( 'Edit the excerpt', 'ayzeo-geo-seo' ) => self::edit_link( $context ) ) : array(),
				'can_apply'  => $post && '' !== $after && $after !== $current,
				'applied'    => $applied,
				'can_revert' => $applied,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( array $context ) {
		if ( self::is_home( $context ) ) {
			$before = array( 'enabled' => (bool) get_option( Output::OPTION_HOME_DESCRIPTION, false ) );
			$after  = array( 'enabled' => true );
			update_option( Output::OPTION_HOME_DESCRIPTION, true, false );
			$this->log->record( 0, $this->id(), $before, $after );
			return array(
				'message' => __( 'Meta description added.', 'ayzeo-geo-seo' ),
				'before'  => $before,
				'after'   => $after,
			);
		}
		$post = self::post( $context );
		if ( ! $post ) {
			return array( 'message' => __( 'The post no longer exists.', 'ayzeo-geo-seo' ) );
		}
		$before = array( 'description' => (string) get_post_meta( $post->ID, Native::META_DESCRIPTION, true ) );
		$after  = array( 'description' => self::suggestion( $post ) );
		update_post_meta( $post->ID, Native::META_DESCRIPTION, $after['description'] );
		$this->log->record( $post->ID, $this->id(), $before, $after );
		return array(
			'message' => __( 'Meta description added.', 'ayzeo-geo-seo' ),
			'before'  => $before,
			'after'   => $after,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function revert( array $context ) {
		if ( self::is_home( $context ) ) {
			delete_option( Output::OPTION_HOME_DESCRIPTION );
			$this->log->forget( 0, $this->id() );
			return array( 'message' => __( 'Meta description removed again.', 'ayzeo-geo-seo' ) );
		}
		$post_id = self::post_id( $context );
		$last    = $this->log->last( $post_id, $this->id() );
		if ( ! $last ) {
			return array( 'message' => __( 'Nothing to revert.', 'ayzeo-geo-seo' ) );
		}
		$previous = isset( $last['before']['description'] ) ? (string) $last['before']['description'] : '';
		if ( '' === $previous ) {
			delete_post_meta( $post_id, Native::META_DESCRIPTION );
		} else {
			update_post_meta( $post_id, Native::META_DESCRIPTION, $previous );
		}
		$this->log->forget( $post_id, $this->id() );
		return array( 'message' => __( 'Meta description removed again.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Whether the context is the posts index used as the home page (no post).
	 *
	 * @param array $context Context.
	 * @return bool
	 */
	private static function is_home( array $context ) {
		if ( self::post_id( $context ) > 0 ) {
			return false;
		}
		return untrailingslashit( self::url( $context ) ) === untrailingslashit( home_url( '/' ) );
	}

	/**
	 * Preview for the posts index used as the home page.
	 *
	 * @param array $context Context.
	 * @return array
	 */
	private function home_preview( array $context ) {
		$enabled = (bool) get_option( Output::OPTION_HOME_DESCRIPTION, false );
		$after   = Output::home_description();
		return $this->preview_shape(
			array(
				'summary'    => __( 'Adds a meta description to the home page from the site tagline, trimmed to 155 characters. Printed by Ayzeo while no SEO plugin is active.', 'ayzeo-geo-seo' ),
				'before'     => $enabled && '' !== $after ? $after : __( '(no meta description)', 'ayzeo-geo-seo' ),
				'after'      => $after,
				'notes'      => array( __( 'Change the tagline under Settings, General to control the text. If you later install an SEO plugin, its description takes over.', 'ayzeo-geo-seo' ) ),
				'links'      => array( __( 'Settings, General', 'ayzeo-geo-seo' ) => admin_url( 'options-general.php' ) ),
				'can_apply'  => ! $enabled && '' !== $after,
				'applied'    => $enabled,
				'can_revert' => $enabled,
			)
		);
	}

	/**
	 * Suggested description of a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function suggestion( $post ) {
		$source = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
		return self::trim_description( (string) $source, self::MAX_LENGTH );
	}

	/**
	 * Plain text cut at a word boundary within the limit.
	 *
	 * @param string $text Raw text (may contain HTML and shortcodes).
	 * @param int    $max  Maximum characters.
	 * @return string
	 */
	public static function trim_description( $text, $max = self::MAX_LENGTH ) {
		// Block boundaries become spaces so "<h2>Intro</h2><p>Text" does not read "IntroText".
		$text = preg_replace( '#</?(?:p|div|br|h[1-6]|li|ul|ol|blockquote|section|article|figure|figcaption|table|tr|td|th|pre)\b[^>]*>#i', ' ', (string) $text );
		$text = wp_strip_all_tags( strip_shortcodes( (string) $text ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' === $text || mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > (int) ( $max * 0.6 ) ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t\n\r\0\x0B,;:-" );
	}
}
