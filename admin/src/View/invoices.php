<?php declare(strict_types=1);
// Variables from InvoiceController::index()
// $invoices    — array of invoice rows (with merchant_name, merchant_code)
// $counts      — ['all'=>N, 'draft'=>N, 'sent'=>N, 'paid'=>N, 'expired'=>N, 'cancelled'=>N]
// $total       — int total matching rows
// $totalPages  — int
// $page        — int current page
// $status      — string active filter
// $search      — string
// $merchant    — string
// $dateFrom    — string
// $dateTo      — string

$statusLabels = [
    'draft'     => ['label' => '下書き',   'class' => 'badge-secondary'],
    'sent'      => ['label' => '送付済み', 'class' => 'badge-info'],
    'paid'      => ['label' => '入金済み', 'class' => 'badge-success'],
    'expired'   => ['label' => '期限切れ', 'class' => 'badge-warning'],
    'cancelled' => ['label' => 'キャンセル','class' => 'badge-danger'],
];

function invoiceQs(array $overrides = []): string {
    global $status, $search, $merchant, $dateFrom, $dateTo, $page;
    $base = [
        'page'     => 'invoices',
        'status'   => $status,
        'q'        => $search,
        'merchant' => $merchant,
        'from'     => $dateFrom,
        'to'       => $dateTo,
        'p'        => $page,
    ];
    return http_build_query(array_filter(array_merge($base, $overrides), fn($v) => $v !== '' && $v !== null));
}
?>

<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
    請求書管理
  </div>
  <div class="action-bar-actions">
    <a href="index.php?<?= invoiceQs(['page' => 'invoices-export', 'p' => null]) ?>" class="btn btn-secondary btn-sm">
      <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      CSVエクスポート
    </a>
  </div>
</div>

<!-- Status tabs -->
<div class="tabs" style="margin-bottom:20px">
  <?php
  $tabs = [
    ''          => ['全件',     $counts['all']       ?? 0],
    'sent'      => ['送付済み', $counts['sent']      ?? 0],
    'paid'      => ['入金済み', $counts['paid']      ?? 0],
    'draft'     => ['下書き',   $counts['draft']     ?? 0],
    'expired'   => ['期限切れ', $counts['expired']   ?? 0],
    'cancelled' => ['キャンセル',$counts['cancelled'] ?? 0],
  ];
  foreach ($tabs as $key => [$label, $cnt]):
  ?>
    <a class="tab <?= $status === $key ? 'is-active' : '' ?>"
       href="index.php?<?= invoiceQs(['status' => $key, 'p' => 1]) ?>">
      <?= $label ?>
      <?php if ($cnt > 0): ?>
        <span class="badge" style="margin-left:4px"><?= number_format($cnt) ?></span>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Filter bar -->
<form method="GET" action="index.php" class="filter-bar" style="margin-bottom:16px">
  <input type="hidden" name="page" value="invoices">
  <?php if ($status): ?><input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>"><?php endif; ?>

  <input type="text" name="q" class="form-input" style="width:220px"
    placeholder="請求書番号 / 顧客名 / メール"
    value="<?= htmlspecialchars($search) ?>">

  <input type="text" name="merchant" class="form-input" style="width:180px"
    placeholder="加盟店名 / コード"
    value="<?= htmlspecialchars($merchant) ?>">

  <input type="date" name="from" class="form-input" style="width:140px"
    value="<?= htmlspecialchars($dateFrom) ?>">
  <span style="color:var(--text-muted);font-size:12px">〜</span>
  <input type="date" name="to" class="form-input" style="width:140px"
    value="<?= htmlspecialchars($dateTo) ?>">

  <button type="submit" class="btn btn-secondary btn-sm">絞り込み</button>
  <?php if ($search || $merchant || $dateFrom || $dateTo): ?>
    <a href="index.php?page=invoices<?= $status ? '&status='.urlencode($status) : '' ?>" class="btn btn-ghost btn-sm">クリア</a>
  <?php endif; ?>
</form>

