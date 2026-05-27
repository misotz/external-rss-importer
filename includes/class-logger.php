<?php
/**
 * Import logger for External RSS Importer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ERI_Logger {

	/**
	 * Maximum number of logs to keep.
	 *
	 * @var int
	 */
	private $max_logs = 100;

	/**
	 * Insert one import log row.
	 *
	 * @param int   $feed_id Feed ID.
	 * @param array $result  Import result.
	 * @return void
	 */
	public function log_import_result( $feed_id, $result ) {
		global $wpdb;

		$feed_id = absint( $feed_id );
		if ( $feed_id <= 0 ) {
			return;
		}

		$data         = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		$error_message = isset( $result['message'] ) ? sanitize_text_field( $result['message'] ) : '';
		$is_success   = ! empty( $result['success'] );

		$items_total    = isset( $data['items_total'] ) ? absint( $data['items_total'] ) : 0;
		$items_inserted = isset( $data['items_inserted'] ) ? absint( $data['items_inserted'] ) : 0;
		$items_skipped  = isset( $data['items_skipped'] ) ? absint( $data['items_skipped'] ) : 0;
		$items_failed   = isset( $data['items_failed'] ) ? absint( $data['items_failed'] ) : 0;

		if ( ! $is_success && 0 === $items_failed ) {
			$items_failed = max( 1, $items_total );
		}

		$table_name = $wpdb->prefix . 'external_rss_logs';
		$wpdb->insert(
			$table_name,
			array(
				'feed_id'        => $feed_id,
				'fetched_at'     => current_time( 'mysql' ),
				'items_total'    => $items_total,
				'items_inserted' => $items_inserted,
				'items_skipped'  => $items_skipped,
				'items_failed'   => $items_failed,
				'error_message'  => $is_success ? null : $error_message,
			),
			array( '%d', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		$this->trim_logs();
	}

	/**
	 * Get logs with pagination data.
	 *
	 * @param int $page     Current page.
	 * @param int $per_page Items per page.
	 * @return array
	 */
	public function get_logs( $page = 1, $per_page = 20 ) {
		global $wpdb;

		$page     = max( 1, absint( $page ) );
		$per_page = max( 1, absint( $per_page ) );
		$offset   = ( $page - 1 ) * $per_page;

		$logs_table  = $wpdb->prefix . 'external_rss_logs';
		$feeds_table = $wpdb->prefix . 'external_rss_feeds';

		$sql   = "SELECT l.*, f.name AS feed_name
			FROM {$logs_table} l
			LEFT JOIN {$feeds_table} f ON l.feed_id = f.id
			ORDER BY l.fetched_at DESC, l.id DESC
			LIMIT %d OFFSET %d";
		$query = $wpdb->prepare( $sql, $per_page, $offset );
		$rows  = $wpdb->get_results( $query, ARRAY_A );

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table}" );

		return array(
			'rows'       => is_array( $rows ) ? $rows : array(),
			'total'      => $total,
			'page'       => $page,
			'per_page'   => $per_page,
			'total_page' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Delete old logs and keep recent entries only.
	 *
	 * @return void
	 */
	private function trim_logs() {
		global $wpdb;

		$logs_table = $wpdb->prefix . 'external_rss_logs';
		$sql        = "DELETE FROM {$logs_table}
			WHERE id NOT IN (
				SELECT id FROM (
					SELECT id FROM {$logs_table} ORDER BY id DESC LIMIT %d
				) keep_rows
			)";
		$query      = $wpdb->prepare( $sql, $this->max_logs );
		$wpdb->query( $query );
	}
}

