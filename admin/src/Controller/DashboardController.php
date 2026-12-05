<?php
declare(strict_types=1);

class DashboardController
{
    public function index(): void
    {
        $db = Database::getInstance();

        // --- Crypto-first totals (confirmed payments, today / 7d / 30d) ---
        $periods = [
            'today'   => 'DATE(created_at) = CURDATE()',
            'week'    => 'created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
            'month'   => 'created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
            'alltime' => '1=1',
        ];

        // Supported currencies from settings
        $supported = $this->getSupportedCurrencies($db);

        // Build crypto breakdown per period
        $cryptoStats = [];
        foreach ($periods as $key => $where) {
            $rows = $db->query(
                "SELECT currency,
                        COUNT(*) AS count,
                        SUM(amount_crypto) AS total_crypto,
                        SUM(amount_jpy) AS total_jpy,
                        SUM(fee_jpy) AS total_fee
                 FROM payments
                 WHERE status='confirmed' AND {$where}
                 GROUP BY currency
                 ORDER BY total_jpy DESC"
            )->fetchAll();
            $cryptoStats[$key] = $rows;
        }

        // --- KPI summary (all confirmed) ---
        $kpi = $db->query(
            "SELECT
                (SELECT COUNT(*) FROM payments WHERE status='confirmed' AND DATE(created_at)=CURDATE()) AS payments_today,
                (SELECT COUNT(*) FROM payments WHERE status='pending') AS payments_pending,
                (SELECT SUM(amount_jpy) FROM payments WHERE status='confirmed' AND DATE(created_at)=CURDATE()) AS jpy_today,
                (SELECT COUNT(*) FROM merchants WHERE status='active') AS merchants_active,
                (SELECT COUNT(*) FROM merchants WHERE status='applied' OR status='reviewing') AS merchants_pending,
                (SELECT COUNT(*) FROM merchants) AS merchants_total,
                (SELECT COUNT(*) FROM devices WHERE status='active') AS devices_active,
                (SELECT COUNT(*) FROM payments WHERE status='pending' AND expires_at < NOW()) AS payments_expired,
                (SELECT COUNT(*) FROM merchant_change_requests WHERE status='pending') AS change_requests_pending,
                (SELECT COUNT(*) FROM merchant_invoices WHERE status='sent') AS invoices_sent
            "
        )->fetch();

        // --- Live exchange rates (3 sources averaged via shared RateService) ---
        $rates = RateService::fetchRates($supported);

        // --- Daily totals for sparkline (last 14 days) ---
        $daily = $db->query(
            "SELECT DATE(created_at) AS day,
                    COUNT(*) AS count,
                    COALESCE(SUM(amount_jpy),0) AS jpy
             FROM payments
             WHERE status='confirmed' AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
             GROUP BY DATE(created_at)
             ORDER BY day ASC"
        )->fetchAll();

        // --- Recent transactions ---
        $recent = $db->query(
            "SELECT p.*, m.name AS merchant_name
             FROM payments p
             LEFT JOIN merchants m ON m.id=p.merchant_id
             ORDER BY p.created_at DESC LIMIT 10"
        )->fetchAll();

        // --- Review queue ---
        $reviewQueue = $db->query(
            "SELECT * FROM merchants WHERE status IN ('applied','reviewing') ORDER BY created_at ASC LIMIT 5"
        )->fetchAll();

        ob_start();
        require BASE_DIR . '/src/View/dashboard.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = 'ダッシュボード';
        $activePage  = 'dashboard';
        $breadcrumbs = [['label'=>'ダッシュボード']];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function getSupportedCurrencies($db): array
    {
        $row = $db->query("SELECT value FROM settings WHERE `key`='supported_currencies'")->fetch();
        $str = $row['value'] ?? 'BTC,ETH,XRP'; // USDT removed per Japanese regulations
        return array_map('trim', explode(',', $str));
    }
}
