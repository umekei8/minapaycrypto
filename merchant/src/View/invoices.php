<?php
$statusLabels = [
    'draft'     => ['label' => '下書き',    'class' => 'badge-secondary'],
    'sent'      => ['label' => '送付済',    'class' => 'badge-info'],
    'paid'      => ['label' => '入金済',    'class' => 'badge-success'],
    'expired'   => ['label' => '期限切れ',  'class' => 'badge-warning'],
    'cancelled' => ['label' => 'キャンセル','class' => 'badge-danger'],
];
$currentStatus = $_GET['status'] ?? '';
$currentQ      = $_GET['q']      ?? '';
$currentFrom   = $_GET['from']   ?? '';
$currentTo     = $_GET['to']     ?? '';
?>

<style>
.invoice-table td, .invoice-table th { padding:10px 12px; }
.badge { display:inline-block; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }
.badge-secondary { background:#6c757d; color:#fff; }
.badge-info      { background:#17a2b8; color:#fff; }
.badge-success   { background:#27ae60; color:#fff; }
.badge-warning   { background:#f39c12; color:#fff; }
.badge-danger    { background:#e74c3c; color:#fff; }
.filter-bar { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-bottom:16px; }
.filter-bar input, .filter-bar select { padding:6px 10px; border:1px solid #dee2e6;
  border-radius:6px; font-size:13px; background:var(--card-bg,#fff); color:var(--fg,#212529); }
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:1000;
  align-items:center; justify-content:center; }
.modal-overlay.active { display:flex; }
.modal-box { background:var(--card-bg,#fff); border-radius:12px; padding:28px; width:540px; max-width:95vw;
  max-height:90vh; overflow-y:auto; }
.form-row { display:grid; grid-template-columns:130px 1fr; gap:8px; align-items:center; margin-bottom:14px; }
.form-row label { font-size:13px; color:#495057; font-weight:500; }
.url-box { background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:10px 12px;
  font-size:12px; word-break:break-all; margin-top:8px; display:none; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:20px;">
  <a href="/merchant/index.php?page=dashboard">ダッシュボード</a>
  <span style="margin:0 6px;color:#adb5bd;">›</span>
  <span>請求書決済</span>
</div>

<!-- Header -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
  <h2 style="margin:0;font-size:20px;">📄 請求書決済</h2>
  <div style="display:flex;gap:8px;">
    <a href="/merchant/index.php?page=invoice-export" class="btn btn-outline" style="font-size:13px;">
      📥 CSV出力
    </a>
    <button onclick="openCreateModal()" class="btn btn-primary" style="font-size:13px;">
      ➕ 請求書を作成
    </button>
  </div>
</div>

<!-- Filter bar -->
<form method="GET" action="/merchant/index.php">
  <input type="hidden" name="page" value="invoices">
  <div class="filter-bar">
    <input type="text" name="q" placeholder="請求番号・顧客名・メール検索"
           value="<?= htmlspecialchars($currentQ) ?>" style="width:220px;">
    <select name="status">
      <option value="">全ステータス</option>
      <?php foreach ($statusLabels as $k => $s): ?>
      <option value="<?= $k ?>" <?= $currentStatus === $k ? 'selected' : '' ?>><?= $s['label'] ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= htmlspecialchars($currentFrom) ?>" title="作成日（開始）">
    <input type="date" name="to"   value="<?= htmlspecialchars($currentTo) ?>"   title="作成日（終了）">
    <button type="submit" class="btn btn-outline" style="font-size:13px;">🔍 検索</button>
    <a href="/merchant/index.php?page=invoices" class="btn btn-outline" style="font-size:13px;">リセット</a>
  </div>
</form>

<!-- Invoice table -->
<div class="card">
  <div class="table-responsive">
    <table class="table invoice-table">
      <thead>
        <tr>
          <th>請求番号</th>
          <th>顧客名</th>
          <th>顧客メール</th>
          <th style="text-align:right;">金額(JPY)</th>
          <th>通貨</th>
          <th>ステータス</th>
          <th>支払期日</th>
          <th>送信日時</th>
          <th style="text-align:center;">操作</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($invoices)): ?>
        <tr><td colspan="9" style="text-align:center;padding:32px;color:#adb5bd;">
          請求書はまだありません。「請求書を作成」ボタンから作成してください。
        </td></tr>
      <?php else: ?>
        <?php foreach ($invoices as $inv): ?>
        <tr>
          <td style="font-family:monospace;font-size:12px;"><?= htmlspecialchars($inv['invoice_no']) ?></td>
          <td><?= htmlspecialchars($inv['customer_name'] ?? '—') ?></td>
          <td style="font-size:12px;"><?= htmlspecialchars($inv['customer_email'] ?? '—') ?></td>
          <td style="text-align:right;font-weight:600;">¥<?= number_format((int)$inv['amount_jpy']) ?></td>
          <td><?= $inv['currency'] ? htmlspecialchars($inv['currency']) : '<span style="color:#adb5bd;">選択式</span>' ?></td>
          <td>
            <?php $st = $statusLabels[$inv['status']] ?? ['label'=>$inv['status'],'class'=>'badge-secondary']; ?>
            <span class="badge <?= $st['class'] ?>"><?= $st['label'] ?></span>
          </td>
          <td style="font-size:12px;"><?= $inv['due_date'] ? date('Y/m/d', strtotime($inv['due_date'])) : '—' ?></td>
          <td style="font-size:12px;"><?= $inv['email_sent_at'] ? date('m/d H:i', strtotime($inv['email_sent_at'])) : '—' ?></td>
          <td style="text-align:center;white-space:nowrap;">
            <?php if ($inv['status'] !== 'paid' && $inv['status'] !== 'cancelled'): ?>
              <?php if ($inv['customer_email']): ?>
              <button onclick="sendInvoice(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['invoice_no']) ?>')"
                      class="btn btn-sm btn-outline" style="font-size:11px;" title="メール送信">
                ✉️ 送信
              </button>
              <?php endif; ?>
              <button onclick="copyLink(<?= $inv['id'] ?>)" id="copy-<?= $inv['id'] ?>"
                      class="btn btn-sm btn-outline" style="font-size:11px;" title="URLをコピー">
                🔗 URL
              </button>
              <button onclick="cancelInvoice(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['invoice_no']) ?>')"
                      class="btn btn-sm btn-outline" style="font-size:11px;color:#e74c3c;" title="キャンセル">
                ✕
              </button>
            <?php endif; ?>
            <?php if ($inv['status'] === 'paid'): ?>
              <span style="color:#27ae60;font-size:12px;">✅ 入金済</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div style="display:flex;justify-content:center;gap:6px;padding:16px;">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <a href="?page=invoices&p=<?= $i ?>&status=<?= urlencode($currentStatus) ?>&q=<?= urlencode($currentQ) ?>"
       style="padding:4px 10px;border-radius:4px;font-size:13px;text-decoration:none;
              <?= $i === $page ? 'background:var(--accent,#c0392b);color:#fff;' : 'border:1px solid #dee2e6;color:inherit;' ?>">
      <?= $i ?>
    </a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ── Create Invoice Modal ───────────────────────────────────────────── -->
<div class="modal-overlay" id="createModal">
  <div class="modal-box">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
      <h3 style="margin:0;">📄 請求書を作成</h3>
      <button onclick="closeCreateModal()" style="background:none;border:none;font-size:20px;cursor:pointer;">✕</button>
    </div>

    <div class="form-row">
      <label>顧客名</label>
      <input type="text" class="form-input" id="c_customer_name" placeholder="山田 太郎">
    </div>
    <div class="form-row">
      <label>顧客メール<span style="color:#e74c3c;">*</span></label>
      <input type="email" class="form-input" id="c_customer_email" placeholder="customer@example.com">
      <span></span>
      <small style="color:#6c757d;font-size:11px;">メール未入力の場合は決済URLをコピーして共有してください</small>
    </div>
    <div class="form-row">
      <label>金額(JPY)<span style="color:#e74c3c;">*</span></label>
      <input type="number" class="form-input" id="c_amount_jpy" placeholder="10000" min="1" step="1">
    </div>
    <div class="form-row">
      <label>通貨</label>
      <select class="form-input" id="c_currency">
        <option value="">顧客が選択</option>
        <?php foreach ($currencies as $cur): ?>
        <option value="<?= $cur ?>"><?= $cur ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row">
      <label>内容・説明</label>
      <textarea class="form-input" id="c_description" rows="3"
                placeholder="商品名・サービス内容など"></textarea>
    </div>
    <div class="form-row">
      <label>支払期日</label>
      <input type="date" class="form-input" id="c_due_date"
             min="<?= date('Y-m-d') ?>"
             value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
    </div>
    <div class="form-row">
      <label>メモ（内部用）</label>
      <textarea class="form-input" id="c_note" rows="2" placeholder="管理用のメモ（顧客には表示されません）"></textarea>
    </div>

    <div id="createError" style="display:none;padding:10px;background:#fdf2f2;color:#c0392b;
         border-radius:6px;font-size:13px;margin-bottom:12px;"></div>
    <div id="createSuccess" class="url-box"></div>

    <div style="display:flex;gap:10px;margin-top:4px;">
      <button onclick="createInvoice(false)" class="btn btn-outline">💾 下書きを保存</button>
      <button onclick="createInvoice(true)"  class="btn btn-primary">✉️ 作成してメール送信</button>
    </div>
  </div>
</div>

<script>
// ── Modal ──────────────────────────────────────────────────────────────
function openCreateModal() {
  document.getElementById('createModal').classList.add('active');
  document.getElementById('c_customer_email').focus();
}
function closeCreateModal() {
  document.getElementById('createModal').classList.remove('active');
  document.getElementById('createError').style.display = 'none';
  document.getElementById('createSuccess').style.display = 'none';
}
document.getElementById('createModal').addEventListener('click', e => {
  if (e.target === document.getElementById('createModal')) closeCreateModal();
});

// ── Create invoice ─────────────────────────────────────────────────────
async function createInvoice(sendEmail) {
  const errEl = document.getElementById('createError');
  const succEl = document.getElementById('createSuccess');
  errEl.style.display = 'none';
  succEl.style.display = 'none';

  const params = new URLSearchParams({
    customer_name:  document.getElementById('c_customer_name').value.trim(),
    customer_email: document.getElementById('c_customer_email').value.trim(),
    amount_jpy:     document.getElementById('c_amount_jpy').value,
    currency:       document.getElementById('c_currency').value,
    description:    document.getElementById('c_description').value.trim(),
    due_date:       document.getElementById('c_due_date').value,
    note:           document.getElementById('c_note').value.trim(),
  });

  const r = await fetch('/merchant/index.php?page=invoice-create', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: params.toString(),
  });
  const d = await r.json();

  if (!d.ok) {
    errEl.textContent = d.error;
    errEl.style.display = 'block';
    return;
  }

  if (sendEmail && document.getElementById('c_customer_email').value.trim()) {
    const r2 = await fetch('/merchant/index.php?page=invoice-send', {
      method: 'POST',
      headers: {'Content-Type':'application/x-www-form-urlencoded'},
      body: 'invoice_id=' + d.invoice_id,
    });
    const d2 = await r2.json();
    succEl.innerHTML = d2.ok
      ? `✅ ${d.invoice_no} を作成しメール送信しました。<br>決済URL: <a href="${d2.pay_url}" target="_blank">${d2.pay_url}</a>`
      : `✅ ${d.invoice_no} を作成しました。(メール送信エラー: ${d2.warning || d2.error})`;
  } else {
    succEl.innerHTML = `✅ ${d.invoice_no} を作成しました（下書き）。メールアドレスがある場合は一覧から送信できます。`;
  }
  succEl.style.display = 'block';
  setTimeout(() => location.reload(), 2000);
}

// ── Send email ─────────────────────────────────────────────────────────
async function sendInvoice(id, invoiceNo) {
  if (!confirm(`${invoiceNo} の決済URLをメールで送信しますか?`)) return;
  const r = await fetch('/merchant/index.php?page=invoice-send', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'invoice_id=' + id,
  });
  const d = await r.json();
  if (d.ok) {
    showToast(d.message, '');
    setTimeout(() => location.reload(), 1500);
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}

// ── Copy/show URL ──────────────────────────────────────────────────────
async function copyLink(id) {
  const r = await fetch('/merchant/index.php?page=invoice-send', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'invoice_id=' + id,
  });
  const d = await r.json();
  if (d.pay_url) {
    navigator.clipboard.writeText(d.pay_url).then(() => {
      showToast('決済URLをコピーしました', '');
    }).catch(() => {
      prompt('決済URLをコピーしてください:', d.pay_url);
    });
  } else {
    showToast(d.error || 'URLの取得に失敗しました', 'error');
  }
}

// ── Cancel invoice ─────────────────────────────────────────────────────
async function cancelInvoice(id, invoiceNo) {
  if (!confirm(`${invoiceNo} をキャンセルしますか?`)) return;
  const r = await fetch('/merchant/index.php?page=invoice-cancel', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'invoice_id=' + id,
  });
  const d = await r.json();
  showToast(d.message || d.error, d.ok ? '' : 'error');
  if (d.ok) setTimeout(() => location.reload(), 1200);
}

// ── Toast helper (fallback if not in layout) ───────────────────────────
if (typeof showToast === 'undefined') {
  window.showToast = function(msg, type) { alert(msg); };
}
</script>
