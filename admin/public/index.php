<?php
declare(strict_types=1);

// Bootstrap (BASE_DIR is defined inside app.php)
require dirname(__DIR__) . '/config/app.php';

// Start session
Auth::start();

// Route
$page = $_GET['page'] ?? 'dashboard';

// API routes — authenticated by device token, not admin session
if (str_starts_with($page, 'api/')) {
    $subPath = substr($page, 4); // strip "api/"
    (new ApiController())->dispatch($subPath);
    exit;
}

// Public routes (no auth required)
if ($page === 'login') {
    $c = new AuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->loginPost();
    } else {
        $c->loginPage();
    }
    exit;
}

if ($page === 'logout') {
    (new AuthController())->logout();
    exit;
}

// Protected routes
Auth::require();

switch ($page) {
    // Dashboard
    case 'dashboard':
        (new DashboardController())->index();
        break;

    // Payments
    case 'payments':
        (new PaymentController())->index();
        break;
    case 'payment-detail':
        (new PaymentController())->detail();
        break;

    // Merchants
    case 'merchants':
        $action = $_GET['action'] ?? '';
        if ($action === 'detail') {
            (new MerchantController())->detail();
        } else {
            (new MerchantController())->index();
        }
        break;
    case 'merchant-save':
        header('Content-Type: application/json');
        (new MerchantController())->save();
        break;
    case 'merchant-review':
        header('Content-Type: application/json');
        (new MerchantController())->review();
        break;
    case 'merchant-delete':
        header('Content-Type: application/json');
        (new MerchantController())->delete();
        break;
    case 'merchant-stats':
        header('Content-Type: application/json');
        (new MerchantController())->stats();
        break;

    // Wallet management (operator settings + merchant wallets)
    case 'wallets':
        (new WalletController())->index();
        break;
    case 'wallet-save-operator':
        header('Content-Type: application/json');
        (new WalletController())->saveOperator();
        break;
    case 'wallet-save':
        header('Content-Type: application/json');
        (new MerchantController())->saveWallet();
        break;

    // Sub-admin (staff) management
    case 'admins':
        (new AdminController())->index();
        break;
    case 'admin-save':
        header('Content-Type: application/json');
        (new AdminController())->save();
        break;
    case 'admin-toggle-status':
        header('Content-Type: application/json');
        (new AdminController())->toggleStatus();
        break;
    case 'admin-delete':
        header('Content-Type: application/json');
        (new AdminController())->delete();
        break;

    // DB migration runner (super admin only)
    case 'db-migrate':
        (new AdminController())->dbMigrate();
        break;
    case 'db-migrate-run':
        header('Content-Type: application/json');
        (new AdminController())->dbMigrateRun();
        break;

    // Device management (inside merchant)
    case 'device-save':
        header('Content-Type: application/json');
        (new MerchantController())->saveDevice();
        break;

    // Analytics
    case 'analytics':
        (new AnalyticsController())->index();
        break;

    // Rates & Settings
    case 'rates':
        (new SettingsController())->rates();
        break;
    case 'settings':
        (new SettingsController())->index();
        break;
    case 'settings-save':
        (new SettingsController())->save();
        break;
    case 'settings-pw':
        // Password change handler
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) { http_response_code(403); exit; }
        $db = Database::getInstance();
        $st = $db->prepare('SELECT password FROM admins WHERE id=?');
        $st->execute([Auth::id()]);
        $admin = $st->fetch();
        if (!$admin || !password_verify($_POST['current_password'] ?? '', $admin['password'])) {
            http_response_code(422);
            echo json_encode(['success'=>false,'message'=>'現在のパスワードが正しくありません。']);
            exit;
        }
        $new = $_POST['new_password'] ?? '';
        if (strlen($new) < 8) {
            http_response_code(422);
            echo json_encode(['success'=>false,'message'=>'パスワードは8文字以上必要です。']);
            exit;
        }
        $hash = password_hash($new, PASSWORD_BCRYPT, ['cost'=>12]);
        $db->prepare('UPDATE admins SET password=? WHERE id=?')->execute([$hash, Auth::id()]);
        header('Content-Type: application/json');
        echo json_encode(['success'=>true,'message'=>'パスワードを変更しました。']);
        break;

    default:
        http_response_code(404);
        echo '<p>ページが見つかりません。</p>';
        break;
}
