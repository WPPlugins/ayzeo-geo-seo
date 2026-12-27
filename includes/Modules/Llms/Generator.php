<?php
/**
 * Puts the generated files together.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Llms;

use Ayzeo\WP\Modules\Audit\PageSelector;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Selects the entries and writes both texts from them. Posts are selected
 * inside VisitorContext::run(), whoever started the build. Page text always
 * comes from a probe: of draft() here, of Rebuild for the automatic files.
 */
final class Generator {

	/**
	 * Seconds after which the draft asks for no further page. A person waits
	 * for it, and hosts end a request after 30 to 60 seconds.
	 */
	const DRAFT_BUDGET = 10;

	/**
	 * Pages without an answer in a row after which the draft asks for no
	 * further one: the server is busy or limits requests.
	 */
	const DRAFT_SILENT = 3;

	/**
	 * Preferences (audit pins and excludes take part in the ranking).
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Stored state.
	 *
	 * @var State
	 */
	private $state;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Preferences.
	 * @param State    $state    Stored state.
	 */
	public function __construct( Settings $settings, State $state ) {
		$this->settings = $settings;
		$this->state    = $state;
	}

	/**
	 * Draft for the editor, reviewed by a person before it goes live. The home
	 * page is asked for first; one that redirects within the site (to a
	 * language, or to https) is followed. Then the listed pages are asked for,
	 * most important first, until the time is up. The probes run outside
	 * VisitorContext, which refuses requests; Probe makes each one anonymous.
	 *
	 * @param Probe         $probe Probe.
	 * @param callable|null $clock Seconds as float (tests).
	 * @return array refused (Probe reason, "same" when all pages show the same text, '' when the site is open), target (of a redirect), text, links, left_out (pages that turned the visitor away), firewall (whether more than half of the pages were refused with 401 or 403), has_tagline
	 */
	public function draft( Probe $probe, $clock = null ) {
		$clock    = is_callable( $clock ) ? $clock : static function () {
			return microtime( true );
		};
		$until    = call_user_func( $clock ) + self::DRAFT_BUDGET;
		$home_url = $this->home_url();
		$asked    = $home_url;
		$home     = $probe->check( $asked );
		for ( $hop = 0; $hop < 3 && 'redirect' === $home['reason'] && Probe::is_on_site( $home['target'] ); $hop++ ) {
			$asked = $home['target'];
			$home  = $probe->check( $asked, (int) ceil( $until - call_user_func( $clock ) ) );
		}
		if ( ! $home['passed'] ) {
			return array(
				'refused' => $home['reason'],
				'target'  => $home['target'],
			);
		}
		// The site address is stored with http, but visitors get https: every other page would redirect as well.
		$https    = 0 === strpos( $asked, 'https:' ) && 0 === strpos( $home_url, 'http:' );
		$entries  = array();
		$left_out = 0;
		$silent   = 0;
		$probed   = 0;
		$denied   = 0;
		$hashes   = array();
		foreach ( $this->entries() as $entry ) {
			$is_home      = untrailingslashit( $entry['url'] ) === untrailingslashit( $home_url );
			$entry['url'] = $https ? (string) preg_replace( '/^http:/', 'https:', $entry['url'] ) : $entry['url'];
			$answer       = $is_home ? $home : null;
			$time         = $until - call_user_func( $clock );
			if ( ! $is_home && $time > 0 && $silent < self::DRAFT_SILENT ) {
				$answer = $probe->check( $entry['url'], (int) ceil( $time ) );
				$silent = Probe::is_no_answer( $answer['reason'] ) ? $silent + 1 : 0;
				++$probed;
				$denied += in_array( $answer['status'], array( 401, 403 ), true ) ? 1 : 0;
			}
			if ( null === $answer || Probe::is_no_answer( $answer['reason'] ) ) {
				$entry['description'] = Descriptions::for_draft( $entry );
			} elseif ( $answer['passed'] ) {
				$text                 = $answer['page']->text();
				$entry['title']       = Descriptions::title( $entry, $answer['page'] );
				$entry['description'] = Descriptions::from_page( $entry, $answer['page'], $text );
				if ( ! $is_home ) {
					$hashes[] = Rebuild::fingerprint( $answer['page'], $text );
				}
			} else {
				++$left_out;
				continue;
			}
			$entries[] = $entry;
		}
		if ( Rebuild::is_same( $hashes ) ) {
			return array(
				'refused' => 'same',
				'target'  => '',
			);
		}
		$with_full = $this->state->publish_full() && '' !== $this->state->full_text();
		return array(
			'refused'     => '',
			'target'      => '',
			'text'        => $this->llms_txt( $entries, $with_full ? $this->full_url() : '' ),
			'links'       => count( $entries ) + ( $with_full ? 1 : 0 ),
			'left_out'    => $left_out,
			'firewall'    => 2 * $denied > $probed,
			'has_tagline' => '' !== self::tagline(),
		);
	}

