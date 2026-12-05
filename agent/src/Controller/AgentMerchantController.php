<?php
declare(strict_types=1);

class AgentMerchantController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── GET /agent/index.php?page=merchants ──────────────────────────────────
    public function index(): void
    {
        $agentId = AgentAuth::id();
        $search  = trim($_GET['q'] ?? '');
        $status  = $_GET['status'] ?? '';
        $page    = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $where  = ['m.agent_id = :agent_id'];
        $params = ['agent_id' => $agentId];

        if ($search !== '') {
            $where[]          = '(m.name LIKE :q OR m.code LIKE :q OR m.email LIKE :q OR m.store_name LIKE :q)';
            $params['q']      = '%' . $search . '%';
        }
        if ($status !== '') {
            $where[]          = 'm.status = :status';
            $params['status'] = $status;
        }

        $whereClause = implode(' AND ', $where);

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM merchants m WHERE {$whereClause}"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT m.id, m.code, m.name, m.store_name, m.email, m.status,
                    m.fee_percent, m.created_at,
                    COUNT(DISTINCT d.id) AS device_count,
                    COUNT(DISTINCT p.id) AS payment_count
             FROM merchants m
             LEFT JOIN devices d ON d.merchant_id = m.id AND d.status = 'active'
             LEFT JOIN payments p ON p.merchant_id = m.id
               AND p.status = 'confirmed'
               AND YEAR(p.created_at) = YEAR(CURDATE())
               AND MONTH(p.created_at) = MONTH(CURDATE())
             WHERE {$whereClause}
             GROUP BY m.id
             ORDER BY m.created_at DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);
        $merchants = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $totalPages = (int)ceil($total / $perPage);

        ob_start();
        require AGENT_BASE . '/src/View/merchants.php';
        $pageBody   = ob_get_clean();
        $pageTitle  = '配下加盟店一覧';
        $activePage = 'merchants';
        require AGENT_BASE . '/src/View/layout.php';
    }
}
