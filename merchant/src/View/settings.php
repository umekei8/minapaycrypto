<?php
// Payment mode descriptions
$modes = [
    'speed'    => [
        'label' => 'スピードモード',
        'icon'  => '⚡',
        'desc'  => 'ブロックチェーン上でリレーされた時点で決済完了。最速ですが二重払いリスクがあります（BTC等）。少額向け推奨。',
        'color' => '#f39c12',
    ],
    'normal'   => [
        'label' => 'ノーマルモード',
        'icon'  => '✅',
        'desc'  => '1件の取引承認が完了してから決済完了とします。安全性とスピードのバランスが取れた標準モード。',
        'color' => '#27ae60',
    ],
    'security' => [
        'label' => 'セキュリティモード',
        'icon'  => '🛡️',
        'desc'  => '通貨ごとの不可逆承認数（BTC:6件、ETH:12件、XRP:1件、SOL:32slot）が揃って決済完了。高額取引向け。',
        'color' => '#2980b9',
    ],
];
$currentMode = $merchant['payment_mode'] ?? 'normal';
?>

<style>
.settings-grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; }
@media(max-width:900px){ .settings-grid { grid-template-columns:1fr; } }
.mode-card {
  border:2px solid #e9ecef;
  border-radius:12px;
  padding:20px;
  cursor:pointer;
  transition:all .2s;
  position:relative;
}
.mode-card:hover { border-color:#adb5bd; background:#fafafa; }
.mode-card.selected { border-color:var(--accent); background:#fff5f5; }
.mode-card input[type=radio]{ position:absolute;top:16px;right:16px; }
.mode-icon { font-size:28px; margin-bottom:8px; }
.mode-label { font-weight:700; font-size:16px; margin-bottom:4px; }
.mode-desc { font-size:13px; color:#6c757d; line-height:1.5; }
.mode-badge { display:inline-block; padding:2px 10px; border-radius:20px;
              font-size:11px; font-weight:600; color:#fff; margin-top:8px; }
.change-field { display:grid; grid-template-columns:140px 1fr; gap:8px;
                align-items:center; margin-bottom:14px; }
.change-field label { font-size:13px; color:#495057; font-weight:500; }
.pending-badge { display:inline-flex; align-items:center; gap:4px;
                 background:#fff3cd; color:#856404; padding:3px 10px;
                 border-radius:12px; font-size:12px; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:20px;">
  <a href="/merchant/index.php?page=dashboard">ダッシュボード</a>
  <span style="margin:0 6px;color:#adb5bd;">›</span>
  <span>設定</span>
</div>

<!-- Payment Mode -->
<div class="card" style="margin-bottom:24px;">
  <div class="card-header">
    <span class="card-title">⚡ 決済モード設定</span>
  </div>
  <div class="card-body">
    <p style="font-size:13px;color:#6c757d;margin-bottom:20px;">
      決済完了とみなすブロックチェーン承認のタイミングを選択してください。
      長時間未確認の場合は承認数が表示されお客様が確認できます。
    </p>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:20px;" id="modeCards">
      <?php foreach ($modes as $key => $m): ?>
      <label class="mode-card <?= $currentMode === $key ? 'selected' : '' ?>" id="card_<?= $key ?>">
        <input type="radio" name="payment_mode" value="<?= $key ?>"
               <?= $currentMode === $key ? 'checked' : '' ?>
               onchange="selectMode('<?= $key ?>')">
        <div class="mode-icon"><?= $m['icon'] ?></div>
        <div class="mode-label"><?= $m['label'] ?></div>
        <div class="mode-desc"><?= $m['desc'] ?></div>
        <span class="mode-badge" style="background:<?= $m['color'] ?>;"><?= $m['label'] ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
      <button onclick="saveMode()" class="btn btn-primary">💾 決済モードを保存</button>
      <span id="modeSaved" style="color:#27ae60;font-size:13px;display:none;">✅ 保存しました</span>
    </div>
    <div style="margin-top:16px;padding:12px;background:#fff3cd;border-radius:8px;font-size:13px;">
      ⚠️ <strong>注意：</strong>モード変更は次回の決済から適用されます。進行中の決済には影響しません。
    </div>
  </div>
</div>

<!-- Profile Change Request -->
<div class="card" style="margin-bottom:24px;">
  <div class="card-header">
    <span class="card-title">👤 加盟店情報の変更申請</span>
  </div>
  <div class="card-body">
    <p style="font-size:13px;color:#6c757d;margin-bottom:16px;">
      以下の情報変更は管理者の承認が必要です。申請後、承認されると反映されます。
      <strong>現在の決済は承認待ち中も引き続き使用できます。</strong>
    </p>

    <?php if (!empty($pendingChanges)): ?>
    <div style="margin-bottom:20px;padding:12px 16px;background:#e8f4fd;border-radius:8px;">
      <div style="font-weight:600;font-size:13px;margin-bottom:8px;">⏳ 承認待ちの変更申請</div>
      <?php foreach ($pendingChanges as $pc): ?>
      <div style="font-size:13px;padding:4px 0;border-bottom:1px solid #bee5fb;">
        <span class="pending-badge">⏳ 審査中</span>
        <strong><?= htmlspecialchars($pc['field_name']) ?></strong> →
        <?= htmlspecialchars($pc['new_value']) ?>
        <span style="color:#adb5bd;font-size:11px;"> (申請日: <?= date('Y/m/d', strtotime($pc['requested_at'])) ?>)</span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="change-field">
      <label>店舗名</label>
      <input type="text" class="form-input" name="store_name"
             value="<?= htmlspecialchars($merchant['store_name'] ?? '') ?>" id="f_store_name">
    </div>
    <div class="change-field">
      <label>電話番号</label>
      <input type="text" class="form-input" name="phone"
             value="<?= htmlspecialchars($merchant['phone'] ?? '') ?>" id="f_phone">
    </div>
    <div class="change-field">
      <label>郵便番号</label>
      <input type="text" class="form-input" name="postal_code"
             value="<?= htmlspecialchars($merchant['postal_code'] ?? '') ?>" id="f_postal_code">
    </div>
    <div class="change-field">
      <label>住所</label>
      <input type="text" class="form-input" name="address"
             value="<?= htmlspecialchars($merchant['address'] ?? '') ?>" id="f_address">
    </div>
    <div class="change-field">
      <label>Webサイト</label>
      <input type="url" class="form-input" name="website"
             value="<?= htmlspecialchars($merchant['website'] ?? '') ?>" id="f_website">
    </div>
    <div class="change-field">
      <label>担当者名</label>
      <input type="text" class="form-input" name="contact_name"
             value="<?= htmlspecialchars($merchant['contact_name'] ?? '') ?>" id="f_contact_name">
    </div>
    <div class="change-field">
      <label>担当者電話</label>
      <input type="text" class="form-input" name="contact_phone"
             value="<?= htmlspecialchars($merchant['contact_phone'] ?? '') ?>" id="f_contact_phone">
    </div>

    <div style="margin-top:20px;">
      <button onclick="submitChangeRequest()" class="btn btn-primary">📝 変更申請を送信</button>
      <span style="font-size:12px;color:#6c757d;margin-left:12px;">管理者が承認後に反映されます</span>
    </div>
  </div>
</div>

<script>
function selectMode(key) {
  document.querySelectorAll('.mode-card').forEach(el => el.classList.remove('selected'));
  document.getElementById('card_' + key).classList.add('selected');
}

async function saveMode() {
  const mode = document.querySelector('input[name=payment_mode]:checked')?.value;
  if (!mode) return;
  const r = await fetch('/merchant/index.php?page=settings-mode', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'payment_mode=' + encodeURIComponent(mode)
  });
  const d = await r.json();
  if (d.ok) {
    const el = document.getElementById('modeSaved');
    el.style.display = 'inline';
    setTimeout(() => { el.style.display = 'none'; }, 3000);
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}

async function submitChangeRequest() {
  const fields = ['store_name','phone','postal_code','address','website','contact_name','contact_phone'];
  const params = new URLSearchParams();
  fields.forEach(f => {
    const el = document.getElementById('f_' + f);
    if (el) params.set(f, el.value);
  });
  const r = await fetch('/merchant/index.php?page=settings-change-request', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: params.toString()
  });
  const d = await r.json();
  showToast(d.message || (d.ok ? '送信しました' : d.error), d.ok ? '' : 'error');
  if (d.ok) setTimeout(() => location.reload(), 1500);
}
</script>