	/**
	 * Entries of both files. With llms-full.txt published one link is kept
	 * for it, so that both files hold the same pages within the limit.
	 *
	 * @return array[]
	 */
	public function entries() {
		return VisitorContext::run(
			function () {
				$selector = new ContentSelector( new PageSelector( $this->settings ), new Visibility(), $this->settings );
				return $selector->select( max( 1, ContentSelector::max_links() - ( $this->state->publish_full() ? 1 : 0 ) ) );
			}
		);
	}

	/**
	 * Address of the home page.
	 *
	 * @return string
	 */
	public function home_url() {
		return VisitorContext::run( array( Languages::class, 'home_url' ) );
	}

	/**
	 * Address of llms-full.txt.
	 *
	 * @return string
	 */
	public function full_url() {
		return VisitorContext::run(
			static function () {
				return home_url( '/llms-full.txt' );
			}
		);
	}

	/**
	 * Text of llms.txt.
	 *
	 * @param array[] $entries  Entries with description.
	 * @param string  $full_url Address of llms-full.txt, '' to leave the link out.
	 * @return string
	 */
	public function llms_txt( array $entries, $full_url ) {
		return VisitorContext::run(
			static function () use ( $entries, $full_url ) {
				$secondary = '' !== $full_url ? array(
					array(
						'url'         => $full_url,
						'title'       => 'llms-full.txt',
						'description' => __( 'The full text of these pages in one file', 'ayzeo-geo-seo' ),
					),
				) : array();
				return LlmsModule::clean( Builder::build( self::site_name(), self::summary(), $entries, array( __CLASS__, 'group' ), $secondary ) );
			}
		);
	}

	/**
	 * Document of llms-full.txt.
	 *
	 * @param array[] $entries Entries with section and thin.
	 * @return array See FullBuilder::assemble().
	 */
	public function full( array $entries ) {
		return VisitorContext::run(
			static function () use ( $entries ) {
				return FullBuilder::assemble( Builder::head( self::site_name(), self::summary() ), $entries );
			}
		);
	}

	/**
	 * Entries that are still public. A run can take several events, and a
	 * page can lose its public status meanwhile.
	 *
	 * @param array[] $entries Entries.
	 * @return array[]
	 */
	public function still_public( array $entries ) {
		$ids = array_values( array_filter( array_map( 'intval', array_column( $entries, 'post_id' ) ) ) );
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
		$public = self::published( $ids );
		return array_values(
			array_filter(
				$entries,
				function ( $entry ) use ( $public ) {
					$id = (int) $entry['post_id'];
					return 0 === $id || ( in_array( $id, $public, true ) && $this->allows( $id ) );
				}
			)
		);
	}

	/**
	 * Whether a post may be listed, by the same rules as the selection.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function allows( $post_id ) {
		return (bool) VisitorContext::run(
			static function () use ( $post_id ) {
				$visibility = new Visibility();
				return $visibility->allows( get_post( (int) $post_id ) );
			}
		);
	}

	/**
	 * Site name, the host when none is set.
	 *
	 * @return string
	 */
	private static function site_name() {
		$name = Text::line( get_bloginfo( 'name' ) );
		return '' !== $name ? $name : (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	}

	/**
	 * Tagline; the text old WordPress versions shipped as default does not count.
	 *
	 * @return string
	 */
	private static function tagline() {
		$tagline = Text::line( get_bloginfo( 'description' ) );
		return 'Just another WordPress site' === $tagline ? '' : $tagline;
	}

	/**
	 * Tagline, or a neutral sentence.
	 *
	 * @return string
	 */
	private static function summary() {
		$tagline = self::tagline();
		/* translators: %s: site name */
		return '' !== $tagline ? $tagline : sprintf( __( 'This is the website of %s.', 'ayzeo-geo-seo' ), self::site_name() );
	}

	/**
	 * Section heading of a post type.
	 *
	 * @param string $type Post type.
	 * @return string
	 */
	public static function group( $type ) {
		if ( 'page' === $type ) {
			return __( 'Pages', 'ayzeo-geo-seo' );
		}
		if ( 'post' === $type ) {
			return __( 'Posts', 'ayzeo-geo-seo' );
		}
		$object = get_post_type_object( $type );
		return $object && ! empty( $object->labels->name ) ? Text::line( $object->labels->name ) : $type;
	}

	/**
	 * Posts that are published without a password right now, read past the
	 * object cache.
	 *
	 * @param int[] $ids Post ids.
	 * @return int[]
	 */
	private static function published( array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND ID IN ({$placeholders})", $ids ) ) );
	}
}
