<?php
/**
 * Alt text helper fix.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the images of a post without an alt attribute. Media library images
 * get _wp_attachment_image_alt from the attachment title on apply; inline
 * images (no attachment) link to the editor.
 */
final class AltTextHelper extends AbstractFix {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'alt_text_helper';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Fix image alt text', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return array( 'has_image_alt_coverage' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available( array $context ) {
		$post = self::post( $context );
		return $post && count( self::images_without_alt( $post ) ) > 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		$post    = self::post( $context );
		$images  = $post ? self::images_without_alt( $post ) : array();
		$before  = array();
		$after   = array();
		$notes   = array();
		$fixable = 0;
		foreach ( $images as $image ) {
			$before[] = $image['src'];
			if ( $image['attachment_id'] > 0 && '' === $image['current_alt'] && '' !== $image['title'] ) {
				/* translators: 1: image URL, 2: alt text */
				$after[] = sprintf( __( '%1$s: alt "%2$s"', 'ayzeo-geo-seo' ), $image['src'], $image['title'] );
				++$fixable;
			} elseif ( $image['attachment_id'] > 0 && '' !== $image['current_alt'] ) {
				/* translators: 1: image URL, 2: existing alt text */
				$after[] = sprintf( __( '%1$s: the media library already has alt "%2$s"; re-insert the image in the editor', 'ayzeo-geo-seo' ), $image['src'], $image['current_alt'] );
			} else {
				/* translators: %s: image URL */
				$after[] = sprintf( __( '%s: not in the media library, add the alt text in the editor', 'ayzeo-geo-seo' ), $image['src'] );
			}
		}
		if ( $fixable > 0 ) {
			$notes[] = __( 'The alt text is stored on the media library item. Images already placed in the content keep the alt written in the block until you re-insert them or edit it in the editor.', 'ayzeo-geo-seo' );
		}
		$applied = $this->applied( $context );
		return $this->preview_shape(
			array(
				'summary'    => sprintf(
					/* translators: %d: images without alt */
					_n( '%d image on this page has no alt attribute.', '%d images on this page have no alt attribute.', count( $images ), 'ayzeo-geo-seo' ),
					count( $images )
				),
				'before'     => implode( "\n", $before ),
				'after'      => implode( "\n", $after ),
				'notes'      => $notes,
				'links'      => '' !== self::edit_link( $context ) ? array( __( 'Open the editor', 'ayzeo-geo-seo' ) => self::edit_link( $context ) ) : array(),
				'can_apply'  => $fixable > 0,
				'applied'    => $applied,
				'can_revert' => $applied,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( array $context ) {
		$post = self::post( $context );
		if ( ! $post ) {
			return array( 'message' => __( 'The post no longer exists.', 'ayzeo-geo-seo' ) );
		}
		$before = array();
		$after  = array();
		foreach ( self::images_without_alt( $post ) as $image ) {
			if ( $image['attachment_id'] <= 0 || '' !== $image['current_alt'] || '' === $image['title'] ) {
				continue;
			}
			$before[ $image['attachment_id'] ] = $image['current_alt'];
			$after[ $image['attachment_id'] ]  = $image['title'];
			update_post_meta( $image['attachment_id'], '_wp_attachment_image_alt', $image['title'] );
		}
		if ( empty( $after ) ) {
			return array( 'message' => __( 'No media library image needed an alt text.', 'ayzeo-geo-seo' ) );
		}
		$this->log->record( $post->ID, $this->id(), $before, $after );
		return array(
			/* translators: %d: images updated */
			'message' => sprintf( _n( 'Alt text set on %d media library image.', 'Alt text set on %d media library images.', count( $after ), 'ayzeo-geo-seo' ), count( $after ) ),
			'before'  => $before,
			'after'   => $after,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function revert( array $context ) {
		$post_id = self::post_id( $context );
		$last    = $this->log->last( $post_id, $this->id() );
		if ( ! $last || ! is_array( $last['before'] ) ) {
			return array( 'message' => __( 'Nothing to revert.', 'ayzeo-geo-seo' ) );
		}
		foreach ( $last['before'] as $attachment_id => $alt ) {
			if ( '' === (string) $alt ) {
				delete_post_meta( (int) $attachment_id, '_wp_attachment_image_alt' );
			} else {
				update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', (string) $alt );
			}
		}
		$this->log->forget( $post_id, $this->id() );
		return array( 'message' => __( 'Alt texts restored.', 'ayzeo-geo-seo' ) );
	}

	/**
	 * Images in the post content whose tag has no alt attribute.
	 *
	 * @param \WP_Post $post Post.
	 * @return array[] src, attachment_id, title, current_alt
	 */
	public static function images_without_alt( $post ) {
		$out = array();
		if ( ! preg_match_all( '/<img\b[^>]*>/i', (string) $post->post_content, $matches ) ) {
			return $out;
		}
		$seen = array();
		foreach ( $matches[0] as $tag ) {
			if ( preg_match( '/\salt\s*=/i', $tag ) ) {
				continue;
			}
			$src = '';
			if ( preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $m ) ) {
				$src = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
			}
			if ( '' === $src || isset( $seen[ $src ] ) ) {
				continue;
			}
			$seen[ $src ]  = true;
			$attachment_id = 0;
			if ( preg_match( '/wp-image-(\d+)/', $tag, $m ) ) {
				$attachment_id = (int) $m[1];
			} elseif ( 0 === strpos( $src, 'http' ) ) {
				$attachment_id = (int) attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.[a-z]{3,4}$)/i', '', $src ) );
			}
			$attachment = $attachment_id > 0 ? get_post( $attachment_id ) : null;
			if ( $attachment && 'attachment' !== $attachment->post_type ) {
				$attachment    = null;
				$attachment_id = 0;
			}
			$out[] = array(
				'src'           => $src,
				'attachment_id' => $attachment_id,
				'title'         => $attachment ? trim( wp_strip_all_tags( $attachment->post_title ) ) : '',
				'current_alt'   => $attachment_id > 0 ? trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) : '',
			);
		}
		return $out;
	}
}
