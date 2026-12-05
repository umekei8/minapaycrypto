<?php
$statusLabels = [
    'active'   => ['label' => 'オンライン', 'class' => 'status-active'],
    'offline'  => ['label' => 'オフライン', 'class' => 'status-offline'],
    'disabled' => ['label' => '無効',       'class' => 'status-disabled'],
];
?>

<style>
.device-card { border:1px solid #dee2e6; border-radius:12px; padding:20px; margin-bottom:16px; }
.device-header { display:flex; justify-content:space-between; align-items:flex-start;
                 margin-bottom:16px; }
.device-name { font-weight:700; font-size:16px; }
.device-code { font-family:monospace; font-size:12px; color:#6c757d; margin-top:2px; }
.status-dot { width:10px; height:10px; border-radius:50%; display:inline-block; margin-right:6px; }
.status-active   .status-dot { background:#27ae60; box-shadow:0 0 0 3px rgba(39,174,96,.2); }
.status-offline  .status-dot { background:#adb5bd; }
.status-disabled .status-dot { background:#e74c3c; }
.stat-row { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:16px; }
@media(max-width:600px){ .stat-row { grid-template-columns:1fr 1fr; } }
.stat-box { background:#f8f9fa; border-radius:8px; padding:12px; text-align:center; }
.stat-val { font-size:20px; font-weight:700; }
.stat-lbl { font-size:11px; color:#6c757d; margin-top:2px; }
.token-box { background:#1e1e2e; color:#cdd6f4; border-radius:8px; padding:12px 14px;
             font-size:12px; font-family:monospace; display:flex;
             justify-content:space-between; align-items:center; word-break:break-all;
             flex-wrap:wrap; gap:8px; }
.form-inline { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.form-inline input { padding:6px 10px; border:1px solid #dee2e6; border-radius:6px;
                     font-size:13px; background:var(--card-bg,#fff); color:var(--fg,#212529); }
.last-seen { font-size:12px; color:#6c757d; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:20px;">
  <a href="/merchant/index.php?page=dashboard">ダッシュボード</a>
  <span style="margin:0 6px;color:#adb5bd;">›</span>
  <span>端末管理</span>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
  <h2 style="margin:0;font-size:20px;">📱 端末管理</h2>
  <span style="font-size:13px;color:#6c757d;">端末の追加・削除は管理者までお問い合わせください</span>
</div>

<?php if (empty($devices)): ?>
<div class="card" style="text-align:center;padding:48px 24px;color:#adb5bd;">
  <div style="font-size:40px;margin-bottom:12px;">📱</div>
  <div style="font-size:15px;margin-bottom:8px;">登録済みの端末がありません</div>
  <div style="font-size:13px;">端末の登録は管理者にお問い合わせください</div>
</div>
<?php else: ?>

<?php foreach ($devices as $dev): ?>
<?php
$st      = $statusLabels[$dev['status']] ?? ['label' => $dev['status'], 'class' => 'status-offline'];
$masked  = substr($dev['api_token'], 0, 8) . '••••••••••••••••••••' . substr($dev['api_token'], -4);
$lastSeen = $dev['last_seen_at']
  ? date('Y/m/d H:i', strtotime($dev['last_seen_at']))
  : '—';
?>
<div class="device-card" id="dev-<?= $dev['id'] ?>">
  <div class="device-header">
    <div>
      <div class="device-name"><?= htmlspecialchars($dev['name']) ?></div>
      <div class="device-code"><?= htmlspecialchars($dev['device_code']) ?>
        <?php if ($dev['model']): ?>
         ｜ <?= htmlspecialchars($dev['model']) ?>
        <?php endif; ?>
      </div>
      <?php if ($dev['location']): ?>
      <div style="font-size:12px;color:#6c757d;margin-top:2px;">📍 <?= htmlspecialchars($dev['location']) ?></div>
      <?php endif; ?>
    </div>
    <div>
      <div class="<?= $st['class'] ?>" style="display:flex;align-items:center;font-size:13px;">
        <span class="status-dot"></span><?= $st['label'] ?>
      </div>
      <div class="last-seen" style="text-align:right;margin-top:4px;">最終接続: <?= $lastSeen ?></div>
    </div>
  </div>

  <!-- Today stats -->
  <div class="stat-row">
    <div class="stat-box">
      <div class="stat-val"><?= (int)($dev['today_count'] ?? 0) ?></div>
      <div class="stat-lbl">本日の決済件数</div>
    </div>
    <div class="stat-box">
      <div class="stat-val">¥<?= number_format((int)($dev['today_amount'] ?? 0)) ?></div>
      <div class="stat-lbl">本日の決済額</div>
    </div>
    <div class="stat-box">
      <div class="stat-val" style="font-size:13px;font-family:monospace;"><?= htmlspecialchars($dev['terminal_id'] ?? '—') ?></div>
      <div class="stat-lbl">端末ID（自己申告）</div>
    </div>
  </div>

  <!-- API Token -->
  <div style="margin-bottom:16px;">
    <div style="font-size:12px;color:#6c757d;margin-bottom:6px;">🔑 APIトークン</div>
    <div class="token-box">
      <span id="token-display-<?= $dev['id'] ?>"><?= $masked ?></span>
      <div style="display:flex;gap:6px;flex-shrink:0;">
        <button onclick="toggleToken(<?= $dev['id'] ?>, '<?= htmlspecialchars($dev['api_token']) ?>')"
                id="token-toggle-<?= $dev['id'] ?>"
                style="background:#45475a;color:#cdd6f4;border:none;border-radius:4px;
                       padding:4px 10px;font-size:11px;cursor:pointer;">表示</button>
        <button onclick="copyToken('<?= htmlspecialchars($dev['api_token']) ?>')"
                style="background:#45475a;color:#cdd6f4;border:none;border-radius:4px;
                       padding:4px 10px;font-size:11px;cursor:pointer;">コピー</button>
      </div>
    </div>
    <div style="margin-top:8px;">
      <button onclick="regenToken(<?= $dev['id'] ?>)" class="btn btn-outline"
              style="font-size:12px;color:#e74c3c;">
        🔄 トークンを再発行
      </button>
      <span style="font-size:11px;color:#adb5bd;margin-left:8px;">
        再発行すると端末アプリの再設定が必要です
      </span>
    </div>
  </div>

  <!-- Edit name/location -->
  <div>
    <div style="font-size:12px;color:#6c757d;margin-bottom:6px;">✏️ 端末情報の編集</div>
    <div class="form-inline">
      <input type="text" id="name-<?= $dev['id'] ?>"
             value="<?= htmlspecialchars($dev['name']) ?>" placeholder="端末名" style="width:180px;">
      <input type="text" id="loc-<?= $dev['id'] ?>"
             value="<?= htmlspecialchars($dev['location'] ?? '') ?>" placeholder="設置場所（例: レジ1）"
             style="width:200px;">
      <button onclick="updateDevice(<?= $dev['id'] ?>)" class="btn btn-outline" style="font-size:12px;">
        💾 保存
      </button>
    </div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<script>
// ── Show/hide token ────────────────────────────────────────────────────
const tokenStates = {};
function toggleToken(id, fullToken) {
  const disp = document.getElementById('token-display-' + id);
  const btn  = document.getElementById('token-toggle-' + id);
  if (tokenStates[id]) {
    disp.textContent = fullToken.substring(0,8) + '••••••••••••••••••••' + fullToken.slice(-4);
    btn.textContent  = '表示';
    tokenStates[id]  = false;
  } else {
    disp.textContent = fullToken;
    btn.textContent  = '非表示';
    tokenStates[id]  = true;
  }
}

function copyToken(token) {
  navigator.clipboard.writeText(token).then(() => {
    showToast('APIトークンをコピーしました', '');
  }).catch(() => {
    prompt('APIトークンをコピーしてください:', token);
  });
}

// ── Regenerate token ───────────────────────────────────────────────────
async function regenToken(id) {
  if (!confirm('APIトークンを再発行しますか?\n端末アプリに新しいトークンを設定する必要があります。')) return;
  const r = await fetch('/merchant/index.php?page=device-regen', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'device_id=' + id,
  });
  const d = await r.json();
  if (d.ok) {
    const disp = document.getElementById('token-display-' + id);
    disp.textContent = d.api_token;
    tokenStates[id]  = true;
    document.getElementById('token-toggle-' + id).textContent = '非表示';
    showToast(d.message, '');
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}

// ── Update device name/location ────────────────────────────────────────
async function updateDevice(id) {
  const name = document.getElementById('name-' + id).value.trim();
  const loc  = document.getElementById('loc-' + id).value.trim();
  const r = await fetch('/merchant/index.php?page=device-update', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'device_id=' + id + '&name=' + encodeURIComponent(name)
        + '&location=' + encodeURIComponent(loc),
  });
  const d = await r.json();
  showToast(d.message || d.error, d.ok ? '' : 'error');
}

if (typeof showToast === 'undefined') {
  window.showToast = function(msg) { alert(msg); };
}
</script>
