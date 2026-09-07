<?php
/**
 * Decides whether a post may be submitted to IndexNow.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\IndexNow;

use Ayzeo\WP\Modules\Audit\Engine\RobotsTxt;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A URL is submitted only when every rule holds: viewable post type that is
 * selected in the settings, status publish, no password, not an attachment,
 * not noindex through Yoast, Rank Math, SEOPress or AIOSEO, search engines
 * not discouraged (blog_public) and the permalink path allowed by the site's
 * robots.txt for "*" and "bingbot". Removals only need a viewable, selected
 * post type: the URL is gone and the engine should recrawl it.
 */
final class Eligibility {

	const REASON_OK           = 'ok';
	const REASON_TYPE         = 'post_type';
	const REASON_NOT_SELECTED = 'not_selected';
	const REASON_STATUS       = 'status';
	const REASON_PASSWORD     = 'password';
	const REASON_NOINDEX      = 'noindex';
	const REASON_BLOG_PUBLIC  = 'blog_public';
	const REASON_ROBOTS       = 'robots';
	const REASON_NO_URL       = 'no_url';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Returns the robots.txt content; defaults to SiteRobots::content().
	 *
	 * @var callable
	 */
	private $robots_source;

	/**
	 * Parsed robots.txt for this request.
	 *
	 * @var RobotsTxt|null
	 */
	private $robots = null;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings      Module settings.
	 * @param callable|null $robots_source Returns the robots.txt content (tests).
	 */
	public function __construct( Settings $settings, $robots_source = null ) {
		$this->settings      = $settings;
		$this->robots_source = is_callable( $robots_source ) ? $robots_source : array( SiteRobots::class, 'content' );
	}

	/**
	 * Evaluates a post.
	 *
	 * @param \WP_Post $post        Post.
	 * @param bool     $for_removal Whether the URL is submitted because it disappeared.
	 * @return array { eligible: bool, reason: string, url: string }
	 */
	public function evaluate( \WP_Post $post, $for_removal = false ) {
		$type = (string) $post->post_type;

		if ( 'attachment' === $type || 'revision' === $type || ! is_post_type_viewable( $type ) ) {
			return $this->verdict( false, self::REASON_TYPE, '' );
		}
		if ( ! $this->settings->includes_post_type( $type ) ) {
			return $this->verdict( false, self::REASON_NOT_SELECTED, '' );
		}

		$url = $for_removal ? $this->removal_url( $post ) : (string) get_permalink( $post );
		if ( '' === $url ) {
			return $this->verdict( false, self::REASON_NO_URL, '' );
		}

		if ( $for_removal ) {
			return $this->verdict( true, self::REASON_OK, $url );
		}

		if ( 'publish' !== (string) $post->post_status ) {
			return $this->verdict( false, self::REASON_STATUS, $url );
		}
		if ( '' !== (string) $post->post_password ) {
			return $this->verdict( false, self::REASON_PASSWORD, $url );
		}
		if ( $this->is_noindex( $post ) ) {
			return $this->verdict( false, self::REASON_NOINDEX, $url );
		}
		if ( ! $this->site_is_public() ) {
			return $this->verdict( false, self::REASON_BLOG_PUBLIC, $url );
		}
		if ( ! $this->robots_allow( $url ) ) {
			return $this->verdict( false, self::REASON_ROBOTS, $url );
		}
		return $this->verdict( true, self::REASON_OK, $url );
	}

