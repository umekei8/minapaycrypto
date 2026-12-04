<?php declare(strict_types=1);
// Variables from SettlementController::index()
// $invoices, $totalCount, $totalPages, $page, $q, $status, $ym, $stats

$statusLabels = [
    'unpaid'    => ['label' => '未入金',   'class' => 'badge-warning'],
    'partial'   => ['label' => '一部入金', 'class' => 'badge-info'],
    'paid'      => ['label' => '入金済',   'class' => 'badge-active'],
    'overdue'   => ['label' => '期限超過', 'class' => 'badge-error'],
    'cancelled' => ['label' => 'キャンセル', 'class' => 'badge-secondary'],
];
?>

<!-- Summary cards -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px">
  <div class="card stat-card">
    <div class="stat-label">請求総額</div>
    <div class="stat-value">¥<?= number_format((int)($stats['total_amount'] ?? 0)) ?></div>
    <div class="stat-sub"><?= number_format((int)($stats['total'] ?? 0)) ?> 件</div>
  </div>
  <div class="card stat-card" style="border-left:3px solid var(--green)">
    <div class="stat-label">入金済</div>
    <div class="stat-value" style="color:var(--green)">¥<?= number_format((int)($stats['paid_amount'] ?? 0)) ?></div>
  </div>
  <div class="card stat-card" style="border-left:3px solid var(--warning)">
    <div class="stat-label">未入金</div>
    <div class="stat-value" style="color:var(--warning)">¥<?= number_format((int)($stats['unpaid_amount'] ?? 0)) ?></div>
  </div>
  <div class="card stat-card" style="border-left:3px solid var(--red)">
    <div class="stat-label">期限超過</div>
    <div class="stat-value" style="color:var(--red)">¥<?= number_format((int)($stats['overdue_amount'] ?? 0)) ?></div>
  </div>
</div>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
    精算管理
    <span class="badge" style="background:var(--bg);color:var(--text-secondary);font-size:12px;border:1px solid var(--border)"><?= number_format($totalCount) ?> 件</span>
  </div>
  <button class="btn btn-primary btn-sm" onclick="openGenerateModal()">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
    請求書を生成
  </button>
</div>

<!-- Filters + CSV export -->
<div style="display:flex;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:16px">
<form method="get" action="index.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;flex:1;background:var(--bg-card);border:1px solid var(--border);border-radius:var(--r-lg);padding:14px 18px;box-shadow:var(--sh-xs)">
  <input type="hidden" name="page" value="settlement">
  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="加盟店名・コード・請求書番号" class="form-input" style="flex:1;min-width:200px;max-width:280px">
  <?php if (!empty($merchantList)): ?>
  <select name="merchant_id" class="form-input" style="width:170px">
    <option value="">加盟店: 全件</option>
    <?php foreach ($merchantList as $ml): ?>
    <option value="<?= $ml['id'] ?>" <?= (int)($merchantId ?? 0)===$ml['id'] ? 'selected' : '' ?>>
      [<?= htmlspecialchars($ml['code']) ?>] <?= htmlspecialchars($ml['name']) ?>
    </option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <input type="month" name="ym" value="<?= htmlspecialchars($ym) ?>" class="form-input" style="width:145px">
  <select name="status" class="form-input" style="width:140px">
    <option value="">全ステータス</option>
    <?php foreach ($statusLabels as $k => $s): ?>
    <option value="<?= $k ?>" <?= $status===$k?'selected':'' ?>><?= $s['label'] ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>" class="form-input" style="width:145px">
  <span style="color:var(--text-muted)">〜</span>
  <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>" class="form-input" style="width:145px">
  <input type="number" name="amount_min" value="<?= htmlspecialchars((string)($amountMin ?? '')) ?>"
         placeholder="最小金額(JPY)" min="0" class="form-input" style="width:135px">
  <span style="color:var(--text-muted)">〜</span>
  <input type="number" name="amount_max" value="<?= htmlspecialchars((string)($amountMax ?? '')) ?>"
         placeholder="最大金額(JPY)" min="0" class="form-input" style="width:135px">
  <button type="submit" class="btn btn-secondary btn-sm">絞り込み</button>
  <?php if ($q || $status || $ym || ($merchantId ?? 0) || ($dateFrom ?? '') || ($dateTo ?? '') || ($amountMin ?? null) !== null || ($amountMax ?? null) !== null): ?>
  <a href="index.php?page=settlement" class="btn btn-ghost btn-sm">クリア</a>
  <?php endif; ?>
