<?php
/**
 * Admin view: Merchant change request list + approve/reject modal
 */

// Human-readable field name map
$fieldLabels = [
    'name'                => '加盟店名',
    'email'               => 'メールアドレス',
    'phone'               => '電話番号',
    'address'             => '住所',
    'postal_code'         => '郵便番号',
    'business_type'       => '業種',
    'representative_name' => '代表者名',
    'bank_name'           => '銀行名',
    'bank_branch'         => '支店名',
    'bank_account_type'   => '口座種別',
    'bank_account_number' => '口座番号',
    'bank_account_holder' => '口座名義',
];

$statusLabels = [
    'pending'  => ['label' => '未処理', 'class' => 'badge-warning'],
    'approved' => ['label' => '承認済', 'class' => 'badge-success'],
    'rejected' => ['label' => '却下',   'class' => 'badge-danger'],
];
?>

<style>
.cr-tabs { display:flex; gap:4px; margin-bottom:20px; flex-wrap:wrap; }
.cr-tab  { padding:7px 18px; border-radius:20px; border:1px solid #dee2e6; font-size:13px;
           cursor:pointer; text-decoration:none; color:inherit; display:flex; align-items:center; gap:6px; }
.cr-tab:hover  { background:#f8f9fa; }
.cr-tab.active { background:#2563eb; color:#fff; border-color:#2563eb; }
.cr-badge      { background:rgba(0,0,0,.15); border-radius:20px; padding:1px 7px; font-size:11px;
                 font-weight:700; min-width:20px; text-align:center; }
.cr-tab.active .cr-badge { background:rgba(255,255,255,.25); }

.cr-table { width:100%; border-collapse:collapse; font-size:13px; }
.cr-table th { padding:10px 14px; text-align:left; font-size:11px; font-weight:600;
               color:#6c757d; text-transform:uppercase; border-bottom:2px solid #dee2e6;
               background:#f8f9fa; white-space:nowrap; }
.cr-table td { padding:12px 14px; border-bottom:1px solid #f0f0f0; vertical-align:middle; }
.cr-table tr:last-child td { border-bottom:none; }
.cr-table tr:hover td { background:#fafafa; }

.old-val { color:#6c757d; font-size:12px; text-decoration:line-through; }
.new-val { font-weight:600; color:#1a1a2e; }
.arrow   { color:#adb5bd; margin:0 4px; }

.badge-warning { background:#fff3cd; color:#856404; padding:3px 10px; border-radius:20px; font-size:11px; }
.badge-success { background:#d4edda; color:#155724; padding:3px 10px; border-radius:20px; font-size:11px; }
.badge-danger  { background:#f8d7da; color:#842029; padding:3px 10px; border-radius:20px; font-size:11px; }

.action-btn { padding:5px 14px; border-radius:6px; border:none; font-size:12px; cursor:pointer; font-weight:500; }
.btn-approve { background:#d4edda; color:#155724; }
.btn-approve:hover { background:#b5dfc4; }
.btn-reject  { background:#f8d7da; color:#842029; }
.btn-reject:hover  { background:#f1c0c5; }

/* Modal */
.cr-modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45);
                    z-index:1000; align-items:center; justify-content:center; }
.cr-modal-overlay.open { display:flex; }
.cr-modal { background:#fff; border-radius:16px; padding:28px 32px; width:480px; max-width:95vw;
            box-shadow:0 20px 60px rgba(0,0,0,.2); }
.cr-modal h3 { margin:0 0 16px; font-size:16px; }
.cr-modal textarea { width:100%; box-sizing:border-box; padding:10px 12px; border:1px solid #dee2e6;
                     border-radius:8px; font-size:13px; resize:vertical; min-height:80px;
                     font-family:inherit; }
.cr-modal textarea:focus { outline:none; border-color:#2563eb; box-shadow:0 0 0 3px rgba(37,99,235,.12); }
.cr-modal-footer { display:flex; justify-content:flex-end; gap:10px; margin-top:16px; }
.modal-info-row { display:flex; gap:8px; margin-bottom:12px; font-size:13px; }
.modal-info-label { color:#6c757d; width:100px; flex-shrink:0; }
.empty-state { text-align:center; padding:60px 24px; color:#adb5bd; }
</style>

<!-- Tabs -->
<div class="cr-tabs">
  <?php
  $tabDefs = [
    'pending'  => '未処理',
    'approved' => '承認済',
    'rejected' => '却下',
    'all'      => 'すべて',
  ];
  foreach ($tabDefs as $key => $label): ?>
  <a href="index.php?page=change-requests&status=<?= $key ?>"
     class="cr-tab <?= $status === $key ? 'active' : '' ?>">
    <?= $label ?>
    <span class="cr-badge"><?= $counts[$key] ?? 0 ?></span>
  </a>
  <?php endforeach; ?>
</div>

<!-- Table -->
<div class="card" style="overflow-x:auto;">
<?php if (empty($requests)): ?>
  <div class="empty-state">
    <div style="font-size:40px;margin-bottom:12px;">📋</div>
    <div style="font-size:15px;margin-bottom:6px;">変更申請がありません</div>
    <div style="font-size:13px;">加盟店からの変更申請が届くとここに表示されます</div>
  </div>
<?php else: ?>
  <table class="cr-table">
    <thead>
      <tr>
        <th>#</th>
        <th>加盟店</th>
        <th>変更項目</th>
        <th>変更内容</th>
        <th>申請日時</th>
        <th>ステータス</th>
        <th>レビュー者</th>
        <th style="text-align:center;">操作</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($requests as $cr): ?>
    <?php
      $st     = $statusLabels[$cr['status']] ?? ['label'=>$cr['status'],'class'=>'badge-warning'];
      $fLabel = $fieldLabels[$cr['field_name']] ?? $cr['field_name'];
      $reqAt  = $cr['requested_at'] ? date('Y/m/d H:i', strtotime($cr['requested_at'])) : '—';
      $revAt  = $cr['reviewed_at']  ? date('Y/m/d H:i', strtotime($cr['reviewed_at']))  : '';
    ?>
    <tr id="cr-row-<?= $cr['id'] ?>">
      <td style="color:#adb5bd;font-size:12px;"><?= $cr['id'] ?></td>
      <td>
        <div style="font-weight:600;"><?= htmlspecialchars($cr['merchant_name']) ?></div>
        <div style="font-size:11px;color:#6c757d;"><?= htmlspecialchars($cr['merchant_code']) ?></div>
      </td>
      <td>
        <span style="background:#e9ecef;padding:3px 8px;border-radius:6px;font-size:12px;">
          <?= htmlspecialchars($fLabel) ?>
        </span>
      </td>
      <td style="max-width:260px;">
        <?php if ($cr['old_value'] !== null && $cr['old_value'] !== ''): ?>
          <div class="old-val"><?= htmlspecialchars((string)$cr['old_value']) ?></div>
        <?php endif; ?>
        <div class="new-val"><?= htmlspecialchars((string)$cr['new_value']) ?></div>
      </td>
      <td style="white-space:nowrap;font-size:12px;"><?= $reqAt ?></td>
      <td>
        <span class="<?= $st['class'] ?>"><?= $st['label'] ?></span>
        <?php if ($cr['review_note']): ?>
        <div style="font-size:11px;color:#6c757d;margin-top:3px;" title="<?= htmlspecialchars($cr['review_note']) ?>">
          💬 <?= mb_strimwidth(htmlspecialchars($cr['review_note']), 0, 20, '…') ?>
        </div>
        <?php endif; ?>
      </td>
      <td style="font-size:12px;color:#6c757d;">
        <?php if ($cr['reviewer_name']): ?>
          <?= htmlspecialchars($cr['reviewer_name']) ?><br>
          <span style="font-size:11px;"><?= $revAt ?></span>
        <?php else: ?>—<?php endif; ?>
      </td>
      <td style="text-align:center;white-space:nowrap;">
        <?php if ($cr['status'] === 'pending'): ?>
        <button class="action-btn btn-approve"
                onclick="openModal(<?= $cr['id'] ?>, 'approve',
                  '<?= addslashes($cr['merchant_name']) ?>',
                  '<?= addslashes($fLabel) ?>',
                  '<?= addslashes((string)$cr['old_value']) ?>',
                  '<?= addslashes((string)$cr['new_value']) ?>')">
          ✅ 承認
        </button>
        <button class="action-btn btn-reject" style="margin-left:4px;"
                onclick="openModal(<?= $cr['id'] ?>, 'reject',
                  '<?= addslashes($cr['merchant_name']) ?>',
                  '<?= addslashes($fLabel) ?>',
                  '<?= addslashes((string)$cr['old_value']) ?>',
                  '<?= addslashes((string)$cr['new_value']) ?>')">
          ❌ 却下
        </button>
        <?php else: ?>
        <span style="font-size:12px;color:#adb5bd;">処理済み</span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<!-- Modal: approve / reject -->
<div class="cr-modal-overlay" id="crModalOverlay" onclick="closeModal(event)">
  <div class="cr-modal">
    <h3 id="modalTitle">申請を承認</h3>

    <div class="modal-info-row">
      <span class="modal-info-label">加盟店</span>
      <span id="modalMerchant" style="font-weight:600;"></span>
    </div>
    <div class="modal-info-row">
      <span class="modal-info-label">変更項目</span>
      <span id="modalField"></span>
    </div>
    <div class="modal-info-row">
      <span class="modal-info-label">変更内容</span>
      <span id="modalOldVal" class="old-val"></span>
      <span class="arrow" id="modalArrow">→</span>
      <span id="modalNewVal" class="new-val"></span>
    </div>

    <div style="margin-top:12px;">
      <label style="font-size:13px;font-weight:500;display:block;margin-bottom:6px;"
             id="modalNoteLabel">コメント（任意）</label>
      <textarea id="modalNote" placeholder="加盟店に伝えるメモ（任意）"></textarea>
    </div>

    <div class="cr-modal-footer">
      <button onclick="closeModalDirect()" class="btn btn-outline" style="font-size:13px;">
        キャンセル
      </button>
      <button id="modalSubmitBtn" onclick="submitModal()" class="btn" style="font-size:13px;">
        確定
      </button>
    </div>
  </div>
</div>

<script>
let _modalMode = '';  // 'approve' | 'reject'
let _modalId   = 0;

function openModal(id, mode, merchant, field, oldVal, newVal) {
  _modalId   = id;
  _modalMode = mode;

  document.getElementById('modalMerchant').textContent = merchant;
  document.getElementById('modalField').textContent    = field;
  document.getElementById('modalOldVal').textContent   = oldVal || '（未設定）';
  document.getElementById('modalNewVal').textContent   = newVal;
  document.getElementById('modalArrow').style.display  = oldVal ? '' : 'none';
  document.getElementById('modalNote').value           = '';

  if (mode === 'approve') {
    document.getElementById('modalTitle').textContent      = '✅ 申請を承認しますか？';
    document.getElementById('modalNoteLabel').textContent  = 'コメント（任意）';
    document.getElementById('modalNote').placeholder       = '加盟店に伝えるメモ（任意）';
    const btn = document.getElementById('modalSubmitBtn');
    btn.textContent   = '承認する';
    btn.style.background = '#27ae60';
    btn.style.color   = '#fff';
    btn.style.border  = 'none';
  } else {
    document.getElementById('modalTitle').textContent      = '❌ 申請を却下しますか？';
    document.getElementById('modalNoteLabel').textContent  = '却下理由（必須）';
    document.getElementById('modalNote').placeholder       = '却下の理由を加盟店に伝えてください（必須）';
    const btn = document.getElementById('modalSubmitBtn');
    btn.textContent   = '却下する';
    btn.style.background = '#e74c3c';
    btn.style.color   = '#fff';
    btn.style.border  = 'none';
  }

  document.getElementById('crModalOverlay').classList.add('open');
}

function closeModal(e) {
  if (e.target.id === 'crModalOverlay') closeModalDirect();
}
function closeModalDirect() {
  document.getElementById('crModalOverlay').classList.remove('open');
}

async function submitModal() {
  const note = document.getElementById('modalNote').value.trim();
  if (_modalMode === 'reject' && !note) {
    showToast('却下理由を入力してください', 'error');
    return;
  }

  const page = _modalMode === 'approve' ? 'change-request-approve' : 'change-request-reject';
  const d = await postJson('index.php?page=' + page, { id: _modalId, note });

  if (d.ok) {
    showToast(d.message, 'success');
    closeModalDirect();
    // Update row status badge and remove action buttons
    const row = document.getElementById('cr-row-' + _modalId);
    if (row) {
      const statusCell = row.cells[5];
      const cls   = _modalMode === 'approve' ? 'badge-success' : 'badge-danger';
      const label = _modalMode === 'approve' ? '承認済' : '却下';
      statusCell.innerHTML = `<span class="${cls}">${label}</span>`;
      if (note) {
        statusCell.innerHTML += `<div style="font-size:11px;color:#6c757d;margin-top:3px;">💬 ${note.substring(0,20)}</div>`;
      }
      row.cells[7].innerHTML = '<span style="font-size:12px;color:#adb5bd;">処理済み</span>';
    }
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}
</script>
