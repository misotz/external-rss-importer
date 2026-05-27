=== External RSS Importer ===
Contributors: (GitHub ユーザー名)
Tags: rss, feed, import, cron, automation
Requires at least: 5.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

外部RSSフィードを WordPress に定期的に取り込み、投稿として登録するプラグインです。

== Description ==

External RSS Importer は、複数の RSS フィードを登録し、記事を WordPress 投稿として取り込めるプラグインです。

主な機能:

- 管理画面でのフィード CRUD
- 投稿ステータス制御(下書き / 公開)
- 本文モード(全文 / 抜粋 + 元記事リンク)
- 取り込み頻度の設定(1時間 / 6時間 / 24時間)
- 「今すぐ取り込み」による手動実行
- WP-Cron による定期取り込み
- GUID による重複スキップ
- 取り込みログ画面(直近100件保持)

== Installation ==

1. プラグインフォルダを `/wp-content/plugins/external-rss-importer/` に配置します。
2. WordPress 管理画面の「プラグイン」から有効化します。
3. 「設定 > 外部RSS取り込み」を開きます。
4. フィードを1件以上追加し、各オプションを設定します。

== Frequently Asked Questions ==

= Atom フィードに対応していますか? =

いいえ。本バージョンは RSS 2.0 を対象としています。

= アンインストール時に取り込み済みの投稿は削除されますか? =

いいえ。プラグイン専用のテーブルとオプションのみ削除します。取り込み済み投稿は残ります。

== Screenshots ==

1. フィード一覧画面
2. フィード登録フォーム
3. 取り込みログ画面

== Changelog ==

= 0.1.0 =

- 初回公開リリース
- フィード管理 UI
- 手動実行および定期実行
- 取り込みログ(直近100件保持)

== Upgrade Notice ==

= 0.1.0 =

初回リリース。

== Note ==

WordPress の wp_cron はサイトへのアクセスをトリガーとする疑似 cron です。アクセスが少ない環境では実行タイミングがずれることがあります。確実な定期実行が必要な場合は、サーバーの crontab で wp-cron.php を呼び出し、wp-config.php に define('DISABLE_WP_CRON', true); を追記してください。