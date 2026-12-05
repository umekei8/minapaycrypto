<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>パスワードリセット — MinaPay 代理店ポータル</title>
<link rel="stylesheet" href="/agent/assets/css/agent.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">
      <div class="logo">MinaPay</div>
      <div class="sub">代理店ポータル</div>
    </div>
    <h2>パスワードリセット</h2>

    <?php if (!empty($sent)): ?>
    <div class="login-error" style="background:#d1e7dd;border-color:#a3cfbb;color:#0a3622;">
      ご登録のメールアドレスにリセットリンクをお送りしました（登録済みの場合）。
    </div>
    <?php else: ?>

    <?php if (!empty($error)): ?>
    <div class="login-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <p style="font-size:14px;color:#6c757d;margin-bottom:20px;">
      登録したメールアドレスを入力してください。パスワードリセットのリンクをお送りします。
    </p>

    <form method="post" action="/agent/index.php?page=forgot-password">
      <div class="form-group">
        <label class="form-label" for="email">メールアドレス</label>
        <input id="email" type="email" name="email" class="form-input"
               required autofocus placeholder="agent@example.com">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px;">
        リセットリンクを送信
      </button>
    </form>
    <?php endif; ?>

    <div style="text-align:center;margin-top:20px;font-size:13px;">
      <a href="/agent/index.php?page=login" style="color:#0d6efd;text-decoration:none;">
        ← ログインへ戻る
      </a>
    </div>
  </div>
</div>
</body>
</html>
