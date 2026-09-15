<?php
/**
 * robots.txt parser and policy checks (port of utils/robotsChecker.js).
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine;

/**
 * Parsed robots.txt with the platform's bot policy evaluation.
 *
 * Bot lists resolve in this order: includes/Data/ai-crawlers.json (bots, majors, keyBots,
 * searchEngineBots, searchEngineMajors; the plugin refreshes it from the platform), then the
 * rulebook subsets (majorAiBots, keyAiBots, majorSearchEngineBots), then the built-in lists.
 * When a caller passes an explicit AI bot list, the file is not consulted and the rulebook
 * subsets apply.
 */
final class RobotsTxt {

	/**
	 * Built-in search engine crawlers.
	 */
	const SEARCH_ENGINE_BOTS = array( 'googlebot', 'bingbot', 'yandexbot', 'duckduckbot', 'baiduspider', 'slurp' );

	/**
	 * Built-in AI crawler list (utils/robotsChecker.js AI_CRAWLER_BOTS, 18 tokens).
	 */
	const AI_CRAWLER_BOTS = array(
		'gptbot',
		'oai-searchbot',
		'chatgpt-user',
		'claudebot',
		'claude-web',
		'anthropic-ai',
		'google-extended',
		'perplexitybot',
		'perplexity-user',
		'applebot-extended',
		'ccbot',
		'cohere-ai',
		'omgilibot',
		'bytespider',
		'diffbot',
		'facebookbot',
		'meta-externalagent',
		'duckassistbot',
	);

	/**
	 * Raw content.
	 *
	 * @var string
	 */
	private $content;

	/**
	 * Parse result { rules, hasContent, sitemapUrls }.
	 *
	 * @var array
	 */
	private $parsed;

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * AI crawler tokens in use.
	 *
	 * @var array
	 */
	private $aiBots;

	/**
	 * Major AI bots in use.
	 *
	 * @var array
	 */
	private $majorAiBots;

	/**
	 * Key AI bots in use.
	 *
	 * @var array
	 */
	private $keyAiBots;

	/**
	 * Search engine bots in use.
	 *
	 * @var array
	 */
	private $searchEngineBots;

	/**
	 * Major search engine bots in use.
	 *
	 * @var array
	 */
	private $searchEngineMajors;

	/**
	 * Cached bot lists loaded from ai-crawlers.json (keyed by path).
	 *
	 * @var array
	 */
	private static $botListCache = array();

	/**
	 * Constructor.
	 *
	 * @param string      $content     Raw robots.txt ('' when absent).
	 * @param Rules|null  $rules       Rules (majors / key bots / thresholds).
	 * @param array|null  $aiBots      Explicit AI crawler tokens (skips ai-crawlers.json).
	 * @param string|null $botListPath Path override for ai-crawlers.json.
	 */
	public function __construct( string $content, $rules = null, $aiBots = null, $botListPath = null ) {
		$this->content = $content;
		$this->parsed  = self::parse( $content );
		$this->rules   = $rules instanceof Rules ? $rules : Rules::load();

		$lists = is_array( $aiBots ) && count( $aiBots ) > 0
			? array( 'bots' => array_map( 'strtolower', $aiBots ) )
			: self::botLists( $botListPath );

		$this->aiBots             = isset( $lists['bots'] ) ? $lists['bots'] : self::AI_CRAWLER_BOTS;
		$this->majorAiBots        = isset( $lists['majors'] ) ? $lists['majors'] : $this->rules->majorAiBots();
		$this->keyAiBots          = isset( $lists['keyBots'] ) ? $lists['keyBots'] : $this->rules->keyAiBots();
		$this->searchEngineBots   = isset( $lists['searchEngineBots'] ) ? $lists['searchEngineBots'] : self::SEARCH_ENGINE_BOTS;
		$this->searchEngineMajors = isset( $lists['searchEngineMajors'] ) ? $lists['searchEngineMajors'] : $this->rules->majorSearchEngineBots();
	}

	/**
	 * Default path of the generated bot list.
	 *
	 * @return string
	 */
	public static function botListPath(): string {
		return dirname( __DIR__, 3 ) . '/Data/ai-crawlers.json';
	}

