<?php declare(strict_types=1);
/**
 * 設定 View
 * Variables: $settings (array key=>value), $apkHistory (array)
 */
$get = fn(string $k, mixed $default = '') => $settings[$k] ?? $default;

// SVG icons
$svgSave   = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>';
$svgAlert  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
$svgLock   = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
$svgUpload = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>';
$svgDl     = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
$svgPhone  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
$svgClock  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
$svgCheck  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
?>

<div class="tabs" id="settings-tabs" style="margin-bottom:0">
  <button type="button" class="tab-btn active"
          data-tab-group="stab" data-tab="general"
          onclick="switchTab('stab','general')">基本設定</button>
  <button type="button" class="tab-btn"
          data-tab-group="stab" data-tab="payment"
          onclick="switchTab('stab','payment')">決済設定</button>
  <button type="button" class="tab-btn"
          data-tab-group="stab" data-tab="notify"
          onclick="switchTab('stab','notify')">通知設定</button>
  <button type="button" class="tab-btn"
          data-tab-group="stab" data-tab="api"
          onclick="switchTab('stab','api')">API設定</button>
  <button type="button" class="tab-btn"
          data-tab-group="stab" data-tab="apk"
          onclick="switchTab('stab','apk')">
    <?= $svgPhone ?> APKアップロード
  </button>
</div>

