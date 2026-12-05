<?php declare(strict_types=1);
// Variables from SettlementController::detail()
// $invoice, $payments, $receipts, $ttsRates

$statusLabels = [
    'unpaid'    => ['label' => '未入金',    'color' => '#f59e0b', 'bg' => '#fff7ed', 'icon' => '⏳'],
    'partial'   => ['label' => '一部入金',  'color' => '#3b82f6', 'bg' => '#eff6ff', 'icon' => '◑'],
    'paid'      => ['label' => '入金済',    'color' => '#22c55e', 'bg' => '#f0fdf4', 'icon' => '✓'],
    'overdue'   => ['label' => '期限超過',  'color' => '#ef4444', 'bg' => '#fef2f2', 'icon' => '!'],
    'cancelled' => ['label' => 'キャンセル','color' => '#94a3b8', 'bg' => '#f1f5f9', 'icon' => '×'],
];
$sl       = $statusLabels[$invoice['status']] ?? ['label'=>$invoice['status'],'color'=>'#6b7280','bg'=>'#f9fafb','icon'=>'?'];
$totalPaid = array_sum(array_column($receipts ?? [], 'amount_jpy'));
$remaining = max(0, (int)$invoice['invoice_amount_jpy'] - $totalPaid);
$paidPct   = $invoice['invoice_amount_jpy'] > 0 ? min(100, round($totalPaid / $invoice['invoice_amount_jpy'] * 100)) : 0;
$isOver    = $invoice['due_date'] && $invoice['status'] !== 'paid' && $invoice['status'] !== 'cancelled' && strtotime($invoice['due_date']) < time();
?>
<style>
/* ── Layout ──────────────────────────────────────────────── */
.detail-layout {
  display:grid;
  grid-template-columns:1fr 320px;
  gap:20px;
  align-items:start;
}
@media(max-width:900px){ .detail-layout{grid-template-columns:1fr;} }

