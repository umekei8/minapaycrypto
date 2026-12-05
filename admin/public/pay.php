<?php
/**
 * Public payment page — /pay/{token}
 * Customer-facing checkout: Stripe/Square-quality UI.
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
    "SELECT pl.*, m.name AS merchant_name, m.fee_percent, m.logo_url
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

// Fetch current rate
$stRate = $db->prepare("SELECT rate_jpy FROM rates WHERE currency = ? ORDER BY fetched_at DESC LIMIT 1");
$stRate->execute([$link['currency']]);
$rateRow  = $stRate->fetch(PDO::FETCH_ASSOC);
$rateJpy  = $rateRow ? (float)$rateRow['rate_jpy'] : 0;

// Status check (AJAX polling)
if (isset($_GET['check'], $_GET['code'])) {
    header('Content-Type: application/json');
    $code = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($_GET['code']));
    $stC  = $db->prepare("SELECT status, tx_hash, confirmed_at FROM payments WHERE payment_code=?");
    $stC->execute([$code]);
    $row  = $stC->fetch(PDO::FETCH_ASSOC);
    echo json_encode($row ?: ['status' => 'not_found']);
    exit;
}

// Handle payment creation (POST)
$error          = '';
$createdPayment = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $amountJpy     = (int)($_POST['amount_jpy'] ?? $link['amount_jpy']);
    $customerName  = trim($_POST['customer_name']  ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');

    if ($amountJpy <= 0) {
        $error = '金額を入力してください。';
    } elseif ($link['max_uses'] && $link['use_count'] >= $link['max_uses']) {
        $error = 'このリンクの利用上限に達しました。';
    } else {
        $amountCrypto = $rateJpy > 0 ? round($amountJpy / $rateJpy, 8) : 0;
        $feeJpy       = (int)round($amountJpy * (float)$link['fee_percent'] / 100);
        $paymentCode  = 'ONL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $expiresAt    = date('Y-m-d H:i:s', strtotime('+30 minutes'));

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
            $customerName ?: null,
            $customerEmail ?: null,
            $expiresAt,
        ]);

        $newId = (int)$db->lastInsertId();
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

$currency    = $link['currency'];
$fixedAmount = (int)$link['amount_jpy'] > 0;
$isEmbed     = isset($_GET['embed']) && $_GET['embed'] === '1';
$successUrl  = preg_replace('/[^\x20-\x7E]/', '', $_GET['success_url'] ?? '');
$cancelUrl   = preg_replace('/[^\x20-\x7E]/', '', $_GET['cancel_url']  ?? '');

// Currency display helpers
$currencyIcons = ['BTC' => '₿', 'ETH' => 'Ξ', 'XRP' => '✕', 'SOL' => '◎', 'JPYC' => '¥'];
$currencyColors = ['BTC' => '#f7931a', 'ETH' => '#627eea', 'XRP' => '#00aae4', 'SOL' => '#9945ff', 'JPYC' => '#1a56db'];
$currencyIcon  = $currencyIcons[$currency]  ?? '●';
$currencyColor = $currencyColors[$currency] ?? '#6366f1';

$approxCrypto = $fixedAmount && $rateJpy > 0
    ? number_format($link['amount_jpy'] / $rateJpy, 8)
    : null;
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<title><?= htmlspecialchars($link['title']) ?> — MinaPay</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300;0,14..32,400;0,14..32,500;0,14..32,600;0,14..32,700;0,14..32,800;1,14..32,400&display=swap">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
/* ── Design tokens ───────────────────────────────────────────────────── */
:root {
  --brand:        #c0392b;
  --brand-dark:   #a93226;
  --brand-light:  #fdf2f1;
  --success:      #0ea472;
  --success-bg:   #ecfdf5;
  --warning:      #d97706;
  --warning-bg:   #fffbeb;
  --error:        #dc2626;
  --error-bg:     #fef2f2;
  --text:         #111827;
  --text-muted:   #6b7280;
  --text-light:   #9ca3af;
  --bg:           #f9fafb;
  --bg-card:      #ffffff;
  --border:       #e5e7eb;
  --border-focus: #c0392b;
  --shadow-sm:    0 1px 2px rgba(0,0,0,.05);
  --shadow-md:    0 4px 16px rgba(0,0,0,.08);
  --shadow-lg:    0 12px 40px rgba(0,0,0,.12);
  --radius-sm:    6px;
  --radius-md:    10px;
  --radius-lg:    16px;
  --radius-xl:    20px;
  --currency-color: <?= $currencyColor ?>;
  --font: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
}

