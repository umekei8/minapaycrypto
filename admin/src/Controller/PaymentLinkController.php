<?php
declare(strict_types=1);

/**
 * PaymentLinkController — manage online payment links per merchant.
 *
 * Routes (via index.php ?page=payment-links/*)
 *   GET  payment-links/list?merchant_id=X   — list links for a merchant
 *   POST payment-links/create               — create a new link
 *   POST payment-links/toggle               — activate / deactivate
 *   POST payment-links/delete               — soft-delete (set inactive)
 *   GET  payment-links/email-form?id=X      — render send-invoice email form
 *   POST payment-links/send-email           — send invoice email
 */
class PaymentLinkController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function dispatch(string $subPath): void
    {
        switch ($subPath) {
            case 'list':
                $this->requireMethod('GET');
                $this->listLinks();
                break;
            case 'create':
                $this->requireMethod('POST');
                $this->createLink();
                break;
            case 'toggle':
                $this->requireMethod('POST');
                $this->toggleLink();
                break;
            case 'delete':
                $this->requireMethod('POST');
                $this->deleteLink();
                break;
            case 'email-form':
                $this->requireMethod('GET');
                $this->emailForm();
                break;
            case 'send-email':
                $this->requireMethod('POST');
                $this->sendEmail();
                break;
            default:
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'not_found']);
        }
    }

    // ── GET payment-links/list?merchant_id=X ─────────────────────────────

    private function listLinks(): void
    {
        $merchantId = (int)($_GET['merchant_id'] ?? 0);
        if (!$merchantId) { $this->jsonError('merchant_id required'); return; }

        $st = $this->db->prepare(
            "SELECT pl.*,
                    (SELECT COUNT(*) FROM payments p WHERE p.payment_link_id = pl.id) AS payment_count,
                    (SELECT COALESCE(SUM(p.amount_jpy),0) FROM payments p
                     WHERE p.payment_link_id = pl.id AND p.status='confirmed') AS total_jpy
             FROM payment_links pl
             WHERE pl.merchant_id = ?
             ORDER BY pl.created_at DESC"
        );
        $st->execute([$merchantId]);
        $links = $st->fetchAll(\PDO::FETCH_ASSOC);

        // Build public URL and HTML embed snippet for each link
        $baseUrl = $this->baseUrl();
        foreach ($links as &$link) {
            $url = $baseUrl . '/pay.php?token=' . $link['token'];
            $link['public_url']    = $url;
            $link['embed_snippet'] = $this->buildEmbedSnippet($url, $link['title']);
        }
        unset($link);

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'links' => $links]);
    }

    // ── POST payment-links/create ─────────────────────────────────────────

    private function createLink(): void
    {
        $merchantId = (int)($_POST['merchant_id'] ?? 0);
        $title      = trim($_POST['title'] ?? '');
        $currency   = strtoupper(trim($_POST['currency'] ?? 'XRP'));
        $address    = trim($_POST['receiving_address'] ?? '');
        $type       = $_POST['type'] ?? 'one_time';
        $amountJpy  = (int)($_POST['amount_jpy'] ?? 0);
        $maxUses    = ($_POST['max_uses'] ?? '') !== '' ? (int)$_POST['max_uses'] : null;
        $expiresAt  = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
        $description = trim($_POST['description'] ?? '');

        if (!$merchantId || !$title || !$address) {
            $this->jsonError('merchant_id, title, and receiving_address are required');
            return;
        }

        $allowed = ['BTC', 'ETH', 'XRP'];
        if (!in_array($currency, $allowed, true)) {
            $this->jsonError('currency must be BTC, ETH, or XRP');
            return;
        }

        $allowedTypes = ['one_time', 'reusable', 'recurring'];
        if (!in_array($type, $allowedTypes, true)) {
            $this->jsonError('type must be one_time, reusable, or recurring');
            return;
        }

        // Generate a secure URL-safe token
        $token = $this->generateToken();

        $this->db->prepare(
            "INSERT INTO payment_links
             (merchant_id, token, title, description, amount_jpy, currency,
              receiving_address, type, max_uses, expires_at, status)
             VALUES (?,?,?,?,?,?,?,?,?,?,'active')"
        )->execute([
            $merchantId, $token, $title, $description, $amountJpy, $currency,
            $address, $type, $maxUses, $expiresAt,
        ]);

        $newId   = (int)$this->db->lastInsertId();
        $baseUrl = $this->baseUrl();
        $url     = $baseUrl . '/pay.php?token=' . $token;

        header('Content-Type: application/json');
        echo json_encode([
            'success'       => true,
            'id'            => $newId,
            'token'         => $token,
            'public_url'    => $url,
            'embed_snippet' => $this->buildEmbedSnippet($url, $title),
        ]);
    }

    // ── POST payment-links/toggle ─────────────────────────────────────────

    private function toggleLink(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { $this->jsonError('id required'); return; }

        $st = $this->db->prepare("SELECT status FROM payment_links WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) { $this->jsonError('not found', 404); return; }

        $newStatus = $row['status'] === 'active' ? 'inactive' : 'active';
        $this->db->prepare("UPDATE payment_links SET status=? WHERE id=?")->execute([$newStatus, $id]);

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'status' => $newStatus]);
    }

    // ── POST payment-links/delete ─────────────────────────────────────────

    private function deleteLink(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { $this->jsonError('id required'); return; }

        $this->db->prepare("UPDATE payment_links SET status='inactive' WHERE id=?")->execute([$id]);

        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
    }

    // ── GET payment-links/email-form?id=X ────────────────────────────────

    private function emailForm(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $st = $this->db->prepare("SELECT * FROM payment_links WHERE id=?");
        $st->execute([$id]);
        $link = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$link) { http_response_code(404); echo 'Not found'; return; }

        $baseUrl = $this->baseUrl();
        $url = $baseUrl . '/pay.php?token=' . $link['token'];

        // Render a small form fragment (returned as HTML, included in a modal)
        ?>
        <form id="sendEmailForm" method="POST" action="?page=payment-links/send-email">
          <input type="hidden" name="payment_link_id" value="<?= $id ?>">
          <div class="form-group">
            <label>宛先メールアドレス</label>
            <input type="email" name="to_email" required class="form-control" placeholder="customer@example.com">
          </div>
          <div class="form-group mt-2">
            <label>お名前 (任意)</label>
            <input type="text" name="to_name" class="form-control" placeholder="山田 太郎">
          </div>
          <div class="form-group mt-2">
            <label>件名</label>
            <input type="text" name="subject" class="form-control"
              value="<?= htmlspecialchars($link['title']) ?> — みなペイ Crypto 請求書">
          </div>
          <div class="form-group mt-2">
            <label>追加メッセージ (任意)</label>
            <textarea name="extra_message" class="form-control" rows="3"
              placeholder="ご請求のご案内です。下記リンクよりお支払いください。"></textarea>
          </div>
          <div class="mt-2" style="font-size:12px;color:#888">
            支払いリンク: <a href="<?= htmlspecialchars($url) ?>" target="_blank"><?= htmlspecialchars($url) ?></a>
          </div>
          <div class="mt-3 d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-secondary" onclick="closeModal()">キャンセル</button>
            <button type="submit" class="btn btn-primary">送信</button>
          </div>
        </form>
        <?php
    }

    // ── POST payment-links/send-email ─────────────────────────────────────

    private function sendEmail(): void
    {
        $linkId      = (int)($_POST['payment_link_id'] ?? 0);
        $toEmail     = trim($_POST['to_email'] ?? '');
        $toName      = trim($_POST['to_name'] ?? '');
        $subject     = trim($_POST['subject'] ?? '');
        $extraMsg    = trim($_POST['extra_message'] ?? '');

        if (!$linkId || !$toEmail || !$subject) {
            $this->jsonError('payment_link_id, to_email, and subject required');
            return;
        }

        $st = $this->db->prepare(
            "SELECT pl.*, m.name AS merchant_name, m.email AS merchant_email
             FROM payment_links pl
             JOIN merchants m ON m.id = pl.merchant_id
             WHERE pl.id = ?"
        );
        $st->execute([$linkId]);
        $link = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$link) { $this->jsonError('payment link not found', 404); return; }

        $baseUrl = $this->baseUrl();
        $payUrl  = $baseUrl . '/pay.php?token=' . $link['token'];

        $html = $this->buildInvoiceEmail(
            $toName ?: $toEmail,
            $link['merchant_name'],
            $link['title'],
            $link['amount_jpy'],
            $link['currency'],
            $payUrl,
            $extraMsg
        );

        $sent   = false;
        $errMsg = '';

        try {
            $headers  = "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $headers .= "From: " . $link['merchant_name'] . " <" . MailService::FROM_EMAIL . ">\r\n";
            $headers .= "Reply-To: MinaPay Crypto サポート <" . MailService::SUPPORT_EMAIL . ">\r\n";

            $sent = mail($toEmail, $subject, $html, $headers);
            if (!$sent) {
                $errMsg = 'mail() returned false';
            }
        } catch (\Throwable $e) {
            $errMsg = $e->getMessage();
        }

        // Log email
        $this->db->prepare(
            "INSERT INTO email_logs
             (merchant_id, type, to_email, to_name, subject, body_html, payment_link_id, status, error_message)
             VALUES (?,?,?,?,?,?,?,?,?)"
        )->execute([
            (int)$link['merchant_id'],
            'invoice',
            $toEmail,
            $toName,
            $subject,
            $html,
            $linkId,
            $sent ? 'sent' : 'failed',
            $errMsg ?: null,
        ]);

        header('Content-Type: application/json');
        echo json_encode([
            'success' => $sent,
            'message' => $sent ? 'メールを送信しました。' : 'メール送信に失敗しました: ' . $errMsg,
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function generateToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    private function baseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir    = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
        return $scheme . '://' . $host . $dir;
    }

    private function buildEmbedSnippet(string $url, string $title): string
    {
        $safeUrl   = htmlspecialchars($url, ENT_QUOTES);
        $safeTitle = htmlspecialchars($title, ENT_QUOTES);
        return '<a href="' . $safeUrl . '" target="_blank" '
             . 'style="display:inline-block;padding:12px 24px;background:#c0392b;color:#fff;'
             . 'border-radius:6px;font-family:sans-serif;font-weight:600;text-decoration:none;">'
             . $safeTitle . '</a>';
    }

    private function buildInvoiceEmail(
        string $toName,
        string $merchantName,
        string $linkTitle,
        int $amountJpy,
        string $currency,
        string $payUrl,
        string $extraMessage
    ): string {
        $safeTitle    = htmlspecialchars($linkTitle);
        $safeMerchant = htmlspecialchars($merchantName);
        $safeName     = htmlspecialchars($toName);
        $safeMsg      = nl2br(htmlspecialchars($extraMessage));
        $safeUrl      = htmlspecialchars($payUrl);
        $amountStr    = $amountJpy > 0 ? '¥' . number_format($amountJpy) : '金額入力制';

        return <<<HTML
<!DOCTYPE html>
<html lang="ja">
<head><meta charset="UTF-8"></head>
<body style="font-family:sans-serif;background:#f4f6fa;padding:32px 0;">
<div style="max-width:520px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e3e8f0;">
  <div style="background:#c0392b;padding:24px 32px;">
    <div style="color:#fff;font-size:20px;font-weight:700;">みなペイ Crypto</div>
    <div style="color:rgba(255,255,255,.8);font-size:13px;margin-top:4px;">{$safeMerchant}</div>
  </div>
  <div style="padding:32px;">
    <p style="color:#1a2236;font-size:15px;margin:0 0 16px;">
      {$safeName} 様
    </p>
    <p style="color:#1a2236;font-size:15px;margin:0 0 24px;">
      {$safeMerchant} よりご請求のご案内をお送りします。
    </p>
    {$safeMsg}
    <div style="background:#f4f6fa;border-radius:8px;padding:20px;margin:24px 0;">
      <div style="font-size:13px;color:#6b7a99;margin-bottom:4px;">請求内容</div>
      <div style="font-size:18px;font-weight:700;color:#1a2236;">{$safeTitle}</div>
      <div style="font-size:28px;font-weight:700;color:#c0392b;margin-top:8px;">{$amountStr}</div>
      <div style="font-size:13px;color:#6b7a99;margin-top:4px;">受取通貨: {$currency}</div>
    </div>
    <a href="{$safeUrl}"
       style="display:block;text-align:center;background:#c0392b;color:#fff;
              border-radius:8px;padding:16px;font-size:16px;font-weight:700;
              text-decoration:none;margin-bottom:24px;">
      今すぐ支払う →
    </a>
    <p style="font-size:12px;color:#6b7a99;text-align:center;margin:0;">
      このメールに心当たりがない場合は無視してください。<br>
      Powered by みなペイ Crypto — Non-custodial crypto payments
    </p>
  </div>
</div>
</body>
</html>
HTML;
    }

    private function jsonError(string $msg, int $code = 422): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $msg]);
    }

    private function requireMethod(string $method): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== $method) {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => "{$method} required"]);
            exit;
        }
    }
}
