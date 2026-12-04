<?php declare(strict_types=1);
// Variables from SettlementController::detail()
// $invoice, $merchant, $payments, $receipts

$statusLabels = [
    'unpaid'    => ['label' => '未入金',   'class' => 'badge-warning'],
    'partial'   => ['label' => '一部入金', 'class' => 'badge-info'],
    'paid'      => ['label' => '入金済',   'class' => 'badge-active'],
    'overdue'   => ['label' => '期限超過', 'class' => 'badge-error'],
    'cancelled' => ['label' => 'キャンセル', 'class' => 'badge-secondary'],
];
$sl       = $statusLabels[$invoice['status']] ?? ['label' => $invoice['status'], 'class' => ''];
$ttsRates = json_decode($invoice['tts_rate_json'] ?? '{}', true);
$totalPaid = array_sum(array_column($receipts, 'amount_jpy'));
$remaining = (int)$invoice['invoice_amount_jpy'] - $totalPaid;
?>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:20px">
  <!-- Invoice header card -->
  <div class="card" style="padding:24px">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:16px">
      <div>
        <code style="font-size:13px;color:var(--text-muted)"><?= htmlspecialchars($invoice['invoice_no']) ?></code>
        <h2 style="margin:4px 0 0;font-size:20px"><?= htmlspecialchars($merchant['name'] ?? '—') ?></h2>
        <div style="color:var(--text-secondary);font-size:13px;margin-top:4px"><?= htmlspecialchars($merchant['email'] ?? '—') ?></div>
      </div>
      <span class="badge <?= $sl['class'] ?>" style="font-size:13px;padding:6px 14px"><?= $sl['label'] ?></span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;border-top:1px solid var(--border);padding-top:16px">
      <div>
        <div style="font-size:11px;color:var(--text-muted);margin-bottom:3px">対象期間</div>
        <div style="font-weight:600"><?= htmlspecialchars($invoice['billing_period']) ?></div>
      </div>
      <div>
        <div style="font-size:11px;color:var(--text-muted);margin-bottom:3px">支払期限</div>
        <div style="font-weight:600"><?= htmlspecialchars($invoice['due_date'] ?? '—') ?></div>
      </div>
      <div>
        <div style="font-size:11px;color:var(--text-muted);margin-bottom:3px">決済件数</div>
        <div style="font-weight:600"><?= (int)$invoice['tx_count'] ?> 件</div>
      </div>
    </div>
  </div>

  <!-- Amount card -->
  <div class="card" style="padding:24px">
    <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">売上合計（JPY換算）</div>
    <div style="font-size:18px;font-weight:700;margin-bottom:12px">¥<?= number_format((int)$invoice['total_sales_jpy']) ?></div>
    <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">手数料率</div>
    <div style="font-size:14px;margin-bottom:12px"><?= $invoice['fee_percent'] ?>%</div>
    <div style="border-top:2px solid var(--primary);padding-top:12px">
      <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">請求金額</div>
      <div style="font-size:24px;font-weight:800;color:var(--primary)">¥<?= number_format((int)$invoice['invoice_amount_jpy']) ?></div>
    </div>
    <?php if ($totalPaid > 0): ?>
    <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border)">
      <div style="font-size:11px;color:var(--text-muted)">入金済: <strong style="color:var(--green)">¥<?= number_format($totalPaid) ?></strong></div>
      <?php if ($remaining > 0): ?>
      <div style="font-size:11px;color:var(--text-muted)">残高: <strong style="color:var(--warning)">¥<?= number_format($remaining) ?></strong></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Actions -->
