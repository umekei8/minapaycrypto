<?php
declare(strict_types=1);

/**
 * Public merchant registration form.
 * SWAPay-style multi-section layout.
 */

$step  = 'form';
$error = '';
$success = false;

$baseDir = dirname(__DIR__, 2); // /admin
define('BASE_DIR', $baseDir);
require_once $baseDir . '/config/database.php';
require_once $baseDir . '/src/Database.php';

// Upload directory (writable by web server)
$uploadDir = $baseDir . '/uploads/merchant_docs/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = Database::getInstance();

    // ── 1. Basic entity info
    $businessType       = ($_POST['business_type'] ?? 'individual') === 'corporation' ? 'corporation' : 'individual';
    $name               = trim($_POST['name']               ?? '');
    $nameKana           = trim($_POST['name_kana']          ?? '');
    $corporateNumber    = trim($_POST['corporate_number']   ?? '');
    $representative     = trim($_POST['representative']     ?? '');
    $representativeKana = trim($_POST['representative_kana'] ?? '');
    $postalCode         = trim($_POST['postal_code']        ?? '');
    $phone              = trim($_POST['phone']              ?? '');
    $address            = trim($_POST['address']            ?? '');

    // ── 2. Contact person
    $contactName      = trim($_POST['contact_name']      ?? '');
    $contactNameKana  = trim($_POST['contact_name_kana'] ?? '');
    $contactPhone     = trim($_POST['contact_phone']     ?? '');
    $email            = trim($_POST['email']             ?? '');

    // ── 3. Business details
    $storeName        = trim($_POST['store_name']        ?? '');
    $storeNameKana    = trim($_POST['store_name_kana']   ?? '');
    $businessCat      = trim($_POST['business_category'] ?? '');
    $website          = trim($_POST['website']           ?? '');
    $productsServices = trim($_POST['products_services'] ?? '');
    $salesChannels    = $_POST['sales_channels'] ?? [];
    $monthlyVolume    = (int)($_POST['monthly_volume_jpy'] ?? 0);
    $avgTicket        = (int)($_POST['avg_ticket_jpy']     ?? 0);

    // ── 4. Terminal
    $terminalRequested = isset($_POST['terminal_requested']) ? 1 : 0;
    $terminalCount     = max(1, (int)($_POST['terminal_count'] ?? 1));

    // ── 5. Referral
    $referral = trim($_POST['referral_code'] ?? '');

    // ── Validation
    if ($name === '' || $email === '' || $storeName === '') {
        $error = '法人名・メールアドレス・加盟店名は必須項目です。';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '有効なメールアドレスを入力してください。';
    } else {
        $stDup = $db->prepare("SELECT id FROM merchants WHERE email=? LIMIT 1");
        $stDup->execute([$email]);
        if ($stDup->fetch()) {
            $error = 'このメールアドレスはすでに登録されています。';
        }
    }

    if ($error === '') {
        // Resolve agent from referral code
        $agentId = null;
        if ($referral !== '') {
            $stA = $db->prepare("SELECT id FROM agents WHERE code=? AND status='active' LIMIT 1");
            $stA->execute([$referral]);
            $agent = $stA->fetch(\PDO::FETCH_ASSOC);
            if ($agent) $agentId = (int)$agent['id'];
        }

        // Generate merchant code
        $stMax = $db->query("SELECT MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)) AS mx FROM merchants");
        $mx    = (int)($stMax->fetch(\PDO::FETCH_ASSOC)['mx'] ?? 0);
        $code  = 'M' . str_pad((string)($mx + 1), 3, '0', STR_PAD_LEFT);

        $db->prepare("
            INSERT INTO merchants
              (code, name, name_kana, business_type, corporate_number,
               representative, representative_kana,
               email, phone, postal_code, address,
               contact_name, contact_name_kana, contact_phone,
               store_name, store_name_kana,
               website, business_category, products_services,
               sales_channels, monthly_volume_jpy, avg_ticket_jpy,
               terminal_requested, terminal_count,
               agent_id, status, api_token, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'applied',?,NOW(),NOW())
        ")->execute([
            $code, $name, $nameKana, $businessType, $corporateNumber ?: null,
            $representative ?: null, $representativeKana ?: null,
            $email, $phone ?: null, $postalCode ?: null, $address ?: null,
            $contactName ?: null, $contactNameKana ?: null, $contactPhone ?: null,
            $storeName, $storeNameKana ?: null,
            $website ?: null, $businessCat ?: null, $productsServices ?: null,
            $salesChannels ? json_encode($salesChannels, JSON_UNESCAPED_UNICODE) : null,
            $monthlyVolume ?: null, $avgTicket ?: null,
            $terminalRequested, $terminalCount,
            $agentId,
            bin2hex(random_bytes(32)),
        ]);
        $merchantId = (int)$db->lastInsertId();

        // ── File uploads
        $docTypes = [
            'corporate_registry' => '履歴事項全部証明書',
            'license_front'      => '運転免許証（表）',
            'license_back'       => '運転免許証（裏）',
            'menu'               => 'メニュー表',
            'business_license'   => '営業許可証',
        ];
        foreach (array_keys($docTypes) as $dt) {
            if (!isset($_FILES[$dt]) || $_FILES[$dt]['error'] !== UPLOAD_ERR_OK) continue;
            $file = $_FILES[$dt];
            $allowed = ['image/jpeg','image/png','image/gif','application/pdf'];
            if (!in_array($file['type'], $allowed, true)) continue;
            if ($file['size'] > 10 * 1024 * 1024) continue; // 10MB max
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $stored = bin2hex(random_bytes(16)) . '.' . strtolower($ext);
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $stored)) {
                $db->prepare("
                    INSERT INTO merchant_documents
                      (merchant_id, doc_type, original_name, stored_name, mime_type, file_size, uploaded_by, uploaded_by_id)
                    VALUES (?,?,?,?,?,?,'merchant',NULL)
                ")->execute([
                    $merchantId, $dt, $file['name'], $stored, $file['type'], $file['size']
                ]);
            }
        }

        $success = true;
        $step    = 'done';
    }
}

