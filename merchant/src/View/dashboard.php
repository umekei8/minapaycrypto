<?php
// Status badge helper
function statusBadge(string $s): string {
    $map = [
        'confirmed' => '<span class="badge badge-confirmed">完了</span>',
        'pending'   => '<span class="badge badge-pending">待機中</span>',
        'expired'   => '<span class="badge badge-expired">期限切れ</span>',
        'failed'    => '<span class="badge badge-failed">失敗</span>',
    ];
    return $map[$s] ?? "<span class=\"badge\">{$s}</span>";
}
?>
<!-- Stats grid -->
<div class="stats-grid">
  <div class="stat-card accent">
    <div class="stat-label">今月の売上</div>
    <div class="stat-value">¥<?= number_format((float)$monthStats['total_jpy']) ?></div>
    <div class="stat-sub"><?= number_format((int)$monthStats['payment_count']) ?> 件の決済</div>
  </div>
  <div class="stat-card success">
    <div class="stat-label">加盟店取り分（今月）</div>
    <div class="stat-value">¥<?= number_format((float)$monthStats['merchant_total_jpy']) ?></div>
    <div class="stat-sub">手数料控除後</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">過去30日間</div>
    <div class="stat-value">¥<?= number_format((float)$last30['total']) ?></div>
    <div class="stat-sub"><?= number_format((int)$last30['cnt']) ?> 件</div>
  </div>
  <div class="stat-card warning">
    <div class="stat-label">処理待ち</div>
    <div class="stat-value"><?= (int)$pending ?></div>
    <div class="stat-sub">件の決済</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;">
  <!-- Recent payments -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">最近の決済</span>
      <a href="/merchant/index.php?page=payments" class="btn btn-outline btn-sm">すべて見る</a>
    </div>
    <div class="table-wrap">
      <table class="table table-hover">
        <thead>
          <tr>
            <th>日時</th>
            <th>金額</th>
            <th>通貨</th>
            <th>ステータス</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentPayments)): ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:40px;">決済はまだありません</td></tr>
          <?php else: ?>
          <?php foreach ($recentPayments as $p): ?>
          <tr>
            <td style="font-size:12px;color:#6c757d;"><?= date('m/d H:i', strtotime($p['created_at'])) ?></td>
            <td class="fw-bold">¥<?= number_format((float)$p['amount_jpy']) ?></td>
            <td><?= htmlspecialchars($p['currency']) ?></td>
            <td><?= statusBadge($p['status']) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Wallet status -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">ウォレット</span>
      <a href="/merchant/index.php?page=wallets" class="btn btn-outline btn-sm">管理</a>
    </div>
    <div class="card-body">
      <?php if (empty($wallets)): ?>
      <div class="empty-state">
        <div class="empty-icon">🔑</div>
        <p>ウォレットが未設定です</p>
        <a href="/merchant/index.php?page=wallets" class="btn btn-primary btn-sm" style="margin-top:12px;">設定する</a>
      </div>
      <?php else: ?>
      <?php foreach ($wallets as $w): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #e9ecef;">
        <span style="font-weight:700;min-width:48px;"><?= htmlspecialchars($w['currency']) ?></span>
        <span style="font-size:11px;color:#6c757d;word-break:break-all;">
          <?= $w['wallet_address']
            ? htmlspecialchars(substr($w['wallet_address'], 0, 12) . '...' . substr($w['wallet_address'], -6))
            : '<span style="color:#dc3545;">未設定</span>' ?>
        </span>
        <?php if ($w['wallet_address']): ?>
        <span class="badge badge-active" style="margin-left:auto;">設定済</span>
        <?php else: ?>
        <span class="badge badge-failed" style="margin-left:auto;">未設定</span>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Daily chart -->
<?php if (!empty($dailyData)): ?>
<div class="card" style="margin-top:0;">
  <div class="card-header">
    <span class="card-title">過去14日間の売上推移</span>
  </div>
  <div class="card-body">
    <canvas id="salesChart" height="80"></canvas>
  </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function() {
  const labels = <?= json_encode(array_column($dailyData, 'day')) ?>;
  const totals = <?= json_encode(array_map(fn($r) => (float)$r['total'], $dailyData)) ?>;
  new Chart(document.getElementById('salesChart'), {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: '売上 (JPY)',
        data: totals,
        backgroundColor: 'rgba(13,110,253,0.18)',
        borderColor: '#0d6efd',
        borderWidth: 2,
        borderRadius: 4,
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: {
        y: { ticks: { callback: v => '¥' + v.toLocaleString() } }
      }
    }
  });
})();
</script>
<?php endif; ?>