/* ── Reset ───────────────────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { scroll-behavior: smooth; }
body {
  font-family: var(--font);
  background: var(--bg);
  color: var(--text);
  min-height: 100vh;
  font-size: 15px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}

/* ── Page shell ──────────────────────────────────────────────────────── */
.page-bg {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 0 0 48px;
  background: linear-gradient(165deg, #f8f9fc 0%, #f1f3f8 100%);
}

/* ── Top brand strip ─────────────────────────────────────────────────── */
.brand-strip {
  width: 100%;
  background: var(--bg-card);
  border-bottom: 1px solid var(--border);
  padding: 14px 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 32px;
}
.brand-name {
  font-weight: 800;
  font-size: 17px;
  color: var(--brand);
  letter-spacing: -.02em;
  display: flex;
  align-items: center;
  gap: 8px;
}
.brand-logo-circle {
  width: 28px;
  height: 28px;
  background: var(--brand);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-weight: 700;
  font-size: 13px;
  flex-shrink: 0;
}
.brand-secure {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 12px;
  color: var(--text-muted);
  font-weight: 500;
}
.brand-secure svg { color: var(--success); }

/* ── Main card ───────────────────────────────────────────────────────── */
.checkout-wrap {
  width: 100%;
  max-width: 460px;
  padding: 0 16px;
}
.checkout-card {
  background: var(--bg-card);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-lg);
  overflow: hidden;
}

/* ── Product summary ─────────────────────────────────────────────────── */
.product-header {
  padding: 28px 28px 24px;
  border-bottom: 1px solid var(--border);
  background: linear-gradient(135deg, #fff 0%, #fafbfc 100%);
}
.merchant-row {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 20px;
}
.merchant-avatar {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: var(--brand);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 15px;
  flex-shrink: 0;
}
.merchant-name-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  letter-spacing: .06em;
  text-transform: uppercase;
  margin-bottom: 2px;
}
.merchant-name {
  font-size: 14px;
  font-weight: 600;
  color: var(--text);
}
.product-name {
  font-size: 20px;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 4px;
  line-height: 1.3;
}
.product-desc {
  font-size: 13px;
  color: var(--text-muted);
  margin-bottom: 16px;
}

/* ── Amount display ──────────────────────────────────────────────────── */
.amount-block {
  display: flex;
  align-items: flex-end;
  gap: 10px;
  flex-wrap: wrap;
}
.amount-jpy {
  font-size: 36px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.04em;
  line-height: 1;
}
.amount-currency-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: color-mix(in srgb, var(--currency-color) 10%, #fff);
  color: var(--currency-color);
  border: 1px solid color-mix(in srgb, var(--currency-color) 20%, transparent);
  border-radius: 20px;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .02em;
  margin-bottom: 4px;
}
.amount-currency-icon {
  font-size: 14px;
  font-weight: 800;
}
.amount-approx {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 6px;
}
.rate-info {
  font-size: 11px;
  color: var(--text-light);
  margin-top: 2px;
}

