<?php
declare(strict_types=1);

class MerchantDashboardController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        // ── Sales summary (current month) ───────────────────────────────────
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS payment_count,
                COALESCE(SUM(amount_jpy), 0) AS total_jpy,
                COALESCE(SUM(amount_jpy - fee_jpy), 0) AS merchant_total_jpy
            FROM payments
            WHERE merchant_id = ?
              AND status = 'confirmed'
              AND YEAR(created_at)  = YEAR(CURDATE())
              AND MONTH(created_at) = MONTH(CURDATE())
        ");
        $stmt->execute([$merchantId]);
        $monthStats = $stmt->fetch(\PDO::FETCH_ASSOC);

        // ── Last 30 days ────────────────────────────────────────────────────
        $stmt = $this->db->prepare("
            SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_jpy), 0) AS total
            FROM payments
            WHERE merchant_id = ? AND status = 'confirmed'
              AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $stmt->execute([$merchantId]);
        $last30 = $stmt->fetch(\PDO::FETCH_ASSOC);

        // ── Pending payments ─────────────────────────────────────────────────
        $stmt = $this->db->prepare("
            SELECT COUNT(*) AS cnt FROM payments
            WHERE merchant_id = ? AND status = 'pending'
        ");
        $stmt->execute([$merchantId]);
        $pending = $stmt->fetchColumn();

        // ── Recent 10 payments ───────────────────────────────────────────────
        $stmt = $this->db->prepare("
            SELECT id, amount_jpy, currency, status, tx_hash, created_at
            FROM payments
            WHERE merchant_id = ?
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$merchantId]);
        $recentPayments = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // ── Daily totals for chart (last 14 days) ────────────────────────────
        $stmt = $this->db->prepare("
            SELECT DATE(created_at) AS day, COUNT(*) AS cnt, COALESCE(SUM(amount_jpy), 0) AS total
            FROM payments
            WHERE merchant_id = ? AND status = 'confirmed'
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
            GROUP BY DATE(created_at)
            ORDER BY day
        ");
        $stmt->execute([$merchantId]);
        $dailyData = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // ── Wallet status ────────────────────────────────────────────────────
        $stmt = $this->db->prepare("
            SELECT currency, address AS wallet_address FROM wallets
            WHERE merchant_id = ? AND status = 'active' ORDER BY currency
        ");
        $stmt->execute([$merchantId]);
        $wallets = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $pageTitle  = 'ダッシュボード';
        $activePage = 'dashboard';

        ob_start();
        require MERCHANT_BASE . '/src/View/dashboard.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }
}
