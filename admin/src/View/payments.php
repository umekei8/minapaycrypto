<?php declare(strict_types=1);
/**
 * 決済一覧 View
 * Variables: $payments, $total, $page, $limit, $totalPages,
 *            $q, $status, $currency, $merchantId, $dateFrom, $dateTo, $merchants
 */

$statusLabels = [
    'pending'   => ['label'=>'待機中',   'class'=>'pending'],
    'confirmed' => ['label'=>'確認済',   'class'=>'active'],
    'expired'   => ['label'=>'期限切れ', 'class'=>'suspended'],
    'failed'    => ['label'=>'失敗',     'class'=>'rejected'],
];

// Japan-compliant currencies only (USDT/SOL removed per Japanese regulations)
$currencyLabel = [
    'BTC' => ['icon'=>'₿', 'color'=>'#f7931a'],
    'ETH' => ['icon'=>'Ξ', 'color'=>'#627eea'],
    'XRP' => ['icon'=>'✕', 'color'=>'#346aa9'],
];

$fmtJpy    = fn(float $v): string => '¥' . number_format((int)$v);
$fmtCrypto = function(float $v, string $cur): string {
    if ($cur === 'BTC') return number_format($v, 6);
    return number_format($v, 4);
};

$csvParams = http_build_query([
    'page' => 'payments', 'q' => $q, 'status' => $status,
    'currency' => $currency, 'merchant_id' => $merchantId,
    'date_from' => $dateFrom, 'date_to' => $dateTo,
    'amount_min' => $amountMin ?? '', 'amount_max' => $amountMax ?? '',
    'csv' => 1,
]);
?>

<!-- Page actions -->
<div class="page-actions">
  <span class="text-muted" style="font-size:13px">全 <?= number_format($total) ?> 件</span>
  <a href="index.php?<?= $csvParams ?>" class="btn btn-outline btn-sm">📥 CSV</a>
</div>

<!-- Search bar -->
<form method="get" action="index.php" class="search-bar">
  <input type="hidden" name="page" value="payments">
  <input type="text" name="q" placeholder="決済コード / Txハッシュ" value="<?= htmlspecialchars($q) ?>" style="flex:1;min-width:160px">
  <select name="status">
    <option value="">全ステータス</option>
    <?php foreach ($statusLabels as $val => $info): ?>
    <option value="<?= $val ?>" <?= $status===$val ? 'selected' : '' ?>><?= $info['label'] ?></option>
    <?php endforeach; ?>
  </select>
  <select name="currency">
    <option value="">全通貨</option>
    <?php foreach (array_keys($currencyLabel) as $c): ?>
    <option value="<?= $c ?>" <?= $currency===$c ? 'selected' : '' ?>><?= $c ?></option>
    <?php endforeach; ?>
  </select>
  <select name="merchant_id">
    <option value="">全加盟店</option>
    <?php foreach ($merchants as $m): ?>
    <option value="<?= $m['id'] ?>" <?= $merchantId===$m['id'] ? 'selected' : '' ?>>
      [<?= htmlspecialchars($m['code']) ?>] <?= htmlspecialchars($m['name']) ?>
    </option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
  <span style="color:var(--text-muted)">〜</span>
  <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
  <input type="number" name="amount_min" value="<?= htmlspecialchars((string)($amountMin ?? '')) ?>"
         placeholder="最小金額(JPY)" min="0" style="width:130px">
  <span style="color:var(--text-muted)">〜</span>
  <input type="number" name="amount_max" value="<?= htmlspecialchars((string)($amountMax ?? '')) ?>"
         placeholder="最大金額(JPY)" min="0" style="width:130px">
  <button type="submit" class="btn btn-outline btn-sm">🔍 絞込</button>
  <a href="?page=payments" class="btn btn-outline btn-sm">クリア</a>
</form>

<!-- Table -->
<div class="card" style="margin-top:0">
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
            <th>Txハッシュ</th>
            <th>日時</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($payments)): ?>
          <tr>
            <td colspan="9" class="text-center text-muted" style="padding:40px">
              該当する決済がありません
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($payments as $p):
            $cur  = $p['currency'];
            $meta = $currencyLabel[$cur] ?? ['icon'=>'?','color'=>'#999'];
            $si   = $statusLabels[$p['status']] ?? ['label'=>$p['status'],'class'=>'pending'];
          ?>
          <tr>
            <td><code style="font-size:11px"><?= htmlspecialchars($p['payment_code']) ?></code></td>
            <td>
              <?php if ($p['merchant_name']): ?>
              <a href="?page=merchant-detail&id=<?= $p['merchant_id'] ?>" style="color:inherit">
                <?= htmlspecialchars($p['merchant_name']) ?>
              </a>
              <?php else: ?>
              <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge" style="background:<?= $meta['color'] ?>22;color:<?= $meta['color'] ?>">
                <?= $meta['icon'] ?> <?= htmlspecialchars($cur) ?>
              </span>
            </td>
            <td style="font-weight:600">
              <?= $fmtCrypto((float)$p['amount_crypto'], $cur) ?>
              <small class="text-muted"><?= htmlspecialchars($cur) ?></small>
            </td>
            <td><?= $fmtJpy((float)$p['amount_jpy']) ?></td>
            <td><span class="badge badge-<?= $si['class'] ?>"><?= $si['label'] ?></span></td>
            <td>
              <?php if ($p['tx_hash']): ?>
              <code style="font-size:10px" title="<?= htmlspecialchars($p['tx_hash']) ?>">
                <?= substr($p['tx_hash'], 0, 12) ?>…
              </code>
              <?php else: ?>
              <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td style="white-space:nowrap"><?= date('m/d H:i', strtotime($p['created_at'])) ?></td>
            <td>
              <button class="btn btn-outline btn-sm" onclick="showPaymentDetail(<?= $p['id'] ?>)">詳細</button>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Payment detail modal -->
