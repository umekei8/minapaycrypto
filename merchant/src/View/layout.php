<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle ?? 'MinaPay 加盟店ポータル') ?></title>
<link rel="stylesheet" href="/merchant/assets/css/merchant.css">
</head>
<body>
<div class="app-layout">
  <!-- Sidebar -->
  <aside class="sidebar">
    <div class="sidebar-logo">
      <img src="/merchant/assets/img/logo.svg" alt="MinaPay"
           style="max-height:40px;width:auto;object-fit:contain"
           onerror="this.style.display='none'">
      <div>
        <div class="logo-text">MinaPay</div>
        <div class="logo-sub">加盟店ポータル</div>
      </div>
    </div>
    <div class="sidebar-merchant">
      <div class="m-code"><?= htmlspecialchars(MerchantAuth::code()) ?></div>
      <div class="m-name"><?= htmlspecialchars(MerchantAuth::name()) ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-label">メニュー</div>
      <a href="/merchant/index.php?page=dashboard" class="nav-item <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon">📊</span> ダッシュボード
      </a>
      <a href="/merchant/index.php?page=payments" class="nav-item <?= ($activePage ?? '') === 'payments' ? 'active' : '' ?>">
        <span class="nav-icon">💳</span> 決済履歴
      </a>
      <a href="/merchant/index.php?page=wallets" class="nav-item <?= ($activePage ?? '') === 'wallets' ? 'active' : '' ?>">
        <span class="nav-icon">🔑</span> ウォレット管理
      </a>
      <a href="/merchant/index.php?page=payment-links" class="nav-item <?= ($activePage ?? '') === 'payment-links' ? 'active' : '' ?>">
        <span class="nav-icon">🔗</span> 決済リンク
      </a>
      <a href="/merchant/index.php?page=invoices" class="nav-item <?= ($activePage ?? '') === 'invoices' ? 'active' : '' ?>">
        <span class="nav-icon">📄</span> 請求書
      </a>
      <a href="/merchant/index.php?page=embed" class="nav-item <?= ($activePage ?? '') === 'embed' ? 'active' : '' ?>">
        <span class="nav-icon">🔧</span> HTMLタグ決済
      </a>
      <a href="/merchant/index.php?page=devices" class="nav-item <?= ($activePage ?? '') === 'devices' ? 'active' : '' ?>">
        <span class="nav-icon">📱</span> 端末管理
      </a>
      <a href="/merchant/index.php?page=settlement" class="nav-item <?= ($activePage ?? '') === 'settlement' ? 'active' : '' ?>">
        <span class="nav-icon">💰</span> 精算管理
      </a>
      <div class="nav-section-label">アカウント</div>
      <a href="/merchant/index.php?page=profile" class="nav-item <?= ($activePage ?? '') === 'profile' ? 'active' : '' ?>">
        <span class="nav-icon">👤</span> プロフィール
      </a>
      <a href="/merchant/index.php?page=settings" class="nav-item <?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>">
        <span class="nav-icon">⚙️</span> 設定
      </a>
    </nav>
    <div class="sidebar-footer">
      <a href="/merchant/index.php?page=logout">
        <span>🚪</span> ログアウト
      </a>
    </div>
  </aside>

  <!-- Main -->
  <div class="main-content">
    <div class="top-bar">
      <div>
        <div class="page-title"><?= htmlspecialchars($pageTitle ?? '') ?></div>
        <?php if (!empty($breadcrumb)): ?>
        <div class="breadcrumb"><?= $breadcrumb ?></div>
        <?php endif; ?>
      </div>
      <div class="top-bar-right">
        <div class="top-bar-user">
          <div class="user-avatar"><?= mb_substr(MerchantAuth::name(), 0, 1) ?></div>
          <span><?= htmlspecialchars(MerchantAuth::name()) ?></span>
        </div>
      </div>
    </div>
    <div class="page-content">
      <?= $pageBody ?>
    </div>
  </div>
</div>

<div id="toast"></div>
<script>
function showToast(msg, type = '') {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.className = type;
  t.style.display = 'block';
  setTimeout(() => { t.style.display = 'none'; }, 3500);
}
</script>
</body>
</html>
