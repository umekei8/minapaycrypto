<?php
/**
 * Public payment page — /pay/{token}
 * Customer-facing: shows QR code and payment details.
 * Non-custodial: payment goes directly to merchant's wallet.
 *
 * URL: /pay/{token}  (rewrite rule or accessed as /pay.php?token={token})
 */
declare(strict_types=1);

$baseDir = dirname(__DIR__);
require $baseDir . '/src/Database.php';

$token = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['token'] ?? '');
if (!$token) {
    http_response_code(404);
    die('Not found.');
}

$db = Database::getInstance();

// Load payment link
$st = $db->prepare(
    "SELECT pl.*, m.name AS merchant_name, m.fee_percent
     FROM payment_links pl
     JOIN merchants m ON m.id = pl.merchant_id
     WHERE pl.token = ? AND pl.status = 'active'"
);
$st->execute([$token]);
$link = $st->fetch(PDO::FETCH_ASSOC);

if (!$link) {
    http_response_code(404);
    die('このリンクは無効または期限切れです。');
}

if ($link['expires_at'] && strtotime($link['expires_at']) < time()) {
    $db->prepare("UPDATE payment_links SET status='expired' WHERE id=?")->execute([$link['id']]);
    http_response_code(410);
    die('このリンクは期限切れです。');
}

// Fetch current rate from the admin's cached rate table
$stRate = $db->prepare("SELECT rate_jpy FROM rates WHERE currency = ? ORDER BY fetched_at DESC LIMIT 1");
$stRate->execute([$link['currency']]);
$rateRow = $stRate->fetch(PDO::FETCH_ASSOC);
$rateJpy = $rateRow ? (float)$rateRow['rate_jpy'] : 0;

// Handle payment creation (POST from customer)
$error = '';
$createdPayment = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $amountJpy = (int)($_POST['amount_jpy'] ?? $link['amount_jpy']);
    $customerName  = trim($_POST['customer_name'] ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');

    if ($amountJpy <= 0) {
        $error = '金額を入力してください。';
    } elseif ($link['max_uses'] && $link['use_count'] >= $link['max_uses']) {
        $error = 'このリンクの利用上限に達しました。';
    } else {
        $amountCrypto = $rateJpy > 0 ? round($amountJpy / $rateJpy, 8) : 0;
        $feeJpy = (int)round($amountJpy * (float)$link['fee_percent'] / 100);
        $paymentCode = 'ONL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+30 minutes'));

        $db->prepare(
            "INSERT INTO payments
             (payment_code, merchant_id, device_id, origin, payment_link_id,
              currency, amount_jpy, amount_crypto, rate_jpy,
              fee_percent, fee_jpy, receiving_address,
              customer_name, customer_email,
              status, expires_at)
             VALUES (?,?,NULL,'online',?,?,?,?,?,?,?,?,?,?,'pending',?)"
        )->execute([
            $paymentCode,
            (int)$link['merchant_id'],
            (int)$link['id'],
            $link['currency'],
            $amountJpy,
            (string)$amountCrypto,
            (string)$rateJpy,
            (float)$link['fee_percent'],
            $feeJpy,
            $link['receiving_address'],
            $customerName,
            $customerEmail,
            $expiresAt,
        ]);

        $newId = (int)$db->lastInsertId();

        // Increment use count
        $db->prepare("UPDATE payment_links SET use_count=use_count+1 WHERE id=?")->execute([$link['id']]);

        $createdPayment = [
            'id'           => $newId,
            'payment_code' => $paymentCode,
            'amount_jpy'   => $amountJpy,
            'amount_crypto'=> $amountCrypto,
            'currency'     => $link['currency'],
            'address'      => $link['receiving_address'],
            'expires_at'   => $expiresAt,
            'rate_jpy'     => $rateJpy,
        ];
    }
}

// Status check (AJAX polling)
if (isset($_GET['check']) && isset($_GET['code'])) {
    header('Content-Type: application/json');
    $code = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($_GET['code']));
    $stC = $db->prepare("SELECT status, tx_hash, confirmed_at FROM payments WHERE payment_code=?");
    $stC->execute([$code]);
    $row = $stC->fetch(PDO::FETCH_ASSOC);
    echo json_encode($row ?: ['status' => 'not_found']);
    exit;
}

$currency = $link['currency'];
$fixedAmount = (int)$link['amount_jpy'] > 0;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($link['title']) ?> — みなペイ Crypto</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
:root {
  --primary: #c0392b;
  --bg: #f4f6fa;
  --card: #fff;
  --border: #e3e8f0;
  --text: #1a2236;
  --muted: #6b7a99;
  --green: #1aa584;
  --radius: 12px;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; }
