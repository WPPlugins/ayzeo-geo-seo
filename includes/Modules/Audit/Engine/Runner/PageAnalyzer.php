<?php
/**
 * Runs every portable page check over an HTML document.
 *
 * @package AyzeoGeoSeo
 */

declare( strict_types=1 );

namespace Ayzeo\WP\Modules\Audit\Engine\Runner;

use Ayzeo\WP\Modules\Audit\Engine\Checks\AuthorAttribution;
use Ayzeo\WP\Modules\Audit\Engine\Checks\CompleteProductSchema;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ContentFreshness;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ExplicitAiBotPolicy;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ImageAltCoverage;
use Ayzeo\WP\Modules\Audit\Engine\Checks\JsonLdExists;
use Ayzeo\WP\Modules\Audit\Engine\Checks\MetaPartial;
use Ayzeo\WP\Modules\Audit\Engine\Checks\NoDuplicateMeta;
use Ayzeo\WP\Modules\Audit\Engine\Checks\NoMixedContent;
use Ayzeo\WP\Modules\Audit\Engine\Checks\NoRenderBlocking;
use Ayzeo\WP\Modules\Audit\Engine\Checks\OgTypeMatch;
use Ayzeo\WP\Modules\Audit\Engine\Checks\SameAsConsistency;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidCanonical;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidHeadingHierarchy;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidJsonLd;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidJsonLdUrls;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidMetaAttrs;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidMetaLengths;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidMetaRobotsAttrs;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidOgMetaAttrs;
use Ayzeo\WP\Modules\Audit\Engine\Checks\ValidTitle;
use Ayzeo\WP\Modules\Audit\Engine\Checks\WordPressExtras;
use Ayzeo\WP\Modules\Audit\Engine\Context;
use Ayzeo\WP\Modules\Audit\Engine\HtmlDocument;
use Ayzeo\WP\Modules\Audit\Engine\Result;
use Ayzeo\WP\Modules\Audit\Engine\Rules;
use Throwable;

/**
 * Page-level analysis (no network, no WordPress).
 */
final class PageAnalyzer {

	/**
	 * Check classes in output order.
	 */
	const CHECKS = array(
		ValidTitle::class,
		ValidMetaAttrs::class,
		MetaPartial::class,
		ValidMetaRobotsAttrs::class,
		ValidOgMetaAttrs::class,
		ValidMetaLengths::class,
		NoDuplicateMeta::class,
		ValidCanonical::class,
		ValidHeadingHierarchy::class,
		ImageAltCoverage::class,
		ValidJsonLd::class,
		JsonLdExists::class,
		ValidJsonLdUrls::class,
		CompleteProductSchema::class,
		OgTypeMatch::class,
		SameAsConsistency::class,
		AuthorAttribution::class,
		ContentFreshness::class,
		ExplicitAiBotPolicy::class,
		NoMixedContent::class,
		NoRenderBlocking::class,
	);

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Parser options passed to HtmlDocument.
	 *
	 * @var array
	 */
	private $parserOptions;

	/**
	 * Constructor.
	 *
	 * @param Rules|null $rules         Rules (default Rules::load()).
	 * @param array      $parserOptions HtmlDocument options (e.g. forceReduced).
	 */
	public function __construct( $rules = null, array $parserOptions = array() ) {
		$this->rules         = $rules instanceof Rules ? $rules : Rules::load();
		$this->parserOptions = $parserOptions;
	}

	/**
	 * Check classes.
	 *
	 * @return array
	 */
	public static function checkClasses(): array {
		return self::CHECKS;
	}

	/**
	 * Check ids in output order.
	 *
	 * @return array
	 */
	public static function checkIds(): array {
		$ids = array();
		foreach ( self::CHECKS as $class ) {
			$ids[] = call_user_func( array( $class, 'id' ) );
		}
		return $ids;
	}

	/**
	 * Analyse raw HTML.
	 *
	 * @param string  $html HTML.
	 * @param Context $ctx  Context.
	 * @return PageResult
	 */
	public function analyze( string $html, Context $ctx ): PageResult {
		return $this->analyzeDocument( new HtmlDocument( $html, $this->parserOptions ), $ctx );
	}

	/**
	 * Analyse a parsed document.
	 *
	 * @param HtmlDocument $doc Document.
	 * @param Context      $ctx Context.
	 * @return PageResult
	 */
	public function analyzeDocument( HtmlDocument $doc, Context $ctx ): PageResult {
		$results = array();
		$details = array();
		foreach ( self::CHECKS as $class ) {
			$id = call_user_func( array( $class, 'id' ) );
			try {
				$result = call_user_func( array( $class, 'run' ), $doc, $ctx );
			} catch ( Throwable $e ) {
				$result = Result::na( array( 'error' => get_class( $e ) . ': ' . $e->getMessage() ) );
			}
			$results[ $id ] = $result;
			foreach ( $result->details() as $key => $value ) {
				$details[ $key ] = $value;
			}
		}

		try {
			$extras = WordPressExtras::run( $doc, $ctx );
		} catch ( Throwable $e ) {
			$extras = array( 'error' => get_class( $e ) . ': ' . $e->getMessage() );
		}

		return new PageResult( $ctx->url(), $results, $extras, self::shapeDetails( $details, $results ), $doc->isReduced() );
	}

