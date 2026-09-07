<?php
/**
 * Structured data built from WordPress data.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JSON-LD graph for the structured data fallback (guide 9.1): WebSite and
 * Organization on the front page, BlogPosting on posts, Article on other
 * viewable types, WebPage on pages, BreadcrumbList everywhere. Node ids carry
 * the "#ayzeo-" marker so the audit can tell the plugin's blocks from foreign
 * ones.
 */
final class Schema {

	const MARKER = '#ayzeo-';

	/**
	 * Graph for a post (null = the front page or posts index).
	 *
	 * @param \WP_Post|null $post     Post.
	 * @param bool          $is_front Whether the URL is the front page.
	 * @return array JSON-LD document with @context and @graph
	 */
	public static function build( $post, $is_front ) {
		$home  = home_url( '/' );
		$graph = array();

		$organization = self::organization( $home );
		$website      = self::website( $home, $organization['@id'] );

		if ( $is_front || ! $post ) {
			$graph[] = $organization;
			$graph[] = $website;
			$graph[] = self::breadcrumbs( array( self::crumb( 1, get_bloginfo( 'name' ), $home ) ), $home );
			if ( $post ) {
				$graph[] = self::webpage( $post, $website['@id'], $organization['@id'] );
			}
		} else {
			$graph[] = $organization;
			$graph[] = $website;
			if ( 'page' === $post->post_type ) {
				$graph[] = self::webpage( $post, $website['@id'], $organization['@id'] );
			} else {
				$graph[] = self::article( $post, $website['@id'], $organization['@id'], 'post' === $post->post_type ? 'BlogPosting' : 'Article' );
			}
			$graph[] = self::breadcrumbs( self::crumbs_for( $post, $home ), (string) get_permalink( $post ) );
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Whether a raw JSON-LD block was emitted by this plugin.
	 *
	 * @param string $raw Raw JSON.
	 * @return bool
	 */
	public static function is_own_block( $raw ) {
		return false !== strpos( (string) $raw, self::MARKER );
	}

	/**
	 * Organization node.
	 *
	 * @param string $home Home URL.
	 * @return array
	 */
	private static function organization( $home ) {
		$node = array(
			'@type' => 'Organization',
			'@id'   => $home . self::MARKER . 'organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => $home,
		);
		$logo = self::logo();
		if ( null !== $logo ) {
			$node['logo'] = $logo;
		}
		return $node;
	}

	/**
	 * WebSite node.
	 *
	 * @param string $home   Home URL.
	 * @param string $org_id Organization id.
	 * @return array
	 */
	private static function website( $home, $org_id ) {
		$node        = array(
			'@type'     => 'WebSite',
			'@id'       => $home . self::MARKER . 'website',
			'name'      => get_bloginfo( 'name' ),
			'url'       => $home,
			'publisher' => array( '@id' => $org_id ),
		);
		$description = get_bloginfo( 'description' );
		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		$language = get_bloginfo( 'language' );
		if ( '' !== $language ) {
			$node['inLanguage'] = $language;
		}
		$node['potentialAction'] = array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => $home . '?s={search_term_string}',
			),
			'query-input' => 'required name=search_term_string',
		);
		return $node;
	}

	/**
	 * WebPage node.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $site_id WebSite id.
	 * @param string   $org_id  Organization id.
	 * @return array
	 */
	private static function webpage( $post, $site_id, $org_id ) {
		$url  = (string) get_permalink( $post );
		$node = array(
			'@type'    => 'WebPage',
			'@id'      => $url . self::MARKER . 'webpage',
			'url'      => $url,
			'name'     => get_the_title( $post ),
			'isPartOf' => array( '@id' => $site_id ),
			'about'    => array( '@id' => $org_id ),
		);
		self::add_dates( $node, $post );
		$description = self::description( $post );
		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		$image = self::featured_image( $post );
		if ( null !== $image ) {
			$node['primaryImageOfPage'] = $image;
		}
		return $node;
	}

