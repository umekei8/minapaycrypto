<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ログイン — MinaPay Crypto Admin</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="login-body">

<div class="login-wrap">

  <!-- Left: brand panel -->
  <div class="login-brand">
    <div class="login-brand-logo">
      <div class="login-brand-icon">M</div>
      <div class="login-brand-name">
        MinaPay
        <span>Crypto Admin</span>
      </div>
    </div>
    <div class="login-brand-tagline">
      Secure multi-currency crypto payment<br>
      management platform
    </div>
  </div>

  <!-- Right: form panel -->
  <div class="login-card">
    <div class="login-card-heading">
      <h2>管理者ログイン</h2>
      <p>アカウント情報を入力してください</p>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="index.php?page=login" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">

      <div class="form-group">
        <label for="email">メールアドレス</label>
        <input type="email" id="email" name="email" required autofocus
               placeholder="admin@example.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label for="password">パスワード</label>
        <input type="password" id="password" name="password" required placeholder="••••••••">
      </div>

      <button type="submit" class="btn btn-primary btn-block" style="margin-top:24px;">
        ログイン
      </button>
    </form>

    <p style="text-align:center;margin-top:24px;font-size:11px;color:var(--text-muted)">
      MinaPay Crypto Admin v<?= APP_VERSION ?>
    </p>
  </div>

</div>

</body>
</html>
