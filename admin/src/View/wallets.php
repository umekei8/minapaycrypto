<?php
declare(strict_types=1);
// $operatorWallets — ['BTC'=>['merchant_address'=>'…','operator_address'=>'…','network'=>'…'], …]
// $wallets         — all merchant wallets with merchant name
// $merchants       — merchant list for filter

$isSuperAdmin = Auth::isSuperAdmin();

$svgWallet  = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/><circle cx="17" cy="12" r="1" fill="currentColor"/></svg>';
$svgSave    = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>';
$svgSearch  = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
$svgCopy    = '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
$svgLock    = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';

$currencyMeta = [
    'BTC'  => ['name'=>'Bitcoin',  'color'=>'#f7931a', 'bg'=>'#fff8f0'],
    'ETH'  => ['name'=>'Ethereum', 'color'=>'#627eea', 'bg'=>'#f0f2ff'],
    'XRP'  => ['name'=>'XRP',      'color'=>'#346aa9', 'bg'=>'#f0f5ff'],
    'SOL'  => ['name'=>'Solana',   'color'=>'#9945ff', 'bg'=>'#f8f0ff'],
    'JPYC' => ['name'=>'JPYC',     'color'=>'#e63946', 'bg'=>'#fff0f1'],
];
?>

<style>
.wallet-currency-card {
  border: 1px solid var(--border); border-radius: 12px;
  overflow: hidden; margin-bottom: 16px;
}
.wallet-currency-header {
  display: flex; align-items: center; gap: 12px;
  padding: 14px 20px;
}
.currency-dot {
  width: 36px; height: 36px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-weight: 800; font-size: 13px; color: #fff;
}
.currency-title { font-weight: 700; font-size: 15px; }
.currency-network { font-size: 12px; color: var(--text-secondary); }
.wallet-currency-body { padding: 16px 20px; background: var(--bg); display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

.wallet-addr-label {
  font-size: 11px; font-weight: 600; text-transform: uppercase;
  letter-spacing: .06em; color: var(--text-secondary); margin-bottom: 4px;
}
.wallet-addr-wrap { position: relative; display: flex; }
.wallet-addr-input {
  flex: 1; font-family: monospace; font-size: 12px;
  padding: 10px 36px 10px 12px; border: 1px solid var(--border);
  border-radius: 8px; background: var(--bg-secondary); color: var(--text-primary);
  outline: none; transition: border-color .15s;
}
.wallet-addr-input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(192,57,43,.1); }
.wallet-addr-input[readonly] { background: var(--bg-secondary); color: var(--text-secondary); }
.copy-btn {
  position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
  background: none; border: none; cursor: pointer; color: var(--text-secondary);
  padding: 4px; border-radius: 4px; transition: color .15s;
}
.copy-btn:hover { color: var(--primary); }