$pageTitle = '加盟店お申し込み';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle) ?> — MinaPay Crypto</title>
<style>
:root {
  --bg: #f5f6f8;
  --card-bg: #fff;
  --fg: #1a1a2e;
  --muted: #6b7280;
  --border: #e5e7eb;
  --primary: #e02020;
  --primary-dark: #b91c1c;
  --primary-light: #fef2f2;
  --success: #16a34a;
  --danger: #dc2626;
  --warning: #d97706;
  --info: #2563eb;
  --radius: 10px;
  color-scheme: light;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --bg: #0f1117; --card-bg: #1a1d27; --fg: #e8eaf0;
    --muted: #9ca3af; --border: #2d3148;
    --primary: #ef4444; --primary-dark: #dc2626; --primary-light: #2d1515;
    --success: #22c55e; --danger: #f87171; color-scheme: dark;
  }
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
  background: var(--bg);
  color: var(--fg);
  font-family: -apple-system, BlinkMacSystemFont, "Hiragino Sans", "Yu Gothic", sans-serif;
  font-size: 15px;
  line-height: 1.65;
}

/* ── Header ── */
.site-header {
  background: #fff;
  border-bottom: 1px solid var(--border);
  padding: 0 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 56px;
  position: sticky;
  top: 0;
  z-index: 10;
}
.logo { display: flex; align-items: center; gap: 10px; text-decoration: none; }
.logo-mark {
  width: 32px; height: 32px; border-radius: 8px;
  background: var(--primary);
  display: flex; align-items: center; justify-content: center;
  color: #fff; font-weight: 900; font-size: 18px;
}
.logo-text { font-weight: 800; font-size: 17px; color: var(--fg); letter-spacing: -.3px; }
.logo-text span { color: var(--primary); }

