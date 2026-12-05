<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ログイン — MinaPay 加盟店ポータル</title>
<link rel="stylesheet" href="/merchant/assets/css/merchant.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">
      <img src="/merchant/assets/img/logo.svg" alt="MinaPay Crypto"
           onerror="this.style.display='none'">
      <div class="logo">MinaPay</div>
      <div class="sub">加盟店ポータル</div>
    </div>
    <h2>ログイン</h2>

    <?php if (!empty($error)): ?>
    <div class="login-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/merchant/index.php?page=login">
      <div class="form-group">
        <label class="form-label" for="email">メールアドレス</label>
        <input id="email" type="email" name="email" class="form-input"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
               required autofocus placeholder="merchant@example.com">
      </div>
      <div class="form-group">
        <label class="form-label" for="password">パスワード</label>
        <input id="password" type="password" name="password" class="form-input"
               required placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px;">
        ログイン
      </button>
    </form>

    <div style="text-align:center;margin-top:20px;font-size:13px;color:#6c757d;">
      <a href="/merchant/index.php?page=forgot-password" style="color:#0d6efd;text-decoration:none;">
        パスワードを忘れた方はこちら
      </a>
    </div>
  </div>
</div>
</body>
</html>