<form method="post" action="index.php?page=settings-save" id="settings-form">
  <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">

  <!-- ── 基本設定 ────────────────────────────────────── -->
  <div class="tab-pane active card" data-tabpane-group="stab" data-pane="general"
       style="border-radius:0 var(--radius) var(--radius) var(--radius);margin-top:0">
    <div class="card-body">
      <div class="settings-section-header">
        <div class="settings-section-icon"><?= $svgSave ?></div>
        <div>
          <div class="settings-section-title">基本設定</div>
          <div class="settings-section-sub">手数料率・通貨・表示設定</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>デフォルト加盟店手数料率 (%)</label>
          <input type="number" name="default_fee_percent" step="0.01" min="0" max="100"
                 value="<?= htmlspecialchars($get('default_fee_percent', '6.50')) ?>">
          <div class="form-hint">加盟店登録時のデフォルト手数料率</div>
        </div>
        <div class="form-group">
          <label>レートマークアップ (%)</label>
          <input type="number" name="rate_markup_percent" step="0.1" min="0" max="20"
                 value="<?= htmlspecialchars($get('rate_markup_percent', '1.0')) ?>">
          <div class="form-hint">顧客提示レートに加算するマークアップ</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>対応通貨（カンマ区切り）</label>
          <input type="text" name="supported_currencies"
                 value="<?= htmlspecialchars($get('supported_currencies', 'BTC,ETH,XRP')) ?>"
                 placeholder="BTC,ETH,XRP">
          <div class="form-hint">BTC, ETH, XRP（日本の資金決済法によりUSDTは除外）</div>
        </div>
        <div class="form-group">
          <label>管理画面タイムゾーン</label>
          <select name="timezone">
            <?php $tz = $get('timezone', 'Asia/Tokyo'); ?>
            <option value="Asia/Tokyo" <?= $tz==='Asia/Tokyo'?'selected':'' ?>>Asia/Tokyo (JST)</option>
            <option value="UTC" <?= $tz==='UTC'?'selected':'' ?>>UTC</option>
          </select>
        </div>
      </div>

      <div class="settings-save-row">
        <button type="submit" class="btn btn-primary"><?= $svgSave ?> 設定を保存する</button>
      </div>
    </div>
  </div>

  <!-- ── 決済設定 ────────────────────────────────────── -->
  <div class="tab-pane card" data-tabpane-group="stab" data-pane="payment"
       style="border-radius:0 var(--radius) var(--radius) var(--radius);margin-top:0">
    <div class="card-body">
      <div class="settings-section-header">
        <div class="settings-section-icon"><?= $svgClock ?></div>
        <div>
          <div class="settings-section-title">決済設定</div>
          <div class="settings-section-sub">QRコード・タイムアウト・金額制限</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>QR有効期限（分）</label>
          <input type="number" name="payment_timeout_minutes" step="1" min="1" max="60"
                 value="<?= htmlspecialchars($get('payment_timeout_minutes', '10')) ?>">
          <div class="form-hint">QRコードの有効期限（標準: 10分）</div>
        </div>
        <div class="form-group">
          <label>最小決済金額（JPY）</label>
          <input type="number" name="min_payment_jpy" step="1" min="0"
                 value="<?= htmlspecialchars($get('min_payment_jpy', '100')) ?>">
          <div class="form-hint">この金額未満の決済は拒否されます</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>BTC 必要確認数</label>
          <input type="number" name="btc_confirmations" step="1" min="1" max="6"
                 value="<?= htmlspecialchars($get('btc_confirmations', '1')) ?>">
          <div class="form-hint">1確認で即決済完了（非同期）</div>
        </div>
        <div class="form-group">
          <label>ETH 必要確認数</label>
          <input type="number" name="eth_confirmations" step="1" min="1" max="12"
                 value="<?= htmlspecialchars($get('eth_confirmations', '1')) ?>">
          <div class="form-hint">1確認で即決済完了</div>
        </div>
      </div>

      <div class="alert-box alert-warning">
        <div class="alert-box-icon"><?= $svgLock ?></div>
        <div>
          <strong>ノンカストディ設計について</strong><br>
          本システムは加盟店ウォレットの受取アドレスのみを管理します。
          秘密鍵・送金機能は一切実装していません。
        </div>
      </div>

      <div class="settings-save-row">
        <button type="submit" class="btn btn-primary"><?= $svgSave ?> 設定を保存する</button>
      </div>
    </div>
  </div>

  <!-- ── 通知設定 ────────────────────────────────────── -->
  <div class="tab-pane card" data-tabpane-group="stab" data-pane="notify"
       style="border-radius:0 var(--radius) var(--radius) var(--radius);margin-top:0">
    <div class="card-body">
      <div class="settings-section-header">
        <div class="settings-section-icon"><?= $svgAlert ?></div>
        <div>
          <div class="settings-section-title">通知設定</div>
          <div class="settings-section-sub">メールアラート・レポート配信</div>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:24px">
        <label>通知メールアドレス</label>
        <input type="email" name="notify_email"
               value="<?= htmlspecialchars($get('notify_email', '')) ?>"
               placeholder="admin@example.com">
        <div class="form-hint">アラートや日次レポートの送信先</div>
      </div>

      <div class="settings-check-list">
        <?php $checks = [
          'notify_on_payment'    => ['label' => '決済完了時に通知',           'sub' => '確認済み決済ごとにメールを送信'],
          'notify_on_fail'       => ['label' => '決済失敗・タイムアウト時に通知', 'sub' => 'QR期限切れや未入金を通知'],
          'notify_on_rate_spike' => ['label' => 'レート急変時に通知',          'sub' => '前回比±5%以上の変動を通知'],
          'notify_daily_report'  => ['label' => '日次レポートをメール送信',    'sub' => '毎日AM 9:00に前日分のサマリーを送信'],
          'notify_new_merchant'  => ['label' => '加盟店新規申込時に通知',     'sub' => '新規申請があるたびに通知'],
        ]; ?>
        <?php foreach ($checks as $key => $info): ?>
        <label class="settings-check-row">
          <input type="checkbox" name="<?= $key ?>" value="1"
                 <?= $get($key) ? 'checked' : '' ?>>
          <div class="settings-check-dot">
            <?= $svgCheck ?>
          </div>
          <div>
            <div class="settings-check-label"><?= htmlspecialchars($info['label']) ?></div>
            <div class="settings-check-sub"><?= htmlspecialchars($info['sub']) ?></div>
          </div>
        </label>
        <?php endforeach; ?>
      </div>

      <div class="settings-save-row">
        <button type="submit" class="btn btn-primary"><?= $svgSave ?> 設定を保存する</button>
      </div>
    </div>
  </div>

  <!-- ── API設定 ────────────────────────────────────── -->
  <div class="tab-pane card" data-tabpane-group="stab" data-pane="api"
       style="border-radius:0 var(--radius) var(--radius) var(--radius);margin-top:0">
    <div class="card-body">
      <div class="settings-section-header">
        <div class="settings-section-icon"><?= $svgLock ?></div>
        <div>
          <div class="settings-section-title">API設定</div>
          <div class="settings-section-sub">外部サービス接続キー</div>
        </div>
      </div>

      <div class="form-group">
        <label>CoinGecko APIキー（オプション）</label>
        <div class="input-with-eye">
          <input type="password" name="coingecko_api_key" id="inp-cgk"
                 value="<?= htmlspecialchars($get('coingecko_api_key', '')) ?>"
                 placeholder="有料プランのAPIキー（無料プランは不要）"
                 autocomplete="new-password">
          <button type="button" class="eye-btn" onclick="togglePw('inp-cgk',this)">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div class="form-hint">
          無料プランの場合は空欄で構いません。有料プランを利用するとレート取得の制限が緩和されます。
        </div>
      </div>

      <div class="form-group" style="margin-top:16px">
        <label>Etherscan APIキー（ETH・USDT ERC-20監視）</label>
        <div class="input-with-eye">
          <input type="password" name="etherscan_api_key" id="inp-eth"
                 value="<?= htmlspecialchars($get('etherscan_api_key', '')) ?>"
                 placeholder="etherscan.io で取得したAPIキー"
                 autocomplete="new-password">
          <button type="button" class="eye-btn" onclick="togglePw('inp-eth',this)">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div class="form-hint">
          未設定の場合は "YourApiKeyToken" (制限あり) を使用します。本番環境では必ず設定してください。
        </div>
      </div>

      <div class="alert-box alert-warning" style="margin-top:16px">
        <div class="alert-box-icon"><?= $svgLock ?></div>
        <div>
          <strong>APIキー管理に関する注意</strong><br>
          APIキーはデータベースに保存されます。
          本番環境では環境変数での管理（<code>.env</code> ファイル）を推奨します。
          秘密鍵は絶対に本システムに入力しないでください。
        </div>
      </div>

      <div class="settings-save-row">
        <button type="submit" class="btn btn-primary"><?= $svgSave ?> 設定を保存する</button>
      </div>
    </div>
  </div>
