<?php
$monthNames = [
    1=>'1月',2=>'2月',3=>'3月',4=>'4月',5=>'5月',6=>'6月',
    7=>'7月',8=>'8月',9=>'9月',10=>'10月',11=>'11月',12=>'12月',
];
$settlStatusLabels = [
    'pending'    => ['label'=>'処理中',    'icon'=>'⟳', 'color'=>'#f59e0b','bg'=>'#fff7ed'],
    'unpaid'     => ['label'=>'未払い',    'icon'=>'⏳', 'color'=>'#f59e0b','bg'=>'#fff7ed'],
    'notified'   => ['label'=>'通知済み',  'icon'=>'✉',  'color'=>'#3b82f6','bg'=>'#eff6ff'],
    'partial'    => ['label'=>'一部入金',  'icon'=>'◑',  'color'=>'#3b82f6','bg'=>'#eff6ff'],
    'paid'       => ['label'=>'入金済み',  'icon'=>'✓',  'color'=>'#22c55e','bg'=>'#f0fdf4'],
    'overdue'    => ['label'=>'期限超過',  'icon'=>'!',  'color'=>'#ef4444','bg'=>'#fef2f2'],
    'cancelled'  => ['label'=>'キャンセル','icon'=>'×',  'color'=>'#94a3b8','bg'=>'#f1f5f9'],
];
?>
<style>
/* ── KPI Cards ───────────────────────────────────────────── */
.merch-kpi-grid {
  display:grid;
  grid-template-columns:repeat(4,1fr);
  gap:14px;
  margin-bottom:24px;
}
@media(max-width:800px){ .merch-kpi-grid{grid-template-columns:1fr 1fr;} }
@media(max-width:460px){ .merch-kpi-grid{grid-template-columns:1fr;} }