.merchant-wallet-row td { vertical-align: middle; }
.addr-mono { font-family: monospace; font-size: 12px; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

@media(max-width:680px) {
  .wallet-currency-body { grid-template-columns: 1fr; }
}
</style>

<!-- Page tabs -->
<div class="filter-bar" style="margin-bottom:20px">
  <button class="tab-btn active" data-tab-group="walletPage" data-tab="operator" onclick="switchTab('walletPage','operator')">
    <?= $svgWallet ?> オペレーターウォレット設定
  </button>
  <button class="tab-btn" data-tab-group="walletPage" data-tab="merchants" onclick="switchTab('walletPage','merchants')">
    加盟店ウォレット一覧
  </button>
</div>

<!-- ═══════════════════════════════ TAB: Operator Wallets ═══════════════════════════ -->
<div data-tabpane-group="walletPage" data-pane="operator" class="active">

  <div style="margin-bottom:16px">
    <div style="font-size:13px;color:var(--text-secondary);margin-bottom:4px">
      <strong>オペレーター（本社）ウォレット</strong> — 決済精算時に使用する運営側の受取アドレスです。
      加盟店の受取アドレスとは別に管理します。秘密鍵はここには保存しません。
    </div>
  </div>

  <?php if ($isSuperAdmin): ?>
  <form id="walletOpForm" onsubmit="saveOperatorWallets(event)">

    <?php foreach ($currencyMeta as $cur => $meta): ?>
    <?php $ow = $operatorWallets[$cur] ?? ['merchant_address'=>'','operator_address'=>'','network'=>'']; ?>
    <div class="wallet-currency-card">
      <div class="wallet-currency-header" style="background:<?= $meta['bg'] ?>">
        <div class="currency-dot" style="background:<?= $meta['color'] ?>"><?= $cur ?></div>
        <div>
          <div class="currency-title" style="color:<?= $meta['color'] ?>"><?= $meta['name'] ?> (<?= $cur ?>)</div>
          <div class="currency-network"><?= htmlspecialchars($ow['network']) ?></div>
        </div>
        <div style="margin-left:auto">
          <input type="text" name="wallet_<?= $cur ?>_network"
                 value="<?= htmlspecialchars($ow['network']) ?>"
                 class="form-control" style="font-size:12px;padding:6px 10px;width:200px"
                 placeholder="ネットワーク (例: mainnet)">
        </div>
      </div>
      <div class="wallet-currency-body">
        <div>
          <div class="wallet-addr-label">加盟店 受取アドレス</div>
          <div style="font-size:11px;color:var(--text-secondary);margin-bottom:6px">加盟店が設定しない場合のデフォルトアドレス</div>
          <div class="wallet-addr-wrap">
            <input type="text" name="wallet_<?= $cur ?>_merchant"
                   class="wallet-addr-input"
                   value="<?= htmlspecialchars($ow['merchant_address']) ?>"
                   placeholder="<?= $cur ?> 受取アドレスを入力"
                   id="merchant_<?= $cur ?>">
            <button type="button" class="copy-btn" onclick="copyAddr('merchant_<?= $cur ?>')" title="コピー"><?= $svgCopy ?></button>
          </div>
        </div>
        <div>
          <div class="wallet-addr-label">オペレーター 受取アドレス</div>
          <div style="font-size:11px;color:var(--text-secondary);margin-bottom:6px">手数料精算先（オペレーター側）</div>
          <div class="wallet-addr-wrap">
            <input type="text" name="wallet_<?= $cur ?>_operator"
                   class="wallet-addr-input"
                   value="<?= htmlspecialchars($ow['operator_address']) ?>"
                   placeholder="<?= $cur ?> オペレーターアドレスを入力"
                   id="operator_<?= $cur ?>">
            <button type="button" class="copy-btn" onclick="copyAddr('operator_<?= $cur ?>')" title="コピー"><?= $svgCopy ?></button>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>

    <div style="display:flex;align-items:center;gap:12px;margin-top:4px">
      <button type="submit" class="btn btn-primary" id="walletSaveBtn">
        <?= $svgSave ?> ウォレットアドレスを保存
      </button>
      <span style="font-size:12px;color:var(--text-secondary)">
        <?= $svgLock ?> アドレスはDBに保存されます。秘密鍵は入力しないでください。
      </span>
    </div>

  </form>

  <?php else: ?>
  <!-- Read-only view for non-super -->
  <div class="alert-box alert-warning" style="margin-bottom:16px">
    <?= $svgLock ?>
    <div>ウォレットアドレスの変更はスーパー管理者のみ可能です。</div>
  </div>
  <?php foreach ($currencyMeta as $cur => $meta): ?>
  <?php $ow = $operatorWallets[$cur] ?? ['merchant_address'=>'','operator_address'=>'','network'=>'']; ?>
  <div class="wallet-currency-card">
    <div class="wallet-currency-header" style="background:<?= $meta['bg'] ?>">
      <div class="currency-dot" style="background:<?= $meta['color'] ?>"><?= $cur ?></div>
      <div>
        <div class="currency-title" style="color:<?= $meta['color'] ?>"><?= $meta['name'] ?></div>
        <div class="currency-network"><?= htmlspecialchars($ow['network']) ?></div>
      </div>
    </div>
    <div class="wallet-currency-body">
      <div>
        <div class="wallet-addr-label">加盟店 デフォルト受取アドレス</div>
        <div class="wallet-addr-wrap">
          <input type="text" readonly class="wallet-addr-input"
                 value="<?= htmlspecialchars($ow['merchant_address'] ?: '未設定') ?>"
                 id="roMerchant_<?= $cur ?>">
          <?php if ($ow['merchant_address']): ?>
          <button type="button" class="copy-btn" onclick="copyAddr('roMerchant_<?= $cur ?>')"><?= $svgCopy ?></button>
          <?php endif; ?>
        </div>
      </div>
      <div>
        <div class="wallet-addr-label">オペレーター 受取アドレス</div>
        <div class="wallet-addr-wrap">
          <input type="text" readonly class="wallet-addr-input"
                 value="<?= htmlspecialchars($ow['operator_address'] ?: '未設定') ?>"
                 id="roOperator_<?= $cur ?>">
          <?php if ($ow['operator_address']): ?>
          <button type="button" class="copy-btn" onclick="copyAddr('roOperator_<?= $cur ?>')"><?= $svgCopy ?></button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>

</div>

<!-- ═══════════════════════════════ TAB: Merchant Wallets ════════════════════════════ -->
<div data-tabpane-group="walletPage" data-pane="merchants" style="display:none">

  <div class="action-bar" style="margin-bottom:16px">
    <div class="filter-bar">
      <div class="filter-search">
        <?= $svgSearch ?>
        <input type="text" id="walletSearch" placeholder="アドレス・加盟店名で検索…"
               oninput="filterWallets()" style="border:none;outline:none;background:transparent;width:260px;font-size:14px">
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body" style="padding:0">
      <table class="data-table" id="walletTable">
        <thead>
          <tr>
            <th>通貨</th>
            <th>加盟店</th>
            <th>ウォレットアドレス</th>
            <th>ラベル</th>
            <th>設定者</th>
            <th>ステータス</th>
            <th>登録日</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($wallets): ?>
          <?php foreach ($wallets as $w): ?>
          <?php $cm = $currencyMeta[$w['currency']] ?? ['color'=>'#999','bg'=>'#eee']; ?>
          <tr class="wallet-merchant-row">
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:28px;height:28px;border-radius:50%;background:<?= $cm['color'] ?>;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:11px">
                  <?= htmlspecialchars($w['currency']) ?>
                </div>
                <span style="font-weight:600;font-size:13px"><?= htmlspecialchars($w['currency']) ?></span>
              </div>
            </td>
            <td style="font-size:13px"><?= htmlspecialchars($w['merchant_name'] ?? '—') ?></td>
            <td>
              <div class="wallet-addr-wrap" style="max-width:280px">
                <input type="text" readonly class="wallet-addr-input addr-mono"
                       value="<?= htmlspecialchars($w['address']) ?>"
                       id="wa_<?= $w['id'] ?>">
                <button type="button" class="copy-btn" onclick="copyAddr('wa_<?= $w['id'] ?>')"><?= $svgCopy ?></button>
              </div>
            </td>
            <td style="font-size:13px"><?= htmlspecialchars($w['label'] ?? '—') ?></td>
            <td style="font-size:12px"><?= $w['set_by'] === 'admin' ? '<span class="role-badge role-admin">管理者</span>' : '<span class="role-badge role-viewer">加盟店</span>' ?></td>
            <td><?= $w['status'] === 'active' ? '<span class="status-badge status-active">有効</span>' : '<span class="status-badge status-suspended">無効</span>' ?></td>
            <td style="font-size:12px;color:var(--text-secondary)"><?= date('Y/m/d', strtotime($w['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php else: ?>
          <tr><td colspan="7" style="text-align:center;padding:32px;color:var(--text-secondary)">登録されたウォレットアドレスがありません。</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
async function saveOperatorWallets(e) {
  e.preventDefault();
  const btn  = document.getElementById('walletSaveBtn');
  btn.disabled = true; btn.textContent = '保存中...';

  const data = new FormData(document.getElementById('walletOpForm'));
  const res  = await fetch('index.php?page=wallet-save-operator', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams([...data.entries(), ['_csrf', CSRF]]),
  });
  const json = await res.json();
  btn.disabled = false;
  btn.innerHTML = '<?= addslashes($svgSave) ?> ウォレットアドレスを保存';

  showToast(json.message, json.success ? 'success' : 'error');
}

function copyAddr(id) {
  const inp = document.getElementById(id);
  if (!inp || !inp.value || inp.value === '未設定') return;
  navigator.clipboard.writeText(inp.value).then(() => {
    showToast('アドレスをコピーしました', 'success');
  }).catch(() => {
    inp.select();
    document.execCommand('copy');
  });
}

function filterWallets() {
  const q = document.getElementById('walletSearch').value.toLowerCase();
  document.querySelectorAll('.wallet-merchant-row').forEach(row => {
    row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}
</script>
