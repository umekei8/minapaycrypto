<?php declare(strict_types=1);
// Variables from SettingsController::smtpSettings()
// $smtp — array of current SMTP settings
?>

<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
    SMTP設定
  </div>
</div>

<div style="max-width:600px">
  <form id="smtpForm" onsubmit="saveSMTP(event)">
    <input type="hidden" name="_csrf" value="">

    <div class="card" style="padding:24px;margin-bottom:16px">
      <h3 style="font-size:14px;font-weight:600;margin-bottom:16px;color:var(--text-secondary);text-transform:uppercase;letter-spacing:.5px">SMTPサーバー設定</h3>

      <div class="form-row" style="grid-template-columns:2fr 1fr">
        <div class="form-group">
          <label class="form-label">SMTPホスト <span style="color:var(--red)">*</span></label>
          <input type="text" name="smtp_host" class="form-input"
            value="<?= htmlspecialchars($smtp['smtp_host'] ?? '') ?>"
            placeholder="例: smtp.gmail.com">
        </div>
        <div class="form-group">
          <label class="form-label">ポート番号</label>
          <input type="number" name="smtp_port" class="form-input"
            value="<?= htmlspecialchars($smtp['smtp_port'] ?? '587') ?>"
            placeholder="587">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">暗号化方式</label>
        <select name="smtp_encryption" class="form-input">
          <option value="tls" <?= ($smtp['smtp_encryption'] ?? 'tls')==='tls' ? 'selected' : '' ?>>TLS (STARTTLS) — ポート587推奨</option>
          <option value="ssl" <?= ($smtp['smtp_encryption'] ?? '')==='ssl' ? 'selected' : '' ?>>SSL — ポート465推奨</option>
          <option value="none" <?= ($smtp['smtp_encryption'] ?? '')==='none' ? 'selected' : '' ?>>なし（非推奨）</option>
        </select>
      </div>

      <div class="form-row" style="grid-template-columns:1fr 1fr">
        <div class="form-group">
          <label class="form-label">SMTPユーザー名</label>
          <input type="text" name="smtp_user" class="form-input"
            value="<?= htmlspecialchars($smtp['smtp_user'] ?? '') ?>"
            placeholder="例: your@gmail.com" autocomplete="off">
        </div>
        <div class="form-group">
          <label class="form-label">SMTPパスワード</label>
          <div style="position:relative">
            <input type="password" name="smtp_pass" id="smtpPass" class="form-input"
              value="<?= htmlspecialchars($smtp['smtp_pass'] ?? '') ?>"
              autocomplete="new-password"
              style="padding-right:40px">
            <button type="button" onclick="togglePass()" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:0">
              <svg id="eyeIcon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
      </div>
    </div>

    <div class="card" style="padding:24px;margin-bottom:16px">
      <h3 style="font-size:14px;font-weight:600;margin-bottom:16px;color:var(--text-secondary);text-transform:uppercase;letter-spacing:.5px">送信元情報</h3>

      <div class="form-row" style="grid-template-columns:1fr 1fr">
        <div class="form-group">
          <label class="form-label">送信元メールアドレス <span style="color:var(--red)">*</span></label>
          <input type="email" name="smtp_from_email" class="form-input"
            value="<?= htmlspecialchars($smtp['smtp_from_email'] ?? '') ?>"
            placeholder="例: noreply@minapay.jp">
        </div>
        <div class="form-group">
          <label class="form-label">送信元名</label>
          <input type="text" name="smtp_from_name" class="form-input"
            value="<?= htmlspecialchars($smtp['smtp_from_name'] ?? 'MinaPay Crypto') ?>"
            placeholder="MinaPay Crypto">
        </div>
      </div>
    </div>

    <!-- Presets -->
    <div class="card" style="padding:16px;margin-bottom:16px;background:var(--bg-secondary)">
      <div style="font-size:12px;font-weight:600;color:var(--text-secondary);margin-bottom:10px">クイック設定</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="btn btn-ghost btn-sm" onclick="applyPreset('gmail')">Gmail</button>
        <button type="button" class="btn btn-ghost btn-sm" onclick="applyPreset('xserver')">XServer</button>
        <button type="button" class="btn btn-ghost btn-sm" onclick="applyPreset('sendgrid')">SendGrid</button>
        <button type="button" class="btn btn-ghost btn-sm" onclick="applyPreset('ses')">Amazon SES</button>
      </div>
    </div>

    <div style="display:flex;gap:10px;align-items:center">
      <button type="submit" class="btn btn-primary">設定を保存</button>
      <button type="button" class="btn btn-secondary" onclick="openTestModal()">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
        テストメール送信
      </button>
    </div>
  </form>
</div>

<!-- Test Mail Modal -->
<div id="testMailModal" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:380px">
    <div class="modal-header">
      <h3>テストメール送信</h3>
      <button class="modal-close" onclick="closeTestModal()">×</button>
    </div>
    <div class="modal-body">
      <p style="font-size:14px;color:var(--text-secondary);margin-bottom:14px">
        現在の設定でテストメールを送信します。<br>
        まず設定を保存してから実行してください。
      </p>
      <div class="form-group">
        <label class="form-label">送信先アドレス <span style="color:var(--red)">*</span></label>
        <input type="email" id="testMailTo" class="form-input" placeholder="test@example.com">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button class="btn btn-secondary" onclick="closeTestModal()">キャンセル</button>
        <button class="btn btn-primary" onclick="sendTestMail()">送信</button>
      </div>
    </div>
  </div>
</div>

<script>
const SMTP_PRESETS = {
  gmail: { smtp_host:'smtp.gmail.com', smtp_port:'587', smtp_encryption:'tls' },
  xserver: { smtp_host:'sv****.xserver.jp', smtp_port:'587', smtp_encryption:'tls' },
  sendgrid: { smtp_host:'smtp.sendgrid.net', smtp_port:'587', smtp_encryption:'tls', smtp_user:'apikey' },
  ses: { smtp_host:'email-smtp.ap-northeast-1.amazonaws.com', smtp_port:'587', smtp_encryption:'tls' },
};

function applyPreset(key) {
  const p = SMTP_PRESETS[key];
  if (!p) return;
  const form = document.getElementById('smtpForm');
  for (const [k, v] of Object.entries(p)) {
    const el = form.querySelector(`[name="${k}"]`);
    if (el) el.value = v;
  }
  showToast(`${key} のプリセットを適用しました。`, 'info');
}

function togglePass() {
  const f = document.getElementById('smtpPass');
  f.type = f.type === 'password' ? 'text' : 'password';
}

async function saveSMTP(e) {
  e.preventDefault();
  const form = e.target;
  form.querySelector('[name="_csrf"]').value = CSRF;
  const data = Object.fromEntries(new FormData(form));
  const res = await postJson('index.php?page=smtp-settings-save', data);
  if (res.success) {
    showToast('SMTP設定を保存しました。', 'success');
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

function openTestModal() {
  document.getElementById('testMailModal').style.display = 'flex';
}
function closeTestModal() {
  document.getElementById('testMailModal').style.display = 'none';
}

async function sendTestMail() {
  const to = document.getElementById('testMailTo').value;
  if (!to) { showToast('送信先アドレスを入力してください。', 'error'); return; }
  const res = await postJson('index.php?page=smtp-test', { to, _csrf: CSRF });
  if (res.success) {
    showToast('テストメールを送信しました。', 'success');
    closeTestModal();
  } else {
    showToast('送信エラー: ' + (res.message ?? '不明'), 'error');
  }
}

document.getElementById('testMailModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeTestModal();
});
</script>
