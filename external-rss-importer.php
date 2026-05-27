<?php
/**
 * Plugin Name: External RSS Importer
 * Plugin URI: https://github.com/
 * Description: Import external RSS feeds into WordPress posts.
 * Version: 0.1.0
 * Author: Portfolio Project
 * License: GPLv2 or later
 * Text Domain: external-rss-importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ERI_CRON_HOOK', 'eri_run_scheduled_imports' );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-db-installer.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-feed-manager.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-importer.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-logger.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-admin-page.php';

/**
 * Register custom schedules.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function eri_register_cron_schedules( $schedules ) {
	$schedules['eri_hourly'] = array(
		'interval' => HOUR_IN_SECONDS,
		'display'  => __( 'External RSS: Every Hour', 'external-rss-importer' ),
	);
	$schedules['eri_six_hours'] = array(
		'interval' => 6 * HOUR_IN_SECONDS,
		'display'  => __( 'External RSS: Every 6 Hours', 'external-rss-importer' ),
	);
	$schedules['eri_daily'] = array(
		'interval' => DAY_IN_SECONDS,
		'display'  => __( 'External RSS: Every 24 Hours', 'external-rss-importer' ),
	);

	return $schedules;
}

/**
 * Schedule cron event if missing.
 *
 * @return void
 */
function eri_schedule_cron_event() {
	if ( ! wp_next_scheduled( ERI_CRON_HOOK ) ) {
		wp_schedule_event( time(), 'eri_hourly', ERI_CRON_HOOK );
	}
}

/**
 * Plugin activation callback.
 *
 * @return void
 */
function eri_activate_plugin() {
	ERI_DB_Installer::create_tables();
	eri_schedule_cron_event();
}

/**
 * Plugin deactivation callback.
 *
 * @return void
 */
function eri_deactivate_plugin() {
	wp_clear_scheduled_hook( ERI_CRON_HOOK );
}

/**
 * Execute scheduled imports by frequency.
 *
 * @return void
 */
function eri_run_scheduled_imports() {
	$feed_manager = new ERI_Feed_Manager();
	$importer     = new ERI_Importer();
	$logger       = new ERI_Logger();
	$feeds        = $feed_manager->get_active_feeds();
	$now_ts       = current_time( 'timestamp' );

	foreach ( $feeds as $feed ) {
		$frequency = isset( $feed['frequency'] ) ? absint( $feed['frequency'] ) : 24;
		if ( ! in_array( $frequency, array( 1, 6, 24 ), true ) ) {
			$frequency = 24;
		}

		$last_fetched_at = isset( $feed['last_fetched_at'] ) ? (string) $feed['last_fetched_at'] : '';
		$last_ts         = '' !== $last_fetched_at ? strtotime( $last_fetched_at ) : false;
		$is_due          = false === $last_ts || ( $now_ts - $last_ts ) >= ( $frequency * HOUR_IN_SECONDS );

		if ( ! $is_due ) {
			continue;
		}

		$result = $importer->import_feed( $feed );
		$logger->log_import_result( (int) $feed['id'], $result );
	}
}

register_activation_hook( __FILE__, 'eri_activate_plugin' );
register_deactivation_hook( __FILE__, 'eri_deactivate_plugin' );

add_filter( 'cron_schedules', 'eri_register_cron_schedules' );
add_action( ERI_CRON_HOOK, 'eri_run_scheduled_imports' );

add_action(
	'plugins_loaded',
	function() {
		eri_schedule_cron_event();

		if ( is_admin() ) {
			$admin_page = new ERI_Admin_Page( new ERI_Feed_Manager(), new ERI_Importer(), new ERI_Logger() );
			$admin_page->init();
		}
	}
);

