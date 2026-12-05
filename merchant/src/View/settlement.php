<?php
$monthNames = [
    1=>'1月',2=>'2月',3=>'3月',4=>'4月',5=>'5月',6=>'6月',
    7=>'7月',8=>'8月',9=>'9月',10=>'10月',11=>'11月',12=>'12月',
];
$settlStatusLabels = [
    'pending'    => ['label'=>'処理中',    'class'=>'badge-warning'],
    'unpaid'     => ['label'=>'未払い',    'class'=>'badge-warning'],
    'notified'   => ['label'=>'通知済み',  'class'=>'badge-warning'],
    'partial'    => ['label'=>'一部入金',  'class'=>'badge-warning'],
    'paid'       => ['label'=>'入金済み',  'class'=>'badge-success'],
    'overdue'    => ['label'=>'期限超過',  'class'=>'badge-danger'],
    'cancelled'  => ['label'=>'キャンセル','class'=>'badge-danger'],
];
?>

<style>
.summary-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:24px; }
@media(max-width:700px){ .summary-grid { grid-template-columns:1fr 1fr; } }
@media(max-width:420px){ .summary-grid { grid-template-columns:1fr; } }
.summary-card { background:var(--card-bg,#fff); border:1px solid #dee2e6; border-radius:12px;
                padding:20px; }
.summary-card-label { font-size:12px; color:#6c757d; margin-bottom:6px; }
.summary-card-val { font-size:22px; font-weight:700; }
.month-row { display:grid;
             grid-template-columns:80px 80px 110px 110px 110px 110px 1fr;
             gap:8px; align-items:center; padding:14px 16px;
             border-bottom:1px solid #f0f0f0; font-size:13px; }
.month-row:last-child { border-bottom:none; }
.month-row:hover { background:#f8f9fa; }
.month-header { font-weight:600; font-size:11px; color:#6c757d; text-transform:uppercase; }
.currency-pill { display:inline-block; padding:2px 8px; border-radius:20px; font-size:11px;
                 font-weight:600; background:#e9ecef; color:#495057; margin:1px; }
.badge-success { background:#d4edda; color:#155724; padding:3px 10px;
                 border-radius:20px; font-size:11px; }
.badge-warning { background:#fff3cd; color:#856404; padding:3px 10px;
                 border-radius:20px; font-size:11px; }
.badge-danger  { background:#f8d7da; color:#842029; padding:3px 10px;
                 border-radius:20px; font-size:11px; }
.filter-bar { display:flex; gap:10px; align-items:center; flex-wrap:wrap;
              margin-bottom:20px; }
.filter-bar select { padding:7px 10px; border:1px solid #dee2e6; border-radius:6px;
                     font-size:13px; background:var(--card-bg,#fff); color:var(--fg,#212529); }
.section-title { font-weight:700; font-size:15px; margin:24px 0 12px; }
.empty-state { text-align:center; padding:40px 24px; color:#adb5bd; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:20px;">
  <a href="/merchant/index.php?page=dashboard">ダッシュボード</a>
  <span style="margin:0 6px;color:#adb5bd;">›</span>
  <span>精算管理</span>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
  <h2 style="margin:0;font-size:20px;">💰 精算管理</h2>
</div>

<!-- Filter bar -->
<div class="filter-bar">
  <label style="font-size:13px;font-weight:500;">対象年:</label>
  <select id="filterYear" onchange="applyFilter()">
    <?php foreach ($availableYears as $y): ?>
    <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?>年</option>
    <?php endforeach; ?>
  </select>

  <label style="font-size:13px;font-weight:500;">月:</label>
  <select id="filterMonth" onchange="applyFilter()">
    <option value="0" <?= $month === 0 ? 'selected' : '' ?>>全月</option>
    <?php foreach ($monthNames as $mn => $ml): ?>
    <option value="<?= $mn ?>" <?= $mn === $month ? 'selected' : '' ?>><?= $ml ?></option>
    <?php endforeach; ?>
  </select>

  <a href="/merchant/index.php?page=settlement-export&year=<?= $year ?>&month=<?= $month ?>"
     class="btn btn-outline" style="font-size:12px;">📥 CSVエクスポート</a>
</div>

<!-- Year total summary -->
<div class="summary-grid">
  <div class="summary-card">
    <div class="summary-card-label">総決済件数</div>
    <div class="summary-card-val"><?= number_format((int)($yearTotal['total_payments'] ?? 0)) ?><span style="font-size:14px;font-weight:400;"> 件</span></div>
  </div>
  <div class="summary-card">
    <div class="summary-card-label">総決済額 (JPY)</div>
    <div class="summary-card-val">¥<?= number_format((int)($yearTotal['total_gross'] ?? 0)) ?></div>
  </div>
  <div class="summary-card">
    <div class="summary-card-label">総手数料</div>
    <div class="summary-card-val" style="color:#e74c3c;">¥<?= number_format((int)($yearTotal['total_fees'] ?? 0)) ?></div>
  </div>
  <div class="summary-card">
    <div class="summary-card-label">純入金額 (JPY)</div>
    <div class="summary-card-val" style="color:#27ae60;">¥<?= number_format((int)($yearTotal['total_net'] ?? 0)) ?></div>
  </div>
</div>

<!-- Currency breakdown -->
<?php if ($currencyBreakdown): ?>
<div class="section-title">通貨別内訳</div>
<div class="card" style="overflow-x:auto;margin-bottom:24px;">
  <table style="width:100%;border-collapse:collapse;font-size:13px;">
    <thead>
      <tr style="border-bottom:2px solid #dee2e6;">
        <th style="padding:10px 14px;text-align:left;">通貨</th>
        <th style="padding:10px 14px;text-align:right;">件数</th>
        <th style="padding:10px 14px;text-align:right;">決済額(JPY)</th>
        <th style="padding:10px 14px;text-align:right;">決済額(暗号資産)</th>
        <th style="padding:10px 14px;text-align:right;">手数料(JPY)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($currencyBreakdown as $cb): ?>
      <tr style="border-bottom:1px solid #f0f0f0;">
        <td style="padding:10px 14px;font-weight:600;">
          <span class="currency-pill"><?= htmlspecialchars($cb['currency']) ?></span>
        </td>
        <td style="padding:10px 14px;text-align:right;"><?= number_format((int)$cb['count']) ?></td>
        <td style="padding:10px 14px;text-align:right;">¥<?= number_format((int)$cb['gross_jpy']) ?></td>
        <td style="padding:10px 14px;text-align:right;font-family:monospace;font-size:12px;">
          <?= number_format((float)($cb['total_crypto'] ?? 0), 8) ?>
        </td>
        <td style="padding:10px 14px;text-align:right;color:#e74c3c;">¥<?= number_format((int)$cb['fee_jpy']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- Monthly breakdown -->
<div class="section-title">月別サマリー</div>
<?php if (empty($monthlySummaries)): ?>
<div class="empty-state card">
  <div style="font-size:36px;margin-bottom:10px;">📊</div>
  <div>選択した期間に完了した決済がありません</div>
</div>
<?php else: ?>
<div class="card" style="overflow-x:auto;margin-bottom:24px;">
  <!-- Header row -->
  <div class="month-row month-header" style="background:#f8f9fa;">
    <div>年</div><div>月</div>
    <div style="text-align:right;">件数</div>
    <div style="text-align:right;">決済額</div>
    <div style="text-align:right;">手数料</div>
    <div style="text-align:right;">純入金額</div>
    <div>通貨</div>
  </div>
  <?php foreach ($monthlySummaries as $ms): ?>
  <div class="month-row">
    <div><?= $ms['y'] ?>年</div>
    <div><?= $monthNames[(int)$ms['m']] ?></div>
    <div style="text-align:right;"><?= number_format((int)$ms['payment_count']) ?></div>
    <div style="text-align:right;">¥<?= number_format((int)$ms['gross_jpy']) ?></div>
    <div style="text-align:right;color:#e74c3c;">¥<?= number_format((int)$ms['fee_jpy']) ?></div>
    <div style="text-align:right;color:#27ae60;font-weight:600;">¥<?= number_format((int)$ms['net_jpy']) ?></div>
    <div>
      <?php foreach (explode(',', $ms['currencies'] ?? '') as $cur): ?>
        <?php if ($cur): ?><span class="currency-pill"><?= htmlspecialchars($cur) ?></span><?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Admin settlement records -->
<div class="section-title">精算履歴（管理者発行）</div>
<?php if (empty($settlements)): ?>
<div class="empty-state card">
  <div style="font-size:36px;margin-bottom:10px;">🧾</div>
  <div style="margin-bottom:6px;">管理者からの精算記録がありません</div>
  <div style="font-size:12px;color:#adb5bd;">精算は毎月管理者によって処理されます</div>
</div>
<?php else: ?>
<div class="card" style="overflow-x:auto;">
  <table style="width:100%;border-collapse:collapse;font-size:13px;">
    <thead>
      <tr style="border-bottom:2px solid #dee2e6;background:#f8f9fa;">
        <th style="padding:10px 14px;text-align:left;">対象月</th>
        <th style="padding:10px 14px;text-align:right;">決済総額(JPY)</th>
        <th style="padding:10px 14px;text-align:right;">請求手数料(JPY)</th>
        <th style="padding:10px 14px;text-align:right;">入金済額(JPY)</th>
        <th style="padding:10px 14px;text-align:left;">ステータス</th>
        <th style="padding:10px 14px;text-align:left;">備考</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($settlements as $s): ?>
      <?php
      $stSt = $settlStatusLabels[$s['status']] ?? ['label'=>$s['status'],'class'=>'badge-warning'];
      // billing_period is 'YYYY-MM' format
      $period = $s['billing_period'] ?? '';
      $dueDate = $s['due_date'] ? date('Y/m/d', strtotime($s['due_date'])) : '—';
      ?>
      <tr style="border-bottom:1px solid #f0f0f0;">
        <td style="padding:10px 14px;"><?= htmlspecialchars($period) ?><br><span style="font-size:11px;color:#6c757d;">期限: <?= $dueDate ?></span></td>
        <td style="padding:10px 14px;text-align:right;">¥<?= number_format((int)($s['total_sales_jpy'] ?? 0)) ?></td>
        <td style="padding:10px 14px;text-align:right;color:#e74c3c;">¥<?= number_format((int)($s['invoice_amount_jpy'] ?? 0)) ?></td>
        <td style="padding:10px 14px;text-align:right;font-weight:600;color:#27ae60;">¥<?= number_format((int)($s['paid_amount_jpy'] ?? 0)) ?></td>
        <td style="padding:10px 14px;"><span class="<?= $stSt['class'] ?>"><?= $stSt['label'] ?></span></td>
        <td style="padding:10px 14px;color:#6c757d;font-size:12px;"><?= htmlspecialchars($s['memo'] ?? '') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<script>
function applyFilter() {
  const year  = document.getElementById('filterYear').value;
  const month = document.getElementById('filterMonth').value;
  window.location.href = '/merchant/index.php?page=settlement&year=' + year + '&month=' + month;
}
</script>