/* ── Progress bar ── */
.progress-wrap {
  background: #fff;
  border-bottom: 1px solid var(--border);
  padding: 0 24px;
}
.progress-bar {
  display: flex;
  max-width: 640px;
  margin: 0 auto;
}
.progress-step {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 14px 0;
  gap: 4px;
  position: relative;
  color: var(--muted);
  font-size: 12px;
}
.progress-step::before {
  content: '';
  position: absolute;
  top: 22px; left: calc(50% + 16px);
  right: calc(-50% + 16px);
  height: 2px;
  background: var(--border);
}
.progress-step:last-child::before { display: none; }
.step-num {
  width: 28px; height: 28px; border-radius: 50%;
  border: 2px solid var(--border);
  display: flex; align-items: center; justify-content: center;
  font-size: 12px; font-weight: 700;
  background: var(--card-bg);
  position: relative; z-index: 1;
}
.progress-step.active .step-num  { background: var(--primary); border-color: var(--primary); color: #fff; }
.progress-step.active            { color: var(--primary); font-weight: 600; }
.progress-step.done .step-num   { background: var(--success); border-color: var(--success); color: #fff; }

/* ── Layout ── */
.container {
  max-width: 760px;
  margin: 0 auto;
  padding: 32px max(16px, env(safe-area-inset-left,0px));
}

/* ── Section cards ── */
.section-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  margin-bottom: 20px;
  overflow: hidden;
}
.section-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 18px 24px;
  border-bottom: 1px solid var(--border);
  background: #fafafa;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) .section-head { background: #15181f; }
}
.section-num {
  width: 28px; height: 28px; border-radius: 50%;
  background: var(--primary);
  color: #fff; font-weight: 800; font-size: 14px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.section-title { font-weight: 700; font-size: 15px; }
.section-body { padding: 24px; }

/* ── Form elements ── */
.form-row { display: grid; gap: 16px; margin-bottom: 16px; }
.form-row.cols2 { grid-template-columns: 1fr 1fr; }
.form-row.cols3 { grid-template-columns: 1fr 1fr 1fr; }
@media(max-width:580px) {
  .form-row.cols2, .form-row.cols3 { grid-template-columns: 1fr; }
}
.form-group { display: flex; flex-direction: column; gap: 5px; }
label { font-size: 13px; font-weight: 600; }
label .req { color: var(--danger); margin-left: 2px; }
label .opt { color: var(--muted); font-weight: 400; font-size: 11px; margin-left: 4px; }
input[type="text"],
input[type="email"],
input[type="tel"],
input[type="number"],
select, textarea {
  width: 100%;
  padding: 9px 12px;
  border: 1px solid var(--border);
  border-radius: 7px;
  background: var(--card-bg);
  color: var(--fg);
  font-size: 14px;
  font-family: inherit;
  transition: border-color .15s, box-shadow .15s;
  outline: none;
  appearance: none;
}
input:focus, select:focus, textarea:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(224,32,32,.1);
}
textarea { resize: vertical; min-height: 80px; }
select { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%236b7280' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 32px; }
.note { font-size: 11.5px; color: var(--muted); line-height: 1.4; }

/* ── Radio / Checkbox ── */
.radio-group { display: flex; gap: 20px; flex-wrap: wrap; padding-top: 2px; }
.radio-group label, .check-label {
  display: flex; align-items: center; gap: 7px;
  font-weight: 500; font-size: 14px; cursor: pointer;
}
.radio-group input[type="radio"],
.check-label input[type="checkbox"] { width: auto; accent-color: var(--primary); }
.checkbox-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 10px; }

/* ── File upload ── */
.file-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
@media(max-width:560px) { .file-fields { grid-template-columns: 1fr; } }
.file-field { display: flex; flex-direction: column; gap: 5px; }
.file-field label { font-size: 13px; font-weight: 600; }
.file-label-wrap {
  display: flex; align-items: center; gap: 8px;
  border: 1px solid var(--border);
  border-radius: 7px;
  overflow: hidden;
}
.file-btn {
  padding: 8px 14px;
  background: #f3f4f6;
  border-right: 1px solid var(--border);
  font-size: 13px;
  color: var(--fg);
  white-space: nowrap;
  cursor: pointer;
}
.file-name { font-size: 13px; color: var(--muted); padding: 0 10px; }
input[type="file"] { display: none; }

