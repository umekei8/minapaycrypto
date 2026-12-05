<?php
declare(strict_types=1);

/**
 * ManualController — renders the admin manual / help page.
 *
 * Route: ?page=manual[&s=<section>]
 */
class ManualController
{
    public function index(): void
    {
        $validSections = [
            'overview', 'merchants', 'payments', 'agents',
            'devices', 'wallets', 'rates', 'settlement', 'system', 'faq',
        ];

        $section = $_GET['s'] ?? 'overview';
        if (!in_array($section, $validSections, true)) {
            $section = 'overview';
        }

        $pageTitle = 'マニュアル';
        $activePage = 'manual';

        ob_start();
        require __DIR__ . '/../View/manual.php';
        $content = ob_get_clean();

        require __DIR__ . '/../View/layout.php';
    }
}
