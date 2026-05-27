<?php
/**
 * Feed data manager for External RSS Importer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ERI_Feed_Manager {

	/**
	 * Allowed post statuses.
	 *
	 * @var string[]
	 */
	private $allowed_statuses = array( 'draft', 'publish' );

	/**
	 * Allowed content modes.
	 *
	 * @var string[]
	 */
	private $allowed_content_modes = array( 'excerpt', 'full' );

	/**
	 * Allowed frequency values in hours.
	 *
	 * @var int[]
	 */
	private $allowed_frequencies = array( 1, 6, 24 );

	/**
	 * Get all feeds.
	 *
	 * @return array
	 */
	public function get_all_feeds() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$rows       = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY created_at DESC", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$row ) {
			$row = $this->format_feed_row( $row );
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Get active feeds only.
	 *
	 * @return array
	 */
	public function get_active_feeds() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$sql        = "SELECT * FROM {$table_name} WHERE is_active = %d ORDER BY id ASC";
		$query      = $wpdb->prepare( $sql, 1 );
		$rows       = $wpdb->get_results( $query, ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$row ) {
			$row = $this->format_feed_row( $row );
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Get a single feed.
	 *
	 * @param int $id Feed ID.
	 * @return array|null
	 */
	public function get_feed( $id ) {
		global $wpdb;

		$feed_id = absint( $id );
		if ( $feed_id <= 0 ) {
			return null;
		}

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$sql        = "SELECT * FROM {$table_name} WHERE id = %d LIMIT 1";
		$query      = $wpdb->prepare( $sql, $feed_id );
		$row        = $wpdb->get_row( $query, ARRAY_A );

		if ( ! is_array( $row ) ) {
			return null;
		}

		return $this->format_feed_row( $row );
	}

	/**
	 * Create a feed.
	 *
	 * @param array $input Input values.
	 * @return array
	 */
	public function create_feed( $input ) {
		global $wpdb;

		$validated = $this->validate_feed_input( $input );
		if ( ! $validated['success'] ) {
			return $validated;
		}

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$now        = current_time( 'mysql' );
		$data       = $validated['data'];

		$inserted = $wpdb->insert(
			$table_name,
			array(
				'name'            => $data['name'],
				'url'             => $data['url'],
				'categories'      => wp_json_encode( $data['categories'] ),
				'post_status'     => $data['post_status'],
				'content_mode'    => $data['content_mode'],
				'frequency'       => $data['frequency'],
				'is_active'       => $data['is_active'],
				'last_fetched_at' => null,
				'created_at'      => $now,
				'updated_at'      => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return array(
				'success' => false,
				'message' => __( 'フィードの保存に失敗しました。', 'external-rss-importer' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'フィードを追加しました。', 'external-rss-importer' ),
			'id'      => (int) $wpdb->insert_id,
		);
	}

	/**
	 * Update a feed.
	 *
	 * @param int   $id    Feed ID.
	 * @param array $input Input values.
	 * @return array
	 */
	public function update_feed( $id, $input ) {
		global $wpdb;

		$feed_id = absint( $id );
		if ( $feed_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( '更新対象のフィードIDが不正です。', 'external-rss-importer' ),
			);
		}

		$validated = $this->validate_feed_input( $input );
		if ( ! $validated['success'] ) {
			return $validated;
		}

		$data = $validated['data'];

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$updated    = $wpdb->update(
			$table_name,
			array(
				'name'         => $data['name'],
				'url'          => $data['url'],
				'categories'   => wp_json_encode( $data['categories'] ),
				'post_status'  => $data['post_status'],
				'content_mode' => $data['content_mode'],
				'frequency'    => $data['frequency'],
				'is_active'    => $data['is_active'],
				'updated_at'   => current_time( 'mysql' ),
			),
			array( 'id' => $feed_id ),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return array(
				'success' => false,
				'message' => __( 'フィードの更新に失敗しました。', 'external-rss-importer' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'フィードを更新しました。', 'external-rss-importer' ),
			'id'      => $feed_id,
		);
	}

	/**
	 * Delete a feed.
	 *
	 * @param int $id Feed ID.
	 * @return array
	 */
	public function delete_feed( $id ) {
		global $wpdb;

		$feed_id = absint( $id );
		if ( $feed_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( '削除対象のフィードIDが不正です。', 'external-rss-importer' ),
			);
		}

		$table_name = $wpdb->prefix . 'external_rss_feeds';
		$sql        = "DELETE FROM {$table_name} WHERE id = %d";
		$query      = $wpdb->prepare( $sql, $feed_id );
		$deleted    = $wpdb->query( $query );

		if ( false === $deleted ) {
			return array(
				'success' => false,
				'message' => __( 'フィードの削除に失敗しました。', 'external-rss-importer' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'フィードを削除しました。', 'external-rss-importer' ),
		);
	}

	/**
	 * Validate and normalize feed input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function validate_feed_input( $input ) {
		$name = isset( $input['name'] ) ? sanitize_text_field( wp_unslash( $input['name'] ) ) : '';
		$url  = isset( $input['url'] ) ? esc_url_raw( wp_unslash( $input['url'] ) ) : '';

		if ( '' === $name ) {
			return array(
				'success' => false,
				'message' => __( 'フィード名は必須です。', 'external-rss-importer' ),
			);
		}

		if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return array(
				'success' => false,
				'message' => __( '有効なフィードURLを入力してください。', 'external-rss-importer' ),
			);
		}

		$post_status = isset( $input['post_status'] ) ? sanitize_key( wp_unslash( $input['post_status'] ) ) : 'draft';
		if ( ! in_array( $post_status, $this->allowed_statuses, true ) ) {
			$post_status = 'draft';
		}

		$content_mode = isset( $input['content_mode'] ) ? sanitize_key( wp_unslash( $input['content_mode'] ) ) : 'excerpt';
		if ( ! in_array( $content_mode, $this->allowed_content_modes, true ) ) {
			$content_mode = 'excerpt';
		}

		$frequency = isset( $input['frequency'] ) ? absint( $input['frequency'] ) : 24;
		if ( ! in_array( $frequency, $this->allowed_frequencies, true ) ) {
			$frequency = 24;
		}

		$is_active = ! empty( $input['is_active'] ) ? 1 : 0;

		$categories = array();
		if ( isset( $input['categories'] ) ) {
			$raw_categories = wp_unslash( $input['categories'] );
			if ( ! is_array( $raw_categories ) ) {
				$raw_categories = array( $raw_categories );
			}

			foreach ( $raw_categories as $category_id ) {
				$cat_id = absint( $category_id );
				if ( $cat_id > 0 && get_term( $cat_id, 'category' ) instanceof WP_Term ) {
					$categories[] = $cat_id;
				}
			}
			$categories = array_values( array_unique( $categories ) );
		}

		return array(
			'success' => true,
			'data'    => array(
				'name'         => $name,
				'url'          => $url,
				'categories'   => $categories,
				'post_status'  => $post_status,
				'content_mode' => $content_mode,
				'frequency'    => $frequency,
				'is_active'    => $is_active,
			),
		);
	}

	/**
	 * Decode categories JSON in row.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	private function format_feed_row( $row ) {
		$categories = array();
		if ( ! empty( $row['categories'] ) ) {
			$decoded = json_decode( $row['categories'], true );
			if ( is_array( $decoded ) ) {
				$categories = array_map( 'absint', $decoded );
			}
		}

		$row['id']          = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$row['frequency']   = isset( $row['frequency'] ) ? (int) $row['frequency'] : 24;
		$row['is_active']   = isset( $row['is_active'] ) ? (int) $row['is_active'] : 0;
		$row['categories']  = $categories;
		$row['post_status'] = isset( $row['post_status'] ) ? $row['post_status'] : 'draft';
		$row['content_mode'] = isset( $row['content_mode'] ) ? $row['content_mode'] : 'excerpt';

		return $row;
	}
}