/* ── Terminal box ── */
.terminal-box {
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 16px;
  background: var(--bg);
}
.terminal-count-wrap { display: flex; align-items: center; gap: 10px; margin-top: 12px; }
.terminal-count-wrap input { width: 72px; }

/* ── Alert ── */
.alert {
  padding: 13px 16px; border-radius: 8px; margin-bottom: 20px;
  font-size: 14px; border: 1px solid;
}
.alert-danger  { background: rgba(220,38,38,.08); border-color: rgba(220,38,38,.25); color: var(--danger); }

/* ── Submit ── */
.submit-wrap {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 24px;
}
.unread-fields {
  background: #fffbeb;
  border: 1px solid #fcd34d;
  border-radius: 7px;
  padding: 12px 16px;
  font-size: 13px;
  color: #92400e;
  margin-bottom: 16px;
}
.btn {
  display: inline-flex; align-items: center; justify-content: center;
  gap: 8px; padding: 12px 28px;
  border: none; border-radius: 8px;
  font-size: 15px; font-weight: 700; cursor: pointer;
  transition: background .15s, transform .1s;
  text-decoration: none; font-family: inherit;
}
.btn-primary { background: var(--primary); color: #fff; }
.btn-primary:hover { background: var(--primary-dark); }
.btn-block { width: 100%; }
.btn-outline {
  background: transparent; color: var(--muted);
  border: 1px solid var(--border); font-weight: 600;
}
.terms-note { text-align: center; margin-top: 12px; font-size: 12px; color: var(--muted); }
.terms-note a { color: var(--primary); }

/* ── Success ── */
.success-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 56px 32px;
  text-align: center;
}
.success-icon { font-size: 60px; margin-bottom: 20px; }
.success-card h2 { font-size: 24px; font-weight: 800; margin-bottom: 10px; }
.success-card p  { color: var(--muted); line-height: 1.8; max-width: 440px; margin: 0 auto; }

/* ── Footer ── */
.footer { text-align: center; color: var(--muted); font-size: 12px; padding: 32px 16px; }
.footer a { color: var(--muted); }
</style>
</head>
<body>

<!-- Header -->
<header class="site-header">
  <a class="logo" href="/">
    <div class="logo-mark">M</div>
    <div class="logo-text">Mina<span>Pay</span> Crypto</div>
  </a>
  <div style="font-size:13px;color:var(--muted)">加盟店お申し込み</div>
</header>

<!-- Progress -->
<div class="progress-wrap">
  <div class="progress-bar">
    <div class="progress-step <?= $step==='form' ? 'active' : ($step==='done' ? 'done' : '') ?>">
      <div class="step-num"><?= $step==='done' ? '✓' : '1' ?></div>
      <span>情報入力</span>
    </div>
    <div class="progress-step <?= $step==='done' ? 'active' : '' ?>">
      <div class="step-num">2</div>
      <span>審査</span>
    </div>
    <div class="progress-step">
      <div class="step-num">3</div>
      <span>アカウント発行</span>
    </div>
  </div>
</div>

<div class="container">

<?php if ($step === 'done'): ?>
<!-- ───── 完了 ───── -->
<div class="success-card">
  <div class="success-icon">✅</div>
  <h2>お申し込みありがとうございます</h2>
  <p>内容を確認の上、担当者よりご登録いただいたメールアドレスに<br>
     <strong>1〜2営業日以内</strong>にご連絡いたします。<br><br>
     書類審査を含む場合、数日かかることがございます。<br>しばらくお待ちください。</p>
</div>

<?php else: ?>
<!-- ───── フォーム ───── -->

<?php if ($error): ?>
<div class="alert alert-danger">⚠️ <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">

