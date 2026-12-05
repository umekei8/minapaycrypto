<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/app.php';

MerchantAuth::start();

$page = $_GET['page'] ?? 'dashboard';

// Public routes
if ($page === 'login') {
    $c = new MerchantAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->loginPost();
    } else {
        $c->loginPage();
    }
    exit;
}

if ($page === 'logout') {
    (new MerchantAuthController())->logout();
    exit;
}

if ($page === 'forgot-password') {
    $c = new MerchantAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->forgotPost();
    } else {
        $c->forgotPage();
    }
    exit;
}

if ($page === 'reset-password') {
    $c = new MerchantAuthController();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c->resetPost();
    } else {
        $c->resetPage();
    }
    exit;
}

// Protected routes
MerchantAuth::require();

switch ($page) {
    case 'dashboard':
        (new MerchantDashboardController())->index();
        break;

    case 'payments':
        (new MerchantPaymentController())->index();
        break;

    case 'payment-detail':
        (new MerchantPaymentController())->detail();
        break;

    case 'wallets':
        (new MerchantWalletController())->index();
        break;

    case 'wallet-save':
        header('Content-Type: application/json');
        (new MerchantWalletController())->save();
        break;

    case 'profile':
        (new MerchantProfileController())->index();
        break;

    case 'profile-save':
        header('Content-Type: application/json');
        (new MerchantProfileController())->save();
        break;

    case 'profile-pw':
        header('Content-Type: application/json');
        (new MerchantProfileController())->changePassword();
        break;

    case 'payment-links':
        (new MerchantPaymentLinkController())->index();
        break;

    case 'payment-link-create':
        header('Content-Type: application/json');
        (new MerchantPaymentLinkController())->create();
        break;

    case 'payment-link-toggle':
        header('Content-Type: application/json');
        (new MerchantPaymentLinkController())->toggle();
        break;

    case 'payment-link-delete':
        header('Content-Type: application/json');
        (new MerchantPaymentLinkController())->delete();
        break;

    // ── Settings ──────────────────────────────────────────────────────
    case 'settings':
        (new MerchantSettingsController())->index();
        break;

    case 'settings-mode':
        (new MerchantSettingsController())->savePaymentMode();
        break;

    case 'settings-change-request':
        (new MerchantSettingsController())->requestChange();
        break;

    // ── Invoices ──────────────────────────────────────────────────────
    case 'invoices':
        (new MerchantInvoiceController())->index();
        break;

    case 'invoice-create':
        (new MerchantInvoiceController())->create();
        break;

    case 'invoice-send':
        (new MerchantInvoiceController())->sendEmail();
        break;

    case 'invoice-cancel':
        (new MerchantInvoiceController())->cancel();
        break;

    case 'invoice-export':
        (new MerchantInvoiceController())->exportCsv();
        break;

    // ── Embed (HTML tag payment) ───────────────────────────────────────
    case 'embed':
        (new MerchantEmbedController())->index();
        break;

    case 'embed-create':
        (new MerchantEmbedController())->create();
        break;

    case 'embed-toggle':
        (new MerchantEmbedController())->toggle();
        break;

    case 'embed-delete':
        (new MerchantEmbedController())->delete();
        break;

    // ── Settlement ────────────────────────────────────────────────────
    case 'settlement':
        (new MerchantSettlementController())->index();
        break;

    case 'settlement-export':
        (new MerchantSettlementController())->exportCsv();
        break;

    // ── Devices ───────────────────────────────────────────────────────
    case 'devices':
        (new MerchantDeviceController())->index();
        break;

    case 'device-update':
        (new MerchantDeviceController())->update();
        break;

    case 'device-regen':
        (new MerchantDeviceController())->regenerateToken();
        break;

    default:
        http_response_code(404);
        require MERCHANT_BASE . '/src/View/404.php';
        break;
}
