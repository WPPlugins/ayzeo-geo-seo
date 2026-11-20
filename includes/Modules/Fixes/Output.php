<?php
/**
 * Front-end output of applied fixes.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

use Ayzeo\WP\Modules\Fixes\Adapters\Native;
use Ayzeo\WP\Modules\Fixes\Local\MetaDescriptionFallback;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints in wp_head what the fixes stored: the native meta description and
 * title (only while no SEO plugin is active; the posts index used as the home
 * page takes its description from the site tagline), the Open Graph fallback, the
 * suggested JSON-LD of a page (_ayzeo_jsonld) and the structured data
 * fallback, both only while the page carries no foreign JSON-LD.
 */
final class Output {

	const OPTION_STRUCTURED_DATA  = 'ayzeo_fix_structured_data';
	const OPTION_OPEN_GRAPH       = 'ayzeo_fix_open_graph';
	const OPTION_HOME_DESCRIPTION = 'ayzeo_fix_home_description';
	const META_JSONLD             = '_ayzeo_jsonld';
	const META_SUPPRESSED         = '_ayzeo_jsonld_suppressed';
	const OPTION_SUPPRESSED_HOME  = 'ayzeo_jsonld_suppressed_home';

	/**
	 * Adds hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'print_head' ), 1 );
		add_filter( 'pre_get_document_title', array( $this, 'filter_title' ), 20 );
	}

	/**
	 * Document title from _ayzeo_meta_title (native adapter only).
	 *
	 * @param string $title Title so far.
	 * @return string
	 */
	public function filter_title( $title ) {
		if ( ! is_singular() || Adapters::seo_plugin_active() ) {
			return $title;
		}
		$custom = (string) get_post_meta( get_queried_object_id(), Native::META_TITLE, true );
		return '' !== $custom ? $custom : $title;
	}

	/**
	 * Head output.
	 *
	 * @return void
	 */
	public function print_head() {
		$post     = is_singular() ? get_queried_object() : null;
		$post_id  = $post instanceof \WP_Post ? (int) $post->ID : 0;
		$is_front = is_front_page();
		$is_home  = is_home();

		if ( ! Adapters::seo_plugin_active() ) {
			if ( $post_id > 0 ) {
				$description = (string) get_post_meta( $post_id, Native::META_DESCRIPTION, true );
			} else {
				$description = $is_front && get_option( self::OPTION_HOME_DESCRIPTION ) ? self::home_description() : '';
			}
			if ( '' !== $description ) {
				echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
			}
			if ( get_option( self::OPTION_OPEN_GRAPH ) && ( $post_id > 0 || $is_front || $is_home ) ) {
				foreach ( self::open_graph_tags( $post, $is_front || $is_home ) as $property => $content ) {
					if ( 0 === strpos( $property, 'twitter:' ) ) {
						echo '<meta name="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
					} else {
						echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
					}
				}
			}
		}

		if ( ! $is_front && ! $is_home && 0 === $post_id ) {
			return;
		}
		if ( self::is_suppressed( $post_id ) ) {
			return;
		}

		$stored = $post_id > 0 ? get_post_meta( $post_id, self::META_JSONLD, true ) : '';
		if ( is_string( $stored ) && '' !== $stored ) {
			$decoded = json_decode( $stored, true );
			if ( is_array( $decoded ) ) {
				self::print_jsonld( $decoded );
				return;
			}
		}

		if ( get_option( self::OPTION_STRUCTURED_DATA ) && ! Adapters::detect()->outputs_jsonld() ) {
			self::print_jsonld( Schema::build( $post instanceof \WP_Post ? $post : null, $is_front || $is_home ) );
		}
	}

	/**
	 * Meta description of the posts index used as the home page: the site
	 * tagline, trimmed. Empty without a tagline.
	 *
	 * @return string
	 */
	public static function home_description() {
		return MetaDescriptionFallback::trim_description( (string) get_bloginfo( 'description' ) );
	}