	/**
	 * Article or BlogPosting node.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $site_id WebSite id.
	 * @param string   $org_id  Organization id.
	 * @param string   $type    Article or BlogPosting.
	 * @return array
	 */
	private static function article( $post, $site_id, $org_id, $type ) {
		$url  = (string) get_permalink( $post );
		$node = array(
			'@type'            => $type,
			'@id'              => $url . self::MARKER . 'article',
			'headline'         => get_the_title( $post ),
			'url'              => $url,
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => $url,
			),
			'isPartOf'         => array( '@id' => $site_id ),
			'publisher'        => array( '@id' => $org_id ),
		);
		self::add_dates( $node, $post );
		$author = self::author( $post );
		if ( null !== $author ) {
			$node['author'] = $author;
		}
		$description = self::description( $post );
		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		$image = self::featured_image( $post );
		if ( null !== $image ) {
			$node['image'] = $image;
		}
		$language = get_bloginfo( 'language' );
		if ( '' !== $language ) {
			$node['inLanguage'] = $language;
		}
		return $node;
	}

	/**
	 * BreadcrumbList node.
	 *
	 * @param array  $items ListItem nodes.
	 * @param string $url   Page URL (for the id).
	 * @return array
	 */
	private static function breadcrumbs( array $items, $url ) {
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . self::MARKER . 'breadcrumb',
			'itemListElement' => $items,
		);
	}

	/**
	 * Crumbs: Home, parent pages, the post.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $home Home URL.
	 * @return array
	 */
	private static function crumbs_for( $post, $home ) {
		$items    = array( self::crumb( 1, get_bloginfo( 'name' ), $home ) );
		$position = 2;
		$parents  = array_reverse( get_post_ancestors( $post ) );
		foreach ( $parents as $parent_id ) {
			$items[] = self::crumb( $position, get_the_title( $parent_id ), (string) get_permalink( $parent_id ) );
			++$position;
		}
		$items[] = self::crumb( $position, get_the_title( $post ), (string) get_permalink( $post ) );
		return $items;
	}

	/**
	 * ListItem.
	 *
	 * @param int    $position Position.
	 * @param string $name     Name.
	 * @param string $url      URL.
	 * @return array
	 */
	private static function crumb( $position, $name, $url ) {
		return array(
			'@type'    => 'ListItem',
			'position' => (int) $position,
			'name'     => (string) $name,
			'item'     => (string) $url,
		);
	}

	/**
	 * Adds datePublished and dateModified.
	 *
	 * @param array    $node Node (by reference).
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	private static function add_dates( array &$node, $post ) {
		$published = get_post_time( 'c', true, $post );
		$modified  = get_post_modified_time( 'c', true, $post );
		if ( $published ) {
			$node['datePublished'] = $published;
		}
		if ( $modified ) {
			$node['dateModified'] = $modified;
		}
	}

	/**
	 * Person node of the author.
	 *
	 * @param \WP_Post $post Post.
	 * @return array|null
	 */
	private static function author( $post ) {
		$author_id = (int) $post->post_author;
		if ( $author_id <= 0 ) {
			return null;
		}
		$name = get_the_author_meta( 'display_name', $author_id );
		if ( '' === (string) $name ) {
			return null;
		}
		$node = array(
			'@type' => 'Person',
			'name'  => $name,
		);
		$url  = get_author_posts_url( $author_id );
		if ( $url ) {
			$node['url'] = $url;
		}
		return $node;
	}

	/**
	 * Excerpt-based description.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function description( $post ) {
		$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
		$text = wp_strip_all_tags( strip_shortcodes( (string) $text ) );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		return '' === $text ? '' : wp_html_excerpt( $text, 300, '' );
	}

	/**
	 * ImageObject of the featured image.
	 *
	 * @param \WP_Post $post Post.
	 * @return array|null
	 */
	private static function featured_image( $post ) {
		$thumbnail_id = (int) get_post_thumbnail_id( $post );
		if ( $thumbnail_id <= 0 ) {
			return null;
		}
		return self::image_object( $thumbnail_id );
	}

	/**
	 * ImageObject of the custom logo or site icon.
	 *
	 * @return array|null
	 */
	private static function logo() {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id > 0 ) {
			$object = self::image_object( $logo_id );
			if ( null !== $object ) {
				return $object;
			}
		}
		$icon = get_site_icon_url( 512 );
		if ( $icon ) {
			return array(
				'@type' => 'ImageObject',
				'url'   => $icon,
			);
		}
		return null;
	}

	/**
	 * ImageObject of an attachment.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return array|null
	 */
	private static function image_object( $attachment_id ) {
		$src = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return null;
		}
		$node = array(
			'@type' => 'ImageObject',
			'url'   => $src[0],
		);
		if ( ! empty( $src[1] ) && ! empty( $src[2] ) ) {
			$node['width']  = (int) $src[1];
			$node['height'] = (int) $src[2];
		}
		return $node;
	}
}
