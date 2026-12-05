<?php
/**
 * Shared admin layout (sidebar + topbar wrapper)
 *
 * Usage:
 *   ob_start();
 *   // ... page body HTML ...
 *   $pageBody = ob_get_clean();
 *   $pageTitle = 'ダッシュボード';
 *   $activePage = 'dashboard';
 *   require BASE_DIR . '/src/View/layout.php';
 */
declare(strict_types=1);

$pageTitle   = $pageTitle   ?? 'Admin';
$activePage  = $activePage  ?? '';
$adminName   = Auth::name();
$breadcrumbs = $breadcrumbs ?? [];   // array of ['label'=>'...','url'=>'...'] + last item has no url

/**
 * Render a breadcrumb bar + optional back button.
 * Usage in a view:
 *   $breadcrumbs = [
 *       ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
 *       ['label'=>'加盟店管理',   'url'=>'index.php?page=merchants'],
 *       ['label'=>$merchant['name']],   // ← current page (no url)
 *   ];
 */
function renderBreadcrumb(array $crumbs): string {
    if (empty($crumbs)) return '';
    $back_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>';
    $home_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>';
    $sep = '<span class="bc-sep">›</span>';
    $html = '<nav class="breadcrumb-bar">';

    // Back button — link to parent (second-to-last) if exists
    $parent = count($crumbs) >= 2 ? $crumbs[count($crumbs)-2] : null;
    if ($parent && !empty($parent['url'])) {
        $html .= '<a href="'.htmlspecialchars($parent['url']).'" class="breadcrumb-back">'.$back_svg.'戻る</a>';
        $html .= '<span class="bc-sep" style="margin:0 2px">|</span>';
    }

    foreach ($crumbs as $i => $c) {
        if ($i === 0) {
            // Home icon on first item
            if (!empty($c['url'])) {
                $html .= '<a href="'.htmlspecialchars($c['url']).'">'.$home_svg.' '.htmlspecialchars($c['label']).'</a>';
            } else {
                $html .= '<span class="bc-current">'.$home_svg.' '.htmlspecialchars($c['label']).'</span>';
            }
        } else {
            $html .= $sep;
            if (!empty($c['url'])) {
                $html .= '<a href="'.htmlspecialchars($c['url']).'">'.htmlspecialchars($c['label']).'</a>';
            } else {
                $html .= '<span class="bc-current">'.htmlspecialchars($c['label']).'</span>';
            }
        }
    }
    $html .= '</nav>';
    return $html;
}

// SVG icon definitions (Lucide-style, stroke-based)
$icons = [
    'dashboard' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
    'payments'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
    'merchants' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
    'rates'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg>',
    'analytics' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6"  y1="20" x2="6"  y2="14"/></svg>',
    'wallets'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/><circle cx="17" cy="12" r="1" fill="currentColor"/></svg>',
    'admins'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    'settings'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
    'user'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    'menu'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="6"  x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
    'db'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
    'settlement' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>',
    'agents'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/><circle cx="20" cy="8" r="2"/><path d="M22 14c1 1 2 2.5 2 4"/></svg>',
    'mail'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
    'manual'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
];

// Build navigation — super admin sees extra items
$isSuperAdmin = Auth::isSuperAdmin();

// Pending change request count for sidebar badge
$_pendingCrCount = 0;
try {
    $db = Database::getInstance();
    $_cr = $db->query("SELECT COUNT(*) FROM merchant_change_requests WHERE status = 'pending'");
    $_pendingCrCount = (int)$_cr->fetchColumn();
} catch (\Throwable $_e) { /* SDK unavailable: silently skip */ }

$nav = [
    ['page'=>'dashboard',  'icon'=>'dashboard', 'label'=>'ダッシュボード'],
    ['page'=>'payments',   'icon'=>'payments',  'label'=>'決済管理'],
    ['page'=>'merchants',      'icon'=>'merchants', 'label'=>'加盟店管理'],
    ['page'=>'change-requests','icon'=>'merchants', 'label'=>'変更申請管理', 'badge'=>true],
    ['page'=>'invoices',      'icon'=>'payments',  'label'=>'請求書管理'],
    ['page'=>'settlement', 'icon'=>'settlement','label'=>'精算管理'],
    ['page'=>'agents',     'icon'=>'agents',    'label'=>'代理店管理'],
    ['page'=>'rates',      'icon'=>'rates',     'label'=>'為替レート'],
    ['page'=>'analytics',  'icon'=>'analytics', 'label'=>'マーケティング分析'],
    ['page'=>'admins',     'icon'=>'admins',    'label'=>'担当者管理'],
    ['page'=>'settings',   'icon'=>'settings',  'label'=>'設定'],
    ['page'=>'manual',     'icon'=>'manual',    'label'=>'マニュアル'],
];

// DB migrate link only for super admin — appended below nav list

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle) ?> — みなペイ Crypto Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/assets/css/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>

