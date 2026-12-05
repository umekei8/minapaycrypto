<?php declare(strict_types=1);
/**
 * Dashboard view — crypto-first display
 *
 * Variables: $cryptoStats, $kpi, $rates, $daily, $recent, $reviewQueue
 */

// Japan-compliant currencies only (USDT/SOL removed per Japanese regulations)
$currencyMeta = [
    'BTC' => ['symbol'=>'₿', 'name'=>'Bitcoin',  'ticker'=>'BTC', 'color'=>'#f7931a', 'bg'=>'rgba(247,147,26,.12)'],
    'ETH' => ['symbol'=>'Ξ', 'name'=>'Ethereum', 'ticker'=>'ETH', 'color'=>'#627eea', 'bg'=>'rgba(98,126,234,.12)'],
    'XRP' => ['symbol'=>'✕', 'name'=>'XRP',      'ticker'=>'XRP', 'color'=>'#346aa9', 'bg'=>'rgba(52,106,169,.12)'],
];

$fmtCrypto = function(float $v, string $currency): string {
    if ($currency === 'BTC') return number_format($v, 6);
    return number_format($v, 4);
};

$fmtJpy = fn(float $v): string => '¥' . number_format((int)$v);

$period = $_GET['period'] ?? 'today';
$periodLabels = ['today'=>'今日','week'=>'7日間','month'=>'30日間','alltime'=>'全期間'];

// Inline SVG icons
$svgCheck = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
$svgClock = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
$svgStore = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>';
$svgDevice = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
$svgAlert = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>';
$svgJpy = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>';
$svgArrow = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>';
?>

<!-- Period Selector -->
<div class="period-tabs">
  <?php foreach ($periodLabels as $k => $lbl): ?>
  <a href="?page=dashboard&period=<?= $k ?>"
     class="period-tab <?= $period===$k ? 'active' : '' ?>">
    <?= $lbl ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- ── 暗号通貨別サマリー ──────────────────────────────── -->
<div class="section-title">暗号通貨別売上（<?= htmlspecialchars($periodLabels[$period] ?? $period) ?>）</div>
<div class="kpi-crypto-grid">
<?php
$periodData = $cryptoStats[$period] ?? [];
if (empty($periodData)): ?>
  <div class="card" style="grid-column:1/-1">
    <div class="card-body" style="text-align:center;color:var(--text-muted);padding:40px">
      この期間の確認済み決済はありません。
    </div>
  </div>
<?php else:
  foreach ($periodData as $row):
    $cur  = $row['currency'];
    $meta = $currencyMeta[$cur] ?? ['symbol'=>'?','name'=>$cur,'ticker'=>$cur,'color'=>'#999','bg'=>'#eee'];
?>
  <div class="kpi-crypto-card" data-currency="<?= htmlspecialchars($cur) ?>">
    <div class="kpi-crypto-header">
      <div class="crypto-icon-wrap" style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>">
        <?= $meta['symbol'] ?>
      </div>
      <div>
        <div class="crypto-name"><?= htmlspecialchars($meta['name']) ?></div>
        <div class="crypto-ticker"><?= htmlspecialchars($meta['ticker']) ?></div>
      </div>
    </div>

    <!-- Primary: payment count (big) -->
    <div class="crypto-count-big"><?= number_format((int)$row['count']) ?></div>
    <div class="crypto-count-label">件の確認済み決済</div>

    <div class="crypto-divider"></div>

    <!-- Secondary: amounts (subtle) -->
    <div class="crypto-amount-row">
      <?= $fmtCrypto((float)$row['total_crypto'], $cur) ?>
      <span style="font-size:11px;font-weight:400;color:var(--text-muted)">&nbsp;<?= htmlspecialchars($cur) ?></span>
    </div>
    <div class="crypto-jpy"><?= $fmtJpy((float)$row['total_jpy']) ?> 相当（JPY換算）</div>
  </div>
<?php endforeach; endif; ?>
</div>

