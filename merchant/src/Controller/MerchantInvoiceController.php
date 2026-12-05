<?php
declare(strict_types=1);

/**
 * Merchant Invoice Controller
 * Merchants can create invoices and send payment links to customers via email.
 */
class MerchantInvoiceController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: Invoice list ────────────────────────────────────────────
    public function index(): void
    {
        $merchantId = MerchantAuth::id();
        $page       = max(1, (int)($_GET['p'] ?? 1));
        $limit      = 20;
        $offset     = ($page - 1) * $limit;

        // Filters
        $status   = $_GET['status'] ?? '';
        $search   = trim($_GET['q'] ?? '');
        $dateFrom = $_GET['from'] ?? '';
        $dateTo   = $_GET['to'] ?? '';

        $where  = ['merchant_id = ?'];
        $params = [$merchantId];

        if ($status && in_array($status, ['draft','sent','paid','expired','cancelled'], true)) {
            $where[]  = 'status = ?';
            $params[] = $status;
        }
        if ($search) {
            $where[]  = '(invoice_no LIKE ? OR customer_name LIKE ? OR customer_email LIKE ?)';
            $like     = '%' . $search . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if ($dateFrom) { $where[] = 'DATE(created_at) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $where[] = 'DATE(created_at) <= ?'; $params[] = $dateTo; }

        $whereStr = implode(' AND ', $where);

        $stCount = $this->db->prepare("SELECT COUNT(*) FROM merchant_invoices WHERE $whereStr");
        $stCount->execute($params);
        $total = (int)$stCount->fetchColumn();

        $stList = $this->db->prepare(
            "SELECT * FROM merchant_invoices WHERE $whereStr
             ORDER BY created_at DESC LIMIT $limit OFFSET $offset"
        );
        $stList->execute($params);
        $invoices = $stList->fetchAll(\PDO::FETCH_ASSOC);

        $totalPages = max(1, (int)ceil($total / $limit));
        $currencies = ['BTC','ETH','XRP','SOL','JPYC'];

        $pageTitle  = '請求書決済';
        $activePage = 'invoices';
        $breadcrumb = '<a href="/merchant/index.php?page=dashboard">ダッシュボード</a> &rsaquo; 請求書決済';

        ob_start();
        require MERCHANT_BASE . '/src/View/invoices.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── AJAX: Create invoice ──────────────────────────────────────────
    public function create(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();

        $customerName  = trim($_POST['customer_name']  ?? '');
        $customerEmail = trim($_POST['customer_email'] ?? '');
        $description   = trim($_POST['description']    ?? '');
        $amountJpy     = (int)($_POST['amount_jpy']    ?? 0);
        $currency      = $_POST['currency']             ?? '';
        $dueDate       = $_POST['due_date']             ?? null;
        $note          = trim($_POST['note']            ?? '');

        if ($amountJpy <= 0) {
            echo json_encode(['ok' => false, 'error' => '金額を入力してください。']); return;
        }
        if (!$customerEmail && !$customerName) {
            echo json_encode(['ok' => false, 'error' => '顧客名またはメールアドレスを入力してください。']); return;
        }

        // Generate invoice number: INV-M001-20261205-001
        $stmt = $this->db->prepare(
            "SELECT code FROM merchants WHERE id = ? LIMIT 1"
        );
        $stmt->execute([$merchantId]);
        $code    = $stmt->fetchColumn();
        $today   = date('Ymd');
        $stSeq   = $this->db->prepare(
            "SELECT COUNT(*)+1 FROM merchant_invoices
             WHERE merchant_id = ? AND DATE(created_at) = CURDATE()"
        );
        $stSeq->execute([$merchantId]);
        $seq       = (int)$stSeq->fetchColumn();
        $invoiceNo = sprintf('INV-%s-%s-%03d', $code, $today, $seq);

        $validCurrencies = ['BTC','ETH','XRP','SOL','JPYC'];
        $currency = in_array($currency, $validCurrencies, true) ? $currency : null;
        $dueDate  = $dueDate ?: null;

        $ins = $this->db->prepare(
            'INSERT INTO merchant_invoices
               (merchant_id, invoice_no, customer_name, customer_email,
                description, amount_jpy, currency, due_date, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $merchantId, $invoiceNo, $customerName ?: null, $customerEmail ?: null,
            $description ?: null, $amountJpy, $currency, $dueDate, $note ?: null,
        ]);
        $invoiceId = (int)$this->db->lastInsertId();

        echo json_encode([
            'ok'         => true,
            'invoice_id' => $invoiceId,
            'invoice_no' => $invoiceNo,
            'message'    => "請求書 $invoiceNo を作成しました。",
        ]);
    }

    // ── AJAX: Send invoice via email ──────────────────────────────────
    public function sendEmail(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $invoiceId  = (int)($_POST['invoice_id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT * FROM merchant_invoices WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$invoiceId, $merchantId]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$invoice) {
            echo json_encode(['ok' => false, 'error' => '請求書が見つかりません。']); return;
        }
        if (!$invoice['customer_email']) {
            echo json_encode(['ok' => false, 'error' => '顧客のメールアドレスが設定されていません。']); return;
        }
        if (in_array($invoice['status'], ['cancelled'], true)) {
            echo json_encode(['ok' => false, 'error' => 'キャンセル済みの請求書です。']); return;
        }

        // Create a payment link for this invoice if not already created
        $paymentLinkId = $invoice['payment_link_id'];
        if (!$paymentLinkId) {
            $token = bin2hex(random_bytes(16));
            $stMerchant = $this->db->prepare('SELECT name, store_name FROM merchants WHERE id = ? LIMIT 1');
            $stMerchant->execute([$merchantId]);
            $merchant = $stMerchant->fetch(\PDO::FETCH_ASSOC);
            $label = ($merchant['store_name'] ?: $merchant['name']) . ' - ' . $invoice['invoice_no'];

            $ins = $this->db->prepare(
                'INSERT INTO payment_links
                   (merchant_id, token, label, amount_jpy, currency, active, expires_at)
                 VALUES (?, ?, ?, ?, ?, 1,
                   DATE_ADD(NOW(), INTERVAL 30 DAY))'
            );
            $ins->execute([
                $merchantId, $token, $label,
                $invoice['amount_jpy'],
                $invoice['currency'],
            ]);
            $paymentLinkId = (int)$this->db->lastInsertId();

            $this->db->prepare(
                'UPDATE merchant_invoices SET payment_link_id = ?, status = "sent", email_sent_at = NOW()
                 WHERE id = ?'
            )->execute([$paymentLinkId, $invoiceId]);

            // Get payment URL base from settings
            $stSetting = $this->db->prepare(
                "SELECT value FROM settings WHERE key_name = 'payment_base_url' LIMIT 1"
            );
            $stSetting->execute();
            $baseUrl = $stSetting->fetchColumn() ?: 'https://pay.example.com';

            $payUrl = $baseUrl . '/pay.php?token=' . $token;
        } else {
            // Already have a link — get its token
            $stLink = $this->db->prepare('SELECT token FROM payment_links WHERE id = ? LIMIT 1');
            $stLink->execute([$paymentLinkId]);
            $token  = $stLink->fetchColumn();
            $stSetting = $this->db->prepare(
                "SELECT value FROM settings WHERE key_name = 'payment_base_url' LIMIT 1"
            );
            $stSetting->execute();
            $baseUrl = $stSetting->fetchColumn() ?: 'https://pay.example.com';
            $payUrl  = $baseUrl . '/pay.php?token=' . $token;

            $this->db->prepare(
                'UPDATE merchant_invoices SET status = "sent", email_sent_at = NOW() WHERE id = ?'
            )->execute([$invoiceId]);
        }

        // Send email
        try {
            $mailer = new MailService();
            $subject = '[MinaPay] お支払いのご案内 - ' . $invoice['invoice_no'];
            $body    = $this->buildEmailBody($invoice, $payUrl);
            $mailer->send($invoice['customer_email'], $subject, $body);
            echo json_encode(['ok' => true, 'message' => 'メールを送信しました。', 'pay_url' => $payUrl]);
        } catch (\Exception $e) {
            // Even if mail fails, return the URL
            echo json_encode([
                'ok'      => true,
                'message' => 'メール送信に失敗しましたが、決済URLを取得しました。',
                'pay_url' => $payUrl,
                'warning' => $e->getMessage(),
            ]);
        }
    }

    // ── AJAX: Cancel invoice ──────────────────────────────────────────
    public function cancel(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $invoiceId  = (int)($_POST['invoice_id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT id, status FROM merchant_invoices WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$invoiceId, $merchantId]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$invoice) {
            echo json_encode(['ok' => false, 'error' => '請求書が見つかりません。']); return;
        }
        if ($invoice['status'] === 'paid') {
            echo json_encode(['ok' => false, 'error' => '支払い済みの請求書はキャンセルできません。']); return;
        }

        $this->db->prepare(
            'UPDATE merchant_invoices SET status = "cancelled" WHERE id = ?'
        )->execute([$invoiceId]);

        echo json_encode(['ok' => true, 'message' => '請求書をキャンセルしました。']);
    }

    // ── AJAX: CSV export ─────────────────────────────────────────────
    public function exportCsv(): void
    {
        $merchantId = MerchantAuth::id();
        $stmt = $this->db->prepare(
            'SELECT invoice_no, customer_name, customer_email, amount_jpy, currency,
                    status, due_date, email_sent_at, paid_at, created_at
             FROM merchant_invoices WHERE merchant_id = ?
             ORDER BY created_at DESC'
        );
        $stmt->execute([$merchantId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="invoices_' . date('Ymd') . '.csv"');
        echo "\xEF\xBB\xBF"; // BOM for Excel

        $out = fopen('php://output', 'w');
        fputcsv($out, ['請求番号','顧客名','顧客メール','金額(JPY)','通貨','ステータス','支払期日','送信日時','入金日時','作成日時']);
        $statusLabels = [
            'draft' => '下書き', 'sent' => '送付済', 'paid' => '入金済',
            'expired' => '期限切れ', 'cancelled' => 'キャンセル',
        ];
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['invoice_no'], $r['customer_name'], $r['customer_email'],
                $r['amount_jpy'], $r['currency'] ?? '選択式',
                $statusLabels[$r['status']] ?? $r['status'],
                $r['due_date'], $r['email_sent_at'], $r['paid_at'], $r['created_at'],
            ]);
        }
        fclose($out);
    }

    // ── Helper: Email body ────────────────────────────────────────────
    private function buildEmailBody(array $invoice, string $payUrl): string
    {
        $amount   = number_format((int)$invoice['amount_jpy']);
        $invNo    = $invoice['invoice_no'];
        $desc     = nl2br(htmlspecialchars($invoice['description'] ?? ''));
        $due      = $invoice['due_date'] ? date('Y年m月d日', strtotime($invoice['due_date'])) : '—';

        return <<<HTML
<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;">
  <h2 style="color:#c0392b;">お支払いのご案内</h2>
  <p>この度はご利用いただきありがとうございます。<br>
     下記の内容でお支払いをお願いいたします。</p>
  <table style="width:100%;border-collapse:collapse;margin:16px 0;">
    <tr><td style="padding:8px;border:1px solid #ddd;background:#f9f9f9;width:140px;">請求番号</td>
        <td style="padding:8px;border:1px solid #ddd;">$invNo</td></tr>
    <tr><td style="padding:8px;border:1px solid #ddd;background:#f9f9f9;">金額</td>
        <td style="padding:8px;border:1px solid #ddd;font-size:18px;font-weight:bold;">¥$amount</td></tr>
    <tr><td style="padding:8px;border:1px solid #ddd;background:#f9f9f9;">支払期日</td>
        <td style="padding:8px;border:1px solid #ddd;">$due</td></tr>
    <tr><td style="padding:8px;border:1px solid #ddd;background:#f9f9f9;">内容</td>
        <td style="padding:8px;border:1px solid #ddd;">$desc</td></tr>
  </table>
  <div style="text-align:center;margin:24px 0;">
    <a href="$payUrl"
       style="background:#c0392b;color:#fff;padding:14px 32px;border-radius:8px;
              text-decoration:none;font-size:16px;font-weight:600;">
      暗号資産でお支払い
    </a>
  </div>
  <p style="font-size:12px;color:#999;">
    このメールに心当たりがない場合は無視してください。<br>
    決済にはMinaPayを利用しています。
  </p>
</div>
HTML;
    }
}