<!-- ①　事業者の情報 -->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">1</div>
    <div class="section-title">事業者の情報</div>
  </div>
  <div class="section-body">

    <div class="form-row" style="margin-bottom:20px">
      <div class="form-group">
        <label>事業者の種類<span class="req">*</span></label>
        <div class="radio-group">
          <label><input type="radio" name="business_type" value="individual"
            <?= (($_POST['business_type'] ?? 'individual') === 'individual') ? 'checked' : '' ?>> 個人事業主</label>
          <label><input type="radio" name="business_type" value="corporation"
            <?= (($_POST['business_type'] ?? '') === 'corporation') ? 'checked' : '' ?>> 法人</label>
        </div>
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>会社名・屋号<span class="req">*</span></label>
        <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
          placeholder="株式会社○○ / 山田商店" required>
      </div>
      <div class="form-group">
        <label>会社名・屋号のフリガナ<span class="req">*</span></label>
        <input type="text" name="name_kana" value="<?= htmlspecialchars($_POST['name_kana'] ?? '') ?>"
          placeholder="カタカナ" required>
      </div>
    </div>

    <div class="form-row" id="corp-number-row">
      <div class="form-group">
        <label>法人番号<span id="corp-num-req" class="req">*</span> <span class="note" style="display:inline">（法人の場合）</span></label>
        <input type="text" name="corporate_number" id="corporate_number"
          value="<?= htmlspecialchars($_POST['corporate_number'] ?? '') ?>"
          placeholder="13桁" maxlength="13" pattern="[0-9]{13}">
        <span class="note">国税庁の法人番号公表サイトで調べられます</span>
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>代表者名<span class="req">*</span></label>
        <input type="text" name="representative" value="<?= htmlspecialchars($_POST['representative'] ?? '') ?>"
          placeholder="山田 太郎" required>
      </div>
      <div class="form-group">
        <label>代表者名のフリガナ<span class="req">*</span></label>
        <input type="text" name="representative_kana" value="<?= htmlspecialchars($_POST['representative_kana'] ?? '') ?>"
          placeholder="ヤマダ タロウ" required>
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>郵便番号<span class="req">*</span></label>
        <input type="text" name="postal_code" value="<?= htmlspecialchars($_POST['postal_code'] ?? '') ?>"
          placeholder="123-4567" maxlength="10" required>
      </div>
      <div class="form-group">
        <label>電話番号<span class="req">*</span></label>
        <input type="tel" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
          placeholder="03-1234-5678" required>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label>所在地<span class="req">*</span></label>
        <input type="text" name="address" value="<?= htmlspecialchars($_POST['address'] ?? '') ?>"
          placeholder="東京都渋谷区○○ 1-2-3" required>
      </div>
    </div>

  </div>
</div>

<!-- ②　ご担当者 -->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">2</div>
    <div class="section-title">ご担当者</div>
  </div>
  <div class="section-body">

    <div class="form-row cols2">
      <div class="form-group">
        <label>ご担当者の氏名<span class="req">*</span></label>
        <input type="text" name="contact_name" value="<?= htmlspecialchars($_POST['contact_name'] ?? '') ?>"
          placeholder="鈴木 花子" required>
      </div>
      <div class="form-group">
        <label>ご担当者のフリガナ<span class="req">*</span></label>
        <input type="text" name="contact_name_kana" value="<?= htmlspecialchars($_POST['contact_name_kana'] ?? '') ?>"
          placeholder="スズキ ハナコ" required>
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>ご担当者の電話番号<span class="req">*</span></label>
        <input type="tel" name="contact_phone" value="<?= htmlspecialchars($_POST['contact_phone'] ?? '') ?>"
          placeholder="090-1234-5678" required>
      </div>
      <div class="form-group">
        <label>メールアドレス<span class="req">*</span> <span class="opt">（確認済み）</span></label>
        <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
          placeholder="contact@example.com" required>
      </div>
    </div>

  </div>
</div>