/* ── Form section ────────────────────────────────────────────────────── */
.form-section {
  padding: 24px 28px 28px;
}
.form-section-title {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  letter-spacing: .08em;
  text-transform: uppercase;
  margin-bottom: 16px;
}
.form-group {
  margin-bottom: 14px;
}
.form-label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
  margin-bottom: 6px;
  letter-spacing: .02em;
}
.form-label .optional {
  font-weight: 400;
  color: var(--text-light);
  font-size: 11px;
  margin-left: 4px;
}
.form-input {
  width: 100%;
  border: 1.5px solid var(--border);
  border-radius: var(--radius-md);
  padding: 11px 14px;
  font-size: 15px;
  font-family: var(--font);
  color: var(--text);
  background: var(--bg-card);
  outline: none;
  transition: border-color .15s, box-shadow .15s;
  appearance: none;
}
.form-input::placeholder { color: var(--text-light); }
.form-input:focus {
  border-color: var(--border-focus);
  box-shadow: 0 0 0 3px rgba(192,57,43,.1);
}
.form-input:hover:not(:focus) { border-color: #d1d5db; }

/* Amount input with ¥ prefix */
.amount-input-wrap {
  position: relative;
}
.amount-input-wrap .prefix {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 15px;
  font-weight: 600;
  color: var(--text-muted);
  pointer-events: none;
}
.amount-input-wrap .form-input {
  padding-left: 28px;
}

/* ── Pay button ──────────────────────────────────────────────────────── */
.pay-btn {
  width: 100%;
  background: var(--brand);
  color: #fff;
  border: none;
  border-radius: var(--radius-md);
  padding: 15px 20px;
  font-size: 16px;
  font-weight: 700;
  font-family: var(--font);
  cursor: pointer;
  transition: background .15s, transform .1s, box-shadow .15s;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  letter-spacing: -.01em;
  margin-top: 20px;
  box-shadow: 0 4px 14px rgba(192,57,43,.3);
}
.pay-btn:hover  { background: var(--brand-dark); box-shadow: 0 6px 20px rgba(192,57,43,.4); }
.pay-btn:active { transform: scale(.99); }
.pay-btn .arrow { transition: transform .15s; }
.pay-btn:hover .arrow { transform: translateX(3px); }

/* ── Error message ───────────────────────────────────────────────────── */
.error-box {
  background: var(--error-bg);
  border: 1px solid rgba(220,38,38,.2);
  border-radius: var(--radius-md);
  padding: 12px 14px;
  color: var(--error);
  font-size: 13px;
  font-weight: 500;
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin-bottom: 16px;
}

/* ── Trust signals ───────────────────────────────────────────────────── */
.trust-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 20px;
  padding: 16px 28px;
  border-top: 1px solid var(--border);
  background: #fafbfc;
}
.trust-item {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 11px;
  color: var(--text-muted);
  font-weight: 500;
}

/* ── QR payment panel ────────────────────────────────────────────────── */
.qr-section {
  padding: 28px;
}
.qr-step-header {
  text-align: center;
  margin-bottom: 24px;
}
.qr-step-title {
  font-size: 18px;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 4px;
}
.qr-step-sub {
  font-size: 13px;
  color: var(--text-muted);
}

/* Status pill */
.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 14px;
  border-radius: 20px;
  font-size: 13px;
  font-weight: 600;
  margin-bottom: 20px;
}
.status-pill.pending {
  background: var(--warning-bg);
  color: var(--warning);
  border: 1px solid rgba(217,119,6,.15);
}
.status-pill.confirmed {
  background: var(--success-bg);
  color: var(--success);
  border: 1px solid rgba(14,164,114,.15);
}
.status-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: currentColor;
}
.status-dot.pulsing {
  animation: pulse-dot 1.6s ease-in-out infinite;
}
@keyframes pulse-dot {
  0%, 100% { opacity: 1; }
  50% { opacity: .35; }
}

/* QR code wrapper */
.qr-container {
  display: flex;
  justify-content: center;
  margin-bottom: 20px;
}
.qr-frame {
  background: #fff;
  border: 2px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 16px;
  box-shadow: var(--shadow-sm);
  position: relative;
}
.qr-currency-badge {
  position: absolute;
  bottom: -14px;
  left: 50%;
  transform: translateX(-50%);
  background: var(--currency-color);
  color: #fff;
  font-size: 12px;
  font-weight: 800;
  padding: 3px 12px;
  border-radius: 20px;
  letter-spacing: .03em;
  white-space: nowrap;
}

/* Amount summary */
.qr-amount-row {
  text-align: center;
  margin-top: 28px;
  margin-bottom: 20px;
}
.qr-crypto-amount {
  font-size: 28px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.04em;
  line-height: 1;
  display: flex;
  align-items: baseline;
  justify-content: center;
  gap: 6px;
}
.qr-crypto-unit {
  font-size: 16px;
  font-weight: 700;
  color: var(--currency-color);
}
.qr-jpy-equiv {
  font-size: 13px;
  color: var(--text-muted);
  margin-top: 4px;
}

