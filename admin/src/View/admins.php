<?php
declare(strict_types=1);
// $admins — array of admin rows
$isSuperAdmin = Auth::isSuperAdmin();

$svgPlus   = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
$svgEdit   = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
$svgKey    = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>';
$svgPause  = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>';
$svgPlay   = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>';
$svgTrash  = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>';
$svgShield = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';
$svgUser   = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
$svgEye    = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
?>

<style>
.role-badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 3px 10px; border-radius: 20px; font-size: 12px; font-weight: 600;
}
.role-super  { background: #fff3cd; color: #856404; }
.role-admin  { background: #cff4fc; color: #055160; }
.role-viewer { background: #e2e3e5; color: #41464b; }

.admin-avatar-sm {
  width: 36px; height: 36px; border-radius: 50%;
  background: linear-gradient(135deg, var(--primary), #e74c3c);
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-weight: 700; font-size: 14px; flex-shrink: 0;
}
.admin-cell { display: flex; align-items: center; gap: 10px; }
.admin-cell-info { display: flex; flex-direction: column; }
.admin-cell-info strong { font-size: 14px; color: var(--text-primary); }
.admin-cell-info span  { font-size: 12px; color: var(--text-secondary); }

.pw-wrap { position: relative; }
.pw-wrap input { padding-right: 36px; }
.pw-wrap .eye-btn { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; color: var(--text-secondary); padding: 4px; }

.perm-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 8px; }
.perm-row  { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: var(--bg-secondary); border-radius: 8px; font-size: 13px; }
.perm-row .perm-icon { width: 28px; height: 28px; border-radius: 6px; display: flex; align-items: center; justify-content: center; }
.perm-ok  { background: #d1fae5; color: #065f46; }
.perm-no  { background: #fee2e2; color: #991b1b; }
</style>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <?= $svgUser ?>
    <span>担当者一覧</span>
    <span class="badge badge-secondary"><?= count($admins) ?>名</span>
  </div>
  <div class="action-bar-right">
    <?php if ($isSuperAdmin): ?>
    <button class="btn btn-primary" onclick="openAdminModal()">
      <?= $svgPlus ?> 担当者を追加
    </button>
    <?php endif; ?>
  </div>
</div>

<?php if (!$isSuperAdmin): ?>
<div class="alert-box alert-warning" style="margin-bottom:16px">
  <?= $svgShield ?>
  <div><strong>閲覧のみ</strong> — 担当者の追加・編集はスーパー管理者のみ操作できます。</div>
</div>
<?php endif; ?>

<!-- Role permission matrix info card -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header" style="font-size:13px;font-weight:600;color:var(--text-secondary)">権限レベル一覧</div>
  <div class="card-body">
    <div class="perm-grid">
      <div>
        <div class="role-badge role-super" style="margin-bottom:8px"><?= $svgShield ?> スーパー管理者</div>
        <div style="font-size:12px;color:var(--text-secondary)">全機能。担当者管理・DB操作・ウォレット設定・削除可能</div>
      </div>
      <div>
        <div class="role-badge role-admin" style="margin-bottom:8px"><?= $svgUser ?> 管理者</div>
        <div style="font-size:12px;color:var(--text-secondary)">加盟店審査・決済管理・レート確認。設定変更・担当者管理不可</div>
      </div>
      <div>
        <div class="role-badge role-viewer" style="margin-bottom:8px"><?= $svgEye ?> 閲覧者</div>
        <div style="font-size:12px;color:var(--text-secondary)">ダッシュボード・一覧の閲覧のみ。操作不可</div>
      </div>
    </div>
  </div>
</div>

<!-- Admin table -->
<div class="card">
  <div class="card-body" style="padding:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>担当者</th>
          <th>権限</th>
          <th>ステータス</th>
          <th>最終ログイン</th>
          <th>登録日</th>
          <?php if ($isSuperAdmin): ?><th style="text-align:right">操作</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($admins as $a): ?>
        <tr>
          <td>
            <div class="admin-cell">
              <div class="admin-avatar-sm"><?= strtoupper(mb_substr($a['name'], 0, 1)) ?></div>
              <div class="admin-cell-info">
                <strong><?= htmlspecialchars($a['name']) ?></strong>
                <span><?= htmlspecialchars($a['email']) ?></span>
              </div>
            </div>
          </td>
          <td>
            <?php if ($a['role'] === 'super'): ?>
              <span class="role-badge role-super"><?= $svgShield ?> スーパー管理者</span>
            <?php elseif ($a['role'] === 'admin'): ?>
              <span class="role-badge role-admin"><?= $svgUser ?> 管理者</span>
            <?php else: ?>
              <span class="role-badge role-viewer"><?= $svgEye ?> 閲覧者</span>
            <?php endif; ?>
            <?php if ($a['id'] === Auth::id()): ?>
              <span style="font-size:11px;color:var(--text-secondary);margin-left:4px">（あなた）</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($a['status'] === 'active'): ?>
              <span class="status-badge status-active">有効</span>
            <?php else: ?>
              <span class="status-badge status-suspended">無効</span>
            <?php endif; ?>
          </td>
          <td style="font-size:13px">
            <?= $a['last_login_at'] ? date('Y/m/d H:i', strtotime($a['last_login_at'])) : '—' ?>
          </td>
          <td style="font-size:13px"><?= date('Y/m/d', strtotime($a['created_at'])) ?></td>
          <?php if ($isSuperAdmin): ?>
          <td style="text-align:right">
            <div class="btn-group">
              <button class="btn btn-secondary btn-sm"
                      onclick='openAdminModal(<?= json_encode($a, JSON_UNESCAPED_UNICODE) ?>)'
                      title="編集"><?= $svgEdit ?> 編集</button>
              <?php if ($a['id'] !== Auth::id()): ?>
              <button class="btn btn-secondary btn-sm"
                      onclick="toggleStatus(<?= $a['id'] ?>, '<?= $a['status'] ?>')"
                      title="<?= $a['status'] === 'active' ? '無効化' : '有効化' ?>">
                <?= $a['status'] === 'active' ? $svgPause . ' 無効化' : $svgPlay . ' 有効化' ?>
              </button>
              <button class="btn btn-danger btn-sm"
                      onclick="deleteAdmin(<?= $a['id'] ?>, '<?= htmlspecialchars($a['name'], ENT_QUOTES) ?>')"
                      title="削除"><?= $svgTrash ?></button>
              <?php endif; ?>
            </div>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$admins): ?>
        <tr><td colspan="6" style="text-align:center;padding:32px;color:var(--text-secondary)">担当者が見つかりません。</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add / Edit Admin -->
<div id="adminModal" class="modal-overlay" style="display:none" onclick="if(event.target===this)closeAdminModal()">
  <div class="modal-box" style="max-width:520px">
    <div class="modal-header">
      <h3 class="modal-title" id="adminModalTitle">担当者を追加</h3>
      <button class="modal-close" onclick="closeAdminModal()">✕</button>
    </div>
    <div class="modal-body">
      <form id="adminForm" onsubmit="saveAdmin(event)">
        <input type="hidden" id="adminId" name="id" value="0">

        <div class="form-group">
          <label class="form-label">氏名 <span style="color:var(--danger)">*</span></label>
          <input type="text" id="adminName" name="name" class="form-control" placeholder="山田 太郎" required>
        </div>

        <div class="form-group">
          <label class="form-label">メールアドレス <span style="color:var(--danger)">*</span></label>
          <input type="email" id="adminEmail" name="email" class="form-control" placeholder="admin@example.com" required>
        </div>

        <div class="form-group">
          <label class="form-label">権限レベル</label>
          <select id="adminRole" name="role" class="form-control" onchange="updatePermPreview()">
            <option value="viewer">閲覧者 — ダッシュボード閲覧のみ</option>
            <option value="admin">管理者 — 加盟店・決済管理</option>
            <option value="super">スーパー管理者 — 全権限</option>
          </select>
        </div>

        <!-- Permission preview -->
        <div id="permPreview" class="perm-grid" style="margin-bottom:16px"></div>

        <div class="form-group">
          <label class="form-label" id="pwLabel">初期パスワード <span style="color:var(--danger)">*</span></label>
          <div class="pw-wrap">
            <input type="password" id="adminPw" name="password" class="form-control" placeholder="8文字以上">
            <button type="button" class="eye-btn" onclick="togglePw('adminPw',this)"><?= $svgEye ?></button>
          </div>
          <div id="pwHint" style="font-size:12px;color:var(--text-secondary);margin-top:4px">編集時は空白のままにすると変更しません</div>
        </div>

        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:20px">
          <button type="button" class="btn btn-secondary" onclick="closeAdminModal()">キャンセル</button>
          <button type="submit" class="btn btn-primary" id="adminSaveBtn">保存</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const PERMS = {
  viewer: [
    ['ダッシュボード閲覧',true],['決済一覧閲覧',true],['加盟店一覧閲覧',true],
    ['加盟店審査',false],['設定変更',false],['担当者管理',false],['ウォレット設定',false],
  ],
  admin: [
    ['ダッシュボード閲覧',true],['決済一覧閲覧',true],['加盟店一覧閲覧',true],
    ['加盟店審査',true],['設定変更',false],['担当者管理',false],['ウォレット設定',false],
  ],
  super: [
    ['ダッシュボード閲覧',true],['決済一覧閲覧',true],['加盟店一覧閲覧',true],
    ['加盟店審査',true],['設定変更',true],['担当者管理',true],['ウォレット設定',true],
  ],
};

function updatePermPreview() {
  const role = document.getElementById('adminRole').value;
  const grid = document.getElementById('permPreview');
  grid.innerHTML = PERMS[role].map(([label, ok]) =>
    `<div class="perm-row">
      <div class="perm-icon ${ok?'perm-ok':'perm-no'}">${ok?'✓':'✗'}</div>
      <span style="font-size:12px">${label}</span>
    </div>`
  ).join('');
}

function openAdminModal(admin = null) {
  document.getElementById('adminId').value    = admin ? admin.id : 0;
  document.getElementById('adminName').value  = admin ? admin.name : '';
  document.getElementById('adminEmail').value = admin ? admin.email : '';
  document.getElementById('adminRole').value  = admin ? admin.role : 'admin';
  document.getElementById('adminPw').value    = '';
  document.getElementById('adminModalTitle').textContent = admin ? '担当者を編集' : '担当者を追加';
  document.getElementById('pwLabel').innerHTML = admin
    ? 'パスワード変更 <span style="color:var(--text-secondary);font-weight:400">（変更しない場合は空白）</span>'
    : '初期パスワード <span style="color:var(--danger)">*</span>';
  updatePermPreview();
  document.getElementById('adminModal').style.display = 'flex';
}

function closeAdminModal() {
  document.getElementById('adminModal').style.display = 'none';
}

async function saveAdmin(e) {
  e.preventDefault();
  const btn = document.getElementById('adminSaveBtn');
  btn.disabled = true; btn.textContent = '保存中...';
  const data = new FormData(document.getElementById('adminForm'));
  const res  = await fetch('index.php?page=admin-save', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams([...data.entries(), ['_csrf', CSRF]]),
  });
  const json = await res.json();
  btn.disabled = false; btn.textContent = '保存';
  if (json.success) {
    showToast(json.message, 'success');
    closeAdminModal();
    setTimeout(() => location.reload(), 1200);
  } else {
    showToast(json.message, 'error');
  }
}

async function toggleStatus(id, currentStatus) {
  const label = currentStatus === 'active' ? '無効化' : '有効化';
  if (!confirm(`この担当者を${label}しますか？`)) return;
  const json = await postJson('index.php?page=admin-toggle-status', { id });
  showToast(json.message, json.success ? 'success' : 'error');
  if (json.success) setTimeout(() => location.reload(), 1200);
}

async function deleteAdmin(id, name) {
  if (!confirm(`「${name}」を削除しますか？この操作は取り消せません。`)) return;
  const json = await postJson('index.php?page=admin-delete', { id });
  showToast(json.message, json.success ? 'success' : 'error');
  if (json.success) setTimeout(() => location.reload(), 1200);
}

function togglePw(id, btn) {
  const inp = document.getElementById(id);
  inp.type = inp.type === 'password' ? 'text' : 'password';
}

// Initialize permission preview
updatePermPreview();
</script>
