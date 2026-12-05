<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">配下加盟店数</div>
    <div class="kpi-value"><?= number_format($merchantCount) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">稼働端末数</div>
    <div class="kpi-value"><?= number_format($activeDevices) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">今月の決済件数</div>
    <div class="kpi-value"><?= number_format((int)($monthStats['cnt'] ?? 0)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">今月の決済額（JPY）</div>
    <div class="kpi-value">¥<?= number_format((int)($monthStats['total_jpy'] ?? 0)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">30日間の決済件数</div>
    <div class="kpi-value"><?= number_format((int)($last30['cnt'] ?? 0)) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">30日間の決済額（JPY）</div>
    <div class="kpi-value">¥<?= number_format((int)($last30['total_jpy'] ?? 0)) ?></div>
  </div>
</div>

<!-- Daily trend chart -->
<div class="card" style="margin-bottom:24px;">
  <div class="card-header">直近14日間の決済推移</div>
  <div class="card-body">
    <?php if (empty($dailyData)): ?>
    <p style="color:#6c757d;text-align:center;padding:40px 0;">この期間に決済データはありません。</p>
    <?php else: ?>
    <canvas id="dailyChart" height="80"></canvas>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
    <script>
    (function() {
      const raw = <?= json_encode($dailyData, JSON_UNESCAPED_UNICODE) ?>;
      const labels = raw.map(r => r.day);
      const data   = raw.map(r => parseInt(r.total_jpy));
      new Chart(document.getElementById('dailyChart'), {
        type: 'bar',
        data: {
          labels,
          datasets: [{
            label: '決済額(JPY)',
            data,
            backgroundColor: 'rgba(13,110,253,0.6)',
            borderColor: '#0d6efd',
            borderWidth: 1,
          }]
        },
        options: {
          responsive: true,
          plugins: { legend: { display: false } },
          scales: {
            y: { beginAtZero: true, ticks: { callback: v => '¥' + v.toLocaleString() } }
          }
        }
      });
    })();
    </script>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">

  <!-- Top merchants -->
  <div class="card">
    <div class="card-header">
      今月のトップ加盟店
      <a href="/agent/index.php?page=merchants" style="font-size:13px;float:right;">一覧を見る →</a>
    </div>
    <div class="card-body" style="padding:0;">
      <?php if (empty($topMerchants)): ?>
      <p style="padding:20px;color:#6c757d;">データなし</p>
      <?php else: ?>
      <table class="data-table">
        <thead>
          <tr><th>加盟店</th><th>件数</th><th>金額(JPY)</th></tr>
        </thead>
        <tbody>
        <?php foreach ($topMerchants as $m): ?>
          <tr>
            <td>
              <div><?= htmlspecialchars($m['store_name'] ?: $m['name']) ?></div>
              <div style="font-size:12px;color:#6c757d;"><?= htmlspecialchars($m['code']) ?></div>
            </td>
            <td><?= number_format((int)$m['tx_count']) ?></td>
            <td>¥<?= number_format((int)$m['total_jpy']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Recent payments -->
  <div class="card">
    <div class="card-header">
      最近の決済
      <a href="/agent/index.php?page=payments" style="font-size:13px;float:right;">すべて見る →</a>
    </div>
    <div class="card-body" style="padding:0;">
      <?php if (empty($recentPayments)): ?>
      <p style="padding:20px;color:#6c757d;">データなし</p>
      <?php else: ?>
      <table class="data-table">
        <thead>
          <tr><th>加盟店</th><th>通貨</th><th>金額(JPY)</th><th>状態</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recentPayments as $p): ?>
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
            <td style="font-size:12px;"><?= htmlspecialchars($p['merchant_code']) ?></td>
            <td><?= htmlspecialchars($p['currency']) ?></td>
            <td>¥<?= number_format((int)$p['amount_jpy']) ?></td>
            <td><span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

</div>