</form>
<?php
$csvSettleQ = http_build_query([
    'q' => $q, 'status' => $status, 'ym' => $ym,
    'merchant_id' => $merchantId ?? '',
    'date_from' => $dateFrom ?? '', 'date_to' => $dateTo ?? '',
    'amount_min' => $amountMin ?? '', 'amount_max' => $amountMax ?? '',
    'csv' => 1,
]);
?>
<a href="index.php?page=settlement&<?= $csvSettleQ ?>" class="btn btn-outline btn-sm" style="white-space:nowrap;align-self:flex-start;margin-top:14px">
  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
  CSV出力
</a>
</div>

<!-- Table -->
<div class="card">
  <?php if (empty($invoices)): ?>
  <div style="padding:40px;text-align:center;color:var(--text-muted)">
    <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 12px;display:block"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
    <p>請求書がありません</p>
    <p style="font-size:13px">「請求書を生成」で月次バッチを実行してください。</p>
  </div>
  <?php else: ?>
  <table class="data-table">
    <thead>
      <tr>
        <th>請求書番号</th>
        <th>加盟店</th>
        <th>対象期間</th>
        <th style="text-align:right">売上合計</th>
        <th style="text-align:right">手数料率</th>
        <th style="text-align:right">請求金額</th>
        <th>支払期限</th>
        <th style="text-align:center">ステータス</th>
        <th style="text-align:center">通知</th>
        <th style="text-align:center">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($invoices as $inv): ?>
      <?php $sl = $statusLabels[$inv['status']] ?? ['label'=>$inv['status'],'class'=>''] ?>
      <tr>
        <td><code style="font-size:12px"><?= htmlspecialchars($inv['invoice_no']) ?></code></td>
        <td>
          <a href="index.php?page=merchants&action=detail&id=<?= $inv['merchant_id'] ?>" style="font-weight:600">
            <?= htmlspecialchars($inv['merchant_name']) ?>
          </a>
        </td>
        <td><?= htmlspecialchars($inv['billing_period']) ?></td>
        <td style="text-align:right">¥<?= number_format((int)$inv['total_sales_jpy']) ?></td>
        <td style="text-align:right"><?= $inv['fee_percent'] ?>%</td>
        <td style="text-align:right;font-weight:700;color:var(--primary)">¥<?= number_format((int)$inv['invoice_amount_jpy']) ?></td>
        <td><?= htmlspecialchars($inv['due_date'] ?? '—') ?></td>
        <td style="text-align:center"><span class="badge <?= $sl['class'] ?>"><?= $sl['label'] ?></span></td>
        <td style="text-align:center">
          <?php if ($inv['notified_at']): ?>
          <span title="<?= htmlspecialchars($inv['notified_at']) ?>" style="color:var(--green);font-size:12px">✓ 送信済</span>
          <?php else: ?>
          <span style="color:var(--text-muted);font-size:12px">未送信</span>
          <?php endif; ?>
        </td>
        <td style="text-align:center">
          <div style="display:flex;gap:6px;justify-content:center">
            <a href="index.php?page=settlement&action=detail&id=<?= $inv['id'] ?>" class="btn btn-secondary btn-sm">詳細</a>
            <?php if ($inv['status'] !== 'paid' && $inv['status'] !== 'cancelled'): ?>
            <button class="btn btn-primary btn-sm" onclick="openMarkPaidModal(<?= $inv['id'] ?>, '<?= htmlspecialchars($inv['invoice_no']) ?>', <?= (int)$inv['invoice_amount_jpy'] ?>)">消し込み</button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($totalPages > 1): ?>
  <div class="pagination" style="padding:16px">
    <?php for ($i=1; $i<=$totalPages; $i++): ?>
    <a href="index.php?page=settlement&p=<?= $i ?>&q=<?= urlencode($q) ?>&status=<?= $status ?>&ym=<?= $ym ?>"
       class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Generate Invoice Modal -->
