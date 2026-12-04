<?php
declare(strict_types=1);

/**
 * SettlementController — 精算管理
 *
 * Design: Non-custodial — crypto goes directly to merchant wallets.
 * MinaPay bills the fee AFTER the fact, in JPY, using TTS rate average.
 *
 * Flow:
 *   1. Cron / manual: generateInvoices($yearMonth) collects confirmed payments
 *      grouped by merchant, calculates fee in JPY using avg TTS rate, inserts
 *      settlement_invoices rows.
 *   2. Admin views invoice list, can send email notification.
 *   3. Admin marks invoice as paid (消し込み) with payment reference.
 *
 * TTS rate sources (3-way average):
 *   - CoinGecko (already used in app)
 *   - Bitbank public ticker
 *   - bitFlyer public ticker
 */
class SettlementController
{
    private \PDO $db;

    // Fee percentage key in settings
    private const FEE_KEY = 'default_fee_percent';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Index (list) ──────────────────────────────────────────────────────
    public function index(): void
    {
        Auth::require();

        $status     = $_GET['status']     ?? '';
        $q          = trim($_GET['q']     ?? '');
        $ym         = $_GET['ym']         ?? '';
        $dateFrom   = $_GET['date_from']  ?? '';
        $dateTo     = $_GET['date_to']    ?? '';
        $amountMin  = (($_GET['amount_min'] ?? '') !== '') ? (int)$_GET['amount_min'] : null;
        $amountMax  = (($_GET['amount_max'] ?? '') !== '') ? (int)$_GET['amount_max'] : null;
        $merchantId = (int)($_GET['merchant_id'] ?? 0);
        $page       = max(1, (int)($_GET['p'] ?? 1));
        $limit      = 25;
        $offset     = ($page - 1) * $limit;

        $where  = ['1=1'];
        $params = [];

        if ($status !== '') {
            $where[]  = 'si.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[]  = '(m.name LIKE ? OR si.invoice_no LIKE ? OR m.code LIKE ?)';
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
        }
        if ($ym !== '') {
            $where[]  = 'si.billing_period = ?';
            $params[] = $ym;
        }
        if ($dateFrom !== '') {
            $where[]  = 'DATE(si.created_at) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'DATE(si.created_at) <= ?';
            $params[] = $dateTo;
        }
        if ($amountMin !== null) {
            $where[]  = 'si.invoice_amount_jpy >= ?';
            $params[] = $amountMin;
        }
        if ($amountMax !== null) {
            $where[]  = 'si.invoice_amount_jpy <= ?';
            $params[] = $amountMax;
        }
        if ($merchantId) {
            $where[]  = 'si.merchant_id = ?';
            $params[] = $merchantId;
        }

        $whereStr = implode(' AND ', $where);

        $total = $this->db->prepare(
            "SELECT COUNT(*) FROM settlement_invoices si
             JOIN merchants m ON m.id = si.merchant_id
             WHERE {$whereStr}"
        );
        $total->execute($params);
        $totalCount = (int)$total->fetchColumn();

        $csvMode  = isset($_GET['csv']);
        $limitSql = $csvMode ? '' : "LIMIT {$limit} OFFSET {$offset}";

        $st = $this->db->prepare(
            "SELECT si.*, m.name AS merchant_name, m.email AS merchant_email, m.code AS merchant_code
             FROM settlement_invoices si
             JOIN merchants m ON m.id = si.merchant_id
             WHERE {$whereStr}
             ORDER BY si.created_at DESC
             {$limitSql}"
        );
        $st->execute($params);
        $invoices = $st->fetchAll();

        if ($csvMode) {
            $this->exportCsv($invoices);
            return;
        }

        // Merchant list for filter dropdown
        $merchantList = $this->db->query(
            "SELECT id, name, code FROM merchants WHERE status='active' ORDER BY name"
        )->fetchAll();

        $totalPages = max(1, (int)ceil($totalCount / $limit));

        // Summary stats
        $stats = $this->db->query(
            "SELECT
               COUNT(*) AS total,
               SUM(invoice_amount_jpy) AS total_amount,
               SUM(CASE WHEN status='paid'    THEN invoice_amount_jpy ELSE 0 END) AS paid_amount,
               SUM(CASE WHEN status='unpaid'  THEN invoice_amount_jpy ELSE 0 END) AS unpaid_amount,
               SUM(CASE WHEN status='overdue' THEN invoice_amount_jpy ELSE 0 END) AS overdue_amount
             FROM settlement_invoices"
        )->fetch();

        ob_start();
        require BASE_DIR . '/src/View/settlement.php';
        $pageBody    = ob_get_clean();
        $pageTitle   = '精算管理';
        $activePage  = 'settlement';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '精算管理'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Invoice detail ────────────────────────────────────────────────────
    public function detail(): void
    {
        Auth::require();
        $id      = (int)($_GET['id'] ?? 0);
        $invoice = $this->findInvoiceOrAbort($id);

        $st = $this->db->prepare("SELECT * FROM merchants WHERE id=?");
        $st->execute([$invoice['merchant_id']]);
        $merchant = $st->fetch();

        // Payments included in this invoice period
        $stP = $this->db->prepare(
            "SELECT p.*, p.amount_crypto, p.currency, p.amount_jpy, p.fee_jpy
             FROM payments p
             WHERE p.merchant_id = ?
               AND DATE_FORMAT(p.created_at,'%Y-%m') = ?
               AND p.status = 'confirmed'
             ORDER BY p.created_at DESC"
        );
        $stP->execute([$invoice['merchant_id'], $invoice['billing_period']]);
        $payments = $stP->fetchAll();

        // Payment receipts (reconciliation history)
        $stR = $this->db->prepare(
            "SELECT * FROM settlement_receipts WHERE invoice_id=? ORDER BY received_at DESC"
        );
        $stR->execute([$id]);
        $receipts = $stR->fetchAll();

        // Decode stored TTS rates from JSON column for display
        $ttsRates = [];
        if (!empty($invoice['tts_rate_json'])) {
            $ttsRates = json_decode($invoice['tts_rate_json'], true) ?: [];
        }

        ob_start();
        require BASE_DIR . '/src/View/settlement_detail.php';
        $pageBody    = ob_get_clean();
        $pageTitle   = '請求書詳細';
        $activePage  = 'settlement';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '精算管理',      'url' => 'index.php?page=settlement'],
            ['label' => $invoice['invoice_no']],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Generate invoices (monthly batch or manual) ───────────────────────
    public function generate(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit('CSRF error');
        }

        $ym = trim($_POST['year_month'] ?? date('Y-m', strtotime('-1 month')));
        if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
            echo json_encode(['success' => false, 'message' => '年月の形式が正しくありません (YYYY-MM)。']);
            return;
        }

