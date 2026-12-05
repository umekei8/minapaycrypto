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

// Public CORS API: embed config lookup (called by embed.js from merchant sites)
$action = $_GET['action'] ?? '';
if ($action === 'embed-config') {
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

    $embedKey = preg_replace('/[^a-zA-Z0-9]/', '', $_GET['key'] ?? '');
    if (!$embedKey) {
        echo json_encode(['ok' => false, 'error' => 'Missing key']); exit;
    }

    $db = Database::getInstance();
    $st = $db->prepare(
        "SELECT mec.*, pl.token AS payment_token
         FROM merchant_embed_configs mec
         LEFT JOIN payment_links pl ON (
             pl.merchant_id = mec.merchant_id
             AND pl.status = 'active'
             AND (mec.amount_jpy IS NULL OR pl.amount_jpy = mec.amount_jpy)
             AND (mec.currency IS NULL OR pl.currency = mec.currency)
             ORDER BY pl.created_at DESC LIMIT 1
         )
         WHERE mec.embed_key = ? AND mec.active = 1 LIMIT 1"
    );
    $st->execute([$embedKey]);
    $cfg = $st->fetch(\PDO::FETCH_ASSOC);

    if (!$cfg) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Embed config not found or inactive']); exit;
    }

    echo json_encode([
        'ok'            => true,
        'mode'          => $cfg['mode'],
        'amount_jpy'    => $cfg['amount_jpy'],
        'currency'      => $cfg['currency'],
        'button_label'  => $cfg['button_label'],
        'success_url'   => $cfg['success_url'],
        'cancel_url'    => $cfg['cancel_url'],
        'payment_token' => $cfg['payment_token'],
    ]);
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
    case 'merchant-detail':
        (new MerchantController())->detail();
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
    case 'merchant-doc-upload':
        header('Content-Type: application/json');
        (new MerchantController())->uploadDocument();
        break;
    case 'merchant-doc-delete':
        header('Content-Type: application/json');
        (new MerchantController())->deleteDocument();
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

    // System management (super admin only): DB migrate + ZIP deploy unified
    case 'system-manage':
        (new AdminController())->systemManage();
        break;
    case 'deploy-zip':
        header('Content-Type: application/json');
        (new AdminController())->deployZip();
        break;

    // DB migration runner (super admin only) — legacy direct URL kept for backward compat
    case 'db-migrate':
        (new AdminController())->systemManage();
        break;
    case 'db-migrate-run':
        header('Content-Type: application/json');
        (new AdminController())->dbMigrateRun();
        break;
    case 'system-status':
        header('Content-Type: application/json');
        (new AdminController())->systemStatus();
        break;
    case 'maintenance-toggle':
        header('Content-Type: application/json');
        (new AdminController())->maintenanceToggle();
        break;
    case 'migration-status':
        (new AdminController())->migrationStatus();
        break;
    case 'migration-run-file':
        (new AdminController())->migrationRunFile();
        break;

    // Device management
    case 'devices':
        (new DeviceController())->index();
        break;
    case 'device-create':
        header('Content-Type: application/json');
        (new DeviceController())->create();
        break;
    case 'device-update':
        header('Content-Type: application/json');
        (new DeviceController())->update();
        break;
    case 'device-delete':
        header('Content-Type: application/json');
        (new DeviceController())->delete();
        break;
    case 'device-regen':
        header('Content-Type: application/json');
        (new DeviceController())->regenerateToken();
        break;
    case 'device-save':
        header('Content-Type: application/json');
        (new MerchantController())->saveDevice();
        break;

    // Payment links (online payment)
    case 'payment-links/list':
    case 'payment-links/create':
    case 'payment-links/toggle':
    case 'payment-links/delete':
    case 'payment-links/email-form':
    case 'payment-links/send-email':
        header('Content-Type: application/json');
        $plSubPath = substr($page, strlen('payment-links/'));
        (new PaymentLinkController())->dispatch($plSubPath);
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

    // Agents
    case 'agents':
        $action = $_GET['action'] ?? '';
        if ($action === 'detail') {
            (new AgentController())->detail();
        } else {
            (new AgentController())->index();
        }
        break;
    case 'agent-save':
        header('Content-Type: application/json');
        (new AgentController())->save();
        break;
    case 'agent-toggle-status':
        header('Content-Type: application/json');
        (new AgentController())->toggleStatus();
        break;
    case 'agent-calc-commissions':
        header('Content-Type: application/json');
        (new AgentController())->calcMonthlyCommissions();
        break;
    case 'agent-record-terminal-reward':
        header('Content-Type: application/json');
        (new AgentController())->recordTerminalRewardHttp();
        break;
    case 'agent-mark-reward-paid':
        header('Content-Type: application/json');
        (new AgentController())->markRewardPaid();
        break;

    // Settlement management
    case 'settlement':
        $action = $_GET['action'] ?? '';
        if ($action === 'detail') {
            (new SettlementController())->detail();
        } else {
            (new SettlementController())->index();
        }
        break;
    case 'settlement-generate':
        header('Content-Type: application/json');
        (new SettlementController())->generate();
        break;
    case 'settlement-mark-paid':
        header('Content-Type: application/json');
        (new SettlementController())->markPaid();
        break;
    case 'settlement-resend-mail':
        header('Content-Type: application/json');
        (new SettlementController())->resendMail();
        break;
    case 'settlement-update-status':
        header('Content-Type: application/json');
        (new SettlementController())->updateStatus();
        break;
    case 'settlement-tts-rates':
        header('Content-Type: application/json');
        (new SettlementController())->getTtsRates();
        break;

    // APK distribution
    case 'apk-upload':
        header('Content-Type: application/json');
        (new SettingsController())->apkUpload();
        break;
    case 'apk-delete':
        header('Content-Type: application/json');
        (new SettingsController())->apkDelete();
        break;

    // SMTP settings
    case 'smtp-settings':
        (new SettingsController())->smtpSettings();
        break;
    case 'smtp-settings-save':
        header('Content-Type: application/json');
        (new SettingsController())->smtpSettingsSave();
        break;
    case 'smtp-test':
        header('Content-Type: application/json');
        (new SettingsController())->smtpTest();
        break;

    // ── Invoice management ────────────────────────────────────────────
    case 'invoices':
        (new InvoiceController())->index();
        break;

    case 'invoices-export':
        (new InvoiceController())->exportCsv();
        break;

    case 'invoices-detail':
        // AJAX: return one invoice as JSON
        header('Content-Type: application/json');
        $invId = (int)($_GET['id'] ?? 0);
        if (!$invId) { http_response_code(400); echo json_encode(['error'=>'id required']); break; }
        $db  = Database::getInstance();
        $st  = $db->prepare(
            "SELECT i.*, m.name AS merchant_name FROM merchant_invoices i
             JOIN merchants m ON m.id = i.merchant_id WHERE i.id = ?"
        );
        $st->execute([$invId]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) { http_response_code(404); echo json_encode(['error'=>'not found']); break; }
        echo json_encode($row);
        break;

    // ── Change requests ───────────────────────────────────────────────
    case 'change-requests-by-merchant':
        header('Content-Type: application/json');
        (new ChangeRequestController())->byMerchant();
        break;

    case 'change-requests':
        (new ChangeRequestController())->index();
        break;

    case 'change-request-approve':
        header('Content-Type: application/json');
        (new ChangeRequestController())->approve();
        break;

    case 'change-request-reject':
        header('Content-Type: application/json');
        (new ChangeRequestController())->reject();
        break;

    // ── Manual / help ─────────────────────────────────────────────────
    case 'manual':
        (new ManualController())->index();
        break;

    default:
        http_response_code(404);
        echo '<p>ページが見つかりません。</p>';
        break;
}
