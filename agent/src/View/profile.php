<?php if (!empty($success)): ?>
<div class="alert alert-success" style="margin-bottom:20px;padding:12px 16px;background:#d1e7dd;border:1px solid #a3cfbb;border-radius:6px;color:#0a3622;">
  <?= htmlspecialchars($success) ?>
</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
<div class="alert alert-danger" style="margin-bottom:20px;padding:12px 16px;background:#f8d7da;border:1px solid #f1aeb5;border-radius:6px;color:#58151c;">
  <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<form method="post" action="/agent/index.php?page=profile">
  <?= AgentAuth::csrfInput() ?>

  <!-- Basic info (read-only) -->
  <div class="card" style="margin-bottom:24px;">
    <div class="card-header">基本情報（読み取り専用）</div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="form-group">
          <label class="form-label">代理店コード</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['code'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">ランク</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['rank'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">代理店名</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['name'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">法人区分</label>
          <input type="text" class="form-input" value="<?= ($agent['business_type'] ?? 'corporation') === 'individual' ? '個人' : '法人' ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">会社名・屋号</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['company'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">法人番号</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['corporation_number'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">代表者名</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['representative_name'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">メールアドレス</label>
          <input type="text" class="form-input" value="<?= htmlspecialchars($agent['email'] ?? '') ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">ステータス</label>
          <input type="text" class="form-input" value="<?= $agent['status'] === 'active' ? '有効' : '無効' ?>" disabled>
        </div>
        <div class="form-group">
          <label class="form-label">登録日</label>
          <input type="text" class="form-input" value="<?= date('Y/m/d', strtotime($agent['created_at'] ?? 'now')) ?>" disabled>
        </div>
      </div>
    </div>
  </div>

  <!-- Editable info -->
  <div class="card" style="margin-bottom:24px;">
    <div class="card-header">連絡先情報</div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="form-group">
          <label class="form-label">電話番号</label>
          <input type="text" name="phone" class="form-input" value="<?= htmlspecialchars($agent['phone'] ?? '') ?>" placeholder="03-0000-0000">
        </div>
        <div class="form-group">
          <label class="form-label">郵便番号</label>
          <input type="text" name="zip_code" class="form-input" value="<?= htmlspecialchars($agent['zip_code'] ?? '') ?>" placeholder="123-4567">
        </div>
        <div class="form-group" style="grid-column:1/-1;">
          <label class="form-label">住所</label>
          <input type="text" name="address" class="form-input" value="<?= htmlspecialchars($agent['address'] ?? '') ?>" placeholder="東京都千代田区…">
        </div>
        <div class="form-group">
          <label class="form-label">担当者名</label>
          <input type="text" name="contact_name" class="form-input" value="<?= htmlspecialchars($agent['contact_name'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">担当者フリガナ</label>
          <input type="text" name="contact_kana" class="form-input" value="<?= htmlspecialchars($agent['contact_kana'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">担当者電話</label>
          <input type="text" name="contact_phone" class="form-input" value="<?= htmlspecialchars($agent['contact_phone'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">担当者メール</label>
          <input type="email" name="contact_email" class="form-input" value="<?= htmlspecialchars($agent['contact_email'] ?? '') ?>">
        </div>
        <div class="form-group" style="grid-column:1/-1;">
          <label class="form-label">ウェブサイト</label>
          <input type="url" name="website" class="form-input" value="<?= htmlspecialchars($agent['website'] ?? '') ?>" placeholder="https://example.com">
        </div>
      </div>
    </div>
  </div>

  <!-- Password change -->
  <div class="card" style="margin-bottom:24px;">
    <div class="card-header">パスワード変更</div>
    <div class="card-body">
      <p style="font-size:13px;color:#6c757d;margin-bottom:16px;">変更する場合のみ入力してください。</p>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
        <div class="form-group">
          <label class="form-label">新しいパスワード（8文字以上）</label>
          <input type="password" name="new_password" class="form-input" minlength="8" placeholder="••••••••">
        </div>
        <div class="form-group">
          <label class="form-label">パスワード（確認）</label>
          <input type="password" name="password_confirm" class="form-input" minlength="8" placeholder="••••••••">
        </div>
      </div>
    </div>
  </div>

  <button type="submit" class="btn btn-primary">保存</button>
</form>