<div style="display:flex;gap:10px;margin-bottom:20px">
  <?php if ($invoice['status'] !== 'paid' && $invoice['status'] !== 'cancelled'): ?>
  <button class="btn btn-primary" onclick="openMarkPaidModal()">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
    消し込み（入金登録）
  </button>
  <?php endif; ?>
  <button class="btn btn-secondary" onclick="resendMail()">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
    請求メール<?= $invoice['notified_at'] ? '再送' : '送信' ?>
  </button>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
  <!-- Payments -->
  <div>
    <h3 style="font-size:14px;font-weight:600;margin-bottom:10px">対象決済一覧</h3>
    <div class="card" style="padding:0;overflow:hidden">
      <?php if (empty($payments)): ?>
      <div style="padding:20px;text-align:center;color:var(--text-muted);font-size:13px">決済がありません</div>
      <?php else: ?>
      <table class="data-table" style="font-size:13px">
        <thead>
          <tr>
            <th>日時</th>
            <th>通貨</th>
            <th style="text-align:right">金額(JPY)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
          <tr>
            <td><?= date('m/d H:i', strtotime($p['created_at'])) ?></td>
            <td><?= htmlspecialchars($p['currency'] ?? '—') ?></td>
            <td style="text-align:right">¥<?= number_format((int)($p['amount_jpy'] ?? 0)) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Receipts (消し込み履歴) -->
  <div>
    <h3 style="font-size:14px;font-weight:600;margin-bottom:10px">消し込み履歴</h3>
    <div class="card" style="padding:0;overflow:hidden">
      <?php if (empty($receipts)): ?>
      <div style="padding:20px;text-align:center;color:var(--text-muted);font-size:13px">入金記録がありません</div>
      <?php else: ?>
      <table class="data-table" style="font-size:13px">
        <thead>
          <tr>
            <th>入金日</th>
            <th style="text-align:right">金額</th>
            <th>方法</th>
            <th>参照</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($receipts as $r): ?>
          <tr>
            <td><?= htmlspecialchars($r['received_at']) ?></td>
            <td style="text-align:right;color:var(--green);font-weight:600">¥<?= number_format((int)$r['amount_jpy']) ?></td>
            <td><?php
              $methods = ['bank_transfer'=>'銀行振込','cash'=>'現金','credit_card'=>'カード','other'=>'その他'];
              echo htmlspecialchars($methods[$r['payment_method']] ?? $r['payment_method']);
            ?></td>
            <td style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($r['reference'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- TTS Rate info -->
    <?php if (!empty($ttsRates['average'])): ?>
    <h3 style="font-size:14px;font-weight:600;margin:16px 0 10px">適用TTSレート（請求時）</h3>
    <div class="card" style="padding:14px;font-size:12px">
      <?php foreach (['BTC','ETH','XRP'] as $sym): ?>
      <?php $v = $ttsRates['average'][$sym] ?? null; if (!$v) continue; ?>
      <div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid var(--border)">
        <span style="font-weight:600"><?= $sym ?>/JPY</span>
        <span>¥<?= number_format($v, 2) ?></span>
      </div>
      <?php endforeach; ?>
      <div style="color:var(--text-muted);margin-top:6px"><?= htmlspecialchars($ttsRates['fetched_at'] ?? '') ?></div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Mark Paid Modal -->
<div id="markPaidModal" class="modal-overlay">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <h3>消し込み（入金登録）</h3>
      <button class="modal-close" onclick="document.getElementById('markPaidModal').classList.remove('is-open')">×</button>
    </div>
    <div class="modal-body">
      <div class="form-row" style="grid-template-columns:1fr 1fr">
        <div class="form-group">
          <label class="form-label">入金額（円）<span style="color:var(--red)">*</span></label>
          <input type="number" id="markAmount" class="form-input" value="<?= max(0, $remaining) ?>" min="1">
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
        <button class="btn btn-secondary" onclick="document.getElementById('markPaidModal').classList.remove('is-open')">キャンセル</button>
        <button class="btn btn-primary" onclick="submitMarkPaid()">入金登録</button>
      </div>
    </div>
  </div>
</div>

<script>
const INVOICE_ID = <?= (int)$invoice['id'] ?>;

function openMarkPaidModal() {
  document.getElementById('markPaidModal').classList.add('is-open');
}

async function submitMarkPaid() {
  const amount = document.getElementById('markAmount').value;
  if (!amount || +amount <= 0) { showToast('入金額を入力してください。', 'error'); return; }
  const res = await postJson('index.php?page=settlement-mark-paid', {
    id: INVOICE_ID,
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
  if (!confirm('請求メールを送信しますか？')) return;
  const res = await postJson('index.php?page=settlement-resend-mail', { id: INVOICE_ID, _csrf: CSRF });
  showToast(res.message ?? (res.success ? '送信しました。' : 'エラーが発生しました。'), res.success ? 'success' : 'error');
}

document.getElementById('markPaidModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) e.currentTarget.classList.remove('is-open');
});
</script>