<div id="generateModal" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <h3>請求書を生成</h3>
      <button class="modal-close" onclick="closeGenerateModal()">×</button>
    </div>
    <div class="modal-body">
      <p style="color:var(--text-secondary);font-size:14px;margin-bottom:16px">
        指定した月の確定済み決済を集計し、加盟店ごとに請求書を発行します。<br>
        TTSレートはCoinGecko・Bitbank・bitFlyerの3箇所平均を使用します。
      </p>
      <div class="form-group">
        <label class="form-label">対象年月 <span style="color:var(--red)">*</span></label>
        <input type="month" id="genYm" class="form-input" value="<?= date('Y-m', strtotime('-1 month')) ?>">
      </div>
      <div id="ttsRateBox" style="display:none;background:var(--bg-secondary);border-radius:var(--radius-sm);padding:12px;font-size:12px;margin-bottom:14px">
        <div style="font-weight:600;margin-bottom:6px;color:var(--text-secondary)">現在のTTSレート（3箇所平均）</div>
        <div id="ttsRateContent"></div>
      </div>
      <div style="display:flex;gap:8px;margin-bottom:14px">
        <button type="button" class="btn btn-secondary btn-sm" onclick="loadTtsRates()">レートを確認</button>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button class="btn btn-secondary" onclick="closeGenerateModal()">キャンセル</button>
        <button class="btn btn-primary" onclick="executeGenerate()">生成実行</button>
      </div>
    </div>
  </div>
</div>

<!-- Mark Paid Modal -->
<div id="markPaidModal" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <h3>消し込み（入金登録）</h3>
      <button class="modal-close" onclick="document.getElementById('markPaidModal').style.display='none'">×</button>
    </div>
    <div class="modal-body">
      <p id="markPaidTitle" style="font-weight:600;margin-bottom:14px"></p>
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
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button class="btn btn-secondary" onclick="document.getElementById('markPaidModal').style.display='none'">キャンセル</button>
        <button class="btn btn-primary" onclick="submitMarkPaid()">入金登録</button>
      </div>
    </div>
  </div>
</div>

<script>
function openGenerateModal() { document.getElementById('generateModal').style.display = 'flex'; }
function closeGenerateModal() { document.getElementById('generateModal').style.display = 'none'; }

async function loadTtsRates() {
  const box = document.getElementById('ttsRateBox');
  const content = document.getElementById('ttsRateContent');
  content.textContent = '取得中...';
  box.style.display = 'block';
  try {
    const res = await fetch('index.php?page=settlement-tts-rates');
    const data = await res.json();
    if (data.success && data.rates?.average) {
      const avg = data.rates.average;
      const src = data.rates.sources ?? {};
      content.innerHTML =
        `<table style="width:100%;border-collapse:collapse">
          <tr style="border-bottom:1px solid var(--border)">
            <th style="text-align:left;padding:4px 0;color:var(--text-muted)">通貨</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted)">CoinGecko</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted)">Bitbank</th>
            <th style="text-align:right;padding:4px 0;color:var(--text-muted)">bitFlyer</th>
            <th style="text-align:right;padding:4px 0;font-weight:700">平均TTS</th>
          </tr>
          ${['BTC','ETH','XRP'].map(sym => `
          <tr style="border-bottom:1px solid var(--border)">
            <td style="padding:4px 0;font-weight:600">${sym}/JPY</td>
            <td style="text-align:right;padding:4px 0">${src.coingecko?.[sym] ? '¥'+Number(src.coingecko[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:4px 0">${src.bitbank?.[sym] ? '¥'+Number(src.bitbank[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:4px 0">${src.bitflyer?.[sym] ? '¥'+Number(src.bitflyer[sym]).toLocaleString() : '—'}</td>
            <td style="text-align:right;padding:4px 0;font-weight:700;color:var(--primary)">${avg[sym] ? '¥'+Number(avg[sym]).toLocaleString() : '—'}</td>
          </tr>`).join('')}
        </table>
        <div style="color:var(--text-muted);margin-top:6px">取得時刻: ${data.rates.fetched_at}（${data.rates.source_count}箇所）</div>`;
    } else {
      content.textContent = 'レートの取得に失敗しました。';
    }
  } catch(e) {
    content.textContent = 'エラー: ' + e.message;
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
  document.getElementById('markPaidTitle').textContent = `${invoiceNo}  ¥${amount.toLocaleString()}`;
  document.getElementById('markAmount').value = amount;
  document.getElementById('markPaidModal').style.display = 'flex';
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
    document.getElementById('markPaidModal').style.display = 'none';
    setTimeout(() => location.reload(), 1000);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

document.getElementById('generateModal').addEventListener('click', e => { if (e.target===e.currentTarget) closeGenerateModal(); });
document.getElementById('markPaidModal').addEventListener('click', e => { if (e.target===e.currentTarget) e.currentTarget.style.display='none'; });
</script>