/* ── Invoice header card ─────────────────────────────────── */
.inv-header-card {
  border-radius:14px;
  overflow:hidden;
  border:1px solid var(--border,#e5e7eb);
  box-shadow:0 1px 4px rgba(0,0,0,.04);
  margin-bottom:18px;
}
.inv-header-band {
  padding:22px 24px;
  display:flex;
  justify-content:space-between;
  align-items:flex-start;
  flex-wrap:wrap;
  gap:12px;
  background:var(--bg-card,#fff);
  border-bottom:1px solid var(--border,#e5e7eb);
}
.inv-no-label {
  font-family:ui-monospace,SFMono-Regular,monospace;
  font-size:12px;
  color:var(--text-muted,#9ca3af);
  font-weight:600;
  margin-bottom:4px;
  letter-spacing:.06em;
}
.inv-no-value {
  font-size:22px;
  font-weight:800;
  color:var(--text,#111827);
  letter-spacing:-.03em;
}
.inv-status-badge {
  display:inline-flex;
  align-items:center;
  gap:6px;
  padding:6px 14px;
  border-radius:999px;
  font-size:13px;
  font-weight:700;
}
.inv-meta-row {
  padding:14px 24px;
  display:flex;
  gap:0;
  background:var(--bg,#f9fafb);
}
.inv-meta-item {
  flex:1;
  padding:0 20px 0 0;
  border-right:1px solid var(--border,#e5e7eb);
}
.inv-meta-item:first-child { padding-left:0; }
.inv-meta-item:last-child  { padding-right:0; border-right:none; }
.inv-meta-label { font-size:11px; color:var(--text-muted,#9ca3af); font-weight:600; letter-spacing:.06em; text-transform:uppercase; margin-bottom:4px; }
.inv-meta-val   { font-size:13px; font-weight:600; color:var(--text,#111827); }
@media(max-width:600px){ .inv-meta-row{flex-wrap:wrap;gap:12px;padding:14px;} .inv-meta-item{flex:calc(50% - 6px);border-right:none;padding:0;} }

/* ── Amount summary ──────────────────────────────────────── */
.amount-card {
  background:var(--bg-card,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:14px;
  padding:22px 24px;
  margin-bottom:18px;
  box-shadow:0 1px 4px rgba(0,0,0,.04);
}
.amount-row {
  display:flex;
  justify-content:space-between;
  align-items:center;
  padding:9px 0;
  font-size:14px;
  border-bottom:1px dashed var(--border,#e5e7eb);
}
.amount-row:last-child { border-bottom:none; padding-bottom:0; }
.amount-row.total {
  font-weight:800;
  font-size:16px;
  color:var(--primary,#6366f1);
  border-bottom:none;
  padding-top:14px;
  margin-top:4px;
  border-top:2px solid var(--border,#e5e7eb);
}
.amount-label { color:var(--text-secondary,#6b7280); }
.amount-val   { font-variant-numeric:tabular-nums; font-weight:600; }

/* Progress bar */
.progress-track {
  height:8px;
  background:var(--border,#e5e7eb);
  border-radius:8px;
  overflow:hidden;
  margin:12px 0 6px;
}
.progress-fill {
  height:100%;
  border-radius:8px;
  background:linear-gradient(90deg,#6366f1,#8b5cf6);
  transition:width .5s ease;
}
.progress-labels {
  display:flex;
  justify-content:space-between;
  font-size:11px;
  color:var(--text-muted,#9ca3af);
}

/* ── Side panel ──────────────────────────────────────────── */
.side-panel { display:flex; flex-direction:column; gap:16px; }

.action-card {
  background:var(--bg-card,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:14px;
  padding:20px;
  box-shadow:0 1px 4px rgba(0,0,0,.04);
}
.action-card-title {
  font-size:12px;
  font-weight:700;
  letter-spacing:.05em;
  text-transform:uppercase;
  color:var(--text-muted,#9ca3af);
  margin-bottom:12px;
}
.action-btn-row { display:flex; flex-direction:column; gap:8px; }

/* ── TTS Rate table ──────────────────────────────────────── */
.tts-card {
  background:var(--bg-card,#fff);
  border:1px solid var(--border,#e5e7eb);
  border-radius:14px;
  padding:20px;
  box-shadow:0 1px 4px rgba(0,0,0,.04);
}
.tts-row { display:flex; justify-content:space-between; padding:7px 0; font-size:12px; border-bottom:1px solid var(--border,#e5e7eb); }
.tts-row:last-child { border-bottom:none; }
.tts-sym   { font-weight:700; color:var(--text,#111827); }
.tts-val   { font-variant-numeric:tabular-nums; color:var(--text-secondary,#6b7280); }
.tts-avg   { font-weight:700; color:var(--primary,#6366f1); }

/* ── Payments table ──────────────────────────────────────── */
.section-head {
  font-size:14px;
  font-weight:700;
  color:var(--text,#111827);
  margin:0 0 10px;
  display:flex;
  align-items:center;
  gap:8px;
}
.section-count {
  display:inline-flex;
  align-items:center;
  justify-content:center;
  min-width:22px;
  height:22px;
  padding:0 6px;
  background:var(--bg,#f1f5f9);
  border-radius:999px;
  font-size:11px;
  font-weight:600;
  color:var(--text-secondary,#6b7280);
}
.data-table { width:100%; border-collapse:collapse; font-size:13px; }
.data-table thead th {
  padding:10px 14px;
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
.data-table tbody tr { border-bottom:1px solid var(--border,#e5e7eb); }
.data-table tbody tr:last-child { border-bottom:none; }
.data-table tbody tr:hover { background:var(--bg,rgba(0,0,0,.02)); }
.data-table tbody td { padding:11px 14px; vertical-align:middle; }

/* ── Timeline ────────────────────────────────────────────── */
.timeline { position:relative; padding:0; list-style:none; margin:0; }
.timeline::before {
  content:'';
  position:absolute;
  left:17px;
  top:0;
  bottom:0;
  width:2px;
  background:var(--border,#e5e7eb);
}
.tl-item {
  position:relative;
  padding:0 0 18px 46px;
}
.tl-item:last-child { padding-bottom:0; }
.tl-dot {
  position:absolute;
  left:9px;
  top:3px;
  width:18px;
  height:18px;
  border-radius:50%;
  display:flex;
  align-items:center;
  justify-content:center;
  font-size:9px;
  font-weight:900;
  z-index:1;
  box-shadow:0 0 0 3px var(--bg-card,#fff);
}
.tl-title  { font-weight:700; font-size:13px; color:var(--text,#111827); }
.tl-amount { font-weight:700; color:var(--primary,#6366f1); font-size:14px; float:right; }
.tl-meta   { font-size:12px; color:var(--text-muted,#9ca3af); margin-top:3px; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:16px">
  <a href="index.php?page=settlement">精算管理</a>
  <span style="margin:0 6px;color:var(--text-muted)">›</span>
  <span><?= htmlspecialchars($invoice['invoice_no']) ?></span>
</div>

<!-- Invoice Header -->
<div class="inv-header-card" style="margin-bottom:20px">
  <div class="inv-header-band">
    <div>
      <div class="inv-no-label">請求書番号</div>
      <div class="inv-no-value"><?= htmlspecialchars($invoice['invoice_no']) ?></div>
      <div style="margin-top:6px;font-size:13px;color:var(--text-secondary)">
        <a href="index.php?page=merchants&action=detail&id=<?= $invoice['merchant_id'] ?>" style="color:inherit;text-decoration:none;font-weight:600">
          <?= htmlspecialchars($invoice['merchant_name']) ?>
        </a>
      </div>
    </div>
    <div style="text-align:right">
      <div class="inv-status-badge" style="color:<?= $sl['color'] ?>;background:<?= $sl['bg'] ?>">
        <?= $sl['icon'] ?>&nbsp;<?= $sl['label'] ?>
      </div>
      <?php if ($isOver): ?>
      <div style="font-size:11px;color:#ef4444;margin-top:6px;font-weight:600">⚠ 支払期限を超過しています</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="inv-meta-row">
    <div class="inv-meta-item">
      <div class="inv-meta-label">対象期間</div>
      <div class="inv-meta-val"><?= htmlspecialchars($invoice['billing_period']) ?></div>
    </div>
    <div class="inv-meta-item">
      <div class="inv-meta-label">発行日</div>
      <div class="inv-meta-val"><?= htmlspecialchars($invoice['issued_at'] ? date('Y/m/d', strtotime($invoice['issued_at'])) : '—') ?></div>
    </div>
    <div class="inv-meta-item">
      <div class="inv-meta-label">支払期限</div>
      <div class="inv-meta-val <?= $isOver ? 'style="color:#ef4444"' : '' ?>"><?= htmlspecialchars($invoice['due_date'] ? date('Y/m/d', strtotime($invoice['due_date'])) : '—') ?></div>
    </div>
    <div class="inv-meta-item">
      <div class="inv-meta-label">通知済</div>
      <div class="inv-meta-val">
        <?php if ($invoice['notified_at']): ?>
        <span style="color:#22c55e">✓ <?= date('Y/m/d', strtotime($invoice['notified_at'])) ?></span>
        <?php else: ?>
        <span style="color:var(--text-muted)">未送信</span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="detail-layout">
<!-- Left column: amounts + payments -->
<div>
  <!-- Amount Summary -->
  <div class="amount-card">
    <div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--text-muted);margin-bottom:14px">金額サマリー</div>
    <div class="amount-row">
      <span class="amount-label">売上合計</span>
      <span class="amount-val">¥<?= number_format((int)$invoice['total_sales_jpy']) ?></span>
    </div>
    <div class="amount-row">
      <span class="amount-label">手数料率</span>
      <span class="amount-val"><?= $invoice['fee_percent'] ?>%</span>
    </div>
    <div class="amount-row">
      <span class="amount-label">手数料額</span>
      <span class="amount-val" style="color:#ef4444">¥<?= number_format((int)$invoice['fee_amount_jpy']) ?></span>
    </div>
    <div class="amount-row total">
      <span>請求金額</span>
      <span>¥<?= number_format((int)$invoice['invoice_amount_jpy']) ?></span>
    </div>

    <!-- Progress -->
    <div style="margin-top:16px">
      <div class="progress-track">
        <div class="progress-fill" style="width:<?= $paidPct ?>%"></div>
      </div>
      <div class="progress-labels">
        <span>入金済 ¥<?= number_format($totalPaid) ?> (<?= $paidPct ?>%)</span>
        <span>残高 ¥<?= number_format($remaining) ?></span>
      </div>
    </div>
  </div>

  <!-- Payments in this invoice -->
  <div class="card" style="overflow:hidden;padding:0;margin-bottom:18px">
    <div style="padding:16px 18px;border-bottom:1px solid var(--border)">
      <div class="section-head">
        対象決済
        <span class="section-count"><?= count($payments ?? []) ?></span>
      </div>
    </div>
    <?php if (empty($payments)): ?>
    <div style="padding:32px 18px;text-align:center;color:var(--text-muted);font-size:13px">該当する決済がありません</div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="data-table">
      <thead>
        <tr>
          <th>決済ID</th>
          <th>日時</th>
          <th>通貨</th>
          <th style="text-align:right">JPY額</th>
          <th style="text-align:right">暗号資産額</th>
          <th style="text-align:right">手数料</th>
          <th style="text-align:center">状態</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td>
            <a href="index.php?page=payment-detail&id=<?= $p['id'] ?>" style="font-family:ui-monospace,monospace;font-size:12px;color:var(--primary);text-decoration:none;font-weight:600">
              #<?= $p['id'] ?>
            </a>
          </td>
          <td style="color:var(--text-secondary);font-size:12px;white-space:nowrap"><?= date('m/d H:i', strtotime($p['completed_at'] ?? $p['created_at'])) ?></td>
          <td>
            <span style="display:inline-flex;align-items:center;padding:2px 8px;background:var(--bg);border-radius:20px;font-size:11px;font-weight:700">
              <?= htmlspecialchars($p['currency']) ?>
            </span>
          </td>
          <td style="text-align:right;font-weight:600">¥<?= number_format((int)$p['amount_jpy']) ?></td>
          <td style="text-align:right;font-family:ui-monospace,monospace;font-size:12px;color:var(--text-secondary)"><?= number_format((float)($p['amount_crypto'] ?? 0), 8) ?></td>
          <td style="text-align:right;color:#ef4444">¥<?= number_format((int)($p['fee_jpy'] ?? 0)) ?></td>
          <td style="text-align:center">
            <span style="display:inline-flex;align-items:center;padding:2px 8px;background:#f0fdf4;color:#15803d;border-radius:20px;font-size:11px;font-weight:600">
              ✓ 完了
            </span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Receipt timeline -->
  <div class="card" style="padding:18px">
    <div class="section-head" style="margin-bottom:16px">
      消し込み履歴
      <span class="section-count"><?= count($receipts ?? []) ?></span>
    </div>
    <?php if (empty($receipts)): ?>
    <div style="text-align:center;padding:24px;color:var(--text-muted);font-size:13px">
      まだ入金記録がありません
    </div>
    <?php else: ?>
    <ul class="timeline">
      <?php foreach ($receipts as $r): ?>
      <li class="tl-item">
        <div class="tl-dot" style="background:#22c55e;color:#fff">✓</div>
        <div>
          <span class="tl-title">入金登録</span>
          <span class="tl-amount">¥<?= number_format((int)$r['amount_jpy']) ?></span>
          <div class="tl-meta">
            <?= date('Y/m/d H:i', strtotime($r['received_at'] ?? $r['created_at'])) ?>
            <?php $methodLabels = ['bank_transfer'=>'銀行振込','cash'=>'現金','credit_card'=>'クレジットカード','other'=>'その他']; ?>
            &nbsp;·&nbsp;<?= $methodLabels[$r['payment_method']] ?? $r['payment_method'] ?>
            <?php if ($r['reference']): ?>&nbsp;·&nbsp;<?= htmlspecialchars($r['reference']) ?><?php endif; ?>
            <?php if ($r['admin_name']): ?>&nbsp;·&nbsp;記録者: <?= htmlspecialchars($r['admin_name']) ?><?php endif; ?>
          </div>
        </div>
      </li>
      <?php endforeach; ?>
      <!-- Invoice created marker -->
      <li class="tl-item">
        <div class="tl-dot" style="background:var(--primary,#6366f1);color:#fff">●</div>
        <div>
          <span class="tl-title">請求書発行</span>
          <div class="tl-meta"><?= date('Y/m/d H:i', strtotime($invoice['issued_at'] ?? $invoice['created_at'])) ?></div>
        </div>
      </li>
    </ul>
    <?php endif; ?>
  </div>
</div>

<!-- Right column: actions + TTS rates -->
<div class="side-panel">
  <!-- Actions -->
  <div class="action-card">
    <div class="action-card-title">操作</div>
    <div class="action-btn-row">
      <?php if ($invoice['status'] !== 'paid' && $invoice['status'] !== 'cancelled'): ?>
      <button class="btn btn-primary" onclick="openMarkPaidModal()">
        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="margin-right:5px"><polyline points="20 6 9 17 4 12"/></svg>
        消し込み（入金登録）
      </button>
      <?php endif; ?>
      <button class="btn btn-secondary" onclick="resendMail()">
        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:5px"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        請求メールを再送
      </button>
      <?php if ($invoice['status'] !== 'cancelled'): ?>
      <button class="btn btn-outline" onclick="updateStatus('cancelled')" style="color:var(--text-secondary)">
        キャンセルにする
      </button>
      <?php endif; ?>
      <?php if ($invoice['status'] === 'cancelled'): ?>
      <button class="btn btn-outline" onclick="updateStatus('unpaid')">
        未入金に戻す
      </button>
      <?php endif; ?>
    </div>
  </div>

  <!-- Memo -->
  <?php if ($invoice['memo'] ?? ''): ?>
  <div class="action-card">
    <div class="action-card-title">メモ</div>
    <div style="font-size:13px;color:var(--text-secondary);line-height:1.6"><?= nl2br(htmlspecialchars($invoice['memo'])) ?></div>
  </div>
  <?php endif; ?>

  <!-- TTS Rates -->
  <?php if (!empty($ttsRates)): ?>
  <div class="tts-card">
    <div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--text-muted);margin-bottom:12px">
      TTSレート（請求時点）
    </div>
    <?php foreach (['BTC','ETH','XRP'] as $sym): ?>
    <?php if (isset($ttsRates[$sym])): ?>
    <div class="tts-row">
      <span class="tts-sym"><?= $sym ?></span>
      <span class="tts-avg">¥<?= number_format((float)$ttsRates[$sym]) ?></span>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>
    <?php if (isset($ttsRates['fetched_at'])): ?>
    <div style="margin-top:8px;font-size:11px;color:var(--text-muted)">取得: <?= htmlspecialchars($ttsRates['fetched_at']) ?></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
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
      <div style="background:var(--bg-secondary,#f8fafc);border:1px solid var(--border);border-radius:8px;padding:12px 16px;margin-bottom:16px">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);margin-bottom:3px">請求書</div>
        <div style="font-weight:700;font-size:15px"><?= htmlspecialchars($invoice['invoice_no']) ?>　<span style="color:var(--primary)">¥<?= number_format((int)$invoice['invoice_amount_jpy']) ?></span></div>
        <?php if ($remaining > 0): ?>
        <div style="font-size:12px;color:#f59e0b;margin-top:4px">残高: ¥<?= number_format($remaining) ?></div>
        <?php endif; ?>
      </div>
      <div class="form-row" style="grid-template-columns:1fr 1fr">
        <div class="form-group">
          <label class="form-label">入金額（円） <span style="color:var(--red)">*</span></label>
          <input type="number" id="markAmount" class="form-input" min="1" value="<?= $remaining ?>" placeholder="例: 50000">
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
function openMarkPaidModal() { document.getElementById('markPaidModal').classList.add('is-open'); }
document.getElementById('markPaidModal').addEventListener('click', e => { if(e.target===e.currentTarget)e.currentTarget.classList.remove('is-open'); });

async function submitMarkPaid() {
  const amount = document.getElementById('markAmount').value;
  if (!amount || +amount <= 0) { showToast('入金額を入力してください。', 'error'); return; }
  const res = await postJson('index.php?page=settlement-mark-paid', {
    id: <?= (int)$invoice['id'] ?>,
    amount_jpy: amount,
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

async function resendMail() {
  if (!confirm('請求メールを再送しますか？')) return;
  const res = await postJson('index.php?page=settlement-resend-mail', { id: <?= (int)$invoice['id'] ?>, _csrf: CSRF });
  showToast(res.message ?? (res.success ? '送信しました。' : 'エラーが発生しました。'), res.success ? 'success' : 'error');
}

async function updateStatus(status) {
  const labels = { cancelled: 'キャンセルにします', unpaid: '未入金に戻します' };
  if (!confirm(`${labels[status] ?? status}。よろしいですか？`)) return;
  const res = await postJson('index.php?page=settlement-update-status', { id: <?= (int)$invoice['id'] ?>, status, _csrf: CSRF });
  if (res.success) {
    showToast(res.message, 'success');
    setTimeout(() => location.reload(), 800);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}
</script>
