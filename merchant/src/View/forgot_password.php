<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>パスワードリセット — MinaPay 加盟店ポータル</title>
<link rel="stylesheet" href="/merchant/assets/css/merchant.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">
      <div class="logo">MinaPay</div>
      <div class="sub">加盟店ポータル</div>
    </div>
    <h2>パスワードリセット</h2>

    <?php if (!empty($_SESSION['merchant_forgot_sent'])): unset($_SESSION['merchant_forgot_sent']); ?>
    <div style="background:#d1e7dd;color:#198754;border:1px solid #badbcc;border-radius:6px;padding:12px 16px;font-size:13px;margin-bottom:16px;">
      入力されたメールアドレスにリセット手順を送信しました。
    </div>
    <?php endif; ?>

    <p style="font-size:13px;color:#6c757d;margin-bottom:20px;">
      登録済みのメールアドレスを入力してください。パスワードリセット用のリンクをお送りします。
    </p>

    <form method="post" action="/merchant/index.php?page=forgot-password">
      <div class="form-group">
        <label class="form-label" for="email">メールアドレス</label>
        <input id="email" type="email" name="email" class="form-input"
               required autofocus placeholder="merchant@example.com">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
        送信する
      </button>
    </form>

    <div style="text-align:center;margin-top:20px;font-size:13px;">
      <a href="/merchant/index.php?page=login" style="color:#0d6efd;text-decoration:none;">
        ← ログインに戻る
      </a>
    </div>
  </div>
</div>
</body>
</html>