<!-- ── KPI サマリー ───────────────────────────────────── -->
<div class="section-title">運営サマリー</div>
<div class="kpi-grid">
  <div class="kpi-card kpi-green">
    <div class="kpi-label">今日の決済件数</div>
    <div class="kpi-value"><?= number_format((int)($kpi['payments_today'] ?? 0)) ?> <small>件</small></div>
    <div class="kpi-card-icon" style="color:var(--green)"><?= $svgCheck ?></div>
  </div>
  <div class="kpi-card kpi-primary">
    <div class="kpi-label">今日の売上（JPY換算）</div>
    <div class="kpi-value" style="font-size:20px"><?= $fmtJpy((float)($kpi['jpy_today'] ?? 0)) ?></div>
    <div class="kpi-card-icon" style="color:var(--primary)"><?= $svgJpy ?></div>
  </div>
  <div class="kpi-card kpi-orange">
    <div class="kpi-label">処理待ち決済</div>
    <div class="kpi-value"><?= number_format((int)($kpi['payments_pending'] ?? 0)) ?> <small>件</small></div>
    <div class="kpi-card-icon" style="color:var(--orange)"><?= $svgClock ?></div>
  </div>
  <div class="kpi-card kpi-green">
    <div class="kpi-label">アクティブ加盟店</div>
    <div class="kpi-value"><?= number_format((int)($kpi['merchants_active'] ?? 0)) ?> <small>店</small></div>
    <div class="kpi-card-icon" style="color:var(--green)"><?= $svgStore ?></div>
  </div>
  <div class="kpi-card kpi-primary">
    <div class="kpi-label">審査待ち加盟店</div>
    <div class="kpi-value"><?= number_format((int)($kpi['merchants_pending'] ?? 0)) ?> <small>件</small></div>
    <div class="kpi-card-icon" style="color:var(--primary)"><?= $svgAlert ?></div>
  </div>
  <div class="kpi-card kpi-blue">
    <div class="kpi-label">稼働中端末</div>
    <div class="kpi-value"><?= number_format((int)($kpi['devices_active'] ?? 0)) ?> <small>台</small></div>
    <div class="kpi-card-icon" style="color:var(--blue)"><?= $svgDevice ?></div>
  </div>
</div>

<!-- ── 要対応アラート ──────────────────────────────────── -->
<?php
$pendingCr       = (int)($kpi['change_requests_pending'] ?? 0);
$sentInvoices    = (int)($kpi['invoices_sent'] ?? 0);
if ($pendingCr > 0 || $sentInvoices > 0):
?>
<div class="section-title">要対応アイテム</div>
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px">
  <?php if ($pendingCr > 0): ?>
  <a href="index.php?page=change-requests&status=pending" style="text-decoration:none;flex:1;min-width:200px">
    <div class="card" style="padding:16px 20px;display:flex;align-items:center;gap:14px;border-left:3px solid var(--orange)">
      <div style="background:rgba(234,88,12,.12);color:var(--orange);border-radius:50%;width:40px;height:40px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
      </div>
      <div>
        <div style="font-size:13px;color:var(--text-secondary)">未処理の変更申請</div>
        <div style="font-size:22px;font-weight:700;color:var(--orange)"><?= $pendingCr ?> <span style="font-size:14px;font-weight:400">件</span></div>
      </div>
    </div>
  </a>
  <?php endif; ?>

  <?php if ($sentInvoices > 0): ?>
  <a href="index.php?page=invoices&status=sent" style="text-decoration:none;flex:1;min-width:200px">
    <div class="card" style="padding:16px 20px;display:flex;align-items:center;gap:14px;border-left:3px solid var(--blue)">
      <div style="background:rgba(37,99,235,.12);color:var(--blue);border-radius:50%;width:40px;height:40px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      </div>
      <div>
        <div style="font-size:13px;color:var(--text-secondary)">入金待ち請求書</div>
        <div style="font-size:22px;font-weight:700;color:var(--blue)"><?= $sentInvoices ?> <span style="font-size:14px;font-weight:400">件</span></div>
      </div>
    </div>
  </a>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- ── 為替レート ──────────────────────────────────────── -->