        // Get average TTS rate for the period
        $rates = $this->fetchTtsRates();

        // Group confirmed payments by merchant for the billing month
        $st = $this->db->prepare(
            "SELECT
               p.merchant_id,
               m.name AS merchant_name,
               m.email AS merchant_email,
               SUM(p.amount_jpy) AS total_jpy,
               COUNT(*) AS tx_count
             FROM payments p
             JOIN merchants m ON m.id = p.merchant_id
             WHERE p.status = 'confirmed'
               AND DATE_FORMAT(p.created_at,'%Y-%m') = ?
             GROUP BY p.merchant_id"
        );
        $st->execute([$ym]);
        $rows = $st->fetchAll();

        if (empty($rows)) {
            echo json_encode(['success' => false, 'message' => "{$ym} の確定済み決済がありません。"]);
            return;
        }

        $feePercent = (float)($this->getSetting(self::FEE_KEY) ?? 5.0);
        $created    = 0;
        $skipped    = 0;

        foreach ($rows as $r) {
            // Skip if already invoiced for this period
            $dup = $this->db->prepare(
                "SELECT id FROM settlement_invoices WHERE merchant_id=? AND billing_period=?"
            );
            $dup->execute([$r['merchant_id'], $ym]);
            if ($dup->fetch()) {
                $skipped++;
                continue;
            }

            $feeJpy    = (int)round($r['total_jpy'] * $feePercent / 100);
            $invoiceNo = $this->generateInvoiceNo($ym);
            $dueDate   = date('Y-m-d', strtotime("+30 days"));

            $this->db->prepare(
                "INSERT INTO settlement_invoices
                   (invoice_no, merchant_id, billing_period, total_sales_jpy, fee_percent,
                    invoice_amount_jpy, tx_count, tts_rate_json, due_date, status)
                 VALUES (?,?,?,?,?,?,?,?,?,'unpaid')"
            )->execute([
                $invoiceNo,
                $r['merchant_id'],
                $ym,
                $r['total_jpy'],
                $feePercent,
                $feeJpy,
                $r['tx_count'],
                json_encode($rates),
                $dueDate,
            ]);

            $invoiceId = (int)$this->db->lastInsertId();
            $created++;

            // Auto-send email notification if merchant has email
            if ($r['merchant_email']) {
                try {
                    $invoiceRow = $this->findInvoiceOrAbort($invoiceId);
                    MailService::sendInvoice($invoiceRow, [
                        'name'  => $r['merchant_name'],
                        'email' => $r['merchant_email'],
                    ]);
                    $this->db->prepare(
                        "UPDATE settlement_invoices SET notified_at=NOW() WHERE id=?"
                    )->execute([$invoiceId]);
                } catch (\Throwable $e) {
                    // Mail failure is non-fatal; log but continue
                    error_log("Invoice mail failed for merchant {$r['merchant_id']}: " . $e->getMessage());
                }
            }
        }

