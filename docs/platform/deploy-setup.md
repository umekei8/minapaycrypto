# 検証環境（staging）を動かすための準備

最終更新: 2026-12-06

## URL の割り当て

| URL | 用途 | 状態 |
|---|---|---|
| www.minapay-crypto.com | 公開サイト（WEB） | 対象外（既存） |
| admin.minapay-crypto.com | Admin 管理画面 | 本番。ルートに Admin を表示 |
| merchant.minapay-crypto.com | 加盟店管理画面 | 本番 |
| （未定）agent.minapay-crypto.com を提案 | 代理店管理画面 | **要決定** |
| api.minapay-crypto.com | 公開API（/v1）・端末API（/terminal/v1） | 本番（API 実装時） |
| app.minapay-crypto.com | 決済ページ・請求書・領収書など消費者が見る画面 | 本番（決済実装時） |
| staging.minapay-crypto.com | 検証環境。1つの URL の下に /admin /merchant /agent | 先に用意 |

本番の割り当ては `.env` の `ADMIN_DOMAIN` / `MERCHANT_DOMAIN` / `AGENT_DOMAIN` で切り替えます（自動テスト済み）。

## オーナー側の作業

1. **ドメインとサブドメイン（Xserver サーバーパネル）**
   - 「ドメイン設定」で minapay-crypto.com を追加（未追加の場合）。DNS がまだなら、ネームサーバーを Xserver に向けます。
   - 「サブドメイン設定」で `staging.minapay-crypto.com` を追加。
   - 無料独自SSLを ON にします。
   - 「PHP Ver.切替」で minapay-crypto.com を PHP 8.4 にします。
2. **データベース（検証用を新規作成）**
   - 新規作成: `mpcrypto_stg`。ユーザーを作り、このDBにアクセス権を付けます。
   - 既存の `mpcrypto_admin` は使いません。中身がある場合、新システムの移行処理と衝突するおそれがあるためです。
   - 本番用は、本番公開の前に `mpcrypto_prod` を別途作ります。
3. **送信用メールアカウント（Xserver「メールアカウント設定」）**
   - 例: `no-reply@minapay-crypto.com`。ログイン確認コードの送信に使います。
4. **GitHub Secrets（リポジトリ > Settings > Secrets and variables > Actions）**

   | 名前 | 値 |
   |---|---|
   | XSERVER_SSH_KEY | 登録済みの秘密鍵（別名で登録済みなら、その名前を開発者に連絡） |
   | STG_DB_DATABASE | mpcrypto_stg |
   | STG_DB_USERNAME | 作成した DB ユーザー名 |
   | STG_DB_PASSWORD | その DB パスワード |
   | STG_MAIL_USERNAME | no-reply@minapay-crypto.com |
   | STG_MAIL_PASSWORD | そのメールのパスワード |

   パスワード類は Git のファイルには入れません。Secrets だけに保存し、チャットにも貼らないでください。
5. **Cron（Xserver「Cron設定」、毎分）**
   - 初回デプロイのログの最後に、正確なコマンドが表示されます。
   - 例: `/usr/bin/php8.4 /home/mpcrypto/apps/minapay-staging/current/artisan schedule:run >> /dev/null 2>&1`
6. **最初の Admin を作成（初回のみ）**
   - 次をサーバーで実行します（開発者が案内します）。
   - `php8.4 artisan mp:create-admin メール 名前`

## デプロイの流れ（自動）

`claude/platform` ブランチに push すると GitHub Actions が次を行います。

1. MariaDB 10.11 でテストする。
2. テストが通ったら、本番用の依存だけでビルドする。
3. `/home/mpcrypto/apps/minapay-staging/releases/<日時>` にアップロードする。
4. Secrets から `.env` を作る。APP_KEY は初回に1回だけ生成し、以後は変えません。
5. マイグレーションと初期マスタ投入を行う。この処理は何度実行しても同じ結果になります。
6. `current` を新しいリリースに切り替える。
7. `public_html/staging` を `current/public` へのリンクにする。中に初期ページ以外のファイルがあれば、何も消さずに停止します。
8. 古いリリースは最新5つだけ残す。

Secrets が揃うまでは、デプロイはスキップされます（テストは動きます）。