<!-- Sidebar -->
<nav class="sidebar" id="sidebar">
  <!-- Logo -->
  <div class="sidebar-logo">
    <img src="/assets/img/logo.svg"
         alt="みなペイ Crypto"
         id="sb-logo-img"
         style="max-height:64px;max-width:190px;width:auto;object-fit:contain;display:block"
         onerror="this.style.display='none'; document.getElementById('sb-logo-fallback').style.display='flex'">
    <div id="sb-logo-fallback" class="logo-text-fallback" style="display:none">
      <div class="logo-mark">₿</div>
      <div class="logo-name">
        みなペイ
        <small>Crypto Admin</small>
      </div>
    </div>
  </div>

  <div class="nav-section-label">メインメニュー</div>

  <ul class="nav-list">
    <?php foreach ($nav as $item): ?>
    <?php $hasBadge = !empty($item['badge']) && $item['page'] === 'change-requests' && $_pendingCrCount > 0; ?>
    <li class="nav-item <?= $activePage === $item['page'] ? 'active' : '' ?>">
      <a href="index.php?page=<?= $item['page'] ?>" style="display:flex;align-items:center;justify-content:space-between;">
        <span>
          <span class="nav-icon"><?= $icons[$item['icon']] ?? '' ?></span>
          <?= $item['label'] ?>
        </span>
        <?php if ($hasBadge): ?>
        <span style="background:#e74c3c;color:#fff;border-radius:20px;font-size:10px;
                     font-weight:700;padding:1px 7px;min-width:18px;text-align:center;">
          <?= $_pendingCrCount ?>
        </span>
        <?php endif; ?>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($isSuperAdmin): ?>
  <div class="nav-section-label" style="margin-top:8px">システム管理</div>
  <ul class="nav-list">
    <li class="nav-item <?= in_array($activePage, ['system-manage','db-migrate']) ? 'active' : '' ?>">
      <a href="index.php?page=system-manage">
        <span class="nav-icon"><?= $icons['db'] ?></span>
        システム管理
      </a>
    </li>
    <li class="nav-item <?= $activePage === 'smtp-settings' ? 'active' : '' ?>">
      <a href="index.php?page=smtp-settings">
        <span class="nav-icon"><?= $icons['mail'] ?></span>
        SMTP設定
      </a>
    </li>
  </ul>
  <?php endif; ?>

  <!-- Account dropdown (SWAPay-style details element) -->
  <details class="sidebar-account" id="sidebarAccount">
    <summary class="sidebar-account-summary">
      <div class="admin-avatar"><?= $icons['user'] ?></div>
      <div class="admin-info">
        <span class="admin-name"><?= htmlspecialchars($adminName) ?></span>
        <span class="admin-role-badge">
          <?= $isSuperAdmin ? 'スーパー管理者' : (Auth::role() === 'viewer' ? '閲覧者' : '管理者') ?>
        </span>
      </div>
      <svg class="account-chevron" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
    </summary>
    <div class="sidebar-account-menu">
      <a href="index.php?page=admins" class="account-menu-item">
        <?= $icons['user'] ?> プロフィール設定
      </a>
      <?php if ($isSuperAdmin): ?>
      <a href="index.php?page=settings" class="account-menu-item">
        <?= $icons['settings'] ?> システム設定
      </a>
      <?php endif; ?>
      <div class="account-menu-divider"></div>
      <a href="index.php?page=logout" class="account-menu-item account-menu-logout">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        ログアウト
      </a>
    </div>
  </details>
</nav>

<!-- Main area -->
<div class="main-wrap">
  <header class="topbar">
    <button class="menu-toggle" onclick="toggleSidebar()" aria-label="メニュー">
      <?= $icons['menu'] ?>
    </button>
    <div class="topbar-logo">
      <img src="/assets/img/logo.svg" alt="みなペイ Crypto" style="height:36px;width:auto;object-fit:contain"
           onerror="this.style.display='none'">
    </div>
    <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
    <div class="topbar-meta">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      <?= date('Y/m/d H:i') ?>
    </div>
  </header>

  <main class="content">
    <!-- Toast container -->
    <div id="toast-container"></div>

    <?php if (!empty($breadcrumbs)): ?>
    <?= renderBreadcrumb($breadcrumbs) ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash'])): ?>
    <div class="alert alert-<?= htmlspecialchars($_SESSION['flash']['type']) ?>" style="margin-bottom:16px">
      <?= htmlspecialchars($_SESSION['flash']['message']) ?>
    </div>
    <?php unset($_SESSION['flash']); endif; ?>

    <?= $pageBody ?? '' ?>
  </main>
</div>

<meta name="csrf" content="<?= Auth::csrfToken() ?>">

<script>
// Sidebar toggle
function toggleSidebar() {
  document.getElementById('sidebar').classList.toggle('open');
}
document.addEventListener('click', e => {
  const sb = document.getElementById('sidebar');
  if (sb.classList.contains('open') && !sb.contains(e.target) && !e.target.closest('.menu-toggle')) {
    sb.classList.remove('open');
  }
});

// Tab switching
function switchTab(group, name) {
  document.querySelectorAll(`[data-tab-group="${group}"]`).forEach(el => {
    el.classList.toggle('active', el.dataset.tab === name);
  });
  document.querySelectorAll(`[data-tabpane-group="${group}"]`).forEach(el => {
    el.classList.toggle('active', el.dataset.pane === name);
  });
}

// Toast notification
function showToast(message, type = 'success') {
  const c = document.getElementById('toast-container');
  const t = document.createElement('div');
  t.className = `toast toast-${type}`;

  const icons = {
    success: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    error:   '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    info:    '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
  };

  t.innerHTML = (icons[type] ?? '') + message;
  c.appendChild(t);
  setTimeout(() => t.remove(), 4000);
}

// CSRF helper
const CSRF = document.querySelector('meta[name=csrf]')?.content ?? '';

// Generic fetch helper
async function postJson(url, data) {
  const res = await fetch(url, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({...data, _csrf: CSRF}),
  });
  return res.json();
}
</script>
</body>
</html>
