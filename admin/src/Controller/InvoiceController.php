<?php
declare(strict_types=1);

/**
 * Admin Invoice Controller
 * View and manage merchant invoices created via the merchant portal.
 */
class InvoiceController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: Invoice list ────────────────────────────────────────────
    public function index(): void
    {
        $status   = $_GET['status'] ?? '';
        $search   = trim($_GET['q'] ?? '');
        $merchant = trim($_GET['merchant'] ?? '');
        $dateFrom = $_GET['from'] ?? '';
        $dateTo   = $_GET['to']   ?? '';

        $allowed = ['draft','sent','paid','expired','cancelled'];

        $where  = ['1=1'];
        $params = [];

        if ($status && in_array($status, $allowed, true)) {
            $where[]  = 'i.status = ?';
            $params[] = $status;
        }
        if ($search) {
            $like     = '%' . $search . '%';
            $where[]  = '(i.invoice_no LIKE ? OR i.customer_name LIKE ? OR i.customer_email LIKE ?)';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if ($merchant) {
            $where[]  = '(m.name LIKE ? OR m.merchant_code LIKE ?)';
            $like     = '%' . $merchant . '%';
            $params[] = $like; $params[] = $like;
        }
        if ($dateFrom) { $where[] = 'DATE(i.created_at) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $where[] = 'DATE(i.created_at) <= ?'; $params[] = $dateTo; }

        $whereStr = implode(' AND ', $where);

        $stCount = $this->db->prepare(
            "SELECT COUNT(*) FROM merchant_invoices i
             JOIN merchants m ON m.id = i.merchant_id
             WHERE $whereStr"
        );
        $stCount->execute($params);
        $total = (int)$stCount->fetchColumn();

        $page   = max(1, (int)($_GET['p'] ?? 1));
        $limit  = 25;
        $offset = ($page - 1) * $limit;
        $totalPages = max(1, (int)ceil($total / $limit));

        $stList = $this->db->prepare(
            "SELECT i.*,
                    m.name         AS merchant_name,
                    m.merchant_code
             FROM merchant_invoices i
             JOIN merchants m ON m.id = i.merchant_id
             WHERE $whereStr
             ORDER BY i.created_at DESC
             LIMIT $limit OFFSET $offset"
        );
        $stList->execute($params);
        $invoices = $stList->fetchAll(\PDO::FETCH_ASSOC);

        // Status counts for tab badges
        $stStats = $this->db->query(
            "SELECT status, COUNT(*) AS cnt FROM merchant_invoices GROUP BY status"
        );
        $counts = ['all' => 0];
        foreach ($stStats->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $counts[$r['status']] = (int)$r['cnt'];
            $counts['all'] += (int)$r['cnt'];
        }

        $pageTitle  = '請求書管理';
        $activePage = 'invoices';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '請求書管理'],
        ];

        ob_start();
        require BASE_DIR . '/src/View/invoices.php';
        $pageBody = ob_get_clean();
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── AJAX: Export CSV ───────────────────────────────────────────────
    public function exportCsv(): void
    {
        $status   = $_GET['status'] ?? '';
        $dateFrom = $_GET['from']   ?? '';
        $dateTo   = $_GET['to']     ?? '';

        $where  = ['1=1'];
        $params = [];

        $allowed = ['draft','sent','paid','expired','cancelled'];
        if ($status && in_array($status, $allowed, true)) {
            $where[] = 'i.status = ?'; $params[] = $status;
        }
        if ($dateFrom) { $where[] = 'DATE(i.created_at) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $where[] = 'DATE(i.created_at) <= ?'; $params[] = $dateTo; }

        $stList = $this->db->prepare(
            "SELECT i.invoice_no, m.name AS merchant_name, m.merchant_code,
                    i.customer_name, i.customer_email, i.amount_jpy, i.currency,
                    i.status, i.due_date, i.email_sent_at, i.paid_at, i.created_at
             FROM merchant_invoices i
             JOIN merchants m ON m.id = i.merchant_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY i.created_at DESC
             LIMIT 5000"
        );
        $stList->execute($params);
        $rows = $stList->fetchAll(\PDO::FETCH_ASSOC);

        $filename = 'invoices_' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

        $out = fopen('php://output', 'w');
        fputcsv($out, ['請求書番号','加盟店名','加盟店コード','顧客名','顧客メール',
                        '金額(JPY)','通貨','ステータス','支払期限','メール送信日時','入金日時','作成日時']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['invoice_no'], $r['merchant_name'], $r['merchant_code'],
                $r['customer_name'], $r['customer_email'],
                $r['amount_jpy'], $r['currency'] ?? '未選択',
                $r['status'], $r['due_date'] ?? '',
                $r['email_sent_at'] ?? '', $r['paid_at'] ?? '',
                $r['created_at'],
            ]);
        }
        fclose($out);
    }
}