.merch-kpi {
  background:var(--card-bg,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:12px;
  padding:18px 20px;
  position:relative;
  overflow:hidden;
  box-shadow:0 1px 4px rgba(0,0,0,.04);
}
.merch-kpi-top {
  position:absolute;
  top:0;left:0;right:0;
  height:3px;
  border-radius:12px 12px 0 0;
}
.merch-kpi-label { font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:var(--text-muted,#9ca3af);margin-bottom:8px; }
.merch-kpi-val   { font-size:21px;font-weight:800;line-height:1.1;color:var(--text,#111827);letter-spacing:-.03em; }
.merch-kpi-sub   { font-size:12px;color:var(--text-secondary,#6b7280);margin-top:4px; }

/* ── Filter bar ──────────────────────────────────────────── */
.merch-filter {
  display:flex;
  align-items:center;
  gap:10px;
  flex-wrap:wrap;
  margin-bottom:20px;
  background:var(--card-bg,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:10px;
  padding:12px 16px;
  box-shadow:0 1px 3px rgba(0,0,0,.03);
}
.merch-filter label { font-size:12px;font-weight:600;color:var(--text-muted,#9ca3af); }
.merch-filter select {
  padding:6px 10px;
  border:1px solid var(--border,#e5e7eb);
  border-radius:6px;
  font-size:13px;
  background:var(--card-bg,#fff);
  color:var(--text,#111827);
}

/* ── Section headers ─────────────────────────────────────── */
.section-title {
  font-weight:700;
  font-size:14px;
  color:var(--text,#111827);
  margin:24px 0 10px;
  display:flex;
  align-items:center;
  gap:8px;
}
.section-pill {
  display:inline-flex;
  align-items:center;
  justify-content:center;
  min-width:22px;
  height:22px;
  padding:0 6px;
  background:var(--bg-secondary,#f1f5f9);
  border-radius:999px;
  font-size:11px;
  font-weight:600;
  color:var(--text-secondary,#6b7280);
}

/* ── Currency cards ──────────────────────────────────────── */
.currency-cards {
  display:grid;
  grid-template-columns:repeat(auto-fill,minmax(200px,1fr));
  gap:12px;
  margin-bottom:20px;
}
.currency-card {
  background:var(--card-bg,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:10px;
  padding:14px 16px;
  display:flex;
  align-items:flex-start;
  gap:12px;
}
.currency-icon {
  width:36px;height:36px;
  border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:800;
  flex-shrink:0;
}
.currency-card-name  { font-weight:700;font-size:13px;color:var(--text,#111827);margin-bottom:2px; }
.currency-card-jpy   { font-size:16px;font-weight:800;color:var(--text,#111827);letter-spacing:-.02em; }
.currency-card-count { font-size:11px;color:var(--text-muted,#9ca3af);margin-top:2px; }

/* ── Monthly summary table ───────────────────────────────── */
.month-table { width:100%;border-collapse:collapse;font-size:13px; }
.month-table thead th {
  padding:10px 14px;
  text-align:left;
  font-size:11px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;
  color:var(--text-muted,#9ca3af);
  background:var(--bg-secondary,#f9fafb);
  border-bottom:1px solid var(--border,#e5e7eb);
  white-space:nowrap;
}
.month-table tbody tr { border-bottom:1px solid var(--border,#e5e7eb); }
.month-table tbody tr:last-child { border-bottom:none; }
.month-table tbody tr:hover { background:rgba(0,0,0,.02); }
.month-table tbody td { padding:11px 14px;vertical-align:middle; }

/* ── Invoice status pill ─────────────────────────────────── */
.inv-status-pill {
  display:inline-flex;align-items:center;gap:4px;
  padding:3px 9px;border-radius:999px;
  font-size:11px;font-weight:700;
  white-space:nowrap;
}

/* ── Empty state ─────────────────────────────────────────── */
.empty-state {
  text-align:center;
  padding:44px 24px;
  color:var(--text-muted,#9ca3af);
}
.empty-state svg { margin:0 auto 14px;display:block;opacity:.35; }
</style>

<!-- Page heading -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
  <h2 style="margin:0;font-size:20px;font-weight:800;color:var(--text,#111827)">精算管理</h2>
  <div class="merch-filter" style="margin-bottom:0;padding:8px 12px">
    <label>対象年</label>
    <select id="filterYear" onchange="applyFilter()">
      <?php foreach ($availableYears as $y): ?>
      <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?>年</option>
      <?php endforeach; ?>
    </select>
    <label>月</label>
    <select id="filterMonth" onchange="applyFilter()">
      <option value="0" <?= $month === 0 ? 'selected' : '' ?>>全月</option>
      <?php foreach ($monthNames as $mn => $ml): ?>
      <option value="<?= $mn ?>" <?= $mn === $month ? 'selected' : '' ?>><?= $ml ?></option>
      <?php endforeach; ?>
    </select>
    <a href="/merchant/index.php?page=settlement-export&year=<?= $year ?>&month=<?= $month ?>" class="btn btn-outline" style="font-size:12px;padding:5px 10px">
      <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:3px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      CSV
    </a>
  </div>
</div>

<!-- KPI Cards -->
<div class="merch-kpi-grid">
  <div class="merch-kpi">
    <div class="merch-kpi-top" style="background:var(--primary,#6366f1)"></div>
    <div class="merch-kpi-label">総決済件数</div>
    <div class="merch-kpi-val"><?= number_format((int)($yearTotal['total_payments'] ?? 0)) ?><span style="font-size:14px;font-weight:400"> 件</span></div>
    <div class="merch-kpi-sub"><?= $year ?>年 <?= $month ? $monthNames[$month].'のみ' : '累計' ?></div>
  </div>
  <div class="merch-kpi">
    <div class="merch-kpi-top" style="background:#3b82f6"></div>
    <div class="merch-kpi-label">総決済額</div>
    <div class="merch-kpi-val">¥<?= number_format((int)($yearTotal['total_gross'] ?? 0)) ?></div>
    <div class="merch-kpi-sub">JPY換算合計</div>
  </div>
  <div class="merch-kpi">
    <div class="merch-kpi-top" style="background:#f59e0b"></div>
    <div class="merch-kpi-label">手数料合計</div>
    <div class="merch-kpi-val" style="color:#b45309">¥<?= number_format((int)($yearTotal['total_fees'] ?? 0)) ?></div>
    <div class="merch-kpi-sub">差し引かれる金額</div>
  </div>
  <div class="merch-kpi">
    <div class="merch-kpi-top" style="background:#22c55e"></div>
    <div class="merch-kpi-label">純入金額</div>
    <div class="merch-kpi-val" style="color:#15803d">¥<?= number_format((int)($yearTotal['total_net'] ?? 0)) ?></div>
    <div class="merch-kpi-sub">手数料差引後</div>
  </div>
</div>

<!-- Currency breakdown as cards -->
<?php if ($currencyBreakdown): ?>
<div class="section-title">
  <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
  通貨別内訳
</div>
<?php
$currencyColors = [
    'BTC'  => ['bg'=>'#fff7ed','icon-bg'=>'#f59e0b','color'=>'#92400e'],
    'ETH'  => ['bg'=>'#eff6ff','icon-bg'=>'#3b82f6','color'=>'#1e3a8a'],
    'XRP'  => ['bg'=>'#faf5ff','icon-bg'=>'#8b5cf6','color'=>'#4c1d95'],
    'USDT' => ['bg'=>'#f0fdf4','icon-bg'=>'#22c55e','color'=>'#14532d'],
];
?>
<div class="currency-cards">
  <?php foreach ($currencyBreakdown as $cb): ?>
  <?php $cc = $currencyColors[$cb['currency']] ?? ['bg'=>'#f8fafc','icon-bg'=>'#64748b','color'=>'#334155']; ?>
  <div class="currency-card">
    <div class="currency-icon" style="background:<?= $cc['icon-bg'] ?>;color:#fff"><?= htmlspecialchars($cb['currency']) ?></div>
    <div>
      <div class="currency-card-name"><?= htmlspecialchars($cb['currency']) ?></div>
      <div class="currency-card-jpy">¥<?= number_format((int)$cb['gross_jpy']) ?></div>
      <div class="currency-card-count">
        <?= number_format((int)$cb['count']) ?> 件
        &nbsp;·&nbsp;手数料 ¥<?= number_format((int)$cb['fee_jpy']) ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Monthly breakdown -->
<div class="section-title">
  <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
  月別サマリー
  <span class="section-pill"><?= count($monthlySummaries ?? []) ?></span>
</div>
<?php if (empty($monthlySummaries)): ?>
<div class="card empty-state">
  <svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
  <div style="font-weight:600;color:var(--text-secondary,#6b7280)">選択した期間に完了した決済がありません</div>
</div>
<?php else: ?>
<div class="card" style="overflow:hidden;padding:0;margin-bottom:24px">
  <div style="overflow-x:auto">
  <table class="month-table">
    <thead>
      <tr>
        <th>年月</th>
        <th style="text-align:right">件数</th>
        <th style="text-align:right">決済額</th>
        <th style="text-align:right">手数料</th>
        <th style="text-align:right">純入金額</th>
        <th>通貨</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($monthlySummaries as $ms): ?>
      <tr>
        <td style="font-weight:600;white-space:nowrap"><?= $ms['y'] ?>年 <?= $monthNames[(int)$ms['m']] ?></td>
        <td style="text-align:right;color:var(--text-secondary)"><?= number_format((int)$ms['payment_count']) ?> 件</td>
        <td style="text-align:right;font-variant-numeric:tabular-nums">¥<?= number_format((int)$ms['gross_jpy']) ?></td>
        <td style="text-align:right;color:#f59e0b;font-variant-numeric:tabular-nums">¥<?= number_format((int)$ms['fee_jpy']) ?></td>
        <td style="text-align:right;font-weight:700;color:#15803d;font-variant-numeric:tabular-nums">¥<?= number_format((int)$ms['net_jpy']) ?></td>
        <td>
          <?php foreach (array_filter(explode(',', $ms['currencies'] ?? '')) as $cur): ?>
          <span style="display:inline-flex;align-items:center;padding:2px 7px;background:var(--bg-secondary,#f1f5f9);border-radius:999px;font-size:11px;font-weight:700;margin:1px"><?= htmlspecialchars($cur) ?></span>
          <?php endforeach; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<!-- Admin settlement invoices -->
<div class="section-title">
  <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
  請求書（管理者発行）
  <span class="section-pill"><?= count($settlements ?? []) ?></span>
</div>
<?php if (empty($settlements)): ?>
<div class="card empty-state">
  <svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
  <div style="font-weight:600;color:var(--text-secondary,#6b7280);margin-bottom:4px">請求書はまだありません</div>
  <div style="font-size:12px">精算は毎月管理者によって処理されます</div>
</div>
<?php else: ?>
<div class="card" style="overflow:hidden;padding:0">
  <div style="overflow-x:auto">
  <table class="month-table">
    <thead>
      <tr>
        <th>請求書番号</th>
        <th>対象月</th>
        <th style="text-align:right">売上合計</th>
        <th style="text-align:right">請求手数料</th>
        <th style="text-align:right">入金済</th>
        <th>支払期限</th>
        <th style="text-align:center">ステータス</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($settlements as $s): ?>
      <?php
        $stSt = $settlStatusLabels[$s['status']] ?? ['label'=>$s['status'],'icon'=>'?','color'=>'#6b7280','bg'=>'#f9fafb'];
        $dueDate = $s['due_date'] ? date('Y/m/d', strtotime($s['due_date'])) : '—';
        $isOver  = $s['due_date'] && $s['status'] !== 'paid' && $s['status'] !== 'cancelled' && strtotime($s['due_date']) < time();
      ?>
      <tr>
        <td>
          <span style="font-family:ui-monospace,monospace;font-size:12px;font-weight:600;color:var(--text-secondary)">
            <?= htmlspecialchars($s['invoice_no'] ?? '—') ?>
          </span>
        </td>
        <td style="font-weight:600"><?= htmlspecialchars($s['billing_period'] ?? '—') ?></td>
        <td style="text-align:right;font-variant-numeric:tabular-nums">¥<?= number_format((int)($s['total_sales_jpy'] ?? 0)) ?></td>
        <td style="text-align:right;font-variant-numeric:tabular-nums;color:#f59e0b;font-weight:600">¥<?= number_format((int)($s['invoice_amount_jpy'] ?? 0)) ?></td>
        <td style="text-align:right;font-variant-numeric:tabular-nums;color:#15803d;font-weight:700">¥<?= number_format((int)($s['paid_amount_jpy'] ?? 0)) ?></td>
        <td>
          <span style="font-size:12px;<?= $isOver ? 'color:#ef4444;font-weight:600' : 'color:var(--text-secondary)' ?>">
            <?= $isOver ? '⚠ ' : '' ?><?= $dueDate ?>
          </span>
        </td>
        <td style="text-align:center">
          <span class="inv-status-pill" style="color:<?= $stSt['color'] ?>;background:<?= $stSt['bg'] ?>">
            <?= $stSt['icon'] ?>&nbsp;<?= $stSt['label'] ?>
          </span>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<script>
function applyFilter() {
  const year  = document.getElementById('filterYear').value;
  const month = document.getElementById('filterMonth').value;
  window.location.href = '/merchant/index.php?page=settlement&year=' + year + '&month=' + month;
}
</script>