/* Address box */
.address-box {
  background: #f8f9fb;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 12px 14px;
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 16px;
}
.address-text {
  flex: 1;
  font-family: 'SF Mono', 'Fira Code', 'Fira Mono', 'Roboto Mono', monospace;
  font-size: 11px;
  color: var(--text);
  word-break: break-all;
  line-height: 1.5;
}
.copy-btn {
  flex-shrink: 0;
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: var(--radius-sm);
  padding: 6px 12px;
  font-size: 12px;
  font-weight: 600;
  font-family: var(--font);
  cursor: pointer;
  color: var(--text-muted);
  transition: all .15s;
  white-space: nowrap;
}
.copy-btn:hover {
  border-color: var(--brand);
  color: var(--brand);
  background: var(--brand-light);
}
.copy-btn.copied {
  border-color: var(--success);
  color: var(--success);
  background: var(--success-bg);
}

/* Payment details summary */
.detail-rows {
  background: #f8f9fb;
  border-radius: var(--radius-md);
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-bottom: 16px;
}
.detail-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 13px;
}
.detail-label { color: var(--text-muted); }
.detail-value { font-weight: 600; color: var(--text); font-size: 13px; }
.detail-sep { border: none; border-top: 1px solid var(--border); margin: 2px 0; }
.code-mono {
  font-family: 'SF Mono', 'Fira Code', monospace;
  font-size: 11px;
  color: var(--text-muted);
  letter-spacing: .03em;
}

/* Timer */
.timer-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 13px;
  color: var(--text-muted);
  margin-bottom: 20px;
}
.timer-clock { font-size: 15px; }
.timer-countdown {
  font-weight: 700;
  color: var(--text);
  font-variant-numeric: tabular-nums;
  min-width: 42px;
}
.timer-countdown.urgent { color: var(--error); }

/* Instructions */
.qr-instructions {
  margin-bottom: 20px;
}
.instruction-step {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  font-size: 13px;
  color: var(--text-muted);
  padding: 8px 0;
}
.instruction-step + .instruction-step {
  border-top: 1px solid #f0f1f3;
}
.step-num {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: var(--border);
  color: var(--text-muted);
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  margin-top: 1px;
}
.step-text strong { color: var(--text); }

/* ── Success screen ──────────────────────────────────────────────────── */
.success-screen {
  display: none;
  padding: 48px 28px;
  text-align: center;
  flex-direction: column;
  align-items: center;
}
.success-screen.visible { display: flex; }
.success-ring {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: var(--success-bg);
  border: 2px solid rgba(14,164,114,.2);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 20px;
  animation: pop-in .4s cubic-bezier(.34,1.56,.64,1) both;
}
@keyframes pop-in {
  from { transform: scale(.6); opacity: 0; }
  to   { transform: scale(1);  opacity: 1; }
}
.success-check {
  color: var(--success);
  font-size: 32px;
}
.success-title {
  font-size: 22px;
  font-weight: 800;
  color: var(--text);
  margin-bottom: 8px;
  letter-spacing: -.02em;
}
.success-sub {
  font-size: 14px;
  color: var(--text-muted);
  line-height: 1.6;
  margin-bottom: 24px;
}
.tx-info {
  background: var(--bg);
  border-radius: var(--radius-md);
  padding: 12px 16px;
  font-size: 12px;
  color: var(--text-muted);
  word-break: break-all;
  text-align: left;
  width: 100%;
}

/* ── Footer ──────────────────────────────────────────────────────────── */
.page-footer {
  margin-top: 24px;
  text-align: center;
  font-size: 11px;
  color: var(--text-light);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
}
.footer-lock svg { color: var(--success); }

/* ── Responsive ──────────────────────────────────────────────────────── */
@media (max-width: 480px) {
  .checkout-wrap { padding: 0 12px; }
  .product-header { padding: 22px 20px 20px; }
  .form-section { padding: 20px 20px 24px; }
  .qr-section { padding: 22px 20px; }
  .trust-row { gap: 14px; flex-wrap: wrap; }
  .amount-jpy { font-size: 30px; }
  .success-screen { padding: 36px 20px; }
}
</style>
</head>
<body>

<div class="page-bg">

  <!-- Brand strip -->
  <div class="brand-strip">
    <div class="brand-name">
      <div class="brand-logo-circle">M</div>
      MinaPay
    </div>
    <div class="brand-secure">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
      </svg>
      SSL暗号化通信
    </div>
  </div>

  <div class="checkout-wrap">
    <div class="checkout-card">