        echo json_encode([
            'success' => true,
            'message' => "{$ym} の請求書を {$created} 件生成しました。（スキップ: {$skipped} 件）",
            'tts_rates' => $rates,
        ]);
    }

    // ── Resend invoice email ──────────────────────────────────────────────
    public function resendMail(): void
    {
        Auth::require();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit;
        }

        $id      = (int)($_POST['id'] ?? 0);
        $invoice = $this->findInvoiceOrAbort($id);

        $st = $this->db->prepare("SELECT * FROM merchants WHERE id=?");
        $st->execute([$invoice['merchant_id']]);
        $merchant = $st->fetch();

        if (!$merchant || !$merchant['email']) {
            echo json_encode(['success' => false, 'message' => '加盟店のメールアドレスが未設定です。']);
            return;
        }

        try {
            MailService::sendInvoice($invoice, $merchant);
            $this->db->prepare(
                "UPDATE settlement_invoices SET notified_at=NOW() WHERE id=?"
            )->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'メールを送信しました。']);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'メール送信エラー: ' . $e->getMessage()]);
        }
    }

    // ── Mark paid / record receipt ────────────────────────────────────────
    public function markPaid(): void
    {
        Auth::require();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit;
        }

        $id          = (int)($_POST['id'] ?? 0);
        $amount      = (int)($_POST['amount_jpy'] ?? 0);
        $method      = trim($_POST['payment_method'] ?? 'bank_transfer');
        $ref         = trim($_POST['reference'] ?? '');
        $receivedAt  = trim($_POST['received_at'] ?? date('Y-m-d'));
        $note        = trim($_POST['note'] ?? '');

        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => '入金額を入力してください。']);
            return;
        }

        $invoice = $this->findInvoiceOrAbort($id);
        if ($invoice['status'] === 'paid') {
            echo json_encode(['success' => false, 'message' => 'この請求書は既に消し込み済みです。']);
            return;
        }

        // Record receipt (column names match settlement_receipts schema: method/memo/recorded_by)
        $this->db->prepare(
            "INSERT INTO settlement_receipts
               (invoice_id, amount_jpy, method, reference, received_at, memo, recorded_by)
             VALUES (?,?,?,?,?,?,?)"
        )->execute([$id, $amount, $method, $ref, $receivedAt, $note, Auth::id()]);

        // Check total paid vs invoice amount
        $stSum = $this->db->prepare(
            "SELECT COALESCE(SUM(amount_jpy),0) AS s FROM settlement_receipts WHERE invoice_id=?"
        );
        $stSum->execute([$id]);
        $totalPaid = (int)$stSum->fetchColumn();

        $newStatus = $totalPaid >= (int)$invoice['invoice_amount_jpy'] ? 'paid' : 'partial';
        $this->db->prepare(
            "UPDATE settlement_invoices SET status=?, paid_at=IF(?='paid',NOW(),NULL) WHERE id=?"
        )->execute([$newStatus, $newStatus, $id]);

        $label = $newStatus === 'paid' ? '消し込み完了' : '一部入金を記録';
        echo json_encode(['success' => true, 'message' => "{$label}しました。（入金累計: ¥" . number_format($totalPaid) . "）"]);
    }

    // ── Manual status override ────────────────────────────────────────────
    public function updateStatus(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit;
        }

        $id     = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['unpaid','partial','paid','overdue','cancelled'], true)) {
            echo json_encode(['success' => false, 'message' => '不正なステータス']);
            return;
        }
        $this->findInvoiceOrAbort($id);
        $this->db->prepare(
            "UPDATE settlement_invoices SET status=?, paid_at=IF(?='paid',NOW(),NULL) WHERE id=?"
        )->execute([$status, $status, $id]);
        echo json_encode(['success' => true, 'message' => 'ステータスを変更しました。']);
    }

    // ── CSV export ────────────────────────────────────────────────────────
    private function exportCsv(array $rows): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="settlement_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF"); // BOM for Excel
        fputcsv($out, [
            '請求書番号','加盟店コード','加盟店名','請求対象月',
            '総売上(JPY)','手数料率(%)','請求金額(JPY)',
            '取引件数','ステータス','支払期限',
            '入金確認日','メール通知日','作成日',
        ]);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['invoice_no'],
                $r['merchant_code'] ?? '',
                $r['merchant_name'],
                $r['billing_period'],
                $r['total_sales_jpy'],
                $r['fee_percent'],
                $r['invoice_amount_jpy'],
                $r['tx_count'],
                $r['status'],
                $r['due_date'] ?? '',
                $r['paid_at'] ? date('Y/m/d', strtotime($r['paid_at'])) : '',
                $r['notified_at'] ? date('Y/m/d H:i', strtotime($r['notified_at'])) : '',
                date('Y/m/d', strtotime($r['created_at'])),
            ]);
        }
        fclose($out);
    }

    // ── Fetch TTS rates (3-source average) ───────────────────────────────
    public function getTtsRates(): void
    {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'rates' => $this->fetchTtsRates()]);
    }

    private function fetchTtsRates(): array
    {
        $results = [];

        // 1. CoinGecko
        try {
            $json = @file_get_contents(
                'https://api.coingecko.com/api/v3/simple/price?ids=bitcoin,ethereum,ripple&vs_currencies=jpy',
                false,
                stream_context_create(['http' => ['timeout' => 5]])
            );
            if ($json) {
                $data = json_decode($json, true);
                $results['coingecko'] = [
                    'BTC' => $data['bitcoin']['jpy']  ?? null,
                    'ETH' => $data['ethereum']['jpy'] ?? null,
                    'XRP' => $data['ripple']['jpy']   ?? null,
                    'source' => 'CoinGecko',
                ];
            }
        } catch (\Throwable $e) {}

        // 2. Bitbank
        foreach (['btc_jpy' => 'BTC', 'eth_jpy' => 'ETH', 'xrp_jpy' => 'XRP'] as $pair => $sym) {
            try {
                $json = @file_get_contents(
                    "https://public.bitbank.cc/{$pair}/ticker",
                    false,
                    stream_context_create(['http' => ['timeout' => 5]])
                );
                if ($json) {
                    $d = json_decode($json, true);
                    $results['bitbank'][$sym] = (float)($d['data']['last'] ?? 0) ?: null;
                }
            } catch (\Throwable $e) {}
        }
        if (isset($results['bitbank'])) {
            $results['bitbank']['source'] = 'Bitbank';
        }

        // 3. bitFlyer
        foreach (['BTC_JPY' => 'BTC', 'ETH_JPY' => 'ETH', 'XRP_JPY' => 'XRP'] as $pair => $sym) {
            try {
                $json = @file_get_contents(
                    "https://api.bitflyer.com/v1/ticker?product_code={$pair}",
                    false,
                    stream_context_create(['http' => ['timeout' => 5]])
                );
                if ($json) {
                    $d = json_decode($json, true);
                    $results['bitflyer'][$sym] = (float)($d['ltp'] ?? 0) ?: null;
                }
            } catch (\Throwable $e) {}
        }
        if (isset($results['bitflyer'])) {
            $results['bitflyer']['source'] = 'bitFlyer';
        }

        // Calculate average TTS rate across available sources
        $avg = [];
        foreach (['BTC', 'ETH', 'XRP'] as $sym) {
            $vals = [];
            foreach (['coingecko', 'bitbank', 'bitflyer'] as $src) {
                $v = $results[$src][$sym] ?? null;
                if ($v && $v > 0) $vals[] = $v;
            }
            $avg[$sym] = count($vals) ? round(array_sum($vals) / count($vals), 2) : null;
        }

        return [
            'sources'   => $results,
            'average'   => $avg,
            'fetched_at'=> date('Y-m-d H:i:s'),
            'source_count' => count(array_filter(['coingecko','bitbank','bitflyer'], fn($k) => isset($results[$k]))),
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────
    private function findInvoiceOrAbort(int $id): array
    {
        $st = $this->db->prepare("SELECT * FROM settlement_invoices WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) { http_response_code(404); exit('Invoice not found'); }
        return $row;
    }

    private function generateInvoiceNo(string $ym): string
    {
        $prefix = 'INV-' . str_replace('-', '', $ym) . '-';
        $st = $this->db->prepare(
            "SELECT COUNT(*)+1 AS n FROM settlement_invoices WHERE invoice_no LIKE ?"
        );
        $st->execute([$prefix . '%']);
        $n = (int)$st->fetchColumn();
        return $prefix . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    private function getSetting(string $key): ?string
    {
        $st = $this->db->prepare("SELECT `value` FROM settings WHERE `key`=?");
        $st->execute([$key]);
        $r = $st->fetch();
        return $r ? $r['value'] : null;
    }
}
