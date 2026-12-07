# 本番環境を先に立ち上げる手順（検証環境は後で追加）

最終更新: 2026-12-06。まだ利用者がいないため、本番を先に作ります。検証環境（staging）は、Secrets を追加すれば同じ仕組みで後から動きます。

## URL の割り当て

| URL | 用途 | 時期 |
|---|---|---|
| admin.minapay-crypto.com | Admin 管理画面 | 今回 |
| merchant.minapay-crypto.com | 加盟店管理画面 | 今回 |
| agent.minapay-crypto.com（仮） | 代理店管理画面 | 今回（URL は要確認） |
| api.minapay-crypto.com | 公開API・端末API | API 実装時 |
| app.minapay-crypto.com | 決済ページ・請求書・領収書 | 決済実装時 |
| staging.minapay-crypto.com | 検証環境 | 後日 |

3つの管理画面は1つのプログラムで動き、URL（ホスト名）で画面を振り分けます。

## オーナー側の作業

1. **Xserver サーバーパネル**
   - 「サブドメイン設定」で `admin` `merchant` `agent` を追加します（minapay-crypto.com 配下）。
   - 3つとも無料独自SSLを ON にします。
   - 「PHP Ver.切替」で minapay-crypto.com を PHP 8.4 にします。
2. **データベース**
   - 本番用DBを作り、DBユーザーにアクセス権を付けます。名前は例として `mpcrypto_prod`。
   - 既存の `mpcrypto_admin` に旧システムのデータがある場合、新システムでは使いません。衝突を避けるためです。
3. **送信用メールアカウント**
   - 例: `no-reply@minapay-crypto.com`。ログイン確認コードを送ります。
4. **GitHub Secrets（Settings > Secrets and variables > Actions）**

   | 名前 | 値 |
   |---|---|
   | XSERVER_SSH_KEY | 登録済みの秘密鍵（別名なら名前を開発者へ） |
   | PROD_DB_DATABASE | 本番DB名 |
   | PROD_DB_USERNAME | 新システム専用のDBユーザー名（旧システムの `mpcrypto_admin` とは分ける） |
   | PROD_DB_PASSWORD | DBパスワード |
   | MAIL_USERNAME | no-reply@minapay-crypto.com（@以降まで含む完全なアドレス） |
   | MAIL_PASSWORD | そのメールのパスワード |
   | XSERVER_SSH_PASSPHRASE | 鍵にパスフレーズを付けた場合だけ |
   | FIRST_ADMIN_EMAIL | 最初のスーパー管理者のメールアドレス |

   **任意（入金監視・レート）**: 登録すると次のデプロイから使われます。

   | 名前 | 値 | 無いとき |
   |---|---|---|
   | ALCHEMY_API_KEY | Alchemy の API キー | ETH・JPYC の入金を監視しない |
   | SOLANA_RPC_URL | Helius などの URL（キー入り） | Solana 公開 RPC を使う（制限あり） |
   | COINGECKO_API_KEY | CoinGecko Demo キー | キーなしで取得（制限あり） |
   | COINMARKETCAP_API_KEY | CoinMarketCap キー | CoinMarketCap は使わない |

   パスワード類は Git に入れず、Secrets だけに保存します。チャットにも貼らないでください。
   Xserver の「SSH設定」は「ON[すべてのアクセスを許可]」にしてください。GitHub は海外から接続するため、「国内からのみ」だと接続が切られます（鍵認証のみなので安全です）。
5. **Cron（毎分）**
   - デプロイのログの最後に、正確なコマンドが表示されます。それを「Cron設定」に登録してください。
6. **最初の Admin**
   - `FIRST_ADMIN_EMAIL` を登録しておくと、初回デプロイで自動作成されます。
   - そのアドレスに「パスワードを設定する」メールが届きます（有効期限72時間）。
   - Admin が1人でもいれば、以後は何もしません。2人目以降は、画面の「担当者管理」から追加します。

## デプロイの流れ（自動）

`claude/platform` に push すると、GitHub Actions の `platform-deploy` が次を行います。

1. テスト（MariaDB 10.11）
2. 本番へのアップロード: `/home/mpcrypto/apps/minapay-production/releases/<日時>`
3. `.env` の作成: Secrets から作ります。APP_KEY は初回だけ生成し、以後変えません。
4. マイグレーションと初期マスタ投入
5. `current` への切り替え
6. サブドメインのフォルダ（`public_html/admin` `merchant` `agent`）を、アプリへのリンクに置き換え
   - パネルで未作成のサブドメインはスキップします。
   - Xserver の初期ページ以外のファイル（旧システムなど）があるフォルダは、何も消さずに停止します。

Secrets が揃っていない環境は、自動でスキップされます。

**注意:** 利用者が使い始める前に、検証環境を先に動かし、本番は「リリース時だけ反映」に切り替えます。
