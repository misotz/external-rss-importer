<?php
/**
 * Admin pages for feed CRUD, manual import, and logs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ERI_Admin_Page {

	private $feed_manager;
	private $importer;
	private $logger;
	private $page_slug      = 'eri-feed-manager';
	private $logs_page_slug = 'eri-feed-logs';

	public function __construct( ERI_Feed_Manager $feed_manager, ERI_Importer $importer, ERI_Logger $logger ) {
		$this->feed_manager = $feed_manager;
		$this->importer     = $importer;
		$this->logger       = $logger;
	}

	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menu() {
		add_options_page(
			__( '外部RSS取り込み', 'external-rss-importer' ),
			__( '外部RSS取り込み', 'external-rss-importer' ),
			'manage_options',
			$this->page_slug,
			array( $this, 'render_page' )
		);

		add_submenu_page(
			'options-general.php',
			__( '取り込みログ', 'external-rss-importer' ),
			__( 'RSS取り込みログ', 'external-rss-importer' ),
			'manage_options',
			$this->logs_page_slug,
			array( $this, 'render_logs_page' )
		);
	}

	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . $this->page_slug !== $hook_suffix && 'settings_page_' . $this->logs_page_slug !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'eri-admin-css',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/admin.css',
			array(),
			'0.1.0'
		);
	}

	public function handle_actions() {
		if ( ! isset( $_GET['page'] ) || $this->page_slug !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this page.', 'external-rss-importer' ) );
		}

		$action = isset( $_POST['eri_action'] ) ? sanitize_key( wp_unslash( $_POST['eri_action'] ) ) : '';
		if ( '' !== $action ) {
			$this->handle_form_action( $action );
		}

		$delete_action = isset( $_GET['eri_action'] ) ? sanitize_key( wp_unslash( $_GET['eri_action'] ) ) : '';
		if ( 'delete' === $delete_action ) {
			$this->handle_delete_action();
		}
	}

	private function handle_form_action( $action ) {
		$input  = isset( $_POST['eri_feed'] ) ? (array) $_POST['eri_feed'] : array();
		$result = array(
			'success' => false,
			'message' => __( 'Invalid action.', 'external-rss-importer' ),
		);

		if ( 'create' === $action ) {
			check_admin_referer( 'eri_save_feed', 'eri_nonce' );
			$result = $this->feed_manager->create_feed( $input );
		} elseif ( 'update' === $action ) {
			check_admin_referer( 'eri_save_feed', 'eri_nonce' );
			$feed_id = isset( $_POST['feed_id'] ) ? absint( wp_unslash( $_POST['feed_id'] ) ) : 0;
			$result  = $this->feed_manager->update_feed( $feed_id, $input );
		} elseif ( 'import_now' === $action ) {
			$result = $this->handle_import_action();
		}

		$this->redirect_with_notice( $result );
	}

	private function handle_import_action() {
		check_admin_referer( 'eri_import_feed', 'eri_nonce' );

		$feed_id = isset( $_POST['feed_id'] ) ? absint( wp_unslash( $_POST['feed_id'] ) ) : 0;
		$feed    = $this->feed_manager->get_feed( $feed_id );

		if ( ! is_array( $feed ) || empty( $feed['id'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Feed not found.', 'external-rss-importer' ),
				'data'    => array(
					'items_total'    => 0,
					'items_inserted' => 0,
					'items_skipped'  => 0,
					'items_failed'   => 1,
				),
			);
		}

		$result = $this->importer->import_feed( $feed );
		$this->logger->log_import_result( (int) $feed['id'], $result );

		return $result;
	}

	private function handle_delete_action() {
		$feed_id = isset( $_GET['feed_id'] ) ? absint( wp_unslash( $_GET['feed_id'] ) ) : 0;
		$nonce   = isset( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';

		if ( ! wp_verify_nonce( $nonce, 'eri_delete_feed_' . $feed_id ) ) {
			$this->redirect_with_notice(
				array(
					'success' => false,
					'message' => __( 'Nonce verification failed.', 'external-rss-importer' ),
				)
			);
		}

		$this->redirect_with_notice( $this->feed_manager->delete_feed( $feed_id ) );
	}

	private function redirect_with_notice( $result ) {
		$args = array(
			'page'       => $this->page_slug,
			'eri_status' => ! empty( $result['success'] ) ? 'success' : 'error',
			'eri_msg'    => rawurlencode( isset( $result['message'] ) ? $result['message'] : '' ),
		);

		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php' ) ) );
		exit;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'external-rss-importer' ) );
		}

		$edit_feed_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$edit_feed    = $edit_feed_id > 0 ? $this->feed_manager->get_feed( $edit_feed_id ) : null;
		$feeds        = $this->feed_manager->get_all_feeds();
		$categories   = get_categories( array( 'hide_empty' => false ) );
		$logs_url     = add_query_arg(
			array(
				'page' => $this->logs_page_slug,
			),
			admin_url( 'options-general.php' )
		);
		?>
		<div class="wrap eri-admin-page">
			<h1><?php esc_html_e( '外部RSS取り込み', 'external-rss-importer' ); ?></h1>
			<p><a class="button" href="<?php echo esc_url( $logs_url ); ?>"><?php esc_html_e( '取り込みログを表示', 'external-rss-importer' ); ?></a></p>
			<?php $this->render_notice(); ?>
			<div class="eri-admin-grid">
				<div class="eri-form-panel">
					<h2><?php echo $edit_feed ? esc_html__( 'フィード編集', 'external-rss-importer' ) : esc_html__( 'フィード追加', 'external-rss-importer' ); ?></h2>
					<form method="post">
						<?php wp_nonce_field( 'eri_save_feed', 'eri_nonce' ); ?>
						<input type="hidden" name="eri_action" value="<?php echo $edit_feed ? 'update' : 'create'; ?>">
						<?php if ( $edit_feed ) : ?>
							<input type="hidden" name="feed_id" value="<?php echo esc_attr( $edit_feed['id'] ); ?>">
						<?php endif; ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="eri-feed-name"><?php esc_html_e( 'フィード名', 'external-rss-importer' ); ?></label></th>
								<td><input id="eri-feed-name" type="text" name="eri_feed[name]" class="regular-text" required value="<?php echo esc_attr( $edit_feed ? $edit_feed['name'] : '' ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="eri-feed-url"><?php esc_html_e( 'フィードURL', 'external-rss-importer' ); ?></label></th>
								<td><input id="eri-feed-url" type="url" name="eri_feed[url]" class="regular-text code" required value="<?php echo esc_attr( $edit_feed ? $edit_feed['url'] : '' ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'カテゴリ', 'external-rss-importer' ); ?></th>
								<td>
									<select name="eri_feed[categories][]" multiple size="6" class="eri-category-select">
										<?php foreach ( $categories as $category ) : ?>
											<option value="<?php echo esc_attr( $category->term_id ); ?>" <?php selected( $edit_feed && in_array( (int) $category->term_id, $edit_feed['categories'], true ) ); ?>>
												<?php echo esc_html( $category->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="eri-feed-status"><?php esc_html_e( '投稿ステータス', 'external-rss-importer' ); ?></label></th>
								<td>
									<select id="eri-feed-status" name="eri_feed[post_status]">
										<option value="draft" <?php selected( $edit_feed ? $edit_feed['post_status'] : 'draft', 'draft' ); ?>><?php esc_html_e( '下書き', 'external-rss-importer' ); ?></option>
										<option value="publish" <?php selected( $edit_feed ? $edit_feed['post_status'] : 'draft', 'publish' ); ?>><?php esc_html_e( '公開', 'external-rss-importer' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="eri-feed-content-mode"><?php esc_html_e( '本文モード', 'external-rss-importer' ); ?></label></th>
								<td>
									<select id="eri-feed-content-mode" name="eri_feed[content_mode]">
										<option value="excerpt" <?php selected( $edit_feed ? $edit_feed['content_mode'] : 'excerpt', 'excerpt' ); ?>><?php esc_html_e( '抜粋', 'external-rss-importer' ); ?></option>
										<option value="full" <?php selected( $edit_feed ? $edit_feed['content_mode'] : 'excerpt', 'full' ); ?>><?php esc_html_e( '全文', 'external-rss-importer' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="eri-feed-frequency"><?php esc_html_e( '取り込み頻度', 'external-rss-importer' ); ?></label></th>
								<td>
									<select id="eri-feed-frequency" name="eri_feed[frequency]">
										<option value="1" <?php selected( $edit_feed ? (int) $edit_feed['frequency'] : 24, 1 ); ?>>1時間</option>
										<option value="6" <?php selected( $edit_feed ? (int) $edit_feed['frequency'] : 24, 6 ); ?>>6時間</option>
										<option value="24" <?php selected( $edit_feed ? (int) $edit_feed['frequency'] : 24, 24 ); ?>>24時間</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( '有効化', 'external-rss-importer' ); ?></th>
								<td><label><input type="checkbox" name="eri_feed[is_active]" value="1" <?php checked( $edit_feed ? (int) $edit_feed['is_active'] : 1, 1 ); ?>> <?php esc_html_e( 'このフィードを有効にする', 'external-rss-importer' ); ?></label></td>
							</tr>
						</table>
						<p class="submit">
							<button type="submit" class="button button-primary"><?php echo $edit_feed ? esc_html__( '更新する', 'external-rss-importer' ) : esc_html__( '追加する', 'external-rss-importer' ); ?></button>
							<?php if ( $edit_feed ) : ?>
								<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $this->page_slug ), admin_url( 'options-general.php' ) ) ); ?>"><?php esc_html_e( 'キャンセル', 'external-rss-importer' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				</div>
				<div class="eri-list-panel">
					<h2><?php esc_html_e( 'フィード一覧', 'external-rss-importer' ); ?></h2>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'ID', 'external-rss-importer' ); ?></th>
								<th><?php esc_html_e( 'フィード名', 'external-rss-importer' ); ?></th>
								<th><?php esc_html_e( 'URL', 'external-rss-importer' ); ?></th>
								<th><?php esc_html_e( '状態', 'external-rss-importer' ); ?></th>
								<th><?php esc_html_e( '頻度', 'external-rss-importer' ); ?></th>
								<th><?php esc_html_e( '操作', 'external-rss-importer' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $feeds ) ) : ?>
								<tr><td colspan="6"><?php esc_html_e( '登録済みフィードはありません。', 'external-rss-importer' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $feeds as $feed ) : ?>
									<?php
									$edit_url   = add_query_arg(
										array(
											'page' => $this->page_slug,
											'edit' => $feed['id'],
										),
										admin_url( 'options-general.php' )
									);
									$delete_url = wp_nonce_url(
										add_query_arg(
											array(
												'page'       => $this->page_slug,
												'eri_action' => 'delete',
												'feed_id'    => $feed['id'],
											),
											admin_url( 'options-general.php' )
										),
										'eri_delete_feed_' . $feed['id']
									);
									?>
									<tr>
										<td><?php echo esc_html( $feed['id'] ); ?></td>
										<td><?php echo esc_html( $feed['name'] ); ?></td>
										<td class="eri-feed-url-cell"><a href="<?php echo esc_url( $feed['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $feed['url'] ); ?></a></td>
										<td><?php echo $feed['is_active'] ? esc_html__( '有効', 'external-rss-importer' ) : esc_html__( '無効', 'external-rss-importer' ); ?></td>
										<td><?php echo esc_html( (int) $feed['frequency'] ); ?>時間</td>
										<td>
											<form method="post" style="display:inline-block;margin-right:6px;">
												<?php wp_nonce_field( 'eri_import_feed', 'eri_nonce' ); ?>
												<input type="hidden" name="eri_action" value="import_now">
												<input type="hidden" name="feed_id" value="<?php echo esc_attr( $feed['id'] ); ?>">
												<button type="submit" class="button button-small"><?php esc_html_e( '今すぐ取り込み', 'external-rss-importer' ); ?></button>
											</form>
											<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( '編集', 'external-rss-importer' ); ?></a>
											<a class="button button-small button-link-delete" href="<?php echo esc_url( $delete_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'このフィードを削除します。よろしいですか？', 'external-rss-importer' ) ); ?>');"><?php esc_html_e( '削除', 'external-rss-importer' ); ?></a>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_logs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'external-rss-importer' ) );
		}

		$page = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
		$logs = $this->logger->get_logs( $page, 20 );
		?>
		<div class="wrap eri-admin-page">
			<h1><?php esc_html_e( 'RSS取り込みログ', 'external-rss-importer' ); ?></h1>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( '日時', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( 'フィード名', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( '取得', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( '登録', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( 'スキップ', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( '失敗', 'external-rss-importer' ); ?></th>
						<th><?php esc_html_e( 'エラー', 'external-rss-importer' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs['rows'] ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'ログはまだありません。', 'external-rss-importer' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $logs['rows'] as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['fetched_at'] ); ?></td>
								<td><?php echo esc_html( ! empty( $row['feed_name'] ) ? $row['feed_name'] : __( '(削除済みフィード)', 'external-rss-importer' ) ); ?></td>
								<td><?php echo esc_html( (int) $row['items_total'] ); ?></td>
								<td><?php echo esc_html( (int) $row['items_inserted'] ); ?></td>
								<td><?php echo esc_html( (int) $row['items_skipped'] ); ?></td>
								<td><?php echo esc_html( (int) $row['items_failed'] ); ?></td>
								<td><?php echo esc_html( (string) $row['error_message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<?php
			if ( $logs['total_page'] > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg(
								array(
									'page'  => $this->logs_page_slug,
									'paged' => '%#%',
								),
								admin_url( 'options-general.php' )
							),
							'format'    => '',
							'current'   => $logs['page'],
							'total'     => max( 1, $logs['total_page'] ),
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						)
					)
				);
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	private function render_notice() {
		$status = isset( $_GET['eri_status'] ) ? sanitize_key( wp_unslash( $_GET['eri_status'] ) ) : '';
		$msg    = isset( $_GET['eri_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['eri_msg'] ) ) ) : '';

		if ( '' === $status || '' === $msg ) {
			return;
		}

		$notice_class = 'success' === $status ? 'notice notice-success is-dismissible' : 'notice notice-error is-dismissible';
		echo '<div class="' . esc_attr( $notice_class ) . '"><p>' . esc_html( $msg ) . '</p></div>';
	}
}
