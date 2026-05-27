# AGENTS.md

## プロジェクト

WordPress外部RSS取り込みプラグイン。

## 重要ファイル

- SPEC.md:詳細仕様
- plans.md:セッション分割と実装計画(本ファイル参照前にこちらを読む)
- README.md:公開用ドキュメント(S4で本格作成)

## 開発ルール

1. セルフレビュー・自己評価コメント禁止。実装と動作確認のみ。
2. wpdb->prepare 必須(SQLインジェクション対策)
3. nonce + capability check 必須(管理画面操作全て)
4. ABSPATH チェック必須(全PHPファイル冒頭)
5. WordPress標準関数を優先(独自実装は最小限)
6. ComposerなどPHP外部依存は使わない(配布の簡便性のため)
7. PHP 7.4で動作する書き方(8.x専用構文は避ける)

## ターゲット環境

- PHP 7.4以上(8.x推奨)
- WordPress 5.x以上

## 命名規則

- 関数:snake_case、プレフィックス `eri_`(External RSS Importer)
- クラス:PascalCase、プレフィックス `ERI_`
- DB テーブル:`{$wpdb->prefix}external_rss_*`
- オプション:`eri_*`
- アクションフック:`eri_*`

## 動作確認環境
- 開発:Local by Flywheel + WordPress 7.0 + PHP 8.x
- サポート対象として宣言する範囲:WordPress 5.x以上、PHP 7.4以上
- 7.0特有のAPI(WP AI Client、新Site Editor)は本プラグインでは使わない