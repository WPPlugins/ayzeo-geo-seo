<?php
/**
 * Stored answers of the AI instructions form.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\AiInstructions;

use Ayzeo\WP\Modules\Audit\PageSelector;
use Ayzeo\WP\Modules\Audit\SiteContext;
use Ayzeo\WP\Modules\Llms\ContentSelector;
use Ayzeo\WP\Modules\Llms\Text;
use Ayzeo\WP\Modules\Llms\Visibility;
use Ayzeo\WP\Modules\Llms\VisitorContext;
use Ayzeo\WP\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option holds the answers, the addresses the owner unticked and the text
 * last turned into a page draft. Answers are plain text; HTML tags are removed.
 */
final class Answers {

	const OPTION = 'ayzeo_ai_page';

	/**
	 * Fields with their longest value in characters.
	 */
	const FIELDS = array(
		'name'     => 200,
		'summary'  => 500,
		'what'     => 4000,
		'audience' => 4000,
		'price'    => 4000,
		'describe' => 4000,
		'avoid'    => 4000,
		'contact'  => 2000,
	);

	/**
	 * Longest page text in characters.
	 */
	const TEXT_MAX = 60000;

	/**
	 * Main pages offered as links.
	 */
	const MAX_LINKS = 12;

	/**
	 * Entries asked from ContentSelector, which also returns blog posts.
	 */
	const EXAMINE = 24;

	/**
	 * An address as mail programs and Markdown put it in angle brackets.
	 */
	const ADDRESS_RE = '(?:https?://[^\s<>]+|(?:mailto:)?[^\s<>@]+@[^\s<>@]+)';

	/**
	 * Names of HTML elements. Anything else behind a "<" is text ("<EUR 5").
	 */
	const HTML_TAGS = 'a|abbr|acronym|address|applet|area|article|aside|audio|b|base|bdi|bdo|big|blockquote|body|br|button|canvas|caption|center|cite|code|col|colgroup|data|datalist|dd|del|details|dfn|dialog|dir|div|dl|dt|em|embed|fieldset|figcaption|figure|font|footer|form|frame|frameset|h[1-6]|head|header|hgroup|hr|html|i|iframe|img|input|ins|kbd|label|legend|li|link|main|map|mark|marquee|math|menu|meta|meter|nav|noscript|object|ol|optgroup|option|output|p|param|picture|pre|progress|q|rp|rt|ruby|s|samp|script|search|section|select|slot|small|source|span|strike|strong|style|sub|summary|sup|svg|table|tbody|td|template|textarea|tfoot|th|thead|time|title|tr|track|tt|u|ul|var|video|wbr';

	/**
	 * Preferences (audit pins and excludes take part in the page ranking).
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Preferences.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Stored values; before the first save, what WordPress knows.
	 *
	 * @return array Every key of FIELDS, plus excluded (string[]) and text.
	 */
	public function all() {
		$stored = get_option( self::OPTION, null );
		if ( ! is_array( $stored ) ) {
			$stored = array(
				'name'    => self::site_name(),
				'summary' => self::tagline(),
			);
		}
		$clean             = self::sanitize( $stored );
		$clean['excluded'] = isset( $stored['excluded'] ) ? self::urls( $stored['excluded'] ) : array();
		$clean['text']     = isset( $stored['text'] ) ? self::clean( $stored['text'], self::TEXT_MAX ) : '';
		return $clean;
	}

	/**
	 * Stores the answers; the page text stays.
	 *
	 * @param array $raw Raw values, keys of FIELDS plus excluded.
	 * @return array Stored values.
	 */
	public function save( array $raw ) {
		$values             = self::sanitize( $raw );
		$values['excluded'] = isset( $raw['excluded'] ) ? self::urls( $raw['excluded'] ) : array();
		$values['text']     = $this->all()['text'];
		update_option( self::OPTION, $values, false );
		return $values;
	}

	/**
	 * Stores the page text; the answers stay.
	 *
	 * @param string $text Page text.
	 * @return void
	 */
	public function save_text( $text ) {
		$values         = $this->all();
		$values['text'] = self::clean( $text, self::TEXT_MAX );
		update_option( self::OPTION, $values, false );
	}

