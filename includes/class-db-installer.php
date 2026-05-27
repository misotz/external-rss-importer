<?php
/**
 * Database installer for External RSS Importer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ERI_DB_Installer {

	/**
	 * Create required plugin tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$feeds_table      = $wpdb->prefix . 'external_rss_feeds';
		$logs_table       = $wpdb->prefix . 'external_rss_logs';

		$sql_feeds = "CREATE TABLE {$feeds_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL DEFAULT '',
			url text NOT NULL,
			categories text NOT NULL,
			post_status varchar(20) NOT NULL DEFAULT 'draft',
			content_mode varchar(20) NOT NULL DEFAULT 'excerpt',
			frequency int(11) NOT NULL DEFAULT 24,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			last_fetched_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) {$charset_collate};";

		$sql_logs = "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			feed_id bigint(20) unsigned NOT NULL,
			fetched_at datetime NOT NULL,
			items_total int(11) NOT NULL DEFAULT 0,
			items_inserted int(11) NOT NULL DEFAULT 0,
			items_skipped int(11) NOT NULL DEFAULT 0,
			items_failed int(11) NOT NULL DEFAULT 0,
			error_message text NULL,
			PRIMARY KEY  (id),
			KEY feed_id (feed_id),
			KEY fetched_at (fetched_at)
		) {$charset_collate};";

		dbDelta( $sql_feeds );
		dbDelta( $sql_logs );
	}
}

