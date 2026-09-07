<?php
/**
 * Rows of the IndexNow submission log (table body).
 *
 * @package AyzeoGeoSeo
 * @var array $data rows (formatted by IndexNowModule::format_rows())
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables are local to View::load().

if ( empty( $data['rows'] ) ) :
	?>
	<tr class="ayzeo-indexnow-empty"><td colspan="5"><span class="ayzeo-text-muted"><?php esc_html_e( 'No submissions yet. Publish a post or use "Submit all published URLs now".', 'ayzeo-geo-seo' ); ?></span></td></tr>
	<?php
	return;
endif;

foreach ( $data['rows'] as $row ) :
	?>
	<tr>
		<td class="ayzeo-table__truncate" title="<?php echo esc_attr( $row['url'] ); ?>"><?php echo esc_html( $row['url'] ); ?></td>
		<td><?php echo esc_html( $row['action_label'] ); ?></td>
		<td>
			<span class="ayzeo-badge ayzeo-badge--<?php echo esc_attr( $row['badge'] ); ?>"><?php echo esc_html( $row['status_label'] ); ?></span>
			<span class="ayzeo-indexnow-explain ayzeo-text-muted ayzeo-text-small"><?php echo esc_html( $row['explanation'] ); ?><?php echo '' !== $row['detail'] ? ' <code>' . esc_html( $row['detail'] ) . '</code>' : ''; ?></span>
		</td>
		<td class="ayzeo-table__num"><?php echo null === $row['http'] ? '<span class="ayzeo-text-muted">&ndash;</span>' : esc_html( $row['http'] ); ?><?php echo $row['attempts'] > 1 ? ' <span class="ayzeo-text-muted ayzeo-text-small">(' . esc_html( $row['attempts'] ) . ')</span>' : ''; ?></td>
		<td title="<?php echo esc_attr( $row['when'] ); ?>"><?php echo esc_html( $row['when_relative'] ); ?></td>
	</tr>
	<?php
endforeach;