	/**
	 * Arrange the collected detail blocks with the platform's scanner_details key names.
	 *
	 * @param array    $details Collected detail blocks.
	 * @param Result[] $results Results.
	 * @return array
	 */
	private static function shapeDetails( array $details, array $results ): array {
		$pick           = function ( string $key ) use ( $details ) {
			return array_key_exists( $key, $details ) ? $details[ $key ] : null;
		};
		$meta           = array(
			'hasDescription'   => $pick( 'hasDescription' ),
			'hasMetaRobots'    => $pick( 'hasMetaRobots' ),
			'hasOGDescription' => $pick( 'hasOGDescription' ),
		);
		$headings       = array(
			'h1Count'          => $pick( 'h1Count' ),
			'h1Texts'          => $pick( 'h1Texts' ),
			'hasH1'            => $pick( 'hasH1' ),
			'hasMultipleH1'    => $pick( 'hasMultipleH1' ),
			'hasSkippedLevels' => $pick( 'hasSkippedLevels' ),
			'skippedLevels'    => $pick( 'skippedLevels' ),
		);
		$images         = array(
			'totalCount'         => $pick( 'totalCount' ),
			'missingAltCount'    => $pick( 'missingAltCount' ),
			'emptyAltCount'      => $pick( 'emptyAltCount' ),
			'withAltCount'       => $pick( 'withAltCount' ),
			'altCoveragePercent' => $pick( 'altCoveragePercent' ),
		);
		$metaLengths    = array(
			'titleLength'        => $pick( 'titleLength' ),
			'titleTooShort'      => $pick( 'titleTooShort' ),
			'titleTooLong'       => $pick( 'titleTooLong' ),
			'descriptionLength'  => $pick( 'descriptionLength' ),
			'descriptionTooLong' => $pick( 'descriptionTooLong' ),
		);
		$canonical      = array(
			'href'       => $pick( 'href' ),
			'exists'     => $pick( 'exists' ),
			'isAbsolute' => $pick( 'isAbsolute' ),
		);
		$duplicates     = array(
			'titleCount'       => $pick( 'titleCount' ),
			'descriptionCount' => $pick( 'descriptionCount' ),
			'robotsMetaCount'  => $pick( 'robotsMetaCount' ),
			'hasDuplicates'    => $pick( 'hasDuplicates' ),
		);
		$freshness      = array(
			'datePublished'     => $pick( 'datePublished' ),
			'dateModified'      => $pick( 'dateModified' ),
			'hasDates'          => $pick( 'hasDates' ),
			'daysSinceModified' => $pick( 'daysSinceModified' ),
			'isFresh'           => $pick( 'isFresh' ),
		);
		$renderBlocking = array(
			'blockingScripts'     => $pick( 'blockingScripts' ),
			'blockingStylesheets' => $pick( 'blockingStylesheets' ),
			'inlineScriptCount'   => $pick( 'inlineScriptCount' ),
		);
		$mixedContent   = array(
			'hasMixedContent' => $pick( 'hasMixedContent' ),
			'mixedUrls'       => $pick( 'mixedUrls' ),
			'count'           => $pick( 'count' ),
		);
		return array(
			'meta'                    => $meta,
			'title'                   => $pick( 'title' ),
			'headings'                => $headings,
			'images'                  => $images,
			'metaLengths'             => $metaLengths,
			'canonical'               => $canonical,
			'duplicates'              => $duplicates,
			'jsonLd'                  => array(
				'isValid'     => $pick( 'isValid' ),
				'jsonLdCount' => $pick( 'jsonLdCount' ),
				'errors'      => $pick( 'errors' ),
			),
			'jsonLdTypes'             => $pick( 'jsonLdTypes' ),
			'jsonLdDomainMismatches'  => $pick( 'jsonLdDomainMismatches' ),
			'productCompleteness'     => $pick( 'productCompleteness' ),
			'ogType'                  => $pick( 'ogType' ),
			'ogTypeConflict'          => $pick( 'ogTypeConflict' ),
			'socialLinks'             => $pick( 'socialLinks' ),
			'sameAsUrls'              => $pick( 'sameAsUrls' ),
			'sameAsMissingFromJsonLd' => $pick( 'sameAsMissingFromJsonLd' ),
			'authorAttribution'       => isset( $results['has_author_attribution'] ) ? $results['has_author_attribution']->details() : null,
			'freshness'               => $freshness,
			'renderBlocking'          => $renderBlocking,
			'mixedContent'            => $mixedContent,
			'aiBotDeclarations'       => $pick( 'aiBotDeclarations' ),
		);
	}
}