<!-- ③　事業の内容 -->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">3</div>
    <div class="section-title">事業の内容</div>
  </div>
  <div class="section-body">

    <div class="form-row cols2">
      <div class="form-group">
        <label>加盟店名（お客さまに表示する名前）<span class="req">*</span></label>
        <input type="text" name="store_name" value="<?= htmlspecialchars($_POST['store_name'] ?? '') ?>"
          placeholder="MinaShop 渋谷店" required>
      </div>
      <div class="form-group">
        <label>加盟店名のフリガナ</label>
        <input type="text" name="store_name_kana" value="<?= htmlspecialchars($_POST['store_name_kana'] ?? '') ?>"
          placeholder="ミナショップ シブヤテン">
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>業種<span class="req">*</span></label>
        <select name="business_category" required>
          <option value="">選んでください</option>
          <?php
          $cats = ['小売・物販','EC・通販','飲食・カフェ','ホテル・宿泊','サロン・美容',
                   'フィットネス・スポーツ','コンサルティング','IT・ソフトウェア',
                   'イベント・エンターテイメント','輸出入・貿易','その他'];
          foreach ($cats as $c):
              $sel = (($_POST['business_category'] ?? '') === $c) ? ' selected' : '';
          ?>
          <option value="<?= htmlspecialchars($c) ?>"<?= $sel ?>><?= htmlspecialchars($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>WebサイトのURL<span class="req">*</span></label>
        <input type="text" name="website" value="<?= htmlspecialchars($_POST['website'] ?? '') ?>"
          placeholder="https://" required>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label>取扱商品・サービス<span class="req">*</span></label>
        <textarea name="products_services"
          placeholder="販売する商品・提供するサービスと、価格帯を具体的に" required><?= htmlspecialchars($_POST['products_services'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label>販売方法<span class="req">*</span></label>
        <?php
        $scOpts = ['storefront'=>'店頭','online'=>'ネットショップ・Webサイト','event'=>'イベント・催事','invoice'=>'請求書・訪問'];
        $scPost = $_POST['sales_channels'] ?? [];
        ?>
        <div class="checkbox-grid" style="margin-top:4px">
          <?php foreach ($scOpts as $val => $label): ?>
          <label class="check-label">
            <input type="checkbox" name="sales_channels[]" value="<?= $val ?>"
              <?= in_array($val, $scPost, true) ? 'checked' : '' ?>>
            <?= htmlspecialchars($label) ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="form-row cols2">
      <div class="form-group">
        <label>月間の見込み取扱高<span class="req">*</span></label>
        <select name="monthly_volume_jpy" required>
          <option value="">選んでください</option>
          <?php
          $vols = [
            '100000'   => '100万円未満',
            '500000'   => '100万〜500万円',
            '1000000'  => '500万〜1,000万円',
            '5000000'  => '1,000万〜5,000万円',
            '10000000' => '5,000万円以上',
          ];
          $selVol = $_POST['monthly_volume_jpy'] ?? '';
          foreach ($vols as $v => $l):
              $s = $selVol === $v ? ' selected' : '';
          ?>
          <option value="<?= $v ?>"<?= $s ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>平均単価（円）</label>
        <input type="number" name="avg_ticket_jpy"
          value="<?= htmlspecialchars($_POST['avg_ticket_jpy'] ?? '') ?>"
          placeholder="5000" min="0" step="100">
      </div>
    </div>

  </div>
</div>

<!-- ④　決済端末（Android POS）-->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">4</div>
    <div class="section-title">決済端末（Android POS）の申し込み</div>
  </div>
  <div class="section-body">
    <div class="terminal-box">
      <label class="check-label" style="font-size:14px;font-weight:600">
        <input type="checkbox" name="terminal_requested" value="1"
          id="terminal_check"
          <?= !empty($_POST['terminal_requested']) ? 'checked' : '' ?>
          onchange="document.getElementById('terminal_count_wrap').style.display=this.checked?'flex':'none'">
        決済端末（店頭のカード/決済端末）も申し込む
      </label>
      <div class="note" style="margin-top:6px;padding-left:28px">
        店頭レジ（mPOS）と連動するカード/決済端末のオプションです。審査の結果によっては、ご希望の端末をご利用いただけない場合があります。
      </div>
      <div class="terminal-count-wrap" id="terminal_count_wrap"
           style="display:<?= !empty($_POST['terminal_requested']) ? 'flex' : 'none' ?>">
        <span style="font-size:14px;font-weight:600">決済端末の台数</span>
        <input type="number" name="terminal_count"
          value="<?= (int)($_POST['terminal_count'] ?? 1) ?>"
          min="1" max="99" style="width:72px">
        <span style="font-size:14px;color:var(--muted)">台</span>
      </div>
    </div>
  </div>
</div>

<!-- ⑤　提出書類 -->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">5</div>
    <div class="section-title">提出書類</div>
  </div>
  <div class="section-body">
    <p class="note" style="margin-bottom:16px">下の書類をそれぞれ選んでください。PDF・JPEG・PNG、1ファイル10MBまで（スマートフォンなら、その場で撮影もできます）。選んだファイルは、ほかの項目にエラーがあっても付いて行きます。</p>

    <div class="file-fields">
      <?php
      $docDefs = [
        'corporate_registry' => ['履歴事項全部証明書', true,  '法人の場合必須'],
        'license_front'      => ['運転免許証（表）',   true,  '個人事業主の場合必須'],
        'license_back'       => ['運転免許証（裏）',   true,  '個人事業主の場合必須'],
        'menu'               => ['メニュー表',         true,  '飲食・物販の場合必須'],
        'business_license'   => ['営業許可証',         false, '任意'],
      ];
      foreach ($docDefs as $fname => [$label, $isRequired, $hint]):
      ?>
      <div class="file-field">
        <label>
          <?= htmlspecialchars($label) ?>
          <?= $isRequired ? '<span class="req">*</span>' : '' ?>
          <span class="opt"><?= htmlspecialchars($hint) ?></span>
        </label>
        <div class="file-label-wrap">
          <label class="file-btn" for="file_<?= $fname ?>">ファイルを選択</label>
          <span class="file-name" id="fname_<?= $fname ?>">選択されていません</span>
        </div>
        <input type="file" id="file_<?= $fname ?>" name="<?= $fname ?>"
          accept=".pdf,.jpg,.jpeg,.png,.gif"
          onchange="document.getElementById('fname_<?= $fname ?>').textContent=this.files[0]?.name||'選択されていません'">
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ⑥　紹介コード -->
<div class="section-card">
  <div class="section-head">
    <div class="section-num">6</div>
    <div class="section-title">その他</div>
  </div>
  <div class="section-body">
    <div class="form-row" style="max-width:320px">
      <div class="form-group">
        <label>紹介コード <span class="opt">（お持ちの方）</span></label>
        <input type="text" name="referral_code"
          value="<?= htmlspecialchars($_POST['referral_code'] ?? '') ?>"
          placeholder="AG001" maxlength="20">
        <span class="note">エージェントから紹介コードをお受け取りの場合はご入力ください</span>
      </div>
    </div>
  </div>
</div>

<!-- 送信 -->
<div class="submit-wrap">
  <div class="unread-fields" id="unread-warn" style="display:none">
    <strong>まだ入力されていない必須項目があります。</strong><br>
    <span id="unread-list"></span>
  </div>

  <label class="check-label" style="margin-bottom:16px;font-size:13px">
    <input type="checkbox" id="agree_check" required>
    <span><a href="#" style="color:var(--primary)">加盟店規約と個人情報の取り扱い</a>に同意して申し込みます。提出した書類は審査と契約の管理に使い、審査で否認となった場合は1825日後に削除します。</span>
  </label>

  <button type="submit" class="btn btn-primary btn-block">申し込む →</button>
  <p class="terms-note" style="margin-top:10px">入力を保存して書類を送る（「申し込む」を押しても、選んだ書類は一緒に送られます）</p>
</div>

</form>
<?php endif; ?>

</div>

<div class="footer">© <?= date('Y') ?> MinaPay Inc. — <a href="#">利用規約</a> · <a href="#">プライバシーポリシー</a></div>

<script>
// Show/hide corporate number based on business type
document.querySelectorAll('input[name="business_type"]').forEach(r => {
  r.addEventListener('change', () => {
    const isCorp = document.querySelector('input[name="business_type"]:checked').value === 'corporation';
    document.getElementById('corp-number-row').style.opacity = isCorp ? '1' : '0.5';
    document.getElementById('corporate_number').required = isCorp;
  });
});
// Init on load
(function(){
  const isCorp = document.querySelector('input[name="business_type"]:checked')?.value === 'corporation';
  if (!isCorp) {
    document.getElementById('corp-number-row').style.opacity = '0.5';
    document.getElementById('corporate_number').required = false;
  }
})();
</script>

</body>
</html>