	/**
	 * The main pages of the site a visitor can read, most important first,
	 * by the same rules as the generated llms.txt.
	 *
	 * @return array[] url, title
	 */
	public function links() {
		$entries = (array) VisitorContext::run(
			function () {
				$selector = new ContentSelector( new PageSelector( $this->settings ), new Visibility() );
				return $selector->select( self::EXAMINE );
			}
		);
		$links   = array();
		foreach ( $entries as $entry ) {
			if ( 'post' === $entry['type'] || self::is_ai_page( $entry['post_id'] ) ) {
				continue;
			}
			$links[] = array(
				'url'   => (string) $entry['url'],
				'title' => (string) $entry['title'],
			);
		}
		return array_slice( $links, 0, self::MAX_LINKS );
	}

	/**
	 * Whether a post is an AI instructions page itself.
	 *
	 * @param int $post_id Post id, 0 for a home page that lists posts.
	 * @return bool
	 */
	private static function is_ai_page( $post_id ) {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		return $post instanceof \WP_Post && in_array( (string) $post->post_name, SiteContext::AI_PAGE_SLUGS, true );
	}

	/**
	 * Cleans the text fields.
	 *
	 * @param array $raw Raw values.
	 * @return array<string,string>
	 */
	private static function sanitize( array $raw ) {
		$clean = array();
		foreach ( self::FIELDS as $key => $max ) {
			$clean[ $key ] = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? self::clean( $raw[ $key ], $max ) : '';
		}
		$clean['name']    = Text::collapse( $clean['name'] );
		$clean['summary'] = Text::collapse( $clean['summary'] );
		return $clean;
	}

	/**
	 * Plain text: valid UTF-8, no HTML tags or comments, \n line ends. Every
	 * other "<" and ">" is part of the text and stays: "<EUR 5, >EUR 3".
	 * sanitize_textarea_field() is no option, it deletes "%20" sequences.
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Longest result in characters.
	 * @return string
	 */
	public static function clean( $text, $max = self::TEXT_MAX ) {
		$text = wp_kses_no_null( wp_check_invalid_utf8( (string) $text ) );
		$text = mb_substr( str_replace( array( "\r\n", "\r" ), "\n", $text ), 0, self::TEXT_MAX );
		// An address in angle brackets loses only the brackets, and does not grow together with the text around it.
		$text = self::replace( '~(?<=[\p{L}\p{N}.,;:)])(?=<' . self::ADDRESS_RE . '>)~iu', ' ', $text );
		$text = self::replace( '~(<' . self::ADDRESS_RE . '>)(?=[\p{L}\p{N}(])~iu', '$1 ', $text );
		$text = self::replace( '~<(?:mailto:)?(' . self::ADDRESS_RE . ')>~i', '$1', $text );
		// Without "=" more than the name is no tag: "a <b and c> d".
		$text = self::replace( '~<!--.*?-->|<[/!?][a-z][^<>]*>|<(?:' . self::HTML_TAGS . ')(?:\s*/?|\s[^<>]*=[^<>]*)>~is', '', $text );
		return trim( mb_substr( $text, 0, (int) $max ) );
	}

	/**
	 * A preg_replace() that keeps the text when the expression gives up on it
	 * (backtrack or stack limit), instead of losing it.
	 *
	 * @param string $pattern     Expression.
	 * @param string $replacement Replacement.
	 * @param string $text        Text.
	 * @return string
	 */
	public static function replace( $pattern, $replacement, $text ) {
		$result = preg_replace( $pattern, $replacement, (string) $text );
		return is_string( $result ) ? $result : (string) $text;
	}

	/**
	 * List of addresses.
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]
	 */
	private static function urls( $raw ) {
		$urls = array();
		foreach ( is_array( $raw ) ? $raw : array() as $url ) {
			$url = is_scalar( $url ) ? esc_url_raw( (string) $url ) : '';
			if ( '' !== $url ) {
				$urls[ $url ] = $url;
			}
		}
		return array_slice( array_values( $urls ), 0, 100 );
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
}
