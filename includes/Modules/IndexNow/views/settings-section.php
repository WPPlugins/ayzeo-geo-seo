<?php
/**
 * IndexNow section inside the Settings preferences form.
 *
 * @package AyzeoGeoSeo
 * @var array $data state, post_types, tab_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

$state = $data['state'];
?>
<input type="hidden" name="ayzeo[indexnow_form]" value="1">
<div class="ayzeo-field">
	<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[indexnow_enabled]" value="1" <?php checked( $state['enabled'] ); ?>> <?php esc_html_e( 'Submit URLs to IndexNow automatically', 'ayzeo-geo-seo' ); ?></label>
	<?php if ( ! empty( $state['conflicts'] ) ) : ?>
		<p class="ayzeo-help">
			<?php
			printf(
				/* translators: %s: plugin names */
				esc_html__( 'Another plugin already submits to IndexNow (%s). Two keys on one site make the engine drop one of them.', 'ayzeo-geo-seo' ),
				esc_html( implode( ', ', array_column( $state['conflicts'], 'label' ) ) )
			);
			?>
		</p>
		<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[indexnow_override]" value="1" <?php checked( $state['coexist_override'] ); ?>> <?php esc_html_e( 'Enable anyway', 'ayzeo-geo-seo' ); ?></label>
	<?php endif; ?>
</div>
<div class="ayzeo-field-row">
	<div class="ayzeo-field">
		<span class="ayzeo-label"><?php esc_html_e( 'Post types', 'ayzeo-geo-seo' ); ?></span>
		<?php foreach ( $data['post_types'] as $type_key => $type_label ) : ?>
			<label class="ayzeo-checkbox ayzeo-indexnow-type"><input type="checkbox" name="ayzeo[indexnow_post_types][]" value="<?php echo esc_attr( $type_key ); ?>" <?php checked( in_array( $type_key, $state['post_types'], true ) ); ?>> <?php echo esc_html( $type_label ); ?></label>
		<?php endforeach; ?>
	</div>
	<div class="ayzeo-field">
		<span class="ayzeo-label"><?php esc_html_e( 'Triggers', 'ayzeo-geo-seo' ); ?></span>
		<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[indexnow_submit_on_update]" value="1" <?php checked( $state['submit_on_update'] ); ?>> <?php esc_html_e( 'Submit again on update', 'ayzeo-geo-seo' ); ?></label>
		<label class="ayzeo-checkbox"><input type="checkbox" name="ayzeo[indexnow_submit_on_unpublish]" value="1" <?php checked( $state['submit_on_unpublish'] ); ?>> <?php esc_html_e( 'Submit removed URLs', 'ayzeo-geo-seo' ); ?></label>
	</div>
</div>
<p class="ayzeo-help">
	<?php
	printf(
		/* translators: %s: link to the IndexNow tab */
		esc_html__( 'Key, verification, bulk submission and the log live on the %s.', 'ayzeo-geo-seo' ),
		'<a href="' . esc_url( $data['tab_url'] ) . '">' . esc_html__( 'IndexNow tab', 'ayzeo-geo-seo' ) . '</a>'
	);
	?>
</p>