<?php if ($createdPayment): ?>
<!-- ════════════════ QR PAYMENT SCREEN ════════════════ -->
<div class="qr-section" id="qrPanel">
  <!-- Product reminder -->
  <div class="product-header" style="padding:16px 0 20px;border-bottom:1px solid var(--border);margin-bottom:24px;">
    <div class="merchant-row" style="margin-bottom:12px;">
      <div class="merchant-avatar"><?= mb_substr($link['merchant_name'], 0, 1) ?></div>
      <div>
        <div class="merchant-name-label">支払い先</div>
        <div class="merchant-name"><?= htmlspecialchars($link['merchant_name']) ?></div>
      </div>
    </div>
    <div style="font-size:15px;font-weight:600;color:var(--text);margin-bottom:4px;"><?= htmlspecialchars($link['title']) ?></div>
  </div>

  <!-- Status -->
  <div style="display:flex;justify-content:center;margin-bottom:4px;">
    <div class="status-pill pending" id="statusPill">
      <div class="status-dot pulsing" id="statusDot"></div>
      <span id="statusText">送金待ち</span>
    </div>
  </div>

  <!-- Timer -->
  <div class="timer-row">
    <span class="timer-clock">⏱</span>
    有効期限:
    <span class="timer-countdown" id="timerEl">30:00</span>
  </div>

  <!-- QR code -->
  <div class="qr-container">
    <div class="qr-frame">
      <div id="qrcode"></div>
      <div class="qr-currency-badge"><?= htmlspecialchars($currency) ?></div>
    </div>
  </div>

  <!-- Crypto amount -->
  <div class="qr-amount-row">
    <div class="qr-crypto-amount">
      <?= number_format($createdPayment['amount_crypto'], 8) ?>
      <span class="qr-crypto-unit"><?= htmlspecialchars($currency) ?></span>
    </div>
    <div class="qr-jpy-equiv">¥<?= number_format($createdPayment['amount_jpy']) ?> 相当</div>
  </div>

  <!-- Address -->
  <div class="address-box">
    <div class="address-text" id="addrText"><?= htmlspecialchars($createdPayment['address']) ?></div>
    <button class="copy-btn" id="copyAddrBtn" onclick="copyAddress()">コピー</button>
  </div>

  <!-- Instructions -->
  <div class="qr-instructions">
    <div class="instruction-step">
      <div class="step-num">1</div>
      <div class="step-text">ウォレットアプリでQRコードをスキャン、またはアドレスをコピーして送金してください</div>
    </div>
    <div class="instruction-step">
      <div class="step-num">2</div>
      <div class="step-text"><strong><?= number_format($createdPayment['amount_crypto'], 8) ?> <?= htmlspecialchars($currency) ?></strong>をちょうど送金してください</div>
    </div>
    <div class="instruction-step">
      <div class="step-num">3</div>
      <div class="step-text">送金後、このページを開いたままにしてください。自動的に確認されます</div>
    </div>
  </div>

  <!-- Detail rows -->
  <div class="detail-rows">
    <div class="detail-row">
      <span class="detail-label">JPY金額</span>
      <span class="detail-value">¥<?= number_format($createdPayment['amount_jpy']) ?></span>
    </div>
    <div class="detail-row">
      <span class="detail-label">レート</span>
      <span class="detail-value">1 <?= $currency ?> = ¥<?= number_format($createdPayment['rate_jpy']) ?></span>
    </div>
    <hr class="detail-sep">
    <div class="detail-row">
      <span class="detail-label">決済コード</span>
      <span class="code-mono"><?= htmlspecialchars($createdPayment['payment_code']) ?></span>
    </div>
  </div>
</div>

<!-- Success overlay (hidden until confirmed) -->
<div class="success-screen" id="successScreen">
  <div class="success-ring">
    <div class="success-check">✓</div>
  </div>
  <div class="success-title">支払い完了</div>
  <div class="success-sub">
    送金を確認しました。<br>
    ありがとうございました。
  </div>
  <div class="tx-info" id="txInfo" style="display:none;"></div>
</div>

<script>
// Generate QR
(function() {
  const addr     = <?= json_encode($createdPayment['address']) ?>;
  const amount   = <?= json_encode((string)$createdPayment['amount_crypto']) ?>;
  const currency = <?= json_encode($currency) ?>;

  let qrStr = addr;
  if (currency === 'BTC') qrStr = `bitcoin:${addr}?amount=${amount}`;
  if (currency === 'ETH') qrStr = `ethereum:${addr}?value=${amount}`;
  if (currency === 'XRP') qrStr = `xrpl:${addr}?amount=${amount}`;

  new QRCode(document.getElementById('qrcode'), {
    text: qrStr, width: 200, height: 200,
    colorDark: '#111827', colorLight: '#ffffff',
    correctLevel: QRCode.CorrectLevel.M,
  });
})();