	/**
	 * Whether search engines are not discouraged in Settings, Reading.
	 *
	 * @return bool
	 */
	public function site_is_public() {
		return '0' !== (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Permalink of a post that was published before the current change: the
	 * object may already carry a non-public status (WordPress then forces a
	 * plain ?p= permalink) or a __trashed slug suffix, so both are undone on
	 * a copy before asking for the pretty URL.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function removal_url( \WP_Post $post ) {
		$copy = clone $post;
		if ( 'publish' !== (string) $copy->post_status ) {
			$copy->post_status = 'publish';
		}
		$suffix = '__trashed';
		if ( '' !== (string) $copy->post_name && substr( (string) $copy->post_name, -strlen( $suffix ) ) === $suffix ) {
			$desired         = get_post_meta( (int) $copy->ID, '_wp_desired_post_slug', true );
			$copy->post_name = is_string( $desired ) && '' !== $desired ? $desired : substr( (string) $copy->post_name, 0, -strlen( $suffix ) );
		}
		return (string) get_permalink( $copy );
	}

	/**
	 * Whether an SEO plugin marks the post noindex. Every check is guarded so
	 * a plugin that is not installed costs one meta lookup at most.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public function is_noindex( \WP_Post $post ) {
		$id = (int) $post->ID;

		// Yoast SEO: "1" = noindex, "2" = index, "" = default.
		if ( '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}

		// Rank Math: serialised array of robots directives.
		$rank_math = get_post_meta( $id, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', array_map( 'strval', $rank_math ), true ) ) {
			return true;
		}

		// SEOPress: "yes" means noindex.
		if ( 'yes' === (string) get_post_meta( $id, '_seopress_robots_index', true ) ) {
			return true;
		}

		// AIOSEO stores robots flags in its own table. Verify at implementation:
		// the model class and property names are assumed from the AIOSEO source
		// layout; every access is guarded.
		if ( class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) && is_callable( array( '\AIOSEO\Plugin\Common\Models\Post', 'getPost' ) ) ) {
			try {
				$aioseo_post = \AIOSEO\Plugin\Common\Models\Post::getPost( $id );
				if ( is_object( $aioseo_post ) && isset( $aioseo_post->robots_default ) && empty( $aioseo_post->robots_default ) && ! empty( $aioseo_post->robots_noindex ) ) {
					return true;
				}
			} catch ( \Throwable $throwable ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * Whether the URL path is allowed for "*" and "bingbot" by the site's robots.txt.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public function robots_allow( $url ) {
		$parts = wp_parse_url( $url );
		$path  = is_array( $parts ) && ! empty( $parts['path'] ) ? (string) $parts['path'] : '/';
		if ( is_array( $parts ) && ! empty( $parts['query'] ) ) {
			$path .= '?' . $parts['query'];
		}
		$robots = $this->robots();
		return $robots->isPathAllowed( $path, '*' ) && $robots->isPathAllowed( $path, 'bingbot' );
	}

	/**
	 * Parsed robots.txt, built once per request.
	 *
	 * @return RobotsTxt
	 */
	private function robots() {
		if ( null === $this->robots ) {
			$content      = call_user_func( $this->robots_source );
			$this->robots = new RobotsTxt( is_string( $content ) ? $content : '' );
		}
		return $this->robots;
	}

	/**
	 * Result shape.
	 *
	 * @param bool   $eligible Eligible.
	 * @param string $reason   Reason code.
	 * @param string $url      URL.
	 * @return array
	 */
	private function verdict( $eligible, $reason, $url ) {
		return array(
			'eligible' => (bool) $eligible,
			'reason'   => $reason,
			'url'      => $url,
		);
	}

	/**
	 * Human readable explanation for a reason code.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function explain( $reason ) {
		switch ( $reason ) {
			case self::REASON_OK:
				return __( 'Eligible.', 'ayzeo-geo-seo' );
			case self::REASON_TYPE:
				return __( 'This post type is not shown on the site.', 'ayzeo-geo-seo' );
			case self::REASON_NOT_SELECTED:
				return __( 'This post type is not selected for submission.', 'ayzeo-geo-seo' );
			case self::REASON_STATUS:
				return __( 'The post is not published.', 'ayzeo-geo-seo' );
			case self::REASON_PASSWORD:
				return __( 'The post is password protected.', 'ayzeo-geo-seo' );
			case self::REASON_NOINDEX:
				return __( 'The post is set to noindex by your SEO plugin.', 'ayzeo-geo-seo' );
			case self::REASON_BLOG_PUBLIC:
				return __( 'Search engine visibility is discouraged in Settings, Reading.', 'ayzeo-geo-seo' );
			case self::REASON_ROBOTS:
				return __( 'Your robots.txt blocks this path for search engines.', 'ayzeo-geo-seo' );
			case self::REASON_NO_URL:
				return __( 'The post has no public URL.', 'ayzeo-geo-seo' );
		}
		return __( 'Not eligible.', 'ayzeo-geo-seo' );
	}
}
