<?php
/**
 * Manual page — MinaPay Crypto Admin
 * Rendered by: layout.php
 * Variables supplied by ManualController::index()
 *   $section  string  active section slug (default: 'overview')
 */
declare(strict_types=1);

$sections = [
    'overview'   => ['icon' => '📋', 'title' => '概要・はじめに'],
    'merchants'  => ['icon' => '🏪', 'title' => '加盟店管理'],
    'payments'   => ['icon' => '💳', 'title' => '決済・入金管理'],
    'agents'     => ['icon' => '👥', 'title' => '代理店管理'],
    'devices'    => ['icon' => '📱', 'title' => '端末・API連携'],
    'wallets'    => ['icon' => '💼', 'title' => 'ウォレット設定'],
    'rates'      => ['icon' => '📈', 'title' => 'レート・手数料'],
    'settlement' => ['icon' => '🧾', 'title' => '精算・請求'],
    'system'     => ['icon' => '⚙️',  'title' => 'システム設定'],
    'faq'        => ['icon' => '❓', 'title' => 'FAQ・トラブル'],
];
$activeSection = $section ?? 'overview';
?>

<style>
.manual-wrap { display: flex; gap: 24px; align-items: flex-start; }
.manual-toc {
  width: 220px;
  flex-shrink: 0;
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 10px;
  overflow: hidden;
  position: sticky;
  top: 80px;
}
.manual-toc-header {
  padding: 12px 16px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .6px;
  text-transform: uppercase;
  color: var(--muted);
  border-bottom: 1px solid var(--border);
  background: #f9fafb;
}
.manual-toc a {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  font-size: 13px;
  color: var(--fg);
  border-bottom: 1px solid var(--border);
  transition: background .12s;
}
.manual-toc a:last-child { border-bottom: none; }
.manual-toc a:hover { background: #f3f4f6; text-decoration: none; }
.manual-toc a.active { background: #fff0ee; color: var(--brand); font-weight: 600; border-left: 3px solid var(--brand); padding-left: 13px; }

.manual-content { flex: 1; min-width: 0; }
.manual-section { display: none; }
.manual-section.active { display: block; }

.manual-heading {
  font-size: 22px;
  font-weight: 700;
  color: var(--fg);
  margin-bottom: 20px;
  padding-bottom: 12px;
  border-bottom: 2px solid var(--border);
  display: flex;
  align-items: center;
  gap: 10px;
}

.manual-block {
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 20px 24px;
  margin-bottom: 20px;
}

.manual-block h3 {
  font-size: 15px;
  font-weight: 700;
  color: var(--fg);
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  gap: 8px;
}

.manual-block p, .manual-block li {
  font-size: 13px;
  line-height: 1.8;
  color: #374151;
}

.manual-block ul, .manual-block ol {
  margin: 8px 0 0 20px;
}

.manual-block li { margin-bottom: 4px; }

.tip-box {
  background: #fffbeb;
  border: 1px solid #fcd34d;
  border-radius: 8px;
  padding: 12px 16px;
  font-size: 13px;
  color: #92400e;
  margin-bottom: 16px;
  display: flex;
  gap: 10px;
  align-items: flex-start;
}

.warn-box {
  background: #fff1f2;
  border: 1px solid #fca5a5;
  border-radius: 8px;
  padding: 12px 16px;
  font-size: 13px;
  color: #991b1b;
  margin-bottom: 16px;
  display: flex;
  gap: 10px;
  align-items: flex-start;
}

.info-box {
  background: #eff6ff;
  border: 1px solid #93c5fd;
  border-radius: 8px;
  padding: 12px 16px;
  font-size: 13px;
  color: #1e40af;
  margin-bottom: 16px;
  display: flex;
  gap: 10px;
  align-items: flex-start;
}

.step-list { counter-reset: step; }
.step-list li {
  counter-increment: step;
  display: flex;
  gap: 12px;
  align-items: flex-start;
  margin-bottom: 10px;
  font-size: 13px;
  line-height: 1.6;
}
.step-list li::before {
  content: counter(step);
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: var(--brand);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  margin-top: 1px;
}

.code-inline {
  background: #f1f5f9;
  color: #0f172a;
  font-family: 'SFMono-Regular', Consolas, monospace;
  font-size: 12px;
  padding: 1px 6px;
  border-radius: 4px;
  border: 1px solid #e2e8f0;
}

table.manual-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  margin-top: 10px;
}
table.manual-table th {
  background: #f9fafb;
  padding: 8px 12px;
  text-align: left;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .4px;
  text-transform: uppercase;
  color: var(--muted);
  border-bottom: 1px solid var(--border);
}
table.manual-table td {
  padding: 9px 12px;
  border-bottom: 1px solid var(--border);
  color: #374151;
}
table.manual-table tr:last-child td { border-bottom: none; }
</style>

<div class="manual-wrap">

  <!-- Table of contents -->
  <nav class="manual-toc">
    <div class="manual-toc-header">目次</div>
    <?php foreach ($sections as $slug => $info): ?>
    <a href="?page=manual&s=<?= $slug ?>"
       class="<?= $slug === $activeSection ? 'active' : '' ?>">
      <?= $info['icon'] ?> <?= htmlspecialchars($info['title']) ?>
    </a>
    <?php endforeach; ?>
  </nav>

  <!-- Content area -->
  <div class="manual-content">

    <!-- ================================================================
         OVERVIEW
    ================================================================ -->
    <?php if ($activeSection === 'overview'): ?>
    <div class="manual-heading">📋 MinaPay Crypto 管理画面マニュアル</div>

    <div class="manual-block">
      <h3>🌐 システム概要</h3>
      <p>MinaPay Crypto は、仮想通貨（BTC・ETH・XRP・USDT）による店舗決済を管理するプラットフォームです。</p>
      <ul>
        <li>加盟店が POS 端末（Android アプリ）で QR コードを表示し、顧客が仮想通貨で支払います。</li>
        <li>管理者はこの画面で加盟店・代理店・決済・精算を一元管理します。</li>
        <li>決済確認はブロックチェーンを自動監視（BTC/ETH ポーリング・XRP WebSocket）。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>🔑 ログイン・権限</h3>
      <ul>
        <li><strong>管理者（admin）</strong>: この管理画面にログインできるアカウント。全機能にアクセス可能。</li>
        <li><strong>加盟店</strong>: 加盟店ポータル（<code class="code-inline">/merchant/</code>）にアクセス。自店の決済・精算のみ閲覧。</li>
        <li><strong>代理店</strong>: 代理店ポータル（<code class="code-inline">/agent/</code>）にアクセス。傘下加盟店の管理・コミッション閲覧。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>📌 メインメニュー一覧</h3>
      <table class="manual-table">
        <thead><tr><th>メニュー</th><th>内容</th></tr></thead>
        <tbody>
          <tr><td>ダッシュボード</td><td>本日の決済件数・金額・状態サマリー</td></tr>
          <tr><td>決済一覧</td><td>全決済履歴の検索・確認</td></tr>
          <tr><td>加盟店</td><td>加盟店の登録・編集・審査・端末管理</td></tr>
          <tr><td>代理店</td><td>代理店の登録・コミッション計算・精算</td></tr>
          <tr><td>分析</td><td>月次・通貨別の集計グラフ</td></tr>
          <tr><td>レート</td><td>CoinGecko 取得レートの確認</td></tr>
          <tr><td>ウォレット</td><td>オペレーター・加盟店の受取アドレス管理</td></tr>
          <tr><td>精算</td><td>月次精算・請求書発行</td></tr>
          <tr><td>システム管理</td><td>DB マイグレーション・APK 配信・デプロイ</td></tr>
          <tr><td>設定</td><td>SMTP・手数料・タイムアウト設定</td></tr>
        </tbody>
      </table>
    </div>

    <!-- ================================================================
         MERCHANTS
    ================================================================ -->
    <?php elseif ($activeSection === 'merchants'): ?>
    <div class="manual-heading">🏪 加盟店管理</div>

    <div class="manual-block">
      <h3>加盟店の登録フロー</h3>
      <ol class="step-list">
        <li>「加盟店」メニュー → 「新規登録」ボタンをクリック。</li>
        <li>店舗名・担当者メール・住所・業種などを入力して保存。</li>
        <li>審査ステータスを「承認」に変更すると加盟店が有効になります。</li>
        <li>「端末」タブで POS 端末（Android アプリ）を登録し、API トークンを発行します。</li>
        <li>API トークンを端末の設定画面に入力することで連携が完了します。</li>
      </ol>
    </div>

    <div class="manual-block">
      <h3>審査ステータス</h3>
      <table class="manual-table">
        <thead><tr><th>ステータス</th><th>説明</th></tr></thead>
        <tbody>
          <tr><td>pending（審査中）</td><td>新規登録後のデフォルト。決済は不可。</td></tr>
          <tr><td>approved（承認済）</td><td>決済可能。端末登録・ウォレット設定が必要。</td></tr>
          <tr><td>suspended（停止中）</td><td>問題発生時に一時停止。決済不可。</td></tr>
        </tbody>
      </table>
    </div>

    <div class="manual-block">
      <h3>ウォレットアドレス設定</h3>
      <p>加盟店ごとに BTC・ETH・XRP・USDT の受取アドレスを設定できます。</p>
      <ul>
        <li>「加盟店詳細」→「ウォレット」タブで各通貨のアドレスを入力。</li>
        <li>アドレス未設定の通貨は、設定画面のオペレーターウォレットに入金されます。</li>
      </ul>
      <div class="warn-box">⚠️ アドレスの誤入力は入金不能につながります。必ず控えと照合してから保存してください。</div>
    </div>

    <!-- ================================================================
         PAYMENTS
    ================================================================ -->
    <?php elseif ($activeSection === 'payments'): ?>
    <div class="manual-heading">💳 決済・入金管理</div>

    <div class="manual-block">
      <h3>決済の流れ</h3>
      <ol class="step-list">
        <li>加盟店スタッフが POS 端末（Android アプリ）で金額を入力。</li>
        <li>システムが CoinGecko から最新レートを取得し、円→仮想通貨換算金額を計算。</li>
        <li>顧客向けの QR コードを端末に表示（タイムアウト: デフォルト 10 分）。</li>
        <li>顧客がウォレットアプリから送金。</li>
        <li>ブロックチェーンを自動監視し、入金確認後に決済を「confirmed」に更新。</li>
      </ol>
    </div>

    <div class="manual-block">
      <h3>決済ステータス</h3>
      <table class="manual-table">
        <thead><tr><th>ステータス</th><th>説明</th></tr></thead>
        <tbody>
          <tr><td>pending</td><td>QR 表示中。入金待ち。</td></tr>
          <tr><td>confirmed</td><td>ブロックチェーンで入金確認済み。</td></tr>
          <tr><td>expired</td><td>タイムアウト超過。決済失敗。</td></tr>
          <tr><td>failed</td><td>その他エラーで失敗。</td></tr>
        </tbody>
      </table>
    </div>

    <div class="manual-block">
      <h3>手数料の内訳</h3>
      <ul>
        <li><strong>レートマークアップ</strong>: CoinGecko レートに上乗せするレート。顧客提示額に影響。（デフォルト 1.0%）</li>
        <li><strong>オペレーター手数料</strong>: 決済金額から差し引かれる手数料。（デフォルト 5.0%）</li>
        <li>手数料の実際の分配は「設定」→「手数料」で変更可能。</li>
      </ul>
      <div class="tip-box">💡 現状（デモ版）では手数料は記録のみで実際の分割送金は行われません。本番環境ではスマートコントラクト等での分割が必要です。</div>
    </div>

    <!-- ================================================================
         AGENTS
    ================================================================ -->
    <?php elseif ($activeSection === 'agents'): ?>
    <div class="manual-heading">👥 代理店管理</div>

    <div class="manual-block">
      <h3>代理店の役割</h3>
      <p>代理店は加盟店を紹介・管理し、紹介した加盟店の決済額に応じたコミッションを受け取ります。</p>
      <ul>
        <li>1 つの代理店に複数の加盟店を紐付けられます。</li>
        <li>コミッション率は代理店ごとに設定可能です。</li>
        <li>代理店は専用ポータル（<code class="code-inline">/agent/</code>）でダッシュボードと精算明細を確認できます。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>代理店の登録手順</h3>
      <ol class="step-list">
        <li>「代理店」メニュー → 「新規登録」をクリック。</li>
        <li>会社名・担当者名・メールアドレス・コミッション率（%）を入力。</li>
        <li>登録完了後、代理店ポータルログイン用パスワードをメールで送信（または手動で設定）。</li>
        <li>「加盟店」編集画面で「担当代理店」として紐付けを設定。</li>
      </ol>
    </div>

    <div class="manual-block">
      <h3>コミッション計算</h3>
      <ul>
        <li>「代理店詳細」→「コミッション計算」ボタンで月次集計を実行。</li>
        <li>計算結果は精算一覧に表示されます。</li>
        <li>支払い済みにする場合は「支払済みにする」をクリック。</li>
      </ul>
    </div>

    <!-- ================================================================
         DEVICES
    ================================================================ -->
    <?php elseif ($activeSection === 'devices'): ?>
    <div class="manual-heading">📱 端末・API連携</div>

    <div class="manual-block">
      <h3>端末（POS 端末）の登録</h3>
      <ol class="step-list">
        <li>「加盟店詳細」→「端末」タブを開く。</li>
        <li>「端末を追加」ボタンで端末名・シリアル番号を入力。</li>
        <li>登録後、自動生成された API トークンをコピー。</li>
        <li>Android アプリの設定画面で「サーバー URL」と「API トークン」を入力して保存。</li>
        <li>アプリを再起動して接続テストを実施。</li>
      </ol>
      <div class="tip-box">💡 API トークンは再生成可能です。再生成した場合は端末側のトークンも更新が必要です。</div>
    </div>

    <div class="manual-block">
      <h3>API エンドポイント一覧</h3>
      <p>Android アプリ（POS 端末）が使用するエンドポイント：</p>
      <table class="manual-table">
        <thead><tr><th>メソッド</th><th>パス</th><th>内容</th></tr></thead>
        <tbody>
          <tr><td>GET</td><td><code class="code-inline">/api/config</code></td><td>ウォレットアドレス・手数料設定取得</td></tr>
          <tr><td>POST</td><td><code class="code-inline">/api/payment/create</code></td><td>決済レコード作成・QR 情報返却</td></tr>
          <tr><td>GET</td><td><code class="code-inline">/api/payment/status</code></td><td>決済ステータス確認</td></tr>
          <tr><td>POST</td><td><code class="code-inline">/api/payment/update</code></td><td>決済ステータス更新</td></tr>
        </tbody>
      </table>
      <p style="margin-top:12px;">認証: リクエストヘッダーに <code class="code-inline">Authorization: Bearer &lt;api_token&gt;</code> を付与。</p>
    </div>

    <!-- ================================================================
         WALLETS
    ================================================================ -->
    <?php elseif ($activeSection === 'wallets'): ?>
    <div class="manual-heading">💼 ウォレット設定</div>

    <div class="manual-block">
      <h3>オペレーターウォレット</h3>
      <p>システム全体のデフォルト受取アドレスです。加盟店にウォレットが未設定の場合に使用されます。</p>
      <ul>
        <li>「ウォレット」メニュー → 「オペレーター設定」。</li>
        <li>BTC・ETH・XRP・USDT（ERC-20・BEP-20・TRC-20）の各アドレスを設定。</li>
      </ul>
      <div class="warn-box">⚠️ このアドレスは手数料の受取にも使用されます。正確に設定してください。</div>
    </div>

    <div class="manual-block">
      <h3>加盟店ウォレット</h3>
      <ul>
        <li>「加盟店詳細」→「ウォレット」タブで各通貨のアドレスを設定。</li>
        <li>設定済みの通貨はそのアドレスへ入金確認。未設定の場合はオペレーターアドレスへ。</li>
      </ul>
    </div>

    <!-- ================================================================
         RATES
    ================================================================ -->
    <?php elseif ($activeSection === 'rates'): ?>
    <div class="manual-heading">📈 レート・手数料</div>

    <div class="manual-block">
      <h3>レート取得</h3>
      <p>決済時に CoinGecko の無料 API からリアルタイムレートを取得します。</p>
      <ul>
        <li>対応通貨: BTC・ETH・XRP・USDT</li>
        <li>「レート」メニューで現在の取得レートを確認できます。</li>
        <li>レートは決済作成時に固定されます（QR 有効期間中は変わりません）。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>手数料設定</h3>
      <p>「設定」メニューで以下の値を変更できます：</p>
      <table class="manual-table">
        <thead><tr><th>項目</th><th>デフォルト</th><th>説明</th></tr></thead>
        <tbody>
          <tr><td>オペレーター手数料率</td><td>5.0%</td><td>決済金額から差し引く手数料</td></tr>
          <tr><td>レートマークアップ</td><td>1.0%</td><td>顧客提示レートへの上乗せ</td></tr>
          <tr><td>QR 有効時間</td><td>10 分</td><td>タイムアウトまでの時間</td></tr>
        </tbody>
      </table>
    </div>

    <!-- ================================================================
         SETTLEMENT
    ================================================================ -->
    <?php elseif ($activeSection === 'settlement'): ?>
    <div class="manual-heading">🧾 精算・請求</div>

    <div class="manual-block">
      <h3>月次精算の流れ</h3>
      <ol class="step-list">
        <li>「精算」メニュー → 対象月を選択。</li>
        <li>「請求書を生成」ボタンをクリックして月次集計を実行。</li>
        <li>生成された請求書一覧を確認。CSV エクスポートも可能。</li>
        <li>支払い完了後、各請求書を「支払済み」に更新。</li>
      </ol>
    </div>

    <div class="manual-block">
      <h3>請求書の内訳</h3>
      <ul>
        <li><strong>加盟店受取額</strong>: 決済金額 − オペレーター手数料</li>
        <li><strong>オペレーター手数料</strong>: 設定した手数料率に基づく金額</li>
        <li><strong>代理店コミッション</strong>: 代理店設定のコミッション率に基づく金額</li>
      </ul>
      <div class="info-box">ℹ️ 請求書は加盟店・代理店ポータルからも確認できます。メール通知機能を使って自動送信も可能です。</div>
    </div>

    <!-- ================================================================
         SYSTEM
    ================================================================ -->
    <?php elseif ($activeSection === 'system'): ?>
    <div class="manual-heading">⚙️ システム設定</div>

    <div class="manual-block">
      <h3>DB マイグレーション</h3>
      <p>「システム管理」→「DB マイグレーション」でデータベーススキーマを更新できます。</p>
      <ol class="step-list">
        <li>「マイグレーション一覧」で未適用のマイグレーションを確認。</li>
        <li>「マイグレーション実行」ボタンで適用。</li>
        <li>実行後、ステータスが「applied」になることを確認。</li>
      </ol>
      <div class="warn-box">⚠️ マイグレーション実行前に必ずデータベースのバックアップを取ってください。</div>
    </div>

    <div class="manual-block">
      <h3>APK 配信</h3>
      <p>「システム管理」→「APK 管理」で Android アプリの最新版を配信できます。</p>
      <ul>
        <li>APK ファイルをアップロードするとダウンロード URL が生成されます。</li>
        <li>端末管理画面からダウンロードリンクを加盟店に共有できます。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>SMTP 設定</h3>
      <p>「設定」→「メール設定」で送信メールサーバーを設定します。</p>
      <table class="manual-table">
        <thead><tr><th>項目</th><th>説明</th></tr></thead>
        <tbody>
          <tr><td>SMTP ホスト</td><td>メールサーバーのホスト名</td></tr>
          <tr><td>ポート</td><td>通常 587（STARTTLS）または 465（SSL）</td></tr>
          <tr><td>ユーザー名・パスワード</td><td>SMTP 認証情報</td></tr>
          <tr><td>差出人メールアドレス</td><td>システムメールの送信元</td></tr>
        </tbody>
      </table>
      <p style="margin-top:10px;">「テスト送信」ボタンで設定確認ができます。</p>
    </div>

    <!-- ================================================================
         FAQ
    ================================================================ -->
    <?php elseif ($activeSection === 'faq'): ?>
    <div class="manual-heading">❓ FAQ・トラブルシューティング</div>

    <div class="manual-block">
      <h3>Q. 決済が「confirmed」にならない</h3>
      <p><strong>A.</strong> 以下を確認してください：</p>
      <ul>
        <li>ブロックチェーンの確認が遅れている場合があります（BTC は特に遅い）。数分待ってから再確認。</li>
        <li>ETH の場合、Etherscan API キーが設定されていないとポーリングが失敗します（<code class="code-inline">BlockchainClients.kt</code> を確認）。</li>
        <li>XRP の場合、WebSocket 接続先（<code class="code-inline">wss://xrplcluster.com</code>）への接続を確認。</li>
        <li>送金先アドレスが正しいか確認（ウォレット設定を見直す）。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>Q. POS 端末がサーバーに接続できない</h3>
      <ul>
        <li>端末設定の「サーバー URL」が正しいか確認（末尾スラッシュなし）。</li>
        <li>API トークンが正しいか確認（管理画面で再生成可能）。</li>
        <li>端末のインターネット接続を確認。</li>
        <li>サーバーの HTTPS 証明書が有効か確認。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>Q. CoinGecko のレート取得が失敗する</h3>
      <ul>
        <li>CoinGecko 無料 API は 1 分あたりのリクエスト制限があります（約 30 req/min）。</li>
        <li>高負荷時は API キーの取得を検討してください（CoinGecko Pro）。</li>
        <li>「レート」メニューでキャッシュされた最終取得値を確認できます。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>Q. ログイン画面にアクセスできない</h3>
      <ul>
        <li>PHP セッションの期限切れの場合はリロードしてください。</li>
        <li>パスワードを忘れた場合は「パスワードを忘れた方」リンクからリセット可能です。</li>
        <li>管理者パスワードのリセットには DB への直接アクセスが必要です（<code class="code-inline">password_hash()</code> で更新）。</li>
      </ul>
    </div>

    <div class="manual-block">
      <h3>Q. 二画面（セカンドスクリーン）が動かない</h3>
      <ul>
        <li>Z108 端末の ZCS SDK が必要です。エミュレーターでは動作しません。</li>
        <li>SDK AAR ファイルが <code class="code-inline">app/libs/</code> に配置されているか確認。</li>
        <li><code class="code-inline">isSdkAvailable</code> が <code class="code-inline">false</code> の場合、機能は無効化されます（エラーなし）。</li>
      </ul>
    </div>

    <?php endif; ?>

  </div><!-- /.manual-content -->
</div><!-- /.manual-wrap -->
