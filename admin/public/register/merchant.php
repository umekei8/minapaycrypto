<?php
declare(strict_types=1);

/**
 * Public merchant registration form.
 * Submits to register/submit.php for processing.
 */
$step    = 'form';
$error   = '';
$success = false;

// ── Load shared DB (admin path resolves to /admin/config/database.php)
$baseDir = dirname(__DIR__, 2); // /admin
define('BASE_DIR', $baseDir);
require_once $baseDir . '/config/database.php';
require_once $baseDir . '/src/Database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = Database::getInstance();

    $name            = trim($_POST['name']            ?? '');
    $email           = trim($_POST['email']           ?? '');
    $phone           = trim($_POST['phone']           ?? '');
    $storeName       = trim($_POST['store_name']      ?? '');
    $postalCode      = trim($_POST['postal_code']     ?? '');
    $address         = trim($_POST['address']         ?? '');
    $businessType    = $_POST['business_type'] === 'corporation' ? 'corporation' : 'individual';
    $businessCat     = trim($_POST['business_category'] ?? '');
    $productsServices = trim($_POST['products_services'] ?? '');
    $website         = trim($_POST['website']         ?? '');
    $monthlyVolume   = (int)($_POST['monthly_volume_jpy'] ?? 0);
    $avgTicket       = (int)($_POST['avg_ticket_jpy']     ?? 0);
    $referral        = trim($_POST['referral_code']   ?? '');

    // Basic validation
    if ($name === '' || $email === '' || $storeName === '') {
        $error = '氏名・メールアドレス・店舗名は必須項目です。';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '有効なメールアドレスを入力してください。';
    } else {
        // Check duplicate email
        $stDup = $db->prepare("SELECT id FROM merchants WHERE email=? LIMIT 1");
        $stDup->execute([$email]);
        if ($stDup->fetch()) {
            $error = 'このメールアドレスはすでに登録されています。';
        }
    }

    if ($error === '') {
        // Resolve agent from referral code (agents.code = AG001 format)
        $agentId = null;
        if ($referral !== '') {
            $stA = $db->prepare(
                "SELECT id FROM agents WHERE code=? AND status='active' LIMIT 1"
            );
            $stA->execute([$referral]);
            $agent = $stA->fetch(\PDO::FETCH_ASSOC);
            if ($agent) {
                $agentId = (int)$agent['id'];
            }
        }

        // Generate merchant code (M + 3-digit next sequence)
        $stMax = $db->query("SELECT MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)) AS mx FROM merchants");
        $mx    = (int)($stMax->fetch(\PDO::FETCH_ASSOC)['mx'] ?? 0);
        $code  = 'M' . str_pad((string)($mx + 1), 3, '0', STR_PAD_LEFT);

        $db->prepare("
            INSERT INTO merchants
              (code, name, business_type, email, phone, postal_code, address,
               store_name, website, business_category, products_services,
               monthly_volume_jpy, avg_ticket_jpy, agent_id, status, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'applied',NOW(),NOW())
        ")->execute([
            $code,
            $name,
            $businessType,
            $email,
            $phone,
            $postalCode,
            $address,
            $storeName,
            $website,
            $businessCat,
            $productsServices,
            $monthlyVolume ?: null,
            $avgTicket ?: null,
            $agentId,
        ]);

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
<title><?= htmlspecialchars($pageTitle) ?> — MinaPay</title>
<style>
:root {
  --bg: #f8f9fa;
  --card-bg: #fff;
  --fg: #212529;
  --muted: #6c757d;
  --border: #dee2e6;
  --primary: #0d6efd;
  --primary-dark: #0a58ca;
  --success: #198754;
  --danger: #dc3545;
  --radius: 10px;
  color-scheme: light;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --bg: #0d1117; --card-bg: #161b22; --fg: #e6edf3;
    --muted: #8b949e; --border: #30363d; --primary: #58a6ff;
    --primary-dark: #388bfd; --success: #3fb950;
    color-scheme: dark;
  }
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
  background: var(--bg);
  color: var(--fg);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
  font-size: 15px;
  line-height: 1.6;
}
.site-header {
  background: #0a0a0a;
  padding: 16px 24px;
  display: flex;
  align-items: center;
  gap: 12px;
}
.site-header .logo {
  color: #fff;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -.5px;
  text-decoration: none;
}
.site-header .logo span { color: #0d6efd; }
.hero {
  background: linear-gradient(135deg, #0d6efd 0%, #0a3d9e 100%);
  color: #fff;
  text-align: center;
  padding: 56px 24px 48px;
}
.hero h1 { font-size: 28px; font-weight: 800; margin-bottom: 10px; }
.hero p  { font-size: 15px; opacity: .85; max-width: 480px; margin: 0 auto; }
.container {
  max-width: 760px;
  margin: 0 auto;
  padding: max(32px, 5vw) max(16px, env(safe-area-inset-left,0px));
}
.card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 32px;
  margin-bottom: 24px;
}
.card-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .06em;
  margin-bottom: 20px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
}
.form-row { display: grid; gap: 16px; margin-bottom: 16px; }
.form-row.cols2 { grid-template-columns: 1fr 1fr; }
@media(max-width:560px) { .form-row.cols2 { grid-template-columns: 1fr; } }
.form-group { display: flex; flex-direction: column; gap: 6px; }
label { font-size: 13px; font-weight: 600; color: var(--fg); }
label .req { color: var(--danger); margin-left: 2px; }
input[type="text"],
input[type="email"],
input[type="tel"],
input[type="number"],
select, textarea {
  width: 100%;
  padding: 10px 13px;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--card-bg);
  color: var(--fg);
  font-size: 14px;
  transition: border-color .15s;
  outline: none;
}
input:focus, select:focus, textarea:focus { border-color: var(--primary); }
textarea { resize: vertical; min-height: 90px; }
.radio-group { display: flex; gap: 20px; padding-top: 2px; }
.radio-group label { display: flex; align-items: center; gap: 7px; font-weight: 500; cursor: pointer; }
.radio-group input { width: auto; }
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px 28px;
  border: none;
  border-radius: 7px;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  transition: background .15s;
  text-decoration: none;
}
.btn-primary { background: var(--primary); color: #fff; }
.btn-primary:hover { background: var(--primary-dark); }
.btn-block { width: 100%; }
.alert {
  padding: 14px 18px;
  border-radius: 7px;
  margin-bottom: 20px;
  font-size: 14px;
}
.alert-danger  { background: rgba(220,53,69,.1); border: 1px solid rgba(220,53,69,.3); color: var(--danger); }
.alert-success { background: rgba(25,135,84,.1);  border: 1px solid rgba(25,135,84,.3);  color: var(--success); }
.note { font-size: 12px; color: var(--muted); margin-top: 4px; }
.success-box { text-align: center; padding: 48px 32px; }
.success-box .icon { font-size: 56px; margin-bottom: 20px; }
.success-box h2 { font-size: 24px; margin-bottom: 10px; }
.success-box p { color: var(--muted); max-width: 440px; margin: 0 auto; line-height: 1.7; }
.footer { text-align: center; color: var(--muted); font-size: 12px; padding: 32px 16px; }
</style>
</head>
<body>

<header class="site-header">
  <a class="logo" href="/">Mina<span>Pay</span></a>
</header>

<div class="hero">
  <h1>加盟店お申し込み</h1>
  <p>暗号通貨決済で新しい顧客層へ。申し込みから最短1営業日で開始できます。</p>
</div>

<div class="container">

<?php if ($step === 'done'): ?>
  <div class="card">
    <div class="success-box">
      <div class="icon">✅</div>
      <h2>お申し込みありがとうございます</h2>
      <p>内容を確認の上、担当者よりご登録いただいたメールアドレスに<strong>1〜2営業日以内</strong>にご連絡いたします。<br>しばらくお待ちください。</p>
    </div>
  </div>
<?php else: ?>

  <?php if ($error): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post">

    <!-- Section 1: Basic info -->
    <div class="card">
      <div class="card-title">基本情報</div>

      <div class="form-row">
        <div class="form-group">
          <label>事業形態<span class="req">*</span></label>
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
          <label>代表者氏名 / 法人名<span class="req">*</span></label>
          <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
            placeholder="山田 太郎 / 株式会社○○" required>
        </div>
        <div class="form-group">
          <label>メールアドレス<span class="req">*</span></label>
          <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
            placeholder="contact@example.com" required>
        </div>
      </div>

      <div class="form-row cols2">
        <div class="form-group">
          <label>電話番号</label>
          <input type="tel" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
            placeholder="03-1234-5678">
        </div>
        <div class="form-group">
          <label>郵便番号</label>
          <input type="text" name="postal_code" value="<?= htmlspecialchars($_POST['postal_code'] ?? '') ?>"
            placeholder="000-0000" maxlength="10">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>住所</label>
          <input type="text" name="address" value="<?= htmlspecialchars($_POST['address'] ?? '') ?>"
            placeholder="東京都渋谷区…">
        </div>
      </div>
    </div>

    <!-- Section 2: Store info -->
    <div class="card">
      <div class="card-title">店舗・サービス情報</div>

      <div class="form-row cols2">
        <div class="form-group">
          <label>店舗名 / サービス名<span class="req">*</span></label>
          <input type="text" name="store_name" value="<?= htmlspecialchars($_POST['store_name'] ?? '') ?>"
            placeholder="MinaShop" required>
          <span class="note">顧客に表示される名称</span>
        </div>
        <div class="form-group">
          <label>業種</label>
          <select name="business_category">
            <option value="">選択してください</option>
            <?php
            $cats = ['小売・物販', 'EC・通販', '飲食・カフェ', 'ホテル・宿泊', 'サロン・美容',
                     'フィットネス・スポーツ', 'コンサルティング', 'IT・ソフトウェア',
                     'イベント・エンターテイメント', '輸出入・貿易', 'その他'];
            foreach ($cats as $c):
                $sel = (($_POST['business_category'] ?? '') === $c) ? ' selected' : '';
            ?>
            <option value="<?= htmlspecialchars($c) ?>"<?= $sel ?>><?= htmlspecialchars($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>販売商品・サービスの説明</label>
          <textarea name="products_services" placeholder="主な取扱商品やサービスの内容を簡単に説明してください"><?= htmlspecialchars($_POST['products_services'] ?? '') ?></textarea>
        </div>
      </div>

      <div class="form-row cols2">
        <div class="form-group">
          <label>ウェブサイト URL</label>
          <input type="text" name="website" value="<?= htmlspecialchars($_POST['website'] ?? '') ?>"
            placeholder="https://example.com">
        </div>
        <div class="form-group">
          <label>月間取引予定額 (JPY)</label>
          <input type="number" name="monthly_volume_jpy"
            value="<?= htmlspecialchars($_POST['monthly_volume_jpy'] ?? '') ?>"
            placeholder="1000000" min="0" step="10000">
        </div>
      </div>
    </div>

    <!-- Section 3: Optional -->
    <div class="card">
      <div class="card-title">その他</div>

      <div class="form-row">
        <div class="form-group">
          <label>紹介コード（お持ちの方）</label>
          <input type="text" name="referral_code"
            value="<?= htmlspecialchars($_POST['referral_code'] ?? '') ?>"
            placeholder="AG001" maxlength="20">
          <span class="note">エージェントから紹介コードをお受け取りの場合はご入力ください</span>
        </div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary btn-block">申し込む →</button>
    <p style="text-align:center;margin-top:14px;font-size:12px;color:var(--muted);">
      送信することで<a href="#" style="color:var(--primary);">利用規約</a>および
      <a href="#" style="color:var(--primary);">プライバシーポリシー</a>に同意したものとみなします。
    </p>
  </form>

<?php endif; ?>

</div>

<div class="footer">© <?= date('Y') ?> MinaPay Inc. All rights reserved.</div>

</body>
</html>
