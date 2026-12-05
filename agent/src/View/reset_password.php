<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>新しいパスワードの設定 — MinaPay 代理店ポータル</title>
<link rel="stylesheet" href="/agent/assets/css/agent.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">
      <div class="logo">MinaPay</div>
      <div class="sub">代理店ポータル</div>
    </div>
    <h2>新しいパスワードの設定</h2>

    <?php if (!empty($error)): ?>
    <div class="login-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/agent/index.php?page=reset-password">
      <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
      <div class="form-group">
        <label class="form-label" for="password">新しいパスワード（8文字以上）</label>
        <input id="password" type="password" name="password" class="form-input"
               required minlength="8" placeholder="••••••••">
      </div>
      <div class="form-group">
        <label class="form-label" for="password_confirm">パスワード（確認）</label>
        <input id="password_confirm" type="password" name="password_confirm" class="form-input"
               required minlength="8" placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px;">
        パスワードを変更
      </button>
    </form>
  </div>
</div>
</body>
</html>
