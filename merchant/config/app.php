<?php
declare(strict_types=1);

define('MERCHANT_BASE', dirname(__DIR__));

date_default_timezone_set('Asia/Tokyo');

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.name', 'merchant_session');

// Share the same DB config as admin
$dbConfig = MERCHANT_BASE . '/../admin/config/database.php';
if (file_exists($dbConfig)) {
    require_once $dbConfig;
}

// Autoloader
spl_autoload_register(function (string $class): void {
    $relative = str_replace('\\', '/', $class) . '.php';

    // Merchant src root (bare class files)
    $file = MERCHANT_BASE . '/src/' . $relative;
    if (file_exists($file)) { require_once $file; return; }

    // Merchant src subdirectories
    foreach (['Helper', 'Controller'] as $sub) {
        $file = MERCHANT_BASE . '/src/' . $sub . '/' . $relative;
        if (file_exists($file)) { require_once $file; return; }
    }

    // Admin src root (Database.php, Auth.php shared classes)
    $file = MERCHANT_BASE . '/../admin/src/' . $relative;
    if (file_exists($file)) { require_once $file; return; }

    // Admin src subdirectories (shared helpers, models, services)
    foreach (['Helper', 'Model', 'Service'] as $sub) {
        $file = MERCHANT_BASE . '/../admin/src/' . $sub . '/' . $relative;
        if (file_exists($file)) { require_once $file; return; }
    }
});
