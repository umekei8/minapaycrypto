<?php
declare(strict_types=1);

define('AGENT_BASE', dirname(__DIR__));

date_default_timezone_set('Asia/Tokyo');

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.name', 'agent_session');

// Share the same DB config as admin
$dbConfig = AGENT_BASE . '/../admin/config/database.php';
if (file_exists($dbConfig)) {
    require_once $dbConfig;
}

// Autoloader
spl_autoload_register(function (string $class): void {
    $relative = str_replace('\\', '/', $class) . '.php';

    // Agent src root
    $file = AGENT_BASE . '/src/' . $relative;
    if (file_exists($file)) { require_once $file; return; }

    // Agent src subdirectories
    foreach (['Helper', 'Controller'] as $sub) {
        $file = AGENT_BASE . '/src/' . $sub . '/' . $relative;
        if (file_exists($file)) { require_once $file; return; }
    }

    // Admin src root (Database.php, Auth.php shared classes)
    $file = AGENT_BASE . '/../admin/src/' . $relative;
    if (file_exists($file)) { require_once $file; return; }

    // Admin src subdirectories (shared helpers, models, services)
    foreach (['Helper', 'Model', 'Service'] as $sub) {
        $file = AGENT_BASE . '/../admin/src/' . $sub . '/' . $relative;
        if (file_exists($file)) { require_once $file; return; }
    }
});
