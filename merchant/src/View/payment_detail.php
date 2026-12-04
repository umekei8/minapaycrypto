<?php
$statusLabels = [
    'confirmed' => ['label' => '完了', 'class' => 'badge-confirmed'],
    'pending'   => ['label' => '待機中', 'class' => 'badge-pending'],
    'expired'   => ['label' => '期限切れ', 'class' => 'badge-expired'],
    'failed'    => ['label' => '失敗', 'class' => 'badge-failed'],
];
$s = $statusLabels[$payment['status']] ?? ['label' => $payment['status'], 'class' => ''];
?>
<div class="card">
  <div class="card-header">
    <span class="card-title">決済詳細 #<?= $payment['id'] ?></span>
    <span class="badge <?= $s['class'] ?>"><?= $s['label'] ?></span>
  </div>
  <div class="card-body">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">
      <div>
        <h4 style="font-size:13px;font-weight:700;color:#6c757d;margin-bottom:14px;text-transform:uppercase;letter-spacing:.04em;">金額情報</h4>
        <table style="width:100%;font-size:14px;border-collapse:collapse;">
          <tr>
            <td style="padding:8px 0;color:#6c757d;width:50%;">請求金額 (JPY)</td>
            <td style="font-weight:700;font-size:18px;">¥<?= number_format((float)$payment['amount_jpy']) ?></td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">手数料</td>
            <td style="border-top:1px solid #e9ecef;">
              ¥<?= number_format((float)($payment['fee_jpy'] ?? 0)) ?>
              (<?= number_format((float)($payment['fee_percent'] ?? 0), 1) ?>%)
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">加盟店取り分</td>
            <td style="border-top:1px solid #e9ecef;">¥<?= number_format((float)($payment['amount_jpy'] - ($payment['fee_jpy'] ?? 0))) ?></td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">通貨</td>
            <td style="border-top:1px solid #e9ecef;"><?= htmlspecialchars($payment['currency']) ?></td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">暗号通貨レート</td>
            <td style="border-top:1px solid #e9ecef;">
              <?= $payment['rate_jpy'] ? '¥' . number_format((float)$payment['rate_jpy']) : '—' ?>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">暗号通貨量</td>
            <td style="border-top:1px solid #e9ecef;"><?= htmlspecialchars((string)($payment['amount_crypto'] ?? '—')) ?></td>
          </tr>
        </table>
      </div>
      <div>
        <h4 style="font-size:13px;font-weight:700;color:#6c757d;margin-bottom:14px;text-transform:uppercase;letter-spacing:.04em;">取引情報</h4>
        <table style="width:100%;font-size:14px;border-collapse:collapse;">
          <tr>
            <td style="padding:8px 0;color:#6c757d;width:50%;">作成日時</td>
            <td><?= date('Y/m/d H:i:s', strtotime($payment['created_at'])) ?></td>
          </tr>
          <?php if ($payment['confirmed_at'] ?? null): ?>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">確認日時</td>
            <td style="border-top:1px solid #e9ecef;"><?= date('Y/m/d H:i:s', strtotime($payment['confirmed_at'])) ?></td>
          </tr>
          <?php endif; ?>
          <?php if ($payment['expires_at'] ?? null): ?>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">有効期限</td>
            <td style="border-top:1px solid #e9ecef;"><?= date('Y/m/d H:i:s', strtotime($payment['expires_at'])) ?></td>
          </tr>
          <?php endif; ?>
          <tr>
            <td style="padding:8px 0;color:#6c757d;border-top:1px solid #e9ecef;">受取アドレス</td>
            <td style="border-top:1px solid #e9ecef;font-size:12px;word-break:break-all;">
              <?= !empty($payment['receiving_address']) ? htmlspecialchars($payment['receiving_address']) : '—' ?>
            </td>
          </tr>
        </table>
      </div>
    </div>

    <?php if ($payment['tx_hash'] ?? null): ?>
    <div style="margin-top:24px;padding:16px;background:#f8f9fa;border-radius:8px;">
      <div style="font-size:12px;font-weight:700;color:#6c757d;margin-bottom:6px;">トランザクションハッシュ</div>
      <code style="font-size:12px;word-break:break-all;"><?= htmlspecialchars($payment['tx_hash']) ?></code>
    </div>
    <?php endif; ?>
  </div>
</div>

<a href="/merchant/index.php?page=payments" class="btn btn-outline">← 決済一覧に戻る</a>
