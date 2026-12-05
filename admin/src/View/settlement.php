<?php declare(strict_types=1);
// Variables from SettlementController::index()
// $invoices, $totalCount, $totalPages, $page, $q, $status, $ym, $stats

$statusLabels = [
    'unpaid'    => ['label' => '未入金',   'class' => 'badge-warning', 'icon' => '⏳'],
    'partial'   => ['label' => '一部入金', 'class' => 'badge-info',    'icon' => '◑'],
    'paid'      => ['label' => '入金済',   'class' => 'badge-active',  'icon' => '✓'],
    'overdue'   => ['label' => '期限超過', 'class' => 'badge-error',   'icon' => '!'],
    'cancelled' => ['label' => 'キャンセル','class'=> 'badge-secondary','icon' => '×'],
];

$totalAmt   = (int)($stats['total_amount']   ?? 0);
$paidAmt    = (int)($stats['paid_amount']    ?? 0);
$unpaidAmt  = (int)($stats['unpaid_amount']  ?? 0);
$overdueAmt = (int)($stats['overdue_amount'] ?? 0);
$paidPct    = $totalAmt > 0 ? round($paidAmt / $totalAmt * 100) : 0;
$unpaidPct  = $totalAmt > 0 ? round($unpaidAmt / $totalAmt * 100) : 0;
?>
<style>
/* ── KPI Cards ─────────────────────────────────────────── */
.kpi-grid {
  display:grid;
  grid-template-columns:repeat(4,1fr);
  gap:14px;
  margin-bottom:22px;
}
@media(max-width:900px){ .kpi-grid{grid-template-columns:1fr 1fr;} }
@media(max-width:500px){ .kpi-grid{grid-template-columns:1fr;} }

