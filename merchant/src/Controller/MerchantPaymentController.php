<?php
declare(strict_types=1);

class MerchantPaymentController
{
    private \PDO $db;
    private const PER_PAGE = 20;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $merchantId = MerchantAuth::id();
        $page       = max(1, (int)($_GET['p'] ?? 1));
        $status     = $_GET['status'] ?? '';
        $currency   = $_GET['currency'] ?? '';
        $dateFrom   = $_GET['date_from'] ?? '';
        $dateTo     = $_GET['date_to'] ?? '';

        $where  = ['merchant_id = ?'];
        $params = [$merchantId];

        if ($status)   { $where[] = 'status = ?';    $params[] = $status; }
        if ($currency) { $where[] = 'currency = ?';  $params[] = $currency; }
        if ($dateFrom) { $where[] = 'DATE(created_at) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $where[] = 'DATE(created_at) <= ?'; $params[] = $dateTo; }

        $sql = 'SELECT COUNT(*) FROM payments WHERE ' . implode(' AND ', $where);
        $total = (int)$this->db->prepare($sql)->execute($params) ? 0 : 0;
        $stmt  = $this->db->prepare($sql);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $offset  = ($page - 1) * self::PER_PAGE;
        $sql2    = 'SELECT * FROM payments WHERE ' . implode(' AND ', $where)
                 . ' ORDER BY created_at DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset;
        $stmt2   = $this->db->prepare($sql2);
        $stmt2->execute($params);
        $payments = $stmt2->fetchAll(\PDO::FETCH_ASSOC);

        $totalPages = max(1, (int)ceil($total / self::PER_PAGE));

        $pageTitle  = '決済履歴';
        $activePage = 'payments';

        ob_start();
        require MERCHANT_BASE . '/src/View/payments.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    public function detail(): void
    {
        $merchantId = MerchantAuth::id();
        $id         = (int)($_GET['id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT * FROM payments WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $merchantId]);
        $payment = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$payment) {
            http_response_code(404);
            echo 'Not found';
            exit;
        }

        $pageTitle  = '決済詳細';
        $activePage = 'payments';
        $breadcrumb = '<a href="/merchant/index.php?page=payments">決済履歴</a> › 詳細';

        ob_start();
        require MERCHANT_BASE . '/src/View/payment_detail.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }
}