	/**
	 * Bot lists from ai-crawlers.json: { bots, majors?, keyBots?, searchEngineBots?, searchEngineMajors? }.
	 *
	 * Accepts a JSON list of tokens or `{ "bots": [ { "token": "gptbot", ... } ], "majors": [...], ... }`.
	 * `bots` always resolves (built-in fallback); the subsets are present only when the file lists them.
	 *
	 * @param string|null $path Path override.
	 * @return array
	 */
	public static function botLists( $path = null ): array {
		$path = null === $path ? self::botListPath() : $path;
		if ( array_key_exists( $path, self::$botListCache ) ) {
			return self::$botListCache[ $path ];
		}
		$lists = array( 'bots' => self::AI_CRAWLER_BOTS );
		if ( is_readable( $path ) ) {
			$json    = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $decoded ) ) {
				$rawBots = isset( $decoded['bots'] ) && is_array( $decoded['bots'] ) ? $decoded['bots'] : ( isset( $decoded['bots'] ) ? array() : $decoded );
				$bots    = self::tokens( $rawBots );
				if ( count( $bots ) > 0 ) {
					$lists['bots'] = $bots;
				}
				foreach ( array( 'majors', 'keyBots', 'searchEngineBots', 'searchEngineMajors' ) as $subset ) {
					if ( isset( $decoded[ $subset ] ) && is_array( $decoded[ $subset ] ) ) {
						$values = self::tokens( $decoded[ $subset ] );
						if ( count( $values ) > 0 ) {
							$lists[ $subset ] = $values;
						}
					}
				}
			}
		}
		self::$botListCache[ $path ] = $lists;
		return $lists;
	}

	/**
	 * AI crawler tokens (from ai-crawlers.json when present, else built-in).
	 *
	 * @param string|null $path Path override.
	 * @return array
	 */
	public static function aiCrawlerBots( $path = null ): array {
		return self::botLists( $path )['bots'];
	}

	/**
	 * Lowercase, unique tokens from a list of strings or { token } objects.
	 *
	 * @param array $entries Entries.
	 * @return array
	 */
	private static function tokens( array $entries ): array {
		$tokens = array();
		foreach ( $entries as $entry ) {
			$token = is_array( $entry ) && isset( $entry['token'] ) ? $entry['token'] : $entry;
			if ( is_string( $token ) && '' !== trim( $token ) ) {
				$tokens[] = strtolower( trim( $token ) );
			}
		}
		return array_values( array_unique( $tokens ) );
	}

	/**
	 * parseRobotsTxt: rules by (lowercased) user agent plus sitemap URLs (original casing).
	 *
	 * @param string $content Raw content.
	 * @return array { rules: array<string, {disallow: string[], allow: string[]}>, hasContent: bool, sitemapUrls: string[] }
	 */
	public static function parse( string $content ): array {
		if ( '' === $content ) {
			return array(
				'rules'       => array(),
				'hasContent'  => false,
				'sitemapUrls' => array(),
			);
		}
		$rules         = array();
		$sitemapUrls   = array();
		$currentAgents = array();
		$hasDirectives = false;

		foreach ( explode( "\n", $content ) as $line ) {
			$hashParts = explode( '#', $line );
			$cleanLine = strtolower( Str::trim( $hashParts[0] ) );
			if ( '' === $cleanLine ) {
				continue;
			}
			if ( Str::startsWith( $cleanLine, 'user-agent:' ) ) {
				$agent = Str::trim( substr( $cleanLine, strlen( 'user-agent:' ) ) );
				if ( '' !== $agent ) {
					if ( $hasDirectives ) {
						$currentAgents = array();
						$hasDirectives = false;
					}
					$currentAgents[] = $agent;
					if ( ! isset( $rules[ $agent ] ) ) {
						$rules[ $agent ] = array(
							'disallow' => array(),
							'allow'    => array(),
						);
					}
				}
			} elseif ( Str::startsWith( $cleanLine, 'disallow:' ) && count( $currentAgents ) > 0 ) {
				$path = Str::trim( substr( $cleanLine, strlen( 'disallow:' ) ) );
				foreach ( $currentAgents as $agent ) {
					$rules[ $agent ]['disallow'][] = $path;
				}
				$hasDirectives = true;
			} elseif ( Str::startsWith( $cleanLine, 'allow:' ) && count( $currentAgents ) > 0 ) {
				$path = Str::trim( substr( $cleanLine, strlen( 'allow:' ) ) );
				foreach ( $currentAgents as $agent ) {
					$rules[ $agent ]['allow'][] = $path;
				}
				$hasDirectives = true;
			} elseif ( Str::startsWith( $cleanLine, 'sitemap:' ) ) {
				$rawClean   = Str::trim( $hashParts[0] );
				$sitemapUrl = Str::trim( substr( $rawClean, strlen( 'sitemap:' ) ) );
				if ( '' !== $sitemapUrl && ! in_array( $sitemapUrl, $sitemapUrls, true ) ) {
					$sitemapUrls[] = $sitemapUrl;
				}
			}
		}

		return array(
			'rules'       => $rules,
			'hasContent'  => true,
			'sitemapUrls' => $sitemapUrls,
		);
	}

	/**
	 * Raw content.
	 *
	 * @return string
	 */
	public function content(): string {
		return $this->content;
	}

	/**
	 * Whether a non-blank robots.txt exists.
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return '' !== Str::trim( $this->content );
	}

	/**
	 * Whether the parser saw content.
	 *
	 * @return bool
	 */
	public function hasContent(): bool {
		return $this->parsed['hasContent'];
	}

	/**
	 * Parsed rules by agent.
	 *
	 * @return array
	 */
	public function rules(): array {
		return $this->parsed['rules'];
	}

	/**
	 * Sitemap URLs declared in robots.txt.
	 *
	 * @return array
	 */
	public function sitemapUrls(): array {
		return $this->parsed['sitemapUrls'];
	}

	/**
	 * AI crawler tokens in use.
	 *
	 * @return array
	 */
	public function aiBots(): array {
		return $this->aiBots;
	}

	/**
	 * Major AI bots in use.
	 *
	 * @return array
	 */
	public function majorAiBots(): array {
		return $this->majorAiBots;
	}

	/**
	 * Key AI bots in use.
	 *
	 * @return array
	 */
	public function keyAiBots(): array {
		return $this->keyAiBots;
	}

	/**
	 * Search engine bots in use.
	 *
	 * @return array
	 */
	public function searchEngineBots(): array {
		return $this->searchEngineBots;
	}

	/**
	 * Major search engine bots in use.
	 *
	 * @return array
	 */
	public function searchEngineMajors(): array {
		return $this->searchEngineMajors;
	}

	/**
	 * Maximum number of blocked major AI bots that still counts as "allowed".
	 *
	 * The rulebook value applies while its majors list has the size it was derived from; when a
	 * refreshed ai-crawlers.json changes that size the platform rule (blocked < majors / 2) is re-derived.
	 *
	 * @return int
	 */
	public function majorsBlockedMax(): int {
		if ( count( $this->majorAiBots ) === count( $this->rules->majorAiBots() ) ) {
			return (int) $this->rules->threshold( 'aiCrawlerMajorsBlockedMax' );
		}
		return max( 0, (int) ceil( count( $this->majorAiBots ) / 2 ) - 1 );
	}

	/**
	 * Minimum number of explicitly addressed key bots for an explicit policy (platform: ceil(keyBots / 2)).
	 *
	 * @return int
	 */
	public function keyBotsMin(): int {
		if ( count( $this->keyAiBots ) === count( $this->rules->keyAiBots() ) ) {
			return (int) $this->rules->threshold( 'explicitPolicyMinKeyBots' );
		}
		return (int) ceil( count( $this->keyAiBots ) / 2 );
	}

	/**
	 * isBotAllowed: may the bot fetch "/"? A bot with its own group ignores the wildcard group.
	 *
	 * @param string $bot Bot token.
	 * @return bool
	 */
	public function isBotAllowed( string $bot ): bool {
		$rules = $this->parsed['rules'];
		$bot   = strtolower( $bot );
		if ( isset( $rules[ $bot ] ) ) {
			$botRules = $rules[ $bot ];
			if ( in_array( '/', $botRules['disallow'], true ) ) {
				return in_array( '/', $botRules['allow'], true );
			}
			return true;
		}
		if ( isset( $rules['*'] ) ) {
			$wildcard = $rules['*'];
			if ( in_array( '/', $wildcard['disallow'], true ) ) {
				return in_array( '/', $wildcard['allow'], true );
			}
		}
		return true;
	}

	/**
	 * allowsSearchEngines: the major search engines (googlebot, bingbot) must not be blocked.
	 *
	 * @return array { allowed: bool, blockedBots: string[] }
	 */
	public function allowsSearchEngines(): array {
		if ( '' === $this->content || ! $this->parsed['hasContent'] ) {
			return array(
				'allowed'     => true,
				'blockedBots' => array(),
			);
		}
		$blocked = array();
		foreach ( $this->searchEngineBots as $bot ) {
			if ( ! $this->isBotAllowed( $bot ) ) {
				$blocked[] = $bot;
			}
		}
		$majorBlocked = count( array_intersect( $this->searchEngineMajors, $blocked ) ) > 0;
		return array(
			'allowed'     => ! $majorBlocked,
			'blockedBots' => $blocked,
		);
	}

	/**
	 * allowsAiCrawlers: allowed when at most majorsBlockedMax() of the major AI bots are blocked.
	 *
	 * @return array { allowed: bool, blockedBots: string[], allowedBots: string[], majorBlocked: string[] }
	 */
	public function allowsAiCrawlers(): array {
		if ( '' === $this->content || ! $this->parsed['hasContent'] ) {
			return array(
				'allowed'      => true,
				'blockedBots'  => array(),
				'allowedBots'  => $this->aiBots,
				'majorBlocked' => array(),
			);
		}
		$blocked = array();
		$allowed = array();
		foreach ( $this->aiBots as $bot ) {
			if ( $this->isBotAllowed( $bot ) ) {
				$allowed[] = $bot;
			} else {
				$blocked[] = $bot;
			}
		}
		$majorBlocked = array_values( array_intersect( $this->majorAiBots, $blocked ) );
		return array(
			'allowed'      => count( $majorBlocked ) <= $this->majorsBlockedMax(),
			'blockedBots'  => $blocked,
			'allowedBots'  => $allowed,
			'majorBlocked' => $majorBlocked,
		);
	}

	/**
	 * checkAiBotDeclarations: per-bot status and the explicit-policy verdict.
	 *
	 * @return array { perBotStatus, explicitCount, wildcardOnlyCount, notAddressedCount, keyBotsExplicit, hasExplicitPolicy }
	 */
	public function checkAiBotDeclarations(): array {
		$rules        = $this->parsed['rules'];
		$hasContent   = $this->parsed['hasContent'];
		$hasWildcard  = isset( $rules['*'] );
		$perBotStatus = array();
		$explicit     = 0;
		$wildcardOnly = 0;
		$notAddressed = 0;

		foreach ( $this->aiBots as $bot ) {
			if ( isset( $rules[ $bot ] ) ) {
				$perBotStatus[ $bot ] = in_array( '/', $rules[ $bot ]['disallow'], true ) ? 'explicit-disallow' : 'explicit-allow';
				++$explicit;
			} elseif ( $hasWildcard && $hasContent ) {
				$perBotStatus[ $bot ] = 'wildcard-only';
				++$wildcardOnly;
			} else {
				$perBotStatus[ $bot ] = 'not-addressed';
				++$notAddressed;
			}
		}

		$keyBotsExplicit = 0;
		foreach ( $this->keyAiBots as $bot ) {
			$status = isset( $perBotStatus[ $bot ] ) ? $perBotStatus[ $bot ] : null;
			if ( null === $status && isset( $rules[ $bot ] ) ) {
				$status = 'explicit-allow';
			}
			if ( 'explicit-allow' === $status || 'explicit-disallow' === $status ) {
				++$keyBotsExplicit;
			}
		}

		return array(
			'perBotStatus'      => $perBotStatus,
			'explicitCount'     => $explicit,
			'wildcardOnlyCount' => $wildcardOnly,
			'notAddressedCount' => $notAddressed,
			'keyBotsExplicit'   => $keyBotsExplicit,
			'hasExplicitPolicy' => $keyBotsExplicit >= $this->keyBotsMin(),
		);
	}

	/**
	 * analyzeRobotsTxt + checkAiBotDeclarations in one array (Context 'robotsAnalysis' shape).
	 *
	 * @return array
	 */
	public function analyze(): array {
		$search = $this->allowsSearchEngines();
		$ai     = $this->allowsAiCrawlers();
		return array(
			'exists'              => $this->exists(),
			'allowsSearchEngines' => $search['allowed'],
			'allowsAiCrawlers'    => $ai['allowed'],
			'sitemapUrls'         => $this->sitemapUrls(),
			'details'             => array(
				'searchEngines' => $search,
				'aiCrawlers'    => $ai,
			),
			'aiBotDeclarations'   => $this->checkAiBotDeclarations(),
		);
	}

	/**
	 * The group that applies to an agent: its own group, else "*", else null.
	 *
	 * @param string $agent Agent token.
	 * @return array|null
	 */
	public function groupFor( string $agent ) {
		$rules = $this->parsed['rules'];
		$agent = strtolower( $agent );
		if ( isset( $rules[ $agent ] ) ) {
			return $rules[ $agent ];
		}
		if ( isset( $rules['*'] ) ) {
			return $rules['*'];
		}
		return null;
	}

	/**
	 * Whether a path may be fetched by an agent (longest-match rule, allow wins ties; "*" and "$" supported).
	 *
	 * Paths are compared lowercased because the parser lowercases directives (platform behaviour).
	 *
	 * @param string $path  URL path (with optional query).
	 * @param string $agent Agent token (default "*").
	 * @return bool
	 */
	public function isPathAllowed( string $path, string $agent = '*' ): bool {
		$group = $this->groupFor( $agent );
		if ( null === $group ) {
			return true;
		}
		$path = strtolower( '' === $path ? '/' : $path );
		if ( '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		$best        = null;
		$bestLength  = -1;
		$bestIsAllow = false;
		foreach ( array( 'allow', 'disallow' ) as $kind ) {
			foreach ( $group[ $kind ] as $pattern ) {
				if ( '' === $pattern ) {
					continue;
				}
				if ( ! self::patternMatches( $pattern, $path ) ) {
					continue;
				}
				$length  = strlen( $pattern );
				$isAllow = 'allow' === $kind;
				if ( $length > $bestLength || ( $length === $bestLength && $isAllow && ! $bestIsAllow ) ) {
					$best        = $pattern;
					$bestLength  = $length;
					$bestIsAllow = $isAllow;
				}
			}
		}
		if ( null === $best ) {
			return true;
		}
		return $bestIsAllow;
	}

	/**
	 * Match a robots.txt path pattern against a path (both already lowercased).
	 *
	 * "*" matches any run of characters, a trailing "$" pins the end of the path,
	 * everything else is literal, and an unanchored pattern matches a prefix.
	 *
	 * A glob walk with one backtrack point (O(pattern x path)), never a regex
	 * built from the rule: turning "*" into ".*" gives "^/a.*a.*a.*z", and the
	 * scanned site controls both the Disallow line and, through its own redirect,
	 * the path. Eight stars against a 60 character path backtracked for 32 s per
	 * call on the platform (AYZEO-1133). Port of robotsPatternMatches in
	 * utils/robotsChecker.js.
	 *
	 * @param string $pattern Pattern (may contain "*" and a trailing "$").
	 * @param string $path    Path.
	 * @return bool
	 */
	private static function patternMatches( string $pattern, string $path ): bool {
		$anchored = Str::endsWith( $pattern, '$' );
		$pattern  = $anchored ? (string) substr( $pattern, 0, -1 ) : $pattern . '*';
		$plen     = strlen( $pattern );
		$slen     = strlen( $path );
		$p        = 0;
		$s        = 0;
		$star_p   = -1;
		$star_s   = -1;
		while ( $s < $slen ) {
			if ( $p < $plen && '*' === $pattern[ $p ] ) {
				$star_p = $p;
				$star_s = $s;
				++$p;
			} elseif ( $p < $plen && $pattern[ $p ] === $path[ $s ] ) {
				++$p;
				++$s;
			} elseif ( -1 !== $star_p ) {
				++$star_s;
				$s = $star_s;
				$p = $star_p + 1;
			} else {
				return false;
			}
		}
		while ( $p < $plen && '*' === $pattern[ $p ] ) {
			++$p;
		}
		return $p === $plen;
	}
}