.kpi-card {
  background:var(--bg-card,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:12px;
  padding:18px 20px;
  position:relative;
  overflow:hidden;
  box-shadow:0 1px 4px rgba(0,0,0,.04);
  transition:box-shadow .15s;
}
.kpi-card:hover { box-shadow:0 4px 12px rgba(0,0,0,.08); }

.kpi-accent {
  position:absolute;
  top:0;left:0;right:0;
  height:3px;
  border-radius:12px 12px 0 0;
}
.kpi-label {
  font-size:11px;
  font-weight:600;
  letter-spacing:.06em;
  text-transform:uppercase;
  color:var(--text-muted,#9ca3af);
  margin-bottom:8px;
}
.kpi-value {
  font-size:22px;
  font-weight:800;
  line-height:1.1;
  color:var(--text,#111827);
  margin-bottom:6px;
  letter-spacing:-.03em;
}
.kpi-sub {
  font-size:12px;
  color:var(--text-secondary,#6b7280);
  margin-bottom:10px;
}
.kpi-bar-track {
  height:4px;
  background:var(--border,#e5e7eb);
  border-radius:4px;
  overflow:hidden;
}
.kpi-bar-fill {
  height:100%;
  border-radius:4px;
  transition:width .4s ease;
}

/* ── Invoice Table ─────────────────────────────────────── */
.inv-table {
  width:100%;
  border-collapse:collapse;
  font-size:13px;
}
.inv-table thead th {
  padding:11px 14px;
  text-align:left;
  font-size:11px;
  font-weight:600;
  letter-spacing:.05em;
  text-transform:uppercase;
  color:var(--text-muted,#9ca3af);
  background:var(--bg,#f9fafb);
  border-bottom:1px solid var(--border,#e5e7eb);
  white-space:nowrap;
}
.inv-table tbody tr {
  border-bottom:1px solid var(--border,#e5e7eb);
  transition:background .1s;
}
.inv-table tbody tr:last-child { border-bottom:none; }
.inv-table tbody tr:hover { background:var(--bg,rgba(0,0,0,.02)); }
.inv-table tbody td { padding:13px 14px; vertical-align:middle; }

.inv-no {
  font-family:ui-monospace,SFMono-Regular,monospace;
  font-size:12px;
  color:var(--text-secondary,#6b7280);
  font-weight:500;
}
.merchant-name {
  font-weight:600;
  color:var(--text,#111827);
  text-decoration:none;
}
.merchant-name:hover { color:var(--primary,#6366f1); }

.amount-cell { text-align:right; font-variant-numeric:tabular-nums; }
.amount-primary { font-weight:700; color:var(--primary,#6366f1); font-size:14px; }
.amount-muted   { color:var(--text-secondary,#6b7280); }

.due-date { font-size:12px; color:var(--text-secondary,#6b7280); }
.due-date.overdue { color:var(--red,#ef4444); font-weight:600; }

.status-pill {
  display:inline-flex;
  align-items:center;
  gap:4px;
  padding:3px 10px;
  border-radius:20px;
  font-size:11px;
  font-weight:600;
  white-space:nowrap;
}
.status-unpaid   { background:#fff7ed; color:#c2410c; }
.status-partial  { background:#eff6ff; color:#1d4ed8; }
.status-paid     { background:#f0fdf4; color:#15803d; }
.status-overdue  { background:#fef2f2; color:#b91c1c; }
.status-cancelled{ background:#f1f5f9; color:#64748b; }

.notify-sent   { font-size:11px; color:var(--green,#22c55e); display:flex; align-items:center; gap:3px; }
.notify-unsent { font-size:11px; color:var(--text-muted,#9ca3af); }

/* ── Action buttons ───────────────────────────────────── */
.row-actions { display:flex; gap:6px; justify-content:flex-end; }
.btn-detail  { font-size:12px; padding:4px 10px; }
.btn-mark    { font-size:12px; padding:4px 10px; }
</style>

<!-- KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-accent" style="background:var(--primary,#6366f1)"></div>
    <div class="kpi-label">請求総額</div>
    <div class="kpi-value">¥<?= number_format($totalAmt) ?></div>
    <div class="kpi-sub"><?= number_format((int)($stats['total'] ?? 0)) ?> 件の請求書</div>
    <div class="kpi-bar-track">
      <div class="kpi-bar-fill" style="width:100%;background:var(--primary,#6366f1)"></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-accent" style="background:#22c55e"></div>
    <div class="kpi-label">入金済</div>
    <div class="kpi-value" style="color:#15803d">¥<?= number_format($paidAmt) ?></div>
    <div class="kpi-sub"><?= $paidPct ?>% 回収済</div>
    <div class="kpi-bar-track">
      <div class="kpi-bar-fill" style="width:<?= $paidPct ?>%;background:#22c55e"></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-accent" style="background:#f59e0b"></div>
    <div class="kpi-label">未入金</div>
    <div class="kpi-value" style="color:#b45309">¥<?= number_format($unpaidAmt) ?></div>
    <div class="kpi-sub"><?= $unpaidPct ?>% 未回収</div>
    <div class="kpi-bar-track">
      <div class="kpi-bar-fill" style="width:<?= $unpaidPct ?>%;background:#f59e0b"></div>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-accent" style="background:#ef4444"></div>
    <div class="kpi-label">期限超過</div>
    <div class="kpi-value" style="color:#b91c1c">¥<?= number_format($overdueAmt) ?></div>
    <div class="kpi-sub"><?= number_format((int)($stats['overdue'] ?? 0)) ?> 件</div>
    <div class="kpi-bar-track">
      <?php $overduePct = $totalAmt > 0 ? round($overdueAmt / $totalAmt * 100) : 0; ?>
      <div class="kpi-bar-fill" style="width:<?= $overduePct ?>%;background:#ef4444"></div>
    </div>
  </div>
</div>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
    精算管理
    <span class="badge" style="background:var(--bg);color:var(--text-secondary);font-size:12px;border:1px solid var(--border)"><?= number_format($totalCount) ?> 件</span>
  </div>
  <button class="btn btn-primary btn-sm" onclick="openGenerateModal()">
    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
    請求書を生成
  </button>
</div>

<!-- Filters -->
<div style="display:flex;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:16px">
<form method="get" action="index.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;flex:1;background:var(--bg-card);border:1px solid var(--border);border-radius:var(--r-lg);padding:14px 18px;box-shadow:var(--sh-xs)">
  <input type="hidden" name="page" value="settlement">
  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="加盟店名・請求書番号" class="form-input" style="flex:1;min-width:180px;max-width:260px">
  <?php if (!empty($merchantList)): ?>
  <select name="merchant_id" class="form-input" style="width:160px">
    <option value="">加盟店: 全件</option>
    <?php foreach ($merchantList as $ml): ?>
    <option value="<?= $ml['id'] ?>" <?= (int)($merchantId ?? 0)===$ml['id'] ? 'selected' : '' ?>>
      [<?= htmlspecialchars($ml['code']) ?>] <?= htmlspecialchars($ml['name']) ?>
    </option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <input type="month" name="ym" value="<?= htmlspecialchars($ym) ?>" class="form-input" style="width:138px">
  <select name="status" class="form-input" style="width:135px">
    <option value="">全ステータス</option>
    <?php foreach ($statusLabels as $k => $s): ?>
    <option value="<?= $k ?>" <?= $status===$k?'selected':'' ?>><?= $s['label'] ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-secondary btn-sm">絞り込み</button>
  <?php if ($q || $status || $ym || ($merchantId ?? 0) || ($dateFrom ?? '') || ($dateTo ?? '')): ?>
  <a href="index.php?page=settlement" class="btn btn-ghost btn-sm">クリア</a>
  <?php endif; ?>
</form>
<?php
$csvQ = http_build_query(['q'=>$q,'status'=>$status,'ym'=>$ym,'merchant_id'=>$merchantId??'','csv'=>1]);
?>
<a href="index.php?page=settlement&<?= $csvQ ?>" class="btn btn-outline btn-sm" style="white-space:nowrap;align-self:flex-start;margin-top:14px">
  <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
  CSV
</a>
</div>

<!-- Table -->
<div class="card" style="overflow:hidden;padding:0">
  <?php if (empty($invoices)): ?>
  <div style="padding:56px 24px;text-align:center;color:var(--text-muted)">
    <svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 14px;display:block;opacity:.35"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
    <div style="font-weight:600;margin-bottom:4px;color:var(--text-secondary)">請求書がありません</div>
    <div style="font-size:13px">「請求書を生成」で月次バッチを実行してください。</div>
  </div>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table class="inv-table">
    <thead>
      <tr>
        <th>請求書番号</th>
        <th>加盟店</th>
        <th>対象期間</th>
        <th style="text-align:right">売上合計</th>
        <th style="text-align:right">手数料</th>
        <th style="text-align:right">請求金額</th>
        <th>支払期限</th>
        <th style="text-align:center">ステータス</th>
        <th style="text-align:center">通知</th>
        <th style="text-align:right">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($invoices as $inv): ?>
      <?php
        $sl       = $statusLabels[$inv['status']] ?? ['label'=>$inv['status'],'class'=>'','icon'=>''];
        $isOver   = $inv['due_date'] && $inv['status'] !== 'paid' && $inv['status'] !== 'cancelled' && strtotime($inv['due_date']) < time();
        $statCls  = 'status-' . $inv['status'];
      ?>
      <tr>
        <td><span class="inv-no"><?= htmlspecialchars($inv['invoice_no']) ?></span></td>
        <td>
          <a href="index.php?page=merchants&action=detail&id=<?= $inv['merchant_id'] ?>" class="merchant-name">
            <?= htmlspecialchars($inv['merchant_name']) ?>
          </a>
        </td>
        <td style="color:var(--text-secondary);font-size:13px"><?= htmlspecialchars($inv['billing_period']) ?></td>
        <td class="amount-cell amount-muted">¥<?= number_format((int)$inv['total_sales_jpy']) ?></td>
        <td class="amount-cell" style="color:var(--text-secondary)"><?= $inv['fee_percent'] ?>%</td>
        <td class="amount-cell amount-primary">¥<?= number_format((int)$inv['invoice_amount_jpy']) ?></td>
        <td><span class="due-date <?= $isOver ? 'overdue' : '' ?>"><?= htmlspecialchars($inv['due_date'] ?? '—') ?></span></td>
        <td style="text-align:center">
          <span class="status-pill <?= $statCls ?>">
            <?= $sl['icon'] ?>&nbsp;<?= $sl['label'] ?>
          </span>
        </td>
        <td style="text-align:center">
          <?php if ($inv['notified_at']): ?>
          <span class="notify-sent" title="<?= htmlspecialchars($inv['notified_at']) ?>">
            <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>送信済
          </span>
          <?php else: ?>
          <span class="notify-unsent">未送信</span>
          <?php endif; ?>
        </td>
        <td>
          <div class="row-actions">
            <a href="index.php?page=settlement&action=detail&id=<?= $inv['id'] ?>" class="btn btn-secondary btn-sm btn-detail">詳細</a>
            <?php if ($inv['status'] !== 'paid' && $inv['status'] !== 'cancelled'): ?>
            <button class="btn btn-primary btn-sm btn-mark"
                    onclick="openMarkPaidModal(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['invoice_no']) ?>', <?= (int)$inv['invoice_amount_jpy'] ?>)">
              消し込み
            </button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="pagination" style="padding:14px 18px;border-top:1px solid var(--border)">
    <?php for ($i=1; $i<=$totalPages; $i++): ?>
    <a href="index.php?page=settlement&p=<?= $i ?>&q=<?= urlencode($q) ?>&status=<?= $status ?>&ym=<?= $ym ?>"
       class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Generate Invoice Modal -->
<div id="generateModal" class="modal-overlay">
  <div class="modal" style="max-width:460px">
    <div class="modal-header">
      <h3 style="font-size:16px;font-weight:700">請求書を生成</h3>
      <button class="modal-close" onclick="closeGenerateModal()">×</button>
    </div>
    <div class="modal-body">
      <p style="color:var(--text-secondary);font-size:13px;line-height:1.65;margin-bottom:16px">
        指定した月の確定済み決済を集計し、加盟店ごとに請求書を発行します。<br>
        TTSレートはCoinGecko・Bitbank・bitFlyerの3箇所平均を使用します。
      </p>
      <div class="form-group">
        <label class="form-label">対象年月 <span style="color:var(--red)">*</span></label>
        <input type="month" id="genYm" class="form-input" value="<?= date('Y-m', strtotime('-1 month')) ?>">
      </div>
      <div id="ttsRateBox" style="display:none;background:var(--bg-secondary,#f8fafc);border:1px solid var(--border);border-radius:8px;padding:14px;font-size:12px;margin-bottom:14px">
        <div style="font-weight:700;margin-bottom:8px;font-size:12px;letter-spacing:.04em;text-transform:uppercase;color:var(--text-muted)">TTSレート（3箇所平均）</div>
        <div id="ttsRateContent"></div>
      </div>
      <div style="margin-bottom:16px">
        <button type="button" class="btn btn-secondary btn-sm" onclick="loadTtsRates()">
          <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
          レートを確認
        </button>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;border-top:1px solid var(--border);padding-top:16px">
        <button class="btn btn-secondary" onclick="closeGenerateModal()">キャンセル</button>
        <button class="btn btn-primary" onclick="executeGenerate()">生成実行</button>
      </div>
    </div>
  </div>
</div>

<!-- Mark Paid Modal -->
<div id="markPaidModal" class="modal-overlay">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <h3 style="font-size:16px;font-weight:700">消し込み（入金登録）</h3>
      <button class="modal-close" onclick="document.getElementById('markPaidModal').classList.remove('is-open')">×</button>
    </div>
    <div class="modal-body">
      <div id="markPaidBanner" style="background:var(--bg-secondary,#f8fafc);border:1px solid var(--border);border-radius:8px;padding:12px 16px;margin-bottom:16px">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);margin-bottom:3px">請求書</div>
        <div id="markPaidTitle" style="font-weight:700;font-size:15px"></div>
      </div>
      <input type="hidden" id="markPaidId">
      <div class="form-row" style="grid-template-columns:1fr 1fr">
        <div class="form-group">
          <label class="form-label">入金額（円） <span style="color:var(--red)">*</span></label>
          <input type="number" id="markAmount" class="form-input" min="1" placeholder="例: 50000">
        </div>
        <div class="form-group">
          <label class="form-label">入金日</label>
          <input type="date" id="markReceivedAt" class="form-input" value="<?= date('Y-m-d') ?>">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">入金方法</label>
        <select id="markMethod" class="form-input">
          <option value="bank_transfer">銀行振込</option>
          <option value="cash">現金</option>
          <option value="credit_card">クレジットカード</option>
          <option value="other">その他</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">参照番号・メモ</label>
        <input type="text" id="markRef" class="form-input" placeholder="振込確認番号など">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;border-top:1px solid var(--border);padding-top:16px">
        <button class="btn btn-secondary" onclick="document.getElementById('markPaidModal').classList.remove('is-open')">キャンセル</button>
        <button class="btn btn-primary" onclick="submitMarkPaid()">入金を登録</button>
      </div>
    </div>
  </div>
</div>

<script>
function openGenerateModal() { document.getElementById('generateModal').classList.add('is-open'); }
function closeGenerateModal() { document.getElementById('generateModal').classList.remove('is-open'); }

async function loadTtsRates() {
  const box = document.getElementById('ttsRateBox');
  const content = document.getElementById('ttsRateContent');
  content.innerHTML = '<span style="color:var(--text-muted)">取得中…</span>';
  box.style.display = 'block';
  try {
    const res = await fetch('index.php?page=settlement-tts-rates');
    const data = await res.json();
    if (data.success && data.rates?.average) {
      const avg = data.rates.average;
      const src = data.rates.sources ?? {};
      content.innerHTML =
        `<table style="width:100%;border-collapse:collapse">
          <thead><tr>
            <th style="text-align:left;padding:4px 0;color:var(--text-muted);font-weight:600;font-size:11px">通貨</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted);font-weight:600;font-size:11px">CoinGecko</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted);font-weight:600;font-size:11px">Bitbank</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted);font-weight:600;font-size:11px">bitFlyer</th>
            <th style="text-align:right;padding:4px 0;font-weight:700;font-size:11px">平均TTS</th>
          </tr></thead>
          <tbody>${['BTC','ETH','XRP'].map(sym => `
          <tr style="border-top:1px solid var(--border)">
            <td style="padding:5px 0;font-weight:700">${sym}</td>
            <td style="text-align:right;padding:5px 0">${src.coingecko?.[sym] ? '¥'+Number(src.coingecko[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:5px 0">${src.bitbank?.[sym] ? '¥'+Number(src.bitbank[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:5px 0">${src.bitflyer?.[sym] ? '¥'+Number(src.bitflyer[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:5px 0;font-weight:700;color:var(--primary)">${avg[sym] ? '¥'+Number(avg[sym]).toLocaleString() : '—'}</td>
          </tr>`).join('')}</tbody>
        </table>
        <div style="color:var(--text-muted);margin-top:8px;font-size:11px">
          取得時刻: ${data.rates.fetched_at}（${data.rates.source_count} 箇所）
        </div>`;
    } else {
      content.innerHTML = '<span style="color:var(--red)">レートの取得に失敗しました。</span>';
    }
  } catch(e) {
    content.innerHTML = `<span style="color:var(--red)">エラー: ${e.message}</span>`;
  }
}

async function executeGenerate() {
  const ym = document.getElementById('genYm').value;
  if (!ym) { showToast('年月を選択してください。', 'error'); return; }
  if (!confirm(`${ym} の請求書を生成します。よろしいですか？`)) return;
  const res = await postJson('index.php?page=settlement-generate', { year_month: ym, _csrf: CSRF });
  if (res.success) {
    showToast(res.message, 'success');
    closeGenerateModal();
    setTimeout(() => location.reload(), 1200);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

function openMarkPaidModal(id, invoiceNo, amount) {
  document.getElementById('markPaidId').value = id;
  document.getElementById('markPaidTitle').textContent = invoiceNo + '　¥' + amount.toLocaleString();
  document.getElementById('markAmount').value = amount;
  document.getElementById('markPaidModal').classList.add('is-open');
}

async function submitMarkPaid() {
  const id = document.getElementById('markPaidId').value;
  const amount = document.getElementById('markAmount').value;
  if (!amount || +amount <= 0) { showToast('入金額を入力してください。', 'error'); return; }
  const res = await postJson('index.php?page=settlement-mark-paid', {
    id, amount_jpy: amount,
    payment_method: document.getElementById('markMethod').value,
    reference: document.getElementById('markRef').value,
    received_at: document.getElementById('markReceivedAt').value,
    _csrf: CSRF,
  });
  if (res.success) {
    showToast(res.message, 'success');
    document.getElementById('markPaidModal').classList.remove('is-open');
    setTimeout(() => location.reload(), 1000);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

document.getElementById('generateModal').addEventListener('click', e => { if(e.target===e.currentTarget)closeGenerateModal(); });
document.getElementById('markPaidModal').addEventListener('click', e => { if(e.target===e.currentTarget)e.currentTarget.classList.remove('is-open'); });
</script>
