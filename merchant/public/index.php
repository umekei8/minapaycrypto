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

    default:
        http_response_code(404);
        require MERCHANT_BASE . '/src/View/404.php';
        break;
}
