<?php
declare(strict_types=1);

/**
 * Merchant Settlement Controller
 * Shows monthly settlement summaries and billing history for the merchant.
 * Settlement records are created by admin; merchants can only view them.
 */
class MerchantSettlementController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: settlement list ──────────────────────────────────────────
    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        // Filter params
        $year  = (int)($_GET['year']  ?? date('Y'));
        $month = (int)($_GET['month'] ?? 0); // 0 = all months in year

        // Available years (from payments)
        $stYears = $this->db->prepare(
            'SELECT DISTINCT YEAR(created_at) AS y
             FROM payments
             WHERE merchant_id = ?
             ORDER BY y DESC'
        );
        $stYears->execute([$merchantId]);
        $availableYears = $stYears->fetchAll(\PDO::FETCH_COLUMN);
        if (!$availableYears) {
            $availableYears = [(int)date('Y')];
        }

        // Monthly summary from payments table
        $whereMonth = $month > 0
            ? 'AND MONTH(p.created_at) = ' . $month
            : '';

        $stMonths = $this->db->prepare(
            "SELECT
               YEAR(p.created_at)                   AS y,
               MONTH(p.created_at)                  AS m,
               COUNT(*)                              AS payment_count,
               SUM(p.amount_jpy)                    AS gross_jpy,
               SUM(p.fee_jpy)                       AS fee_jpy,
               0                                     AS operator_fee_jpy,
               SUM(p.amount_jpy - p.fee_jpy)        AS net_jpy,
               GROUP_CONCAT(DISTINCT p.currency ORDER BY p.currency SEPARATOR ',') AS currencies
             FROM payments p
             WHERE p.merchant_id = ?
               AND p.status = 'completed'
               AND YEAR(p.created_at) = ?
               $whereMonth
             GROUP BY YEAR(p.created_at), MONTH(p.created_at)
             ORDER BY y DESC, m DESC"
        );
        $stMonths->execute([$merchantId, $year]);
        $monthlySummaries = $stMonths->fetchAll(\PDO::FETCH_ASSOC);

        // Per-currency breakdown for selected year/month
        $stCurrency = $this->db->prepare(
            "SELECT
               p.currency,
               COUNT(*)               AS count,
               SUM(p.amount_jpy)     AS gross_jpy,
               SUM(p.amount_crypto)  AS total_crypto,
               SUM(p.fee_jpy)        AS fee_jpy
             FROM payments p
             WHERE p.merchant_id = ?
               AND p.status = 'completed'
               AND YEAR(p.created_at) = ?
               $whereMonth
             GROUP BY p.currency
             ORDER BY gross_jpy DESC"
        );
        $stCurrency->execute([$merchantId, $year]);
        $currencyBreakdown = $stCurrency->fetchAll(\PDO::FETCH_ASSOC);

        // Settlement invoices issued by admin (formal billing records)
        $stSettl = $this->db->prepare(
            "SELECT si.*
             FROM settlement_invoices si
             WHERE si.merchant_id = ?
               AND LEFT(si.billing_period, 4) = ?
             ORDER BY si.billing_period DESC"
        );
        $stSettl->execute([$merchantId, (string)$year]);
        $settlements = $stSettl->fetchAll(\PDO::FETCH_ASSOC);

        // Year totals
        $stTotal = $this->db->prepare(
            "SELECT
               COUNT(*)                           AS total_payments,
               SUM(p.amount_jpy)                 AS total_gross,
               SUM(p.fee_jpy)                    AS total_fees,
               SUM(p.amount_jpy - p.fee_jpy)     AS total_net
             FROM payments p
             WHERE p.merchant_id = ?
               AND p.status = 'completed'
               AND YEAR(p.created_at) = ?"
        );
        $stTotal->execute([$merchantId, $year]);
        $yearTotal = $stTotal->fetch(\PDO::FETCH_ASSOC);

        $pageTitle  = '精算管理';
        $activePage = 'settlement';
        $breadcrumb = '<a href="/merchant/index.php?page=dashboard">ダッシュボード</a> &rsaquo; 精算管理';

        ob_start();
        require MERCHANT_BASE . '/src/View/settlement.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── AJAX: Export monthly CSV ───────────────────────────────────────
    public function exportCsv(): void
    {
        $merchantId = MerchantAuth::id();
        $year  = (int)($_GET['year']  ?? date('Y'));
        $month = (int)($_GET['month'] ?? 0);

        $whereMonth = $month > 0 ? 'AND MONTH(p.created_at) = ' . $month : '';

        $stmt = $this->db->prepare(
            "SELECT
               p.payment_code,
               p.currency,
               p.amount_jpy,
               p.amount_crypto,
               p.fee_jpy,
               (p.amount_jpy - p.fee_jpy) AS net_jpy,
               p.status,
               p.created_at,
               p.completed_at
             FROM payments p
             WHERE p.merchant_id = ?
               AND p.status = 'completed'
               AND YEAR(p.created_at) = ?
               $whereMonth
             ORDER BY p.created_at DESC"
        );
        $stmt->execute([$merchantId, $year]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $label = $month > 0
            ? sprintf('%04d-%02d', $year, $month)
            : (string)$year;

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="settlement_' . $label . '.csv"');
        header('Cache-Control: no-cache');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            '支払いコード', '通貨', '決済額(JPY)', '決済額(暗号資産)',
            '決済手数料(JPY)', '純入金額(JPY)', 'ステータス', '作成日時', '完了日時',
        ]);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['payment_code'],
                $r['currency'],
                $r['amount_jpy'],
                $r['amount_crypto'],
                $r['fee_jpy'],
                $r['net_jpy'],
                $r['status'],
                $r['created_at'],
                $r['completed_at'] ?? '',
            ]);
        }
        fclose($out);
    }
}
