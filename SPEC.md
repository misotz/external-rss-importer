# WordPress外部RSS自動取り込みプラグイン 仕様書

## 1. 目的

外部のRSSフィード(複数登録可)から記事を定期的に取得し、
WordPressに「下書き」または「公開」状態の投稿として
自動登録するプラグインを実装する。

## 2. 想定ユースケース

- 自社メディアが業界ニュースを集約したい(複数の業界系
  ブログのRSSをまとめて取り込み、編集者が下書きから選別
  して公開)
- 取得元サイトへのトラフィックを誘導するため、本文は
  抜粋のみ表示+元記事リンクで誘導するモード

## 3. 機能要件

### 3.1 RSSフィード登録(管理画面)

- 管理画面に専用ページ(設定 → 外部RSS取り込み)
- 登録項目:
  - フィード名(任意ラベル)
  - フィードURL(必須、URL形式バリデーション)
  - 取り込み先カテゴリ(WordPress既存カテゴリから選択、複数選択可)
  - 取り込み時の投稿ステータス(下書き / 公開、デフォルトは下書き)
  - 本文取り込みモード(全文 / 抜粋のみ + 元記事リンク、
    デフォルトは抜粋+リンク)
  - 取り込み頻度(1時間/6時間/24時間、デフォルトは24時間)
  - 有効/無効フラグ
- 登録済みフィードの一覧表示、編集、削除
- 文字列としての URL 形式のみ。実在性・RSS妥当性は取り込み実行時に検証する

### 3.2 取り込み処理

- WordPressのwp_cronで定期実行
- フィードのupdated_at相当の値で重複判定し、既に取り込み済み
  の記事はスキップ
- 重複判定用キーは「フィードURL + 記事ガイド(GUID)」の組み合わせ
- 取り込み時に以下を実施:
  - WordPress投稿として登録(post_type='post')
  - タイトル:フィードの<title>
  - 本文:設定モードに応じて全文 or 抜粋+元記事リンク
  - カテゴリ:設定したカテゴリを付与
  - 投稿日時:フィードの<pubDate>(なければ現在時刻)
  - カスタムフィールドに元記事URLとフィード名を保存
- 失敗時のエラーログをDBテーブルに記録
- 定期実行の設計
  - WP-Cron イベント (`eri_run_scheduled_imports`) を 1 時間間隔で 1 件のみ登録する
  - ハンドラは全フィードをループし、各フィードの最終取得時刻と頻度設定を比較して
    実行対象のフィードのみ `import_feed()` を呼ぶ
  - この設計により、フィードの追加・削除・頻度変更時に cron 側の再スケジュールが不要となる

### 3.3 ログ・管理機能

- 取り込みログ表示ページ(管理画面内)
  - 取り込み日時、フィード名、取得件数、失敗件数、エラー内容
- 「今すぐ取り込み」ボタン(手動実行)
- ログは直近100件のみ保持(古いものは自動削除)

### 3.4 アンインストール時の処理

- アンインストール時に独自テーブルとオプションを削除
- 取り込み済み投稿は削除しない(ユーザーの判断に委ねる)

## 4. データモデル

### 4.1 新規テーブル

#### wp_external_rss_feeds(フィード設定)
- id (INT, AUTO_INCREMENT, PRIMARY KEY)
- name (VARCHAR(255))
- url (TEXT)
- categories (TEXT, JSON配列でカテゴリIDを保存)
- post_status (VARCHAR(20))
- content_mode (VARCHAR(20)) -- 'full' or 'excerpt'
- frequency (INT) -- 時間単位
- is_active (TINYINT(1))
- last_fetched_at (DATETIME)
- created_at (DATETIME)
- updated_at (DATETIME)

#### wp_external_rss_logs(取り込みログ)
- id (INT, AUTO_INCREMENT, PRIMARY KEY)
- feed_id (INT)
- fetched_at (DATETIME)
- items_total (INT)
- items_inserted (INT)
- items_skipped (INT)
- items_failed (INT)
- error_message (TEXT, NULL可)

### 4.2 投稿のカスタムフィールド
- _external_rss_source_url(元記事URL)
- _external_rss_source_feed(フィード名)
- _external_rss_guid(重複判定用キー)

## 5. 技術要件

- PHP 7.4以上で動作(できれば8.x推奨)
- WordPress 5.x以上で動作
- 外部依存:WordPress標準のSimplePieを使用(WordPress同梱)
- 追加のComposer依存はなし(配布の簡便性のため)
- nonce、capability check、SQLサニタイゼーション(wpdb->prepare)
  を全管理画面操作に適用
- 直接ファイルアクセス防止のABSPATHチェック

## 6. ディレクトリ構成(目安)

```
external-rss-importer/
├── external-rss-importer.php  (メインファイル、プラグインヘッダー)
├── includes/
│   ├── class-feed-manager.php
│   ├── class-importer.php
│   ├── class-admin-page.php
│   └── class-logger.php
├── assets/
│   └── admin.css (最小限)
├── languages/
│   └── external-rss-importer.pot
├── uninstall.php
├── README.md
└── readme.txt (WordPress.org形式)
```

## 7. テスト観点

- 不正なURLを登録した場合のエラーハンドリング
- フィードが404/タイムアウトした場合の挙動
- 重複記事のスキップが正しく動作するか
- アンインストール時にテーブルが削除されるか
- 大量フィード(10件以上)を登録した時の動作

## 8. README.md(GitHub公開用)に含める内容

- プラグインの目的・想定ユースケース
- インストール方法
- 設定方法(スクリーンショット2〜3枚)
- 仕様の主要ポイント
- 制約事項(対応PHPバージョン、WPバージョン)
- ライセンス(GPLv2 or later、WordPress標準)
- 開発の動機

## 9. 実装範囲外

- 取り込み元RSSのHTMLサニタイズの完全対応(基本的なものだけ)
- 多言語対応(.potファイルは用意するが翻訳は提供しない)
- 取り込み元の独自フィード形式(Atom非対応、RSS 2.0のみ)
- 画像の自動ダウンロード・メディアライブラリ登録

## 10. 完成判定

- 上記機能が動作すること
- README.mdとreadme.txtが揃っていること
- スクリーンショット2〜3枚がREADMEに埋め込まれていること
- ローカルWordPress環境で実際に5件以上のフィードを登録し、
  取り込みが成功すること