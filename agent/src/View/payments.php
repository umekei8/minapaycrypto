<!-- Filter bar -->
<form method="get" action="/agent/index.php" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-bottom:20px;">
  <input type="hidden" name="page" value="payments">
  <div>
    <label class="form-label">キーワード</label>
    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-input" placeholder="決済コード・加盟店" style="width:180px;">
  </div>
  <div>
    <label class="form-label">ステータス</label>
    <select name="status" class="form-input" style="width:120px;">
      <option value="">すべて</option>
      <option value="confirmed" <?= $status === 'confirmed' ? 'selected' : '' ?>>完了</option>
      <option value="pending"   <?= $status === 'pending'   ? 'selected' : '' ?>>待機中</option>
      <option value="expired"   <?= $status === 'expired'   ? 'selected' : '' ?>>期限切れ</option>
    </select>
  </div>
  <div>
    <label class="form-label">通貨</label>
    <select name="currency" class="form-input" style="width:110px;">
      <option value="">すべて</option>
      <?php foreach (['BTC','ETH','XRP','USDT'] as $c): ?>
      <option value="<?= $c ?>" <?= $currency === $c ? 'selected' : '' ?>><?= $c ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="form-label">開始日</label>
    <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="form-input" style="width:140px;">
  </div>
  <div>
    <label class="form-label">終了日</label>
    <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="form-input" style="width:140px;">
  </div>
  <button type="submit" class="btn btn-primary">検索</button>
  <a href="/agent/index.php?page=payments" class="btn btn-secondary">リセット</a>
  <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['csv' => '1']))) ?>" class="btn btn-secondary">CSV出力</a>
</form>

<!-- Summary -->
<div style="display:flex;gap:24px;margin-bottom:16px;flex-wrap:wrap;">
  <div class="kpi-card" style="flex:1;min-width:140px;">
    <div class="kpi-label">絞り込み結果（件数）</div>
    <div class="kpi-value"><?= number_format($total) ?></div>
  </div>
  <div class="kpi-card" style="flex:1;min-width:140px;">
    <div class="kpi-label">確定決済額（JPY）</div>
    <div class="kpi-value">¥<?= number_format((int)($summary['total_jpy'] ?? 0)) ?></div>
  </div>
  <div class="kpi-card" style="flex:1;min-width:140px;">
    <div class="kpi-label">確定決済件数</div>
    <div class="kpi-value"><?= number_format((int)($summary['cnt'] ?? 0)) ?></div>
  </div>
</div>

<!-- Table -->
<div class="card">
  <div class="card-body" style="padding:0;">
    <?php if (empty($payments)): ?>
    <p style="padding:30px;text-align:center;color:#6c757d;">決済データが見つかりません。</p>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>日時</th>
          <th>決済コード</th>
          <th>加盟店</th>
          <th>通貨</th>
          <th>暗号通貨額</th>
          <th>JPY換算</th>
          <th>手数料</th>
          <th>ステータス</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <?php
        $badgeClass = match($p['status']) {
            'confirmed' => 'badge-success',
            'pending'   => 'badge-warning',
            'expired'   => 'badge-secondary',
            default     => 'badge-secondary',
        };
        $statusLabel = match($p['status']) {
            'confirmed' => '完了',
            'pending'   => '待機中',
            'expired'   => '期限切れ',
            default     => $p['status'],
        };
        ?>
        <tr>
          <td style="white-space:nowrap;"><?= date('m/d H:i', strtotime($p['created_at'])) ?></td>
          <td><code style="font-size:11px;"><?= htmlspecialchars(substr($p['payment_code'], 0, 12)) ?>…</code></td>
          <td>
            <div style="font-size:12px;"><?= htmlspecialchars($p['merchant_name']) ?></div>
            <div style="font-size:11px;color:#6c757d;"><?= htmlspecialchars($p['merchant_code']) ?></div>
          </td>
          <td><?= htmlspecialchars($p['currency']) ?></td>
          <td><?= rtrim(rtrim(number_format((float)$p['amount_crypto'], 8), '0'), '.') ?></td>
          <td>¥<?= number_format((int)$p['amount_jpy']) ?></td>
          <td>¥<?= number_format((int)($p['fee_jpy'] ?? 0)) ?></td>
          <td><span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <?php $qs = http_build_query(array_merge($_GET, ['page' => 'payments', 'p' => $i])); ?>
    <a href="/agent/index.php?<?= $qs ?>" class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>
