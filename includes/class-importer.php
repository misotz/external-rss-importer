<?php
/**
 * RSS importer core.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ERI_Importer {

	/**
	 * Import items from a feed row.
	 *
	 * @param array $feed Feed row.
	 * @return array
	 */
	public function import_feed( $feed ) {
		$feed_id = isset( $feed['id'] ) ? absint( $feed['id'] ) : 0;
		if ( $feed_id <= 0 || empty( $feed['url'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid feed data.', 'external-rss-importer' ),
				'data'    => $this->empty_result_data(),
			);
		}

		require_once ABSPATH . WPINC . '/feed.php';
		$rss = fetch_feed( $feed['url'] );

		if ( is_wp_error( $rss ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Feed fetch failed: %s', 'external-rss-importer' ),
					$rss->get_error_message()
				),
				'data'    => $this->empty_result_data(),
			);
		}

		$max_items = $rss->get_item_quantity( 10 );
		$items     = $rss->get_items( 0, $max_items );
		$result    = $this->empty_result_data();

		foreach ( $items as $item ) {
			$result['items_total']++;

			$guid = $item->get_id();
			if ( '' === $guid || null === $guid ) {
				$guid = md5( (string) $item->get_permalink() . '|' . (string) $item->get_title() );
			}

			if ( $this->post_exists_by_guid( $guid ) ) {
				$result['items_skipped']++;
				continue;
			}

			$post_data = $this->build_post_data( $item, $feed, $guid );
			$post_id   = wp_insert_post( $post_data, true );

			if ( is_wp_error( $post_id ) ) {
				$result['items_failed']++;
				continue;
			}

			update_post_meta( $post_id, '_external_rss_source_url', esc_url_raw( (string) $item->get_permalink() ) );
			update_post_meta( $post_id, '_external_rss_source_feed', sanitize_text_field( $feed['name'] ) );
			update_post_meta( $post_id, '_external_rss_guid', sanitize_text_field( $guid ) );

			$result['items_inserted']++;
		}

		$this->update_last_fetched_at( $feed_id );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: 1: total items, 2: inserted, 3: skipped */
				__( 'Import completed. Total: %1$d / Inserted: %2$d / Skipped: %3$d', 'external-rss-importer' ),
				(int) $result['items_total'],
				(int) $result['items_inserted'],
				(int) $result['items_skipped']
			),
			'data'    => $result,
		);
	}

	/**
	 * Build post payload from feed item.
	 *
	 * @param SimplePie_Item $item Feed item.
	 * @param array          $feed Feed row.
	 * @param string         $guid Item GUID.
	 * @return array
	 */
	private function build_post_data( $item, $feed, $guid ) {
		$title = sanitize_text_field( (string) $item->get_title() );
		if ( '' === $title ) {
			$title = __( '(No title)', 'external-rss-importer' );
		}

		$permalink = esc_url_raw( (string) $item->get_permalink() );
		$content   = ( 'full' === $feed['content_mode'] ) ? (string) $item->get_content() : (string) $item->get_description();

		if ( '' === $content ) {
			$content = (string) $item->get_description();
		}

		if ( 'excerpt' === $feed['content_mode'] && '' !== $permalink ) {
			$content .= '<p><a href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Read original', 'external-rss-importer' ) . '</a></p>';
		}

		$post_date_u = $item->get_date( 'U' );
		$post_date   = $post_date_u ? gmdate( 'Y-m-d H:i:s', (int) $post_date_u ) : current_time( 'mysql' );

		return array(
			'post_type'     => 'post',
			'post_status'   => in_array( $feed['post_status'], array( 'draft', 'publish' ), true ) ? $feed['post_status'] : 'draft',
			'post_title'    => $title,
			'post_content'  => wp_kses_post( $content ),
			'post_date'     => $post_date,
			'post_date_gmt' => get_gmt_from_date( $post_date ),
			'post_category' => isset( $feed['categories'] ) && is_array( $feed['categories'] ) ? array_map( 'absint', $feed['categories'] ) : array(),
			'meta_input'    => array(
				'_external_rss_guid' => sanitize_text_field( $guid ),
			),
		);
	}

	/**
	 * Check duplicate post by GUID meta.
	 *
	 * @param string $guid GUID.
	 * @return bool
	 */
	private function post_exists_by_guid( $guid ) {
		global $wpdb;

		$meta_table = $wpdb->postmeta;
		$sql        = "SELECT post_id FROM {$meta_table} WHERE meta_key = %s AND meta_value = %s LIMIT 1";
		$query      = $wpdb->prepare( $sql, '_external_rss_guid', $guid );
		$post_id    = $wpdb->get_var( $query );

		return ! empty( $post_id );
	}

	/**
	 * Update last fetched time.
	 *
	 * @param int $feed_id Feed ID.
	 * @return void
	 */
	private function update_last_fetched_at( $feed_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$wpdb->update(
			$table_name,
			array(
				'last_fetched_at' => current_time( 'mysql' ),
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => absint( $feed_id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Empty result shape.
	 *
	 * @return array
	 */
	private function empty_result_data() {
		return array(
			'items_total'    => 0,
			'items_inserted' => 0,
			'items_skipped'  => 0,
			'items_failed'   => 0,
		);
	}
}