<div class="section-title">現在の為替レート</div>
<div class="rate-grid">
<?php foreach ($rates as $currency => $rate):
  $meta = $currencyMeta[$currency] ?? ['symbol'=>'?','name'=>$currency,'color'=>'#999','bg'=>'#eee'];
  $avg  = $rate['avg'];
?>
  <div class="rate-card">
    <div class="rate-label">
      <div class="rate-label-icon" style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>">
        <?= $meta['symbol'] ?>
      </div>
      <?= htmlspecialchars($meta['name']) ?>
    </div>
    <div class="rate-value">
      <?= $avg > 0 ? $fmtJpy($avg) : '—' ?>
    </div>
    <div class="rate-sources">
      <?php
        $srcNames = is_array($rate['sources']) ? implode(' · ', array_keys($rate['sources'])) : '';
      ?>
      <?= $srcNames ?: '取得失敗' ?>（<?= (int)($rate['source_count'] ?? 0) ?> ソース平均）
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- ── 審査待ち加盟店 ───────────────────────────────────── -->
<?php if (!empty($reviewQueue)): ?>
<div class="section-title">審査待ち加盟店</div>
<div class="card">
  <div class="card-body" style="padding:0">
    <div class="table-wrap">
      <table class="table table-hover">
        <thead>
          <tr>
            <th>加盟店コード</th>
            <th>加盟店名</th>
            <th>ステータス</th>
            <th>登録日</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($reviewQueue as $m): ?>
          <tr>
            <td><code><?= htmlspecialchars($m['code']) ?></code></td>
            <td><?= htmlspecialchars($m['name']) ?></td>
            <td><span class="badge badge-<?= $m['status'] ?>"><?= htmlspecialchars($m['status']) ?></span></td>
            <td><?= date('Y/m/d', strtotime($m['created_at'])) ?></td>
            <td>
              <a href="?page=merchants&action=detail&id=<?= $m['id'] ?>" class="btn btn-sm btn-outline">
                詳細 <?= $svgArrow ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ── 直近の決済 ──────────────────────────────────────── -->
<div class="section-title">直近の決済</div>
<div class="card">
  <div class="card-header">
    <h3>直近10件</h3>
    <a href="?page=payments" class="btn btn-sm btn-outline">すべて見る <?= $svgArrow ?></a>
  </div>
  <div class="card-body" style="padding:0">
    <div class="table-wrap">
      <table class="table table-hover">
        <thead>
          <tr>
            <th>決済コード</th>
            <th>加盟店</th>
            <th>通貨</th>
            <th>暗号通貨額</th>
            <th>JPY換算</th>
            <th>ステータス</th>
            <th>日時</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($recent)): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:32px">決済データがありません</td></tr>
        <?php else: ?>
          <?php foreach ($recent as $p):
            $cur  = $p['currency'];
            $meta = $currencyMeta[$cur] ?? ['symbol'=>'?','name'=>$cur,'color'=>'#999','bg'=>'#eee'];
          ?>
          <tr>
            <td><code><?= htmlspecialchars($p['payment_code']) ?></code></td>
            <td><?= htmlspecialchars($p['merchant_name'] ?? '—') ?></td>
            <td>
              <span class="badge badge-currency"
                    style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>">
                <?= $meta['symbol'] ?> <?= htmlspecialchars($cur) ?>
              </span>
            </td>
            <td><?= $fmtCrypto((float)$p['amount_crypto'], $cur) ?> <?= htmlspecialchars($cur) ?></td>
            <td><?= $fmtJpy((float)$p['amount_jpy']) ?></td>
            <td><span class="badge badge-<?= $p['status'] ?>"><?= htmlspecialchars($p['status']) ?></span></td>
            <td style="white-space:nowrap;color:var(--text-muted)"><?= date('m/d H:i', strtotime($p['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