// Countdown timer
const expiresAt = new Date(<?= json_encode($createdPayment['expires_at']) ?>).getTime();
const timerEl   = document.getElementById('timerEl');
const timerTick = setInterval(() => {
  const left = Math.max(0, expiresAt - Date.now());
  const m = Math.floor(left / 60000);
  const s = Math.floor((left % 60000) / 1000);
  timerEl.textContent = `${m}:${s.toString().padStart(2, '0')}`;
  timerEl.classList.toggle('urgent', left < 180000); // red under 3 min
  if (left === 0) clearInterval(timerTick);
}, 1000);

// Copy address
function copyAddress() {
  const addr = document.getElementById('addrText').textContent;
  const btn  = document.getElementById('copyAddrBtn');
  navigator.clipboard.writeText(addr).catch(() => {
    const ta = document.createElement('textarea');
    ta.value = addr;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
  }).finally ? (navigator.clipboard.writeText(addr).then(() => {})) : null;
  // Always show feedback
  btn.textContent = '✓ コピー済み';
  btn.classList.add('copied');
  setTimeout(() => { btn.textContent = 'コピー'; btn.classList.remove('copied'); }, 2500);
}
// Make global for onclick
window.copyAddress = copyAddress;

// Poll for confirmation
const paymentCode = <?= json_encode($createdPayment['payment_code']) ?>;
const token       = <?= json_encode($token) ?>;
const isEmbed     = <?= json_encode($isEmbed) ?>;
const successUrl  = <?= json_encode($successUrl) ?>;
const cancelUrl   = <?= json_encode($cancelUrl) ?>;
let pollCount = 0;

const poll = setInterval(async () => {
  try {
    pollCount++;
    const r = await fetch(`?token=${encodeURIComponent(token)}&check=1&code=${encodeURIComponent(paymentCode)}`);
    const d = await r.json();

    if (d.status === 'confirmed') {
      clearInterval(poll);
      clearInterval(timerTick);

      // Update status pill
      const pill = document.getElementById('statusPill');
      pill.className = 'status-pill confirmed';
      document.getElementById('statusDot').classList.remove('pulsing');
      document.getElementById('statusText').textContent = '確認済み';

      // Show success screen
      document.getElementById('qrPanel').style.display = 'none';
      const ss = document.getElementById('successScreen');
      ss.classList.add('visible');

      if (d.tx_hash) {
        const txInfo = document.getElementById('txInfo');
        txInfo.style.display = 'block';
        txInfo.innerHTML = `<strong>TXハッシュ:</strong><br>${d.tx_hash}`;
      }

      // Notify parent when running inside an embed iframe
      if (isEmbed && window.parent !== window) {
        window.parent.postMessage({
          source:       'minapay',
          event:        'payment_confirmed',
          payment_code: paymentCode,
          success_url:  successUrl,
        }, '*');
      }
    }
  } catch(e) {}
  // Stop polling after 5 minutes (60 × 5 s)
  if (pollCount > 60) {
    clearInterval(poll);
    clearInterval(timerTick);
    // Notify parent of timeout/cancellation when in embed mode
    if (isEmbed && window.parent !== window) {
      window.parent.postMessage({
        source:     'minapay',
        event:      'payment_cancelled',
        reason:     'timeout',
        cancel_url: cancelUrl,
      }, '*');
    }
  }
}, 5000);
</script>

<?php else: ?>
<!-- ════════════════ CHECKOUT FORM ════════════════ -->

