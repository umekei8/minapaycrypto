<?php
declare(strict_types=1);

class AgentPaymentController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── GET /agent/index.php?page=payments ───────────────────────────────────
    public function index(): void
    {
        $agentId   = AgentAuth::id();
        $search    = trim($_GET['q'] ?? '');
        $status    = $_GET['status'] ?? '';
        $currency  = $_GET['currency'] ?? '';
        $dateFrom  = $_GET['date_from'] ?? date('Y-m-01');
        $dateTo    = $_GET['date_to'] ?? date('Y-m-d');
        $page      = max(1, (int)($_GET['p'] ?? 1));
        $perPage   = 25;
        $offset    = ($page - 1) * $perPage;

        $where  = ['m.agent_id = :agent_id'];
        $params = ['agent_id' => $agentId];

        if ($search !== '') {
            $where[]        = '(p.payment_code LIKE :q OR m.name LIKE :q OR m.code LIKE :q)';
            $params['q']    = '%' . $search . '%';
        }
        if ($status !== '') {
            $where[]           = 'p.status = :status';
            $params['status']  = $status;
        }
        if ($currency !== '') {
            $where[]             = 'p.currency = :currency';
            $params['currency']  = $currency;
        }
        if ($dateFrom) {
            $where[]               = 'DATE(p.created_at) >= :date_from';
            $params['date_from']   = $dateFrom;
        }
        if ($dateTo) {
            $where[]             = 'DATE(p.created_at) <= :date_to';
            $params['date_to']   = $dateTo;
        }

        $whereClause = implode(' AND ', $where);

        // CSV export
        if (isset($_GET['csv'])) {
            $this->exportCsv($whereClause, $params);
            return;
        }

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE {$whereClause}"
        );
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT p.id, p.payment_code, p.amount_jpy, p.amount_crypto, p.fee_jpy,
                    p.currency, p.status, p.tx_hash, p.created_at,
                    m.name AS merchant_name, m.code AS merchant_code
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE {$whereClause}
             ORDER BY p.created_at DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);
        $payments = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $totalPages = (int)ceil($total / $perPage);

        // Summary for the filtered period
        $sumStmt = $this->db->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(p.amount_jpy), 0) AS total_jpy
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE {$whereClause} AND p.status = 'confirmed'"
        );
        $sumStmt->execute($params);
        $summary = $sumStmt->fetch(\PDO::FETCH_ASSOC);

        ob_start();
        require AGENT_BASE . '/src/View/payments.php';
        $pageBody   = ob_get_clean();
        $pageTitle  = '決済履歴';
        $activePage = 'payments';
        require AGENT_BASE . '/src/View/layout.php';
    }

    private function exportCsv(string $whereClause, array $params): void
    {
        $stmt = $this->db->prepare(
            "SELECT p.created_at, p.payment_code,
                    m.code AS merchant_code, m.name AS merchant_name,
                    p.currency, p.amount_crypto, p.amount_jpy, p.fee_jpy, p.status, p.tx_hash
             FROM payments p
             JOIN merchants m ON p.merchant_id = m.id
             WHERE {$whereClause}
             ORDER BY p.created_at DESC"
        );
        $stmt->execute($params);

        $filename = 'payments_' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");  // BOM for Excel
        fputcsv($out, ['日時', '決済コード', '加盟店コード', '加盟店名', '通貨', '暗号通貨額', 'JPY換算', '手数料(JPY)', 'ステータス', 'TXハッシュ']);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [
                $r['created_at'],
                $r['payment_code'],
                $r['merchant_code'] ?? '',
                $r['merchant_name'] ?? '',
                $r['currency'],
                $r['amount_crypto'],
                $r['amount_jpy'],
                $r['fee_jpy'],
                $r['status'],
                $r['tx_hash'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }
}