<!-- Table -->
<div class="card" style="overflow:hidden">
  <?php if (empty($invoices)): ?>
    <div style="text-align:center;padding:48px;color:var(--text-muted)">
      <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;opacity:.4"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      <p style="margin:0">請求書が見つかりません</p>
    </div>
  <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>請求書番号</th>
          <th>加盟店</th>
          <th>顧客</th>
          <th style="text-align:right">金額</th>
          <th>通貨</th>
          <th>ステータス</th>
          <th>支払期限</th>
          <th>作成日</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($invoices as $inv): ?>
        <?php
          $sl = $statusLabels[$inv['status']] ?? ['label' => $inv['status'], 'class' => 'badge-secondary'];
          $isPaid    = $inv['status'] === 'paid';
          $isExpired = $inv['status'] === 'expired';
          $duePast   = $inv['due_date'] && !$isPaid && strtotime($inv['due_date']) < time();
        ?>
        <tr>
          <td>
            <span style="font-family:monospace;font-size:12px;color:var(--text-secondary)">
              <?= htmlspecialchars($inv['invoice_no']) ?>
            </span>
          </td>
          <td>
            <a href="index.php?page=merchant-detail&id=<?= $inv['merchant_id'] ?>" style="color:var(--accent)">
              <?= htmlspecialchars($inv['merchant_name']) ?>
            </a>
            <div style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($inv['merchant_code']) ?></div>
          </td>
          <td>
            <?= htmlspecialchars($inv['customer_name'] ?? '—') ?>
            <?php if (!empty($inv['customer_email'])): ?>
              <div style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($inv['customer_email']) ?></div>
            <?php endif; ?>
          </td>
          <td style="text-align:right;font-weight:600">
            <?= $inv['amount_jpy'] > 0 ? '¥' . number_format((int)$inv['amount_jpy']) : '—' ?>
          </td>
          <td style="font-size:12px;color:var(--text-secondary)">
            <?= htmlspecialchars($inv['currency'] ?? '—') ?>
          </td>
          <td>
            <span class="badge <?= $sl['class'] ?>"><?= $sl['label'] ?></span>
            <?php if ($isPaid && $inv['paid_at']): ?>
              <div style="font-size:11px;color:var(--text-muted)">
                <?= date('m/d H:i', strtotime($inv['paid_at'])) ?>
              </div>
            <?php endif; ?>
          </td>
          <td style="<?= $duePast ? 'color:var(--red);font-weight:600' : '' ?>">
            <?= $inv['due_date'] ? date('Y/m/d', strtotime($inv['due_date'])) : '—' ?>
          </td>
          <td style="font-size:12px;color:var(--text-muted)">
            <?= date('Y/m/d', strtotime($inv['created_at'])) ?>
          </td>
          <td>
            <button class="btn btn-ghost btn-sm"
                    onclick="showInvoiceDetail(<?= $inv['id'] ?>)"
                    title="詳細">
              <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px;display:flex;gap:4px;justify-content:flex-end">
  <?php if ($page > 1): ?>
    <a href="index.php?<?= invoiceQs(['p' => $page - 1]) ?>" class="btn btn-ghost btn-sm">前へ</a>
  <?php endif; ?>
  <?php
  $start = max(1, $page - 2);
  $end   = min($totalPages, $page + 2);
  for ($i = $start; $i <= $end; $i++):
  ?>
    <a href="index.php?<?= invoiceQs(['p' => $i]) ?>"
       class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>">
      <?= $i ?>
    </a>
  <?php endfor; ?>
  <?php if ($page < $totalPages): ?>
    <a href="index.php?<?= invoiceQs(['p' => $page + 1]) ?>" class="btn btn-ghost btn-sm">次へ</a>
  <?php endif; ?>
</div>
<div style="text-align:right;font-size:12px;color:var(--text-muted);margin-top:8px">
  全 <?= number_format($total) ?> 件中 <?= number_format(($page - 1) * 25 + 1) ?>〜<?= number_format(min($page * 25, $total)) ?> 件表示
</div>
<?php endif; ?>

<!-- Detail modal -->
<div id="invoiceDetailModal" class="modal-overlay">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <h3 id="invoiceDetailTitle">請求書詳細</h3>
      <button class="modal-close" onclick="closeInvoiceDetail()">×</button>
    </div>
    <div class="modal-body" id="invoiceDetailBody">
      <div style="text-align:center;padding:24px;color:var(--text-muted)">読み込み中…</div>
    </div>
  </div>
</div>

<script>
const STATUS_LABELS = {
  draft:     { label: '下書き',    cls: 'badge-secondary' },
  sent:      { label: '送付済み',  cls: 'badge-info' },
  paid:      { label: '入金済み',  cls: 'badge-success' },
  expired:   { label: '期限切れ', cls: 'badge-warning' },
  cancelled: { label: 'キャンセル', cls: 'badge-danger' },
};

async function showInvoiceDetail(id) {
  document.getElementById('invoiceDetailModal').classList.add('is-open');
  document.getElementById('invoiceDetailBody').innerHTML =
    '<div style="text-align:center;padding:24px;color:var(--text-muted)">読み込み中…</div>';

  try {
    const res = await fetch(`index.php?page=invoices-detail&id=${id}`);
    const inv = await res.json();
    renderInvoiceDetail(inv);
  } catch (e) {
    document.getElementById('invoiceDetailBody').innerHTML =
      '<p style="color:var(--red)">読み込みエラーが発生しました。</p>';
  }
}

function renderInvoiceDetail(inv) {
  const sl = STATUS_LABELS[inv.status] ?? { label: inv.status, cls: 'badge-secondary' };
  document.getElementById('invoiceDetailTitle').textContent = `請求書 ${inv.invoice_no}`;

  const rows = [
    ['加盟店',    `<a href="index.php?page=merchant-detail&id=${inv.merchant_id}" style="color:var(--accent)">${esc(inv.merchant_name)}</a>`],
    ['顧客名',   esc(inv.customer_name  || '—')],
    ['顧客メール', inv.customer_email ? `<a href="mailto:${esc(inv.customer_email)}">${esc(inv.customer_email)}</a>` : '—'],
    ['金額(JPY)', inv.amount_jpy > 0 ? '¥' + Number(inv.amount_jpy).toLocaleString() : '—'],
    ['通貨',     esc(inv.currency || '—')],
    ['ステータス', `<span class="badge ${sl.cls}">${sl.label}</span>`],
    ['支払期限',  esc(inv.due_date || '—')],
    ['メール送信', esc(inv.email_sent_at || '未送信')],
    ['入金日時',  esc(inv.paid_at || '—')],
    ['備考',     inv.notes ? `<pre style="margin:0;white-space:pre-wrap;font-size:12px">${esc(inv.notes)}</pre>` : '—'],
    ['作成日時',  esc(inv.created_at)],
  ];

  document.getElementById('invoiceDetailBody').innerHTML = `
    <table style="width:100%;border-collapse:collapse">
      ${rows.map(([k, v]) => `
        <tr style="border-bottom:1px solid var(--border)">
          <td style="padding:10px 12px 10px 0;color:var(--text-secondary);font-size:13px;white-space:nowrap;width:110px">${k}</td>
          <td style="padding:10px 0;font-size:14px">${v}</td>
        </tr>
      `).join('')}
    </table>`;
}

function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function closeInvoiceDetail() {
  document.getElementById('invoiceDetailModal').classList.remove('is-open');
}

document.getElementById('invoiceDetailModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeInvoiceDetail();
});
</script>
