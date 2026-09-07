<?php
/**
 * Uninstall routine: removes options, transients, tables, cron events and post meta.
 *
 * @package AyzeoGeoSeo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$ayzeo_key_file_name = (string) get_option( 'ayzeo_indexnow_key_file', '' );

// Options and transients (all plugin keys start with ayzeo_).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$ayzeo_option_names = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'ayzeo_' ) . '%',
		$wpdb->esc_like( '_transient_ayzeo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ayzeo_' ) . '%'
	)
);
foreach ( (array) $ayzeo_option_names as $ayzeo_option_name ) {
	if ( 0 === strpos( $ayzeo_option_name, '_transient_timeout_' ) ) {
		delete_transient( substr( $ayzeo_option_name, strlen( '_transient_timeout_' ) ) );
	} elseif ( 0 === strpos( $ayzeo_option_name, '_transient_' ) ) {
		delete_transient( substr( $ayzeo_option_name, strlen( '_transient_' ) ) );
	} else {
		delete_option( $ayzeo_option_name );
	}
}

// Transients living in an external object cache.
if ( wp_using_ext_object_cache() ) {
	foreach ( array( 'ayzeo_api_budget', 'ayzeo_loopback_result' ) as $ayzeo_transient ) {
		delete_transient( $ayzeo_transient );
	}
	wp_cache_flush();
}

// Cron events.
$ayzeo_cron = _get_cron_array();
if ( is_array( $ayzeo_cron ) ) {
	foreach ( $ayzeo_cron as $ayzeo_timestamp => $ayzeo_hooks ) {
		foreach ( array_keys( (array) $ayzeo_hooks ) as $ayzeo_hook ) {
			if ( 0 === strpos( $ayzeo_hook, 'ayzeo_' ) ) {
				wp_unschedule_hook( $ayzeo_hook );
			}
		}
	}
}

// Post meta.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_ayzeo_' ) . '%'
	)
);

// Tables.
$ayzeo_tables = $wpdb->get_col(
	$wpdb->prepare(
		'SHOW TABLES LIKE %s',
		$wpdb->esc_like( $wpdb->prefix . 'ayzeo_' ) . '%'
	)
);
foreach ( (array) $ayzeo_tables as $ayzeo_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $ayzeo_table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}
// phpcs:enable

// Physical IndexNow key files written to the web root (32 hex characters).
$ayzeo_key_files = glob( ABSPATH . '*.txt' );
if ( is_array( $ayzeo_key_files ) ) {
	foreach ( $ayzeo_key_files as $ayzeo_file ) {
		$ayzeo_name = basename( $ayzeo_file, '.txt' );
		if ( preg_match( '/^[a-f0-9]{32}$/', $ayzeo_name ) && $ayzeo_key_file_name === $ayzeo_name ) {
			wp_delete_file( $ayzeo_file );
		}
	}
}