	/**
	 * Open Graph and Twitter tags for a page.
	 *
	 * @param \WP_Post|null $post     Post.
	 * @param bool          $is_front Front page or posts index.
	 * @return array property => content
	 */
	public static function open_graph_tags( $post, $is_front ) {
		$site = get_bloginfo( 'name' );
		if ( $post instanceof \WP_Post && ! $is_front ) {
			$title       = get_the_title( $post );
			$url         = (string) get_permalink( $post );
			$type        = 'page' === $post->post_type ? 'website' : 'article';
			$description = (string) get_post_meta( $post->ID, Native::META_DESCRIPTION, true );
			if ( '' === $description ) {
				$text        = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
				$text        = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
				$description = '' === $text ? '' : wp_html_excerpt( $text, 200, '' );
			}
			$image = get_post_thumbnail_id( $post ) ? wp_get_attachment_image_url( (int) get_post_thumbnail_id( $post ), 'large' ) : '';
		} else {
			$title       = $site;
			$url         = home_url( '/' );
			$type        = 'website';
			$description = get_bloginfo( 'description' );
			$image       = '';
		}
		if ( '' === (string) $image ) {
			$logo  = (int) get_theme_mod( 'custom_logo' );
			$image = $logo > 0 ? (string) wp_get_attachment_image_url( $logo, 'full' ) : (string) get_site_icon_url( 512 );
		}
		$tags = array(
			'og:site_name' => $site,
			'og:type'      => $type,
			'og:title'     => $title,
			'og:url'       => $url,
			'twitter:card' => '' !== $image ? 'summary_large_image' : 'summary',
		);
		if ( '' !== $description ) {
			$tags['og:description'] = $description;
		}
		if ( '' !== $image ) {
			$tags['og:image'] = $image;
		}
		return $tags;
	}

	/**
	 * Prints a JSON-LD block. Slashes stay escaped so "</script>" cannot appear.
	 *
	 * @param array $data JSON-LD document.
	 * @return void
	 */
	public static function print_jsonld( array $data ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			return;
		}
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON produced by wp_json_encode with escaped slashes.
	}

	/**
	 * Whether the plugin must not print JSON-LD on a page because a foreign
	 * block was detected there.
	 *
	 * @param int $post_id Post id, 0 for the front page or posts index.
	 * @return bool
	 */
	public static function is_suppressed( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 ) {
			return '1' === (string) get_post_meta( $post_id, self::META_SUPPRESSED, true );
		}
		return (bool) get_option( self::OPTION_SUPPRESSED_HOME, false );
	}

	/**
	 * Stores the suppression flag.
	 *
	 * @param int  $post_id    Post id, 0 for the front page or posts index.
	 * @param bool $suppressed Whether foreign JSON-LD exists.
	 * @return void
	 */
	public static function set_suppressed( $post_id, $suppressed ) {
		$post_id = (int) $post_id;
		if ( $post_id > 0 ) {
			if ( $suppressed ) {
				update_post_meta( $post_id, self::META_SUPPRESSED, '1' );
			} else {
				delete_post_meta( $post_id, self::META_SUPPRESSED );
			}
			return;
		}
		if ( $suppressed ) {
			update_option( self::OPTION_SUPPRESSED_HOME, true, false );
		} else {
			delete_option( self::OPTION_SUPPRESSED_HOME );
		}
	}

	/**
	 * Decides from the raw JSON-LD blocks of an audited page whether foreign
	 * structured data exists there: anything that is neither the plugin's
	 * fallback graph nor the stored suggested block of that post.
	 *
	 * @param int      $post_id Post id.
	 * @param string[] $blocks  Raw JSON-LD strings.
	 * @return bool
	 */
	public static function has_foreign_jsonld( $post_id, array $blocks ) {
		$stored     = $post_id > 0 ? (string) get_post_meta( (int) $post_id, self::META_JSONLD, true ) : '';
		$stored_key = '' !== $stored ? self::normalise( $stored ) : '';
		foreach ( $blocks as $raw ) {
			if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
				continue;
			}
			if ( Schema::is_own_block( $raw ) ) {
				continue;
			}
			if ( '' !== $stored_key && self::normalise( $raw ) === $stored_key ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * Canonical JSON text for equality checks.
	 *
	 * @param string $json JSON.
	 * @return string
	 */
	private static function normalise( $json ) {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return trim( $json );
		}
		return (string) wp_json_encode( $decoded );
	}
}