<!-- Product header -->
<div class="product-header">
  <div class="merchant-row">
    <div class="merchant-avatar"><?= mb_substr($link['merchant_name'], 0, 1) ?></div>
    <div>
      <div class="merchant-name-label">支払い先</div>
      <div class="merchant-name"><?= htmlspecialchars($link['merchant_name']) ?></div>
    </div>
  </div>

  <div class="product-name"><?= htmlspecialchars($link['title']) ?></div>
  <?php if ($link['description']): ?>
  <div class="product-desc"><?= htmlspecialchars($link['description']) ?></div>
  <?php endif; ?>

  <?php if ($fixedAmount): ?>
  <div class="amount-block">
    <div class="amount-jpy">¥<?= number_format($link['amount_jpy']) ?></div>
    <div class="amount-currency-badge">
      <span class="amount-currency-icon"><?= $currencyIcon ?></span>
      <?= htmlspecialchars($currency) ?>
    </div>
  </div>
  <?php if ($approxCrypto): ?>
  <div class="amount-approx">≈ <?= $approxCrypto ?> <?= htmlspecialchars($currency) ?></div>
  <div class="rate-info">1 <?= $currency ?> = ¥<?= number_format($rateJpy) ?></div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Form -->
<div class="form-section">

  <?php if ($error): ?>
  <div class="error-box">
    <span>⚠</span>
    <?= htmlspecialchars($error) ?>
  </div>
  <?php endif; ?>

  <form method="POST" id="checkoutForm" onsubmit="handleSubmit(event)">
    <input type="hidden" name="action" value="create">

    <?php if (!$fixedAmount): ?>
    <div class="form-section-title">お支払い金額</div>
    <div class="form-group">
      <label class="form-label">金額 (JPY)</label>
      <div class="amount-input-wrap">
        <span class="prefix">¥</span>
        <input type="number" name="amount_jpy" class="form-input"
               min="100" required placeholder="1,000"
               oninput="updateCryptoPreview(this.value)">
      </div>
      <div id="cryptoPreview" style="margin-top:5px;font-size:12px;color:var(--text-muted);min-height:18px;"></div>
    </div>
    <?php else: ?>
    <input type="hidden" name="amount_jpy" value="<?= (int)$link['amount_jpy'] ?>">
    <?php endif; ?>

    <div class="form-section-title" style="margin-top:4px;">お客様情報 <span style="font-weight:400;font-size:10px;">(任意)</span></div>

    <div class="form-group">
      <label class="form-label">お名前 <span class="optional">任意</span></label>
      <input type="text" name="customer_name" class="form-input"
             placeholder="山田 太郎" autocomplete="name">
    </div>

    <div class="form-group">
      <label class="form-label">メールアドレス <span class="optional">任意</span></label>
      <input type="email" name="customer_email" class="form-input"
             placeholder="example@email.com" autocomplete="email">
    </div>

    <button type="submit" class="pay-btn" id="payBtn">
      <span id="payBtnText">
        <?php if ($fixedAmount): ?>
          ¥<?= number_format($link['amount_jpy']) ?> を支払う
        <?php else: ?>
          支払いを開始する
        <?php endif; ?>
      </span>
      <span class="arrow">→</span>
    </button>
  </form>
</div>

<!-- Trust strip -->
<div class="trust-row">
  <div class="trust-item">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2.5">
      <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
    </svg>
    SSL暗号化
  </div>
  <div class="trust-item">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2.5">
      <circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>
    </svg>
    30分で期限切れ
  </div>
  <div class="trust-item">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2.5">
      <polyline points="20 6 9 17 4 12"/>
    </svg>
    非カストディアル
  </div>
</div>

<script>
<?php if (!$fixedAmount && $rateJpy > 0): ?>
const rateJpy = <?= json_encode($rateJpy) ?>;
function updateCryptoPreview(jpy) {
  const el = document.getElementById('cryptoPreview');
  if (!jpy || jpy < 100) { el.textContent = ''; return; }
  const crypto = (parseFloat(jpy) / rateJpy).toFixed(8);
  el.textContent = `≈ ${crypto} <?= $currency ?> (1<?=$currency?> = ¥${rateJpy.toLocaleString()})`;
}
<?php endif; ?>

function handleSubmit(e) {
  const btn = document.getElementById('payBtn');
  const txt = document.getElementById('payBtnText');
  btn.disabled = true;
  txt.textContent = '処理中…';
  // Allow form to submit naturally
}
</script>

<?php endif; ?>

    </div><!-- /.checkout-card -->

    <!-- Footer -->
    <div class="page-footer">
      <span class="footer-lock">
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="2.5">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
        </svg>
      </span>
      Powered by <strong style="color:var(--brand)">MinaPay</strong> — Non-custodial crypto payments
    </div>

  </div><!-- /.checkout-wrap -->
</div><!-- /.page-bg -->

</body>
</html>
