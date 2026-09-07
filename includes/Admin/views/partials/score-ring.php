<?php
/**
 * Score ring (inline SVG).
 *
 * @package AyzeoGeoSeo
 * @var array $data score (0-100 or null), label, size ("sm", "", "lg")
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$score  = isset( $data['score'] ) && null !== $data['score'] ? max( 0, min( 100, (int) $data['score'] ) ) : null;
$tier   = null === $score ? 'none' : ( $score >= 80 ? 'good' : ( $score >= 60 ? 'mid' : 'low' ) );
$radius = 42;
$length = 2 * M_PI * $radius;
$offset = null === $score ? $length : $length * ( 1 - $score / 100 );
$size   = isset( $data['size'] ) && in_array( $data['size'], array( 'sm', 'lg' ), true ) ? ' ayzeo-ring--' . $data['size'] : '';
$label  = isset( $data['label'] ) ? $data['label'] : __( 'Score', 'ayzeo-geo-seo' );
?>
<div class="ayzeo-ring ayzeo-ring--<?php echo esc_attr( $tier . $size ); ?>" role="img" aria-label="<?php echo esc_attr( null === $score ? $label . ': ' . __( 'not available', 'ayzeo-geo-seo' ) : $label . ': ' . $score . '%' ); ?>">
	<svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">
		<circle class="ayzeo-ring__track" cx="50" cy="50" r="<?php echo esc_attr( $radius ); ?>"></circle>
		<circle class="ayzeo-ring__value" cx="50" cy="50" r="<?php echo esc_attr( $radius ); ?>" stroke-dasharray="<?php echo esc_attr( round( $length, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( round( $offset, 2 ) ); ?>" transform="rotate(-90 50 50)"></circle>
	</svg>
	<div class="ayzeo-ring__label">
		<?php if ( null === $score ) : ?>
			<span class="ayzeo-ring__score ayzeo-ring__score--na"><?php esc_html_e( 'n/a', 'ayzeo-geo-seo' ); ?></span>
		<?php else : ?>
			<span class="ayzeo-ring__score"><?php echo esc_html( $score ); ?></span><span class="ayzeo-ring__unit">%</span>
		<?php endif; ?>
	</div>
</div>
