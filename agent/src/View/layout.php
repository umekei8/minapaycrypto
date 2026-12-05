<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle ?? 'MinaPay 代理店ポータル') ?></title>
<link rel="stylesheet" href="/agent/assets/css/agent.css">
</head>
<body>
<div class="app-layout">
  <!-- Sidebar -->
  <aside class="sidebar">
    <div class="sidebar-logo">
      <img src="/agent/assets/img/logo.svg" alt="MinaPay"
           style="max-height:40px;width:auto;object-fit:contain"
           onerror="this.style.display='none'">
      <div>
        <div class="logo-text">MinaPay</div>
        <div class="logo-sub">代理店ポータル</div>
      </div>
    </div>
    <div class="sidebar-merchant">
      <div class="m-code"><?= htmlspecialchars(AgentAuth::code()) ?></div>
      <div class="m-name"><?= htmlspecialchars(AgentAuth::name()) ?></div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-label">メニュー</div>
      <a href="/agent/index.php?page=dashboard" class="nav-item <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon">📊</span> ダッシュボード
      </a>
      <a href="/agent/index.php?page=merchants" class="nav-item <?= ($activePage ?? '') === 'merchants' ? 'active' : '' ?>">
        <span class="nav-icon">🏪</span> 配下加盟店
      </a>
      <a href="/agent/index.php?page=payments" class="nav-item <?= ($activePage ?? '') === 'payments' ? 'active' : '' ?>">
        <span class="nav-icon">💳</span> 決済履歴
      </a>
      <div class="nav-section-label">アカウント</div>
      <a href="/agent/index.php?page=profile" class="nav-item <?= ($activePage ?? '') === 'profile' ? 'active' : '' ?>">
        <span class="nav-icon">👤</span> プロフィール
      </a>
    </nav>
    <div class="sidebar-footer">
      <a href="/agent/index.php?page=logout">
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
          <div class="user-avatar"><?= mb_substr(AgentAuth::name(), 0, 1) ?></div>
          <span><?= htmlspecialchars(AgentAuth::name()) ?></span>
        </div>
      </div>
    </div>
    <div class="page-content">
      <?= $pageBody ?>
    </div>
  </div>
</div>
</body>
</html>