</form><!-- end settings-form -->

<!-- ── APKアップロード（別フォーム） ──────────────────── -->
<div class="tab-pane card" data-tabpane-group="stab" data-pane="apk"
     style="border-radius:0 var(--radius) var(--radius) var(--radius);margin-top:0">
  <div class="card-body">
    <div class="settings-section-header">
      <div class="settings-section-icon"><?= $svgPhone ?></div>
      <div>
        <div class="settings-section-title">APKアップロード</div>
        <div class="settings-section-sub">MinaPay Crypto POS アプリの配信管理</div>
      </div>
    </div>

    <!-- Upload zone -->
    <form id="apk-upload-form" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">

      <div class="upload-zone" id="apk-drop-zone">
        <div class="upload-zone-icon"><?= $svgUpload ?></div>
        <div class="upload-zone-title">APKファイルをドロップ</div>
        <div class="upload-zone-sub">またはクリックしてファイルを選択</div>
        <div class="upload-zone-hint">.apk ファイルのみ対応 · 最大 100MB</div>
        <input type="file" name="apk_file" id="apk-file-input" accept=".apk" hidden>
        <button type="button" class="btn btn-outline btn-sm" style="margin-top:16px"
                onclick="document.getElementById('apk-file-input').click()">
          ファイルを選択
        </button>
      </div>

      <div id="apk-preview" hidden style="
        background:var(--bg-secondary);border:1px solid var(--border);
        border-radius:var(--radius);padding:16px;margin-top:12px;
        display:flex;align-items:center;gap:14px">
        <div style="font-size:28px"><?= $svgPhone ?></div>
        <div style="flex:1;min-width:0">
          <div id="apk-fname" style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></div>
          <div id="apk-fsize" style="font-size:12px;color:var(--text-muted)"></div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="clearApk()">変更</button>
      </div>

      <div class="form-row" style="margin-top:16px">
        <div class="form-group">
          <label>バージョン名 <span class="req">*</span></label>
          <input type="text" name="apk_version" id="apk-version"
                 placeholder="例: 1.2.3" required>
        </div>
        <div class="form-group">
          <label>リリースノート</label>
          <input type="text" name="apk_note" placeholder="例: バグ修正・UI改善">
        </div>
      </div>

      <div id="apk-progress" hidden style="margin-top:12px">
        <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden">
          <div id="apk-progress-bar" style="height:100%;background:var(--primary);width:0%;transition:width .2s"></div>
        </div>
        <div id="apk-progress-label" style="font-size:12px;color:var(--text-muted);margin-top:4px">アップロード中…</div>
      </div>

      <div style="display:flex;justify-content:flex-end;margin-top:16px">
        <button type="submit" class="btn btn-primary" id="apk-submit-btn" disabled>
          <?= $svgUpload ?> アップロード
        </button>
      </div>
    </form>

    <!-- APK History -->
    <div style="margin-top:32px">
      <h3 style="font-size:14px;font-weight:600;color:var(--text-secondary);
                 text-transform:uppercase;letter-spacing:.06em;margin-bottom:12px">
        配信履歴
      </h3>
      <?php if (empty($apkHistory)): ?>
        <div style="text-align:center;padding:32px;color:var(--text-muted)">
          まだAPKがアップロードされていません
        </div>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:8px">
        <?php foreach ($apkHistory as $apk): ?>
          <div class="apk-history-item">
            <div class="apk-history-icon"><?= $svgPhone ?></div>
            <div class="apk-history-info">
              <div class="apk-history-name"><?= htmlspecialchars($apk['filename']) ?></div>
              <div class="apk-history-meta">
                <span class="badge badge-active" style="font-size:10px">v<?= htmlspecialchars($apk['version']) ?></span>
                <span><?= date('Y/m/d H:i', strtotime($apk['uploaded_at'])) ?></span>
                <span><?= round($apk['file_size'] / 1024 / 1024, 1) ?> MB</span>
                <?php if (!empty($apk['note'])): ?>
                <span style="color:var(--text-muted)"><?= htmlspecialchars($apk['note']) ?></span>
                <?php endif; ?>
              </div>
            </div>
            <a href="<?= htmlspecialchars($apk['download_url']) ?>"
               class="btn btn-sm btn-outline" download>
              <?= $svgDl ?> DL
            </a>
          </div>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<style>