<div id="paymentDetailModal" style="display:none;position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.45);align-items:center;justify-content:center">
  <div style="background:var(--bg-card,#fff);border-radius:12px;width:min(640px,96vw);max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="display:flex;align-items:center;justify-content:space-between;padding:20px 24px;border-bottom:1px solid var(--border,#e5e7eb)">
      <h3 style="margin:0;font-size:17px">決済詳細</h3>
      <button onclick="closePaymentDetail()" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--text-muted,#6b7280)">✕</button>
    </div>
    <div id="paymentDetailBody" style="padding:24px">
      <div style="text-align:center;padding:32px;color:var(--text-muted,#6b7280)">読み込み中…</div>
    </div>
  </div>
</div>

<script>
function showPaymentDetail(id) {
  const modal = document.getElementById('paymentDetailModal');
  const body  = document.getElementById('paymentDetailBody');
  modal.style.display = 'flex';
  body.innerHTML = '<div style="text-align:center;padding:32px;color:#6b7280">読み込み中…</div>';

  fetch('index.php?page=payment-detail&id=' + id)
    .then(r => r.json())
    .then(p => {
      if (p.error) { body.innerHTML = '<p style="color:red">' + p.error + '</p>'; return; }

      const statusMap = {pending:'待機中', confirmed:'確認済', expired:'期限切れ', failed:'失敗'};
      const status = statusMap[p.status] || p.status;
      const fmtJpy = v => '¥' + Number(v||0).toLocaleString();
      const fmtDate = s => s ? s.replace('T',' ').substring(0,16) : '—';

      const txLink = buildTxLink(p.currency, p.tx_hash);

      body.innerHTML = `
        <dl style="display:grid;grid-template-columns:140px 1fr;gap:10px 16px;font-size:14px">
          <dt style="color:#6b7280">決済コード</dt>
          <dd><code>${esc(p.payment_code)}</code></dd>
          <dt style="color:#6b7280">加盟店</dt>
          <dd>${esc(p.merchant_name||'—')}</dd>
          <dt style="color:#6b7280">通貨</dt>
          <dd><strong>${esc(p.currency)}</strong></dd>
          <dt style="color:#6b7280">暗号通貨額</dt>
          <dd>${parseFloat(p.amount_crypto||0).toFixed(6)} ${esc(p.currency)}</dd>
          <dt style="color:#6b7280">JPY換算</dt>
          <dd><strong>${fmtJpy(p.amount_jpy)}</strong></dd>
          <dt style="color:#6b7280">手数料 (JPY)</dt>
          <dd>${fmtJpy(p.fee_jpy)}</dd>
          <dt style="color:#6b7280">加盟店受取 (JPY)</dt>
          <dd>${fmtJpy(p.merchant_amount_jpy)}</dd>
          <dt style="color:#6b7280">ステータス</dt>
          <dd>${status}</dd>
          <dt style="color:#6b7280">ウォレットアドレス</dt>
          <dd style="word-break:break-all"><code style="font-size:11px">${esc(p.receiving_address||'—')}</code></dd>
          <dt style="color:#6b7280">Txハッシュ</dt>
          <dd style="word-break:break-all">${txLink}</dd>
          <dt style="color:#6b7280">作成日時</dt>
          <dd>${fmtDate(p.created_at)}</dd>
          <dt style="color:#6b7280">確認日時</dt>
          <dd>${fmtDate(p.confirmed_at)}</dd>
          <dt style="color:#6b7280">有効期限</dt>
          <dd>${fmtDate(p.expires_at)}</dd>
          ${p.origin === 'online' ? `<dt style="color:#6b7280">支払元</dt><dd>オンライン決済</dd>` : ''}
        </dl>`;
    })
    .catch(e => { body.innerHTML = '<p style="color:red">エラー: ' + e.message + '</p>'; });
}

function buildTxLink(currency, hash) {
  if (!hash) return '—';
  const safe = esc(hash);
  const short = hash.substring(0, 16) + '…';
  const urls = {
    BTC: 'https://mempool.space/tx/',
    ETH: 'https://etherscan.io/tx/',
    XRP: 'https://xrpscan.com/tx/',
    SOL: 'https://solscan.io/tx/',
    JPYC:'https://etherscan.io/tx/',
  };
  const base = urls[currency] || '';
  if (!base) return `<code style="font-size:11px">${safe}</code>`;
  return `<a href="${base}${safe}" target="_blank" style="font-size:11px">${short}</a>`;
}

function esc(s) {
  if (!s) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function closePaymentDetail() {
  document.getElementById('paymentDetailModal').style.display = 'none';
}

document.getElementById('paymentDetailModal').addEventListener('click', function(e) {
  if (e.target === this) closePaymentDetail();
});
</script>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
  <a href="?<?= http_build_query(['page'=>'payments','q'=>$q,'status'=>$status,'currency'=>$currency,'p'=>$i]) ?>"
     class="<?= $i===$page ? 'current' : '' ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>
