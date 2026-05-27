<?php
/**
 * Uninstall routine for External RSS Importer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$feeds_table = $wpdb->prefix . 'external_rss_feeds';
$logs_table  = $wpdb->prefix . 'external_rss_logs';

$wpdb->query( "DROP TABLE IF EXISTS {$logs_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$feeds_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

$option_keys = array(
	'eri_version',
	'eri_db_version',
);

foreach ( $option_keys as $option_key ) {
	delete_option( $option_key );
}

