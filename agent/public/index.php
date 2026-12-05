<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/app.php';

AgentAuth::start();

$page = $_GET['page'] ?? 'dashboard';

// Public routes
if ($page === 'login') {
    $c = new AgentAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->loginPost();
    } else {
        $c->loginPage();
    }
    exit;
}

if ($page === 'logout') {
    (new AgentAuthController())->logout();
    exit;
}

if ($page === 'forgot-password') {
    $c = new AgentAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->forgotPost();
    } else {
        $c->forgotPage();
    }
    exit;
}

if ($page === 'reset-password') {
    $c = new AgentAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->resetPost();
    } else {
        $c->resetPage();
    }
    exit;
}

// Protected routes
AgentAuth::require();

switch ($page) {
    case 'dashboard':
        (new AgentDashboardController())->index();
        break;

    case 'merchants':
        (new AgentMerchantController())->index();
        break;

    case 'payments':
        (new AgentPaymentController())->index();
        break;

    case 'profile':
        $c = new AgentProfileController();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $c->updatePost();
        } else {
            $c->index();
        }
        break;

    default:
        http_response_code(404);
        $pageTitle  = 'ページが見つかりません';
        $activePage = '';
        $pageBody   = '<div style="padding:40px;text-align:center;color:#666;"><h2>404 — ページが見つかりません</h2><p><a href="/agent/index.php">ダッシュボードへ戻る</a></p></div>';
        require AGENT_BASE . '/src/View/layout.php';
        break;
}
