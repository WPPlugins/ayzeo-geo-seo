<?php
/**
 * Per-page analysis context passed to every check.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Immutable check context.
 */
final class Context {

	/**
	 * Page URL.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Page domain (hostname, www kept, like browserlessClient.extractDomain).
	 *
	 * @var string
	 */
	private $domain;

	/**
	 * Whether the page is the homepage.
	 *
	 * @var bool
	 */
	private $isHomepage;

	/**
	 * Robots analysis (RobotsTxt::analyze()) or null when not available.
	 *
	 * @var array|null
	 */
	private $robotsAnalysis;

	/**
	 * Reference time for freshness checks.
	 *
	 * @var DateTimeImmutable
	 */
	private $now;

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Lowercased response headers of the page (optional; X-Robots-Tag).
	 *
	 * @var array
	 */
	private $responseHeaders;

	/**
	 * Constructor.
	 *
	 * @param string $url     Page URL (absolute).
	 * @param array  $options {
	 *     Optional overrides.
	 *
	 *     @type string                 $domain          Hostname; default from $url.
	 *     @type bool|null              $isHomepage      Default: platform rule (path is '' or '/').
	 *     @type array|null             $robotsAnalysis  RobotsTxt::analyze() result.
	 *     @type DateTimeImmutable|null $now             Reference time; default now (UTC).
	 *     @type Rules|null             $rules           Rules; default Rules::load().
	 *     @type array                  $responseHeaders Response headers map.
	 * }
	 */
	public function __construct( string $url, array $options = array() ) {
		$this->url    = $url;
		$this->domain = isset( $options['domain'] ) && is_string( $options['domain'] ) && '' !== $options['domain']
			? strtolower( $options['domain'] )
			: Url::extractDomain( $url );

		if ( isset( $options['isHomepage'] ) && is_bool( $options['isHomepage'] ) ) {
			$this->isHomepage = $options['isHomepage'];
		} else {
			$this->isHomepage = self::platformIsHomepage( $url );
		}

		$this->robotsAnalysis = isset( $options['robotsAnalysis'] ) && is_array( $options['robotsAnalysis'] ) ? $options['robotsAnalysis'] : null;
		$this->now            = isset( $options['now'] ) && $options['now'] instanceof DateTimeImmutable
			? $options['now']
			: new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->rules          = isset( $options['rules'] ) && $options['rules'] instanceof Rules ? $options['rules'] : Rules::load();

		$headers = array();
		if ( isset( $options['responseHeaders'] ) && is_array( $options['responseHeaders'] ) ) {
			foreach ( $options['responseHeaders'] as $name => $value ) {
				$headers[ strtolower( (string) $name ) ] = $value;
			}
		}
		$this->responseHeaders = $headers;
	}

	/**
	 * Platform homepage rule: `new URL(url).pathname.replace(/\/$/, '') === ''`.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function platformIsHomepage( string $url ): bool {
		$parsed = Url::parse( $url );
		if ( null === $parsed ) {
			return false;
		}
		$path = (string) preg_replace( '#/$#', '', $parsed['pathname'] );
		return '' === $path;
	}

	/**
	 * Page URL.
	 *
	 * @return string
	 */
	public function url(): string {
		return $this->url;
	}

	/**
	 * Page domain (hostname).
	 *
	 * @return string
	 */
	public function domain(): string {
		return $this->domain;
	}

	/**
	 * URL scheme (lowercase) or '' when unparsable.
	 *
	 * @return string
	 */
	public function scheme(): string {
		$parsed = Url::parse( $this->url );
		return null === $parsed ? '' : $parsed['scheme'];
	}

	/**
	 * Whether the page is the homepage.
	 *
	 * @return bool
	 */
	public function isHomepage(): bool {
		return $this->isHomepage;
	}

	/**
	 * Robots analysis or null.
	 *
	 * @return array|null
	 */
	public function robotsAnalysis() {
		return $this->robotsAnalysis;
	}

	/**
	 * Reference time.
	 *
	 * @return DateTimeImmutable
	 */
	public function now(): DateTimeImmutable {
		return $this->now;
	}

	/**
	 * Rules.
	 *
	 * @return Rules
	 */
	public function rules(): Rules {
		return $this->rules;
	}

	/**
	 * Lowercased response headers.
	 *
	 * @return array
	 */
	public function responseHeaders(): array {
		return $this->responseHeaders;
	}

	/**
	 * A response header value (first value when multi-valued) or null.
	 *
	 * @param string $name Header name (any case).
	 * @return string|null
	 */
	public function responseHeader( string $name ) {
		$key = strtolower( $name );
		if ( ! array_key_exists( $key, $this->responseHeaders ) ) {
			return null;
		}
		$value = $this->responseHeaders[ $key ];
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return null === $value || false === $value ? null : (string) $value;
	}
}
