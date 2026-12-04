<?php
function statusBadge(string $s): string {
    $map = [
        'confirmed' => '<span class="badge badge-confirmed">完了</span>',
        'pending'   => '<span class="badge badge-pending">待機中</span>',
        'expired'   => '<span class="badge badge-expired">期限切れ</span>',
        'failed'    => '<span class="badge badge-failed">失敗</span>',
    ];
    return $map[$s] ?? "<span class=\"badge\">{$s}</span>";
}
// Build query string helper
function qsKeep(array $keep, array $override = []): string {
    $p = array_merge(array_intersect_key($_GET, array_flip($keep)), $override);
    return $p ? '&' . http_build_query($p) : '';
}
?>

<form method="get" action="/merchant/index.php" class="search-bar">
  <input type="hidden" name="page" value="payments">
  <input type="text" name="status" value="<?= htmlspecialchars($status) ?>" placeholder="ステータス (confirmed/pending/expired)">
  <input type="text" name="currency" value="<?= htmlspecialchars($currency) ?>" placeholder="通貨 (BTC/ETH/XRP...)">
  <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
  <span>〜</span>
  <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
  <button type="submit" class="btn btn-primary btn-sm">絞り込み</button>
  <a href="/merchant/index.php?page=payments" class="btn btn-outline btn-sm">リセット</a>
</form>

<div class="card">
  <div class="card-header">
    <span class="card-title">決済一覧</span>
    <span class="text-muted" style="font-size:13px;">全 <?= number_format($total) ?> 件</span>
  </div>
  <div class="table-wrap">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>ID</th>
          <th>日時</th>
          <th>金額 (JPY)</th>
          <th>通貨</th>
          <th>暗号通貨量</th>
          <th>ステータス</th>
          <th>TxHash</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($payments)): ?>
        <tr><td colspan="8" class="text-center text-muted" style="padding:40px;">該当する決済がありません</td></tr>
        <?php else: ?>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td style="font-size:12px;color:#6c757d;">#<?= $p['id'] ?></td>
          <td style="font-size:12px;white-space:nowrap;"><?= date('Y/m/d H:i', strtotime($p['created_at'])) ?></td>
          <td class="fw-bold">¥<?= number_format((float)$p['amount_jpy']) ?></td>
          <td><?= htmlspecialchars($p['currency']) ?></td>
          <td style="font-size:12px;"><?= htmlspecialchars((string)($p['amount_crypto'] ?? '—')) ?></td>
          <td><?= statusBadge($p['status']) ?></td>
          <td style="font-size:11px;color:#6c757d;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
            <?= $p['tx_hash'] ? htmlspecialchars(substr($p['tx_hash'], 0, 10) . '...') : '—' ?>
          </td>
          <td>
            <a href="/merchant/index.php?page=payment-detail&id=<?= $p['id'] ?>" class="btn btn-outline btn-sm">詳細</a>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php if ($page > 1): ?>
    <a href="?page=payments&p=<?= $page-1 ?><?= qsKeep(['status','currency','date_from','date_to']) ?>">‹</a>
    <?php endif; ?>
    <?php for ($i = max(1, $page-2); $i <= min($totalPages, $page+2); $i++): ?>
    <a href="?page=payments&p=<?= $i ?><?= qsKeep(['status','currency','date_from','date_to']) ?>"
       class="<?= $i === $page ? 'current' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
    <a href="?page=payments&p=<?= $page+1 ?><?= qsKeep(['status','currency','date_from','date_to']) ?>">›</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
