<?php
/**
 * Advice-only fix.
 *
 * @package AyzeoGeoSeo
 */

namespace Ayzeo\WP\Modules\Fixes\Local;

use Ayzeo\WP\Modules\Fixes\AbstractFix;
use Ayzeo\WP\Modules\Fixes\Fix;
use Ayzeo\WP\Modules\Fixes\Log;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recommendation text plus links (editor, settings screens, documentation)
 * for checks the plugin cannot change on its own: headings, meta lengths,
 * freshness, security headers, https, redirects and the like. One instance
 * per advice id, configured by the Registry.
 */
final class Advice extends AbstractFix {

	/**
	 * Id.
	 *
	 * @var string
	 */
	private $advice_id;

	/**
	 * Check ids.
	 *
	 * @var string[]
	 */
	private $checks;

	/**
	 * Builder returning array( summary, advice (string), links (label => href), notes ).
	 *
	 * @var callable
	 */
	private $builder;

	/**
	 * Constructor.
	 *
	 * @param Log      $log     Log.
	 * @param string   $id      Advice id.
	 * @param string[] $checks  Check ids.
	 * @param callable $builder function ( array $context ): array.
	 */
	public function __construct( Log $log, $id, array $checks, callable $builder ) {
		parent::__construct( $log );
		$this->advice_id = (string) $id;
		$this->checks    = $checks;
		$this->builder   = $builder;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return $this->advice_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'How to fix', 'ayzeo-geo-seo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function kind() {
		return Fix::KIND_ADVICE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies_to() {
		return $this->checks;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available( array $context ) {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview( array $context ) {
		$built = call_user_func( $this->builder, $context );
		$built = is_array( $built ) ? $built : array();
		$links = isset( $built['links'] ) && is_array( $built['links'] ) ? array_filter( $built['links'] ) : array();
		return $this->preview_shape(
			array(
				'summary'   => isset( $built['summary'] ) ? (string) $built['summary'] : '',
				'advice'    => isset( $built['advice'] ) ? (string) $built['advice'] : '',
				'links'     => $links,
				'notes'     => isset( $built['notes'] ) && is_array( $built['notes'] ) ? $built['notes'] : array(),
				'can_apply' => false,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply( array $context ) {
		return array( 'message' => __( 'This is advice only; nothing was changed.', 'ayzeo-geo-seo' ) );
	}
}