.header { background: var(--primary); color: #fff; padding: 16px 24px; display: flex; align-items: center; gap: 12px; }
.header-logo { font-weight: 700; font-size: 16px; }
.header-merchant { font-size: 13px; opacity: .85; }
.container { max-width: 480px; margin: 0 auto; padding: 24px 16px; }
.card { background: var(--card); border-radius: var(--radius); border: 1px solid var(--border); padding: 24px; margin-bottom: 16px; }
.card-title { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
.card-desc { font-size: 13px; color: var(--muted); margin-bottom: 20px; }
.form-group { margin-bottom: 16px; }
label { display: block; font-size: 12px; font-weight: 600; color: var(--muted); margin-bottom: 6px; letter-spacing: .04em; text-transform: uppercase; }
input[type=text], input[type=email], input[type=number] {
  width: 100%; border: 1.5px solid var(--border); border-radius: 8px;
  padding: 12px 14px; font-size: 15px; font-family: inherit;
  outline: none; transition: border-color .15s;
}
input:focus { border-color: var(--primary); }
.amount-display { font-size: 32px; font-weight: 700; color: var(--text); letter-spacing: -.03em; }
.amount-sub { font-size: 13px; color: var(--muted); margin-top: 4px; }
.btn { width: 100%; background: var(--primary); color: #fff; border: none;
  border-radius: 8px; padding: 14px; font-size: 15px; font-weight: 600;
  cursor: pointer; transition: opacity .15s; }
.btn:hover { opacity: .88; }
.error { background: #fef2f2; border: 1px solid #fca5a5; border-radius: 8px; padding: 12px 14px; color: #991b1b; font-size: 13px; margin-bottom: 16px; }

/* QR payment panel */
.qr-wrap { text-align: center; }
#qrcode { display: inline-block; margin: 16px auto; }
.qr-addr { font-size: 11px; color: var(--muted); word-break: break-all; background: #f4f6fa; border-radius: 6px; padding: 8px 10px; margin-top: 8px; }
.qr-amount { font-size: 28px; font-weight: 700; margin: 8px 0 4px; }
.qr-currency { font-size: 14px; color: var(--muted); }
.timer { font-size: 13px; color: var(--muted); margin-top: 8px; }
.timer span { font-weight: 600; color: var(--primary); }
.status-badge { display: inline-block; padding: 6px 14px; border-radius: 20px; font-size: 13px; font-weight: 600; }
.status-pending  { background: #fff7ed; color: #c2410c; }
.status-confirmed{ background: #ecfdf5; color: #065f46; }
.copy-btn { background: none; border: 1px solid var(--border); border-radius: 6px; padding: 4px 10px; font-size: 12px; cursor: pointer; margin-left: 8px; }
.copy-btn:hover { background: var(--bg); }
.success-panel { text-align: center; padding: 32px 0; }
.success-icon { font-size: 48px; }
.success-title { font-size: 20px; font-weight: 700; margin: 12px 0 6px; }
.success-sub { font-size: 14px; color: var(--muted); }
</style>
</head>
<body>

<div class="header">
  <div>
    <div class="header-logo">みなペイ Crypto</div>
    <div class="header-merchant"><?= htmlspecialchars($link['merchant_name']) ?></div>
  </div>
</div>

<div class="container">

<?php if ($createdPayment): ?>
<!-- QR Code display -->
<div class="card">
  <div class="card-title">お支払い</div>
  <div class="card-desc">QRコードをスキャンするか、アドレスに送金してください</div>

  <div class="qr-wrap">
    <div class="status-badge status-pending" id="statusBadge">待機中</div>
    <div class="qr-amount"><?= number_format($createdPayment['amount_crypto'], 8) ?></div>
    <div class="qr-currency"><?= htmlspecialchars($currency) ?></div>
    <div id="qrcode"></div>
    <div class="qr-addr">
      <?= htmlspecialchars($createdPayment['address']) ?>
      <button class="copy-btn" onclick="copyAddr()">コピー</button>
    </div>
    <div class="timer">有効期限: <span id="timer">30:00</span></div>
  </div>

  <div style="margin-top:16px;border-top:1px solid var(--border);padding-top:16px">
    <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px">
      <span style="color:var(--muted)">JPY金額</span>
      <span>¥<?= number_format($createdPayment['amount_jpy']) ?></span>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px">
      <span style="color:var(--muted)">レート</span>
      <span>1 <?= $currency ?> = ¥<?= number_format($createdPayment['rate_jpy']) ?></span>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:13px">
      <span style="color:var(--muted)">決済コード</span>
      <span style="font-size:11px;font-family:monospace"><?= htmlspecialchars($createdPayment['payment_code']) ?></span>
    </div>
  </div>
</div>

<div id="successPanel" class="card success-panel" style="display:none">
  <div class="success-icon">✅</div>
  <div class="success-title">支払い確認済み</div>
  <div class="success-sub">送金が確認されました。<br>ありがとうございます。</div>
</div>

<script>
// Generate QR
const addr = '<?= addslashes($createdPayment['address']) ?>';
const amount = '<?= addslashes((string)$createdPayment['amount_crypto']) ?>';
const currency = '<?= addslashes($currency) ?>';

let qrStr = addr;
if (currency === 'BTC') qrStr = `bitcoin:${addr}?amount=${amount}`;
if (currency === 'ETH') qrStr = `ethereum:${addr}?value=${amount}`;
if (currency === 'XRP') qrStr = `xrpl:${addr}?amount=${amount}`;

new QRCode(document.getElementById('qrcode'), {
  text: qrStr, width: 200, height: 200,
  colorDark: '#1a2236', colorLight: '#ffffff'
});

// Countdown timer
const expiresAt = new Date('<?= addslashes($createdPayment['expires_at']) ?>').getTime();
const timerEl = document.getElementById('timer');
const countdown = setInterval(() => {
  const left = Math.max(0, expiresAt - Date.now());
  const m = Math.floor(left / 60000);
  const s = Math.floor((left % 60000) / 1000);
  timerEl.textContent = `${m}:${s.toString().padStart(2,'0')}`;
  if (left === 0) clearInterval(countdown);
}, 1000);

// Poll for confirmation
const paymentCode = '<?= addslashes($createdPayment['payment_code']) ?>';
const poll = setInterval(async () => {
  try {
    const r = await fetch(`?token=<?= addslashes($token) ?>&check=1&code=${paymentCode}`);
    const d = await r.json();
    if (d.status === 'confirmed') {
      clearInterval(poll);
      clearInterval(countdown);
      document.getElementById('statusBadge').className = 'status-badge status-confirmed';
      document.getElementById('statusBadge').textContent = '確認済み';
      document.getElementById('successPanel').style.display = 'block';
    }
  } catch(e) {}
}, 5000);

function copyAddr() {
  navigator.clipboard.writeText(addr).then(() => alert('コピーしました'));
}
</script>

<?php else: ?>
<!-- Payment form -->
<?php if ($error): ?>
<div class="error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-title"><?= htmlspecialchars($link['title']) ?></div>
  <?php if ($link['description']): ?>
  <div class="card-desc"><?= htmlspecialchars($link['description']) ?></div>
  <?php endif; ?>

  <?php if ($fixedAmount): ?>
  <div class="amount-display">¥<?= number_format($link['amount_jpy']) ?></div>
  <?php if ($rateJpy > 0): ?>
  <div class="amount-sub">≈ <?= number_format($link['amount_jpy'] / $rateJpy, 6) ?> <?= $currency ?>
    <span style="font-size:11px;color:var(--muted)">(1<?=$currency?>= ¥<?=number_format($rateJpy)?>)</span>
  </div>
  <?php endif; ?>
  <div style="margin-top:8px;font-size:12px;color:var(--muted)">受取通貨: <?= htmlspecialchars($currency) ?></div>
  <?php endif; ?>

  <form method="POST" style="margin-top:20px">
    <input type="hidden" name="action" value="create">

    <?php if (!$fixedAmount): ?>
    <div class="form-group">
      <label>お支払い金額 (JPY)</label>
      <input type="number" name="amount_jpy" min="100" required placeholder="1000">
    </div>
    <?php else: ?>
    <input type="hidden" name="amount_jpy" value="<?= (int)$link['amount_jpy'] ?>">
    <?php endif; ?>

    <div class="form-group">
      <label>お名前 (任意)</label>
      <input type="text" name="customer_name" placeholder="山田 太郎">
    </div>
    <div class="form-group">
      <label>メールアドレス (任意)</label>
      <input type="email" name="customer_email" placeholder="example@email.com">
    </div>

    <button type="submit" class="btn">支払いを開始する →</button>
  </form>
</div>

<div style="text-align:center;font-size:12px;color:var(--muted);padding:16px 0">
  Powered by みなペイ Crypto — Non-custodial crypto payments
</div>
<?php endif; ?>

</div>
</body>
</html>
