<?php
declare(strict_types=1);

/**
 * Public agent (partner) registration form.
 * Creates a new agent row with status='active' (or 'inactive' if you prefer manual review).
 * Admin can review and change status from the admin console.
 */

$baseDir = dirname(__DIR__, 2); // /admin
define('BASE_DIR', $baseDir);
require_once $baseDir . '/config/database.php';
require_once $baseDir . '/src/Database.php';

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = Database::getInstance();

    $name         = trim($_POST['name']           ?? '');
    $email        = trim($_POST['email']          ?? '');
    $phone        = trim($_POST['phone']          ?? '');
    $memo         = trim($_POST['memo']           ?? '');
    $parentCode   = trim($_POST['parent_agent_code'] ?? '');

    if ($name === '' || $email === '') {
        $error = '氏名・メールアドレスは必須項目です。';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '有効なメールアドレスを入力してください。';
    } else {
        // Check duplicate email
        $stDup = $db->prepare("SELECT id FROM agents WHERE email=? LIMIT 1");
        $stDup->execute([$email]);
        if ($stDup->fetch()) {
            $error = 'このメールアドレスはすでに登録されています。';
        }
    }

    if ($error === '') {
        // Resolve parent agent if referral code supplied
        $parentAgentId = null;
        if ($parentCode !== '') {
            $stP = $db->prepare(
                "SELECT id FROM agents WHERE code=? AND status='active' LIMIT 1"
            );
            $stP->execute([$parentCode]);
            $parentRow = $stP->fetch(\PDO::FETCH_ASSOC);
            if ($parentRow) {
                $parentAgentId = (int)$parentRow['id'];
            }
        }

        // Generate agent code (AG + 3-digit next sequence)
        $stMax = $db->query("SELECT MAX(CAST(SUBSTRING(code,3) AS UNSIGNED)) AS mx FROM agents");
        $mx    = (int)($stMax->fetch(\PDO::FETCH_ASSOC)['mx'] ?? 0);
        $code  = 'AG' . str_pad((string)($mx + 1), 3, '0', STR_PAD_LEFT);

        // New agents start as inactive pending admin review
        $db->prepare("
            INSERT INTO agents
              (code, parent_agent_id, name, email, phone, rank, status, memo, created_at, updated_at)
            VALUES (?,?,?,?,?,'L1','inactive',?,NOW(),NOW())
        ")->execute([
            $code,
            $parentAgentId,
            $name,
            $email,
            $phone,
            $memo,
        ]);

        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>エージェント登録申し込み — MinaPay</title>
<style>
:root {
  --bg: #f8f9fa;
  --card-bg: #fff;
  --fg: #212529;
  --muted: #6c757d;
  --border: #dee2e6;
  --primary: #7c3aed;
  --primary-dark: #5b21b6;
  --success: #198754;
  --danger: #dc3545;
  --radius: 10px;
  color-scheme: light;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --bg: #0d1117; --card-bg: #161b22; --fg: #e6edf3;
    --muted: #8b949e; --border: #30363d; --primary: #a78bfa;
    --primary-dark: #7c3aed; --success: #3fb950;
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
.site-header .logo span { color: #7c3aed; }
.hero {
  background: linear-gradient(135deg, #7c3aed 0%, #4f27a3 100%);
  color: #fff;
  text-align: center;
  padding: 56px 24px 48px;
}
.hero h1 { font-size: 28px; font-weight: 800; margin-bottom: 10px; }
.hero p  { font-size: 15px; opacity: .85; max-width: 480px; margin: 0 auto; }
.container {
  max-width: 640px;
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
@media(max-width:520px) { .form-row.cols2 { grid-template-columns: 1fr; } }
.form-group { display: flex; flex-direction: column; gap: 6px; }
label { font-size: 13px; font-weight: 600; color: var(--fg); }
label .req { color: var(--danger); margin-left: 2px; }
input[type="text"],
input[type="email"],
input[type="tel"],
textarea {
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
input:focus, textarea:focus { border-color: var(--primary); }
textarea { resize: vertical; min-height: 80px; }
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
.alert-danger { background: rgba(220,53,69,.1); border: 1px solid rgba(220,53,69,.3); color: var(--danger); }
.note { font-size: 12px; color: var(--muted); margin-top: 4px; }
.benefits { display: grid; grid-template-columns: repeat(3,1fr); gap: 16px; margin-bottom: 32px; }
@media(max-width:520px) { .benefits { grid-template-columns: 1fr; } }
.benefit-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  text-align: center;
}
.benefit-card .icon { font-size: 32px; margin-bottom: 10px; }
.benefit-card h3 { font-size: 14px; font-weight: 700; margin-bottom: 6px; }
.benefit-card p { font-size: 12px; color: var(--muted); line-height: 1.5; }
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
  <h1>エージェント登録申し込み</h1>
  <p>MINAPayパートナーとして加盟店を紹介し、継続的な収益を得ましょう。</p>
</div>

<div class="container">

<div class="benefits">
  <div class="benefit-card">
    <div class="icon">💰</div>
    <h3>紹介手数料</h3>
    <p>紹介した加盟店の取引ごとに継続報酬を獲得</p>
  </div>
  <div class="benefit-card">
    <div class="icon">📈</div>
    <h3>ランク制度</h3>
    <p>実績に応じてL1〜L5のランクにアップグレード</p>
  </div>
  <div class="benefit-card">
    <div class="icon">🤝</div>
    <h3>サポート充実</h3>
    <p>専任サポートによる営業・技術サポートを提供</p>
  </div>
</div>

<?php if ($success): ?>
  <div class="card">
    <div class="success-box">
      <div class="icon">✅</div>
      <h2>お申し込みありがとうございます</h2>
      <p>内容を確認の上、担当者よりご登録いただいたメールアドレスに<strong>1〜3営業日以内</strong>にご連絡いたします。<br>審査完了後にログイン情報をお送りします。</p>
    </div>
  </div>
<?php else: ?>

  <?php if ($error): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post">
    <div class="card">
      <div class="card-title">申し込み情報</div>

      <div class="form-row cols2">
        <div class="form-group">
          <label>氏名<span class="req">*</span></label>
          <input type="text" name="name"
            value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
            placeholder="山田 花子" required>
        </div>
        <div class="form-group">
          <label>メールアドレス<span class="req">*</span></label>
          <input type="email" name="email"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
            placeholder="agent@example.com" required>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>電話番号</label>
          <input type="tel" name="phone"
            value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
            placeholder="090-1234-5678">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>紹介者エージェントコード（お持ちの方）</label>
          <input type="text" name="parent_agent_code"
            value="<?= htmlspecialchars($_POST['parent_agent_code'] ?? '') ?>"
            placeholder="AG001" maxlength="20">
          <span class="note">上位エージェントから紹介を受けた場合はコードを入力してください</span>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>営業エリア・自己PR（任意）</label>
          <textarea name="memo" placeholder="活動エリアや経験などを自由にご記入ください"><?= htmlspecialchars($_POST['memo'] ?? '') ?></textarea>
        </div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary btn-block">申し込む →</button>
    <p style="text-align:center;margin-top:14px;font-size:12px;color:var(--muted);">
      送信することで<a href="#" style="color:var(--primary);">エージェント規約</a>および
      <a href="#" style="color:var(--primary);">プライバシーポリシー</a>に同意したものとみなします。
    </p>
  </form>

<?php endif; ?>

</div>

<div class="footer">© <?= date('Y') ?> MinaPay Inc. All rights reserved.</div>

</body>
</html>
