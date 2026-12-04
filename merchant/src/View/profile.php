<?php if ($success): ?>
<div style="background:#d1e7dd;color:#198754;border:1px solid #badbcc;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;">
  <?= htmlspecialchars($success) ?>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div style="background:#f8d7da;color:#dc3545;border:1px solid #f5c6cb;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;">
  <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
  <!-- Profile info -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">基本情報</span>
    </div>
    <div class="card-body">
      <div class="form-group">
        <label class="form-label">加盟店コード</label>
        <input type="text" class="form-input" value="<?= htmlspecialchars($merchant['code'] ?? '') ?>" disabled
               style="background:#f8f9fa;color:#6c757d;">
      </div>
      <div class="form-group">
        <label class="form-label">メールアドレス</label>
        <input type="email" class="form-input" value="<?= htmlspecialchars($merchant['email'] ?? '') ?>" disabled
               style="background:#f8f9fa;color:#6c757d;">
      </div>
      <div class="form-group">
        <label class="form-label">担当者名</label>
        <input type="text" class="form-input" value="<?= htmlspecialchars($merchant['name'] ?? '') ?>" disabled
               style="background:#f8f9fa;color:#6c757d;">
      </div>

      <hr style="border:0;border-top:1px solid #e9ecef;margin:20px 0;">
      <h4 style="font-size:13px;font-weight:700;margin-bottom:14px;">編集可能な情報</h4>

      <form id="profileForm">
        <div class="form-group">
          <label class="form-label">店舗名 *</label>
          <input type="text" id="store_name" name="store_name" class="form-input"
                 value="<?= htmlspecialchars($merchant['store_name'] ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">電話番号</label>
          <input type="text" id="phone" name="phone" class="form-input"
                 value="<?= htmlspecialchars($merchant['phone'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">住所</label>
          <input type="text" id="address" name="address" class="form-input"
                 value="<?= htmlspecialchars($merchant['address'] ?? '') ?>">
        </div>
        <button type="button" onclick="saveProfile()" class="btn btn-primary">保存する</button>
      </form>
    </div>
  </div>

  <!-- Password change -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">パスワード変更</span>
    </div>
    <div class="card-body">
      <form id="pwForm">
        <div class="form-group">
          <label class="form-label">現在のパスワード</label>
          <input type="password" id="current_password" name="current_password" class="form-input" required>
        </div>
        <div class="form-group">
          <label class="form-label">新しいパスワード</label>
          <input type="password" id="new_password" name="new_password" class="form-input"
                 required minlength="8" placeholder="8文字以上">
        </div>
        <div class="form-group">
          <label class="form-label">新しいパスワード（確認）</label>
          <input type="password" id="confirm_password" name="confirm_password" class="form-input" required>
        </div>
        <button type="button" onclick="changePassword()" class="btn btn-primary">パスワードを変更</button>
      </form>

      <div id="pwResult" style="margin-top:14px;display:none;"></div>
    </div>

    <!-- Account info -->
    <div class="card-header" style="border-top:1px solid #e9ecef;margin-top:0;">
      <span class="card-title">アカウント情報</span>
    </div>
    <div class="card-body">
      <table style="width:100%;font-size:13px;border-collapse:collapse;">
        <tr>
          <td style="padding:7px 0;color:#6c757d;">ステータス</td>
          <td>
            <?php if (($merchant['status'] ?? '') === 'active'): ?>
            <span class="badge badge-active">有効</span>
            <?php else: ?>
            <span class="badge badge-failed">無効</span>
            <?php endif; ?>
          </td>
        </tr>
        <tr>
          <td style="padding:7px 0;color:#6c757d;border-top:1px solid #e9ecef;">登録日</td>
          <td style="border-top:1px solid #e9ecef;"><?= $merchant['created_at'] ? date('Y/m/d', strtotime($merchant['created_at'])) : '—' ?></td>
        </tr>
      </table>
    </div>
  </div>
</div>

<script>
async function saveProfile() {
  const data = new URLSearchParams({
    store_name: document.getElementById('store_name').value,
    phone:      document.getElementById('phone').value,
    address:    document.getElementById('address').value,
  });
  const res  = await fetch('/merchant/index.php?page=profile-save', { method:'POST', body: data });
  const json = await res.json();
  if (json.ok) {
    showToast('プロフィールを保存しました', 'success');
  } else {
    showToast(json.error || 'エラーが発生しました', 'error');
  }
}

async function changePassword() {
  const data = new URLSearchParams({
    current_password: document.getElementById('current_password').value,
    new_password:     document.getElementById('new_password').value,
    confirm_password: document.getElementById('confirm_password').value,
  });
  const res  = await fetch('/merchant/index.php?page=profile-pw', { method:'POST', body: data });
  const json = await res.json();
  const el   = document.getElementById('pwResult');
  el.style.display = 'block';
  if (json.ok) {
    el.style.cssText = 'display:block;padding:10px 14px;background:#d1e7dd;color:#198754;border-radius:6px;font-size:13px;';
    el.textContent = 'パスワードを変更しました。';
    document.getElementById('pwForm').reset();
  } else {
    el.style.cssText = 'display:block;padding:10px 14px;background:#f8d7da;color:#dc3545;border-radius:6px;font-size:13px;';
    el.textContent = json.error || 'エラーが発生しました。';
  }
}
</script>
