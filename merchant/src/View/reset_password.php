<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>パスワード再設定 | MinaPay Crypto 加盟店ポータル</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{
    --bg:#f1f5f9;--card:#fff;--border:#e2e8f0;--text:#1e293b;--muted:#64748b;
    --accent:#2563eb;--accent-h:#1d4ed8;--danger:#ef4444;--success:#10b981;
    --input-bg:#fff;--input-border:#cbd5e1;
  }
  @media(prefers-color-scheme:dark){
    :root:not([data-theme="light"]){
      --bg:#0f172a;--card:#1e293b;--border:#334155;--text:#f1f5f9;--muted:#94a3b8;
      --input-bg:#0f172a;--input-border:#475569;
    }
  }
  body{font-family:'Noto Sans JP',sans-serif;background:var(--bg);color:var(--text);
       min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
  .card{background:var(--card);border:1px solid var(--border);border-radius:16px;
        padding:40px;width:100%;max-width:420px;box-shadow:0 4px 24px rgba(0,0,0,.08)}
  .logo{text-align:center;margin-bottom:28px}
  .logo h1{font-size:22px;font-weight:700;color:var(--text)}
  .logo p{font-size:13px;color:var(--muted);margin-top:4px}
  h2{font-size:18px;font-weight:600;text-align:center;margin-bottom:8px}
  .subtitle{font-size:14px;color:var(--muted);text-align:center;margin-bottom:28px;line-height:1.6}
  .alert-error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;
               border-radius:8px;padding:12px 14px;font-size:14px;margin-bottom:20px;line-height:1.5}
  .alert-invalid{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;
                 border-radius:8px;padding:16px 20px;font-size:14px;text-align:center;line-height:1.6}
  .field{margin-bottom:18px}
  label{display:block;font-size:13px;font-weight:500;color:var(--muted);margin-bottom:6px}
  input[type=password]{
    width:100%;padding:11px 14px;border:1px solid var(--input-border);border-radius:8px;
    font-size:15px;font-family:inherit;background:var(--input-bg);color:var(--text);
    transition:border-color .15s;outline:none
  }
  input[type=password]:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(37,99,235,.12)}
  .hint{font-size:12px;color:var(--muted);margin-top:5px}
  .btn{display:block;width:100%;padding:13px;background:var(--accent);color:#fff;
       border:none;border-radius:8px;font-size:15px;font-weight:600;font-family:inherit;
       cursor:pointer;transition:background .15s;margin-top:8px}
  .btn:hover{background:var(--accent-h)}
  .back{text-align:center;margin-top:20px;font-size:14px;color:var(--muted)}
  .back a{color:var(--accent);text-decoration:none;font-weight:500}
  .back a:hover{text-decoration:underline}
  .strength{height:4px;border-radius:2px;margin-top:8px;background:#e2e8f0;overflow:hidden}
  .strength-bar{height:100%;width:0;border-radius:2px;transition:all .3s}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <h1>MinaPay Crypto</h1>
    <p>加盟店ポータル</p>
  </div>

<?php if (!$valid): ?>
  <!-- Token invalid or expired -->
  <div class="alert-invalid">
    <strong>リンクが無効または期限切れです。</strong><br>
    パスワードリセットリンクの有効期限は1時間です。<br>
    もう一度お試しください。
  </div>
  <div class="back">
    <a href="/merchant/index.php?page=forgot-password">← パスワードリセットに戻る</a>
  </div>

<?php else: ?>
  <h2>新しいパスワードを設定</h2>
  <p class="subtitle">8文字以上のパスワードを入力してください。</p>

  <?php if ($error): ?>
  <div class="alert-error"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/merchant/index.php?page=reset-password" autocomplete="off">
    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

    <div class="field">
      <label for="password">新しいパスワード</label>
      <input type="password" id="password" name="password" required minlength="8"
             placeholder="8文字以上" autocomplete="new-password">
      <div class="strength"><div class="strength-bar" id="strengthBar"></div></div>
      <div class="hint">英数字・記号を組み合わせると安全です。</div>
    </div>

    <div class="field">
      <label for="password_confirm">パスワード（確認）</label>
      <input type="password" id="password_confirm" name="password_confirm" required minlength="8"
             placeholder="もう一度入力" autocomplete="new-password">
    </div>

    <button type="submit" class="btn">パスワードを変更する</button>
  </form>

  <div class="back">
    <a href="/merchant/index.php?page=login">← ログインに戻る</a>
  </div>
<?php endif; ?>
</div>

<script>
(function(){
  var pw = document.getElementById('password');
  var bar = document.getElementById('strengthBar');
  if (!pw || !bar) return;

  pw.addEventListener('input', function(){
    var v = pw.value, score = 0;
    if (v.length >= 8)  score++;
    if (v.length >= 12) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    var pct = Math.min(100, score * 20);
    var color = pct < 40 ? '#ef4444' : pct < 70 ? '#f59e0b' : '#10b981';
    bar.style.width = pct + '%';
    bar.style.background = color;
  });
})();
</script>
</body>
</html>
