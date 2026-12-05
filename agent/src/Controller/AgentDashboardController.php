<?php
declare(strict_types=1);

class AgentDashboardController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $agentId = AgentAuth::id();

        // ── Merchants under this agent (direct) ──────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM merchants WHERE agent_id = ?'
        );
        $stmt->execute([$agentId]);
        $merchantCount = (int)$stmt->fetchColumn();

        // ── Active devices across all merchants ──────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM devices d
             JOIN merchants m ON d.merchant_id = m.id
             WHERE m.agent_id = ? AND d.status = "active"'
        );
        $stmt->execute([$agentId]);
        $activeDevices = (int)$stmt->fetchColumn();

        // ── This month's payment volume ───────────────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(p.amount_jpy), 0) AS total_jpy
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE m.agent_id = ? AND p.status = "confirmed"
               AND YEAR(p.created_at) = YEAR(CURDATE())
               AND MONTH(p.created_at) = MONTH(CURDATE())'
        );
        $stmt->execute([$agentId]);
        $monthStats = $stmt->fetch(\PDO::FETCH_ASSOC);

        // ── Last 30 days volume ──────────────────────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(p.amount_jpy), 0) AS total_jpy
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE m.agent_id = ? AND p.status = "confirmed"
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'
        );
        $stmt->execute([$agentId]);
        $last30 = $stmt->fetch(\PDO::FETCH_ASSOC);

        // ── Daily trend for chart (last 14 days) ─────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT DATE(p.created_at) AS day,
                    COUNT(*) AS cnt,
                    COALESCE(SUM(p.amount_jpy), 0) AS total_jpy
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE m.agent_id = ? AND p.status = "confirmed"
               AND p.created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
             GROUP BY DATE(p.created_at)
             ORDER BY day'
        );
        $stmt->execute([$agentId]);
        $dailyData = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // ── Top 5 merchants by volume (this month) ───────────────────────────
        $stmt = $this->db->prepare(
            'SELECT m.id, m.code, m.name, m.store_name,
                    COUNT(p.id) AS tx_count,
                    COALESCE(SUM(p.amount_jpy), 0) AS total_jpy
             FROM merchants m
             LEFT JOIN payments p ON p.merchant_id = m.id
               AND p.status = "confirmed"
               AND YEAR(p.created_at) = YEAR(CURDATE())
               AND MONTH(p.created_at) = MONTH(CURDATE())
             WHERE m.agent_id = ?
             GROUP BY m.id
             ORDER BY total_jpy DESC
             LIMIT 5'
        );
        $stmt->execute([$agentId]);
        $topMerchants = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // ── Recent payments ───────────────────────────────────────────────────
        $stmt = $this->db->prepare(
            'SELECT p.id, p.amount_jpy, p.currency, p.status, p.created_at,
                    m.name AS merchant_name, m.code AS merchant_code
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE m.agent_id = ?
             ORDER BY p.created_at DESC
             LIMIT 10'
        );
        $stmt->execute([$agentId]);
        $recentPayments = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        ob_start();
        require AGENT_BASE . '/src/View/dashboard.php';
        $pageBody  = ob_get_clean();
        $pageTitle = 'ダッシュボード';
        $activePage = 'dashboard';
        require AGENT_BASE . '/src/View/layout.php';
    }
}