/* Settings-specific extras */
.settings-section-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 24px;
  padding-bottom: 16px;
  border-bottom: 1px solid var(--border);
}
.settings-section-icon {
  width: 40px; height: 40px;
  border-radius: var(--radius);
  background: var(--bg-secondary);
  display: flex; align-items: center; justify-content: center;
  color: var(--primary);
  flex-shrink: 0;
}
.settings-section-icon svg { width: 20px; height: 20px; }
.settings-section-title { font-weight: 700; font-size: 15px; }
.settings-section-sub   { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
.settings-save-row {
  display: flex;
  justify-content: flex-end;
  margin-top: 24px;
  padding-top: 16px;
  border-top: 1px solid var(--border);
}
.settings-save-row .btn { display: flex; align-items: center; gap: 6px; }
.settings-save-row .btn svg { width: 15px; height: 15px; }

/* Alert box */
.alert-box {
  display: flex;
  gap: 12px;
  padding: 14px 16px;
  border-radius: var(--radius);
  font-size: 13px;
  line-height: 1.6;
}
.alert-box.alert-warning {
  background: rgba(245,158,11,.08);
  border: 1px solid rgba(245,158,11,.3);
  color: var(--text-secondary);
}
.alert-box-icon {
  flex-shrink: 0;
  margin-top: 2px;
  color: var(--orange);
}
.alert-box-icon svg { width: 18px; height: 18px; }

/* Check list */
.settings-check-list {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.settings-check-row {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 12px 14px;
  border-radius: var(--radius);
  cursor: pointer;
  transition: background .15s;
}
.settings-check-row:hover { background: var(--bg-secondary); }
.settings-check-row input[type=checkbox] { display: none; }
.settings-check-dot {
  width: 20px; height: 20px;
  border-radius: 6px;
  border: 2px solid var(--border);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
  transition: all .15s;
}
.settings-check-dot svg { width: 12px; height: 12px; color: white; opacity: 0; }
.settings-check-row input:checked ~ .settings-check-dot {
  background: var(--primary);
  border-color: var(--primary);
}
.settings-check-row input:checked ~ .settings-check-dot svg { opacity: 1; }
.settings-check-label { font-size: 14px; font-weight: 500; }
.settings-check-sub   { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

/* Password eye toggle */
.input-with-eye { position: relative; }
.input-with-eye input { padding-right: 42px; }
.eye-btn {
  position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
  background: none; border: none; cursor: pointer;
  color: var(--text-muted); padding: 2px;
  display: flex; align-items: center;
}
.eye-btn:hover { color: var(--text-primary); }
.eye-btn svg { width: 16px; height: 16px; }

/* Upload zone */
.upload-zone {
  border: 2px dashed var(--border);
  border-radius: var(--radius-lg);
  padding: 48px 24px;
  text-align: center;
  cursor: pointer;
  transition: all .2s;
  background: var(--bg-secondary);
}
.upload-zone:hover, .upload-zone.drag-over {
  border-color: var(--primary);
  background: rgba(192,57,43,.04);
}
.upload-zone-icon {
  width: 56px; height: 56px; margin: 0 auto 16px;
  border-radius: 50%;
  background: var(--bg);
  border: 1px solid var(--border);
  display: flex; align-items: center; justify-content: center;
  color: var(--text-muted);
}
.upload-zone-icon svg { width: 24px; height: 24px; }
.upload-zone-title { font-size: 16px; font-weight: 600; margin-bottom: 6px; }
.upload-zone-sub  { color: var(--text-secondary); margin-bottom: 4px; }
.upload-zone-hint { font-size: 12px; color: var(--text-muted); }

/* APK history item */
.apk-history-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  background: var(--bg-secondary);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  transition: background .15s;
}
.apk-history-item:hover { background: var(--bg); }
.apk-history-icon {
  width: 36px; height: 36px;
  border-radius: 10px;
  background: rgba(192,57,43,.1);
  color: var(--primary);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.apk-history-icon svg { width: 18px; height: 18px; }
.apk-history-info { flex: 1; min-width: 0; }
.apk-history-name {
  font-size: 13px; font-weight: 600;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.apk-history-meta {
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
  font-size: 11px; color: var(--text-muted); margin-top: 4px;
}
</style>

<script>
// Password toggle
function togglePw(id, btn) {
  const inp = document.getElementById(id);
  inp.type = inp.type === 'password' ? 'text' : 'password';
}

// APK drop zone
const dropZone = document.getElementById('apk-drop-zone');
const fileInput = document.getElementById('apk-file-input');
const submitBtn = document.getElementById('apk-submit-btn');
const preview   = document.getElementById('apk-preview');

function formatBytes(b) {
  if (b >= 1048576) return (b/1048576).toFixed(1) + ' MB';
  if (b >= 1024)    return (b/1024).toFixed(0) + ' KB';
  return b + ' B';
}

function showApkPreview(file) {
  if (!file || !file.name.endsWith('.apk')) {
    showToast('.apk ファイルを選択してください', 'error');
    return;
  }
  document.getElementById('apk-fname').textContent = file.name;
  document.getElementById('apk-fsize').textContent = formatBytes(file.size);
  preview.hidden = false;
  dropZone.style.display = 'none';
  submitBtn.disabled = false;
  // Auto-fill version from filename like "app-debug-1.2.3.apk"
  const m = file.name.match(/(\d+\.\d+[\.\d]*)/);
  if (m) document.getElementById('apk-version').value = m[1];
}

function clearApk() {
  fileInput.value = '';
  preview.hidden = true;
  dropZone.style.display = '';
  submitBtn.disabled = true;
}

fileInput.addEventListener('change', () => {
  if (fileInput.files[0]) showApkPreview(fileInput.files[0]);
});

dropZone.addEventListener('dragover', e => {
  e.preventDefault(); dropZone.classList.add('drag-over');
});
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
dropZone.addEventListener('drop', e => {
  e.preventDefault(); dropZone.classList.remove('drag-over');
  const file = e.dataTransfer.files[0];
  if (file) { showApkPreview(file); }
});
dropZone.addEventListener('click', () => fileInput.click());

// APK upload
document.getElementById('apk-upload-form').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = document.getElementById('apk-submit-btn');
  const prog = document.getElementById('apk-progress');
  const bar  = document.getElementById('apk-progress-bar');
  const lbl  = document.getElementById('apk-progress-label');
  if (!fileInput.files[0]) { showToast('ファイルを選択してください', 'error'); return; }

  btn.disabled = true;
  prog.hidden = false;

  const xhr  = new XMLHttpRequest();
  const form = new FormData(e.target);
  form.append('action', 'apk_upload');

  xhr.upload.addEventListener('progress', ev => {
    if (ev.lengthComputable) {
      const pct = Math.round(ev.loaded / ev.total * 100);
      bar.style.width = pct + '%';
      lbl.textContent = `アップロード中… ${pct}%`;
    }
  });
  xhr.addEventListener('load', () => {
    try {
      const json = JSON.parse(xhr.responseText);
      if (json.success) {
        showToast('APKをアップロードしました', 'success');
        setTimeout(() => location.reload(), 1200);
      } else {
        showToast(json.message || 'エラーが発生しました', 'error');
        btn.disabled = false; prog.hidden = true;
      }
    } catch { showToast('通信エラーが発生しました', 'error'); btn.disabled = false; prog.hidden = true; }
  });
  xhr.open('POST', 'index.php?page=apk-upload');
  xhr.send(form);
});
</script>
