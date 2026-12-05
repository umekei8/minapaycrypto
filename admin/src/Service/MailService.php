<?php
declare(strict_types=1);

/**
 * MailService — SMTP email sender
 *
 * Uses PHP's mail() as fallback when SMTP is not configured.
 * Settings are read from the `settings` table (smtp_* keys).
 *
 * Usage:
 *   MailService::send('to@example.com', 'Subject', '<p>Body</p>');
 */
class MailService
{
    // Official sender addresses
    public const FROM_EMAIL    = 'no-reply@minapay-crypto.com';
    public const SUPPORT_EMAIL = 'support@minapay-crypto.com';

    /**
     * Send HTML email via SMTP (PHPMailer if available) or mail().
     *
     * @throws \RuntimeException on send failure
     */
    public static function send(string $to, string $subject, string $htmlBody, string $toName = ''): void
    {
        $cfg = self::loadConfig();

        // Try PHPMailer (loaded via Composer or manual include)
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            self::sendViaPHPMailer($to, $subject, $htmlBody, $toName, $cfg);
            return;
        }

        // Fallback: PHP mail()
        self::sendViaMail($to, $subject, $htmlBody, $toName, $cfg);
    }

    // ── PHPMailer ────────────────────────────────────────────────────────────
    private static function sendViaPHPMailer(
        string $to, string $subject, string $htmlBody, string $toName, array $cfg
    ): void {
        $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mailer->isSMTP();
        $mailer->Host       = $cfg['smtp_host'];
        $mailer->SMTPAuth   = true;
        $mailer->Username   = $cfg['smtp_user'];
        $mailer->Password   = $cfg['smtp_pass'];
        $mailer->SMTPSecure = $cfg['smtp_encryption'] === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->Port       = (int)$cfg['smtp_port'];
        $mailer->CharSet    = 'UTF-8';

        $fromEmail = $cfg['smtp_from_email'] ?: self::FROM_EMAIL;
        $fromName  = $cfg['smtp_from_name']  ?: 'MinaPay Crypto';
        $mailer->setFrom($fromEmail, $fromName);
        $mailer->addReplyTo(self::SUPPORT_EMAIL, 'MinaPay Crypto サポート');
        $mailer->addAddress($to, $toName);

        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body    = $htmlBody;
        $mailer->AltBody = strip_tags($htmlBody);

        $mailer->send();
    }

    // ── PHP mail() fallback ──────────────────────────────────────────────────
    private static function sendViaMail(
        string $to, string $subject, string $htmlBody, string $toName, array $cfg
    ): void {
        $fromEmail = $cfg['smtp_from_email'] ?: self::FROM_EMAIL;
        $fromName  = $cfg['smtp_from_name']  ?: 'MinaPay Crypto';

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$fromEmail}>\r\n";
        $headers .= "Reply-To: MinaPay Crypto サポート <" . self::SUPPORT_EMAIL . ">\r\n";
        $headers .= "X-Mailer: MinaPay Crypto Admin\r\n";

        $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        if (!mail($to, $encSubject, $htmlBody, $headers)) {
            throw new \RuntimeException("mail() returned false for recipient {$to}");
        }
    }

    // ── Config loader ────────────────────────────────────────────────────────
    public static function loadConfig(): array
    {
        $db   = Database::getInstance();
        $rows = $db->query("SELECT `key`, `value` FROM settings WHERE `key` LIKE 'smtp_%'")->fetchAll();
        $cfg  = [];
        foreach ($rows as $r) {
            $cfg[$r['key']] = $r['value'];
        }

        return [
            'smtp_host'       => $cfg['smtp_host']       ?? '',
            'smtp_port'       => $cfg['smtp_port']        ?? '587',
            'smtp_user'       => $cfg['smtp_user']        ?? '',
            'smtp_pass'       => $cfg['smtp_pass']        ?? '',
            'smtp_encryption' => $cfg['smtp_encryption']  ?? 'tls',
            'smtp_from_email' => $cfg['smtp_from_email']  ?? self::FROM_EMAIL,
            'smtp_from_name'  => $cfg['smtp_from_name']   ?? 'MinaPay Crypto',
        ];
    }

    // ── Send test email ──────────────────────────────────────────────────────
    public static function sendTest(string $to): void
    {
        $html = '
        <div style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:24px">
          <h2 style="color:#2563eb">MinaPay Crypto — SMTP接続テスト</h2>
          <p>このメールが届いていれば、SMTP設定は正常に機能しています。</p>
          <p style="color:#64748b;font-size:12px">送信日時: ' . date('Y-m-d H:i:s') . '</p>
        </div>';
        self::send($to, '【MinaPay Crypto】SMTP接続テスト', $html);
    }

    // ── Invoice email ────────────────────────────────────────────────────────
    public static function sendInvoice(array $invoice, array $merchant): void
    {
        $to       = $merchant['email'] ?? '';
        $toName   = $merchant['name']  ?? '';
        if (!$to) return;

        $amount   = number_format((int)$invoice['invoice_amount_jpy']);
        $due      = $invoice['due_date']       ?? '—';
        $period   = $invoice['billing_period'] ?? '—';
        $invoiceNo= $invoice['invoice_no']     ?? '—';

        $html = '
        <div style="font-family:\'Noto Sans JP\',sans-serif;max-width:600px;margin:0 auto;padding:0">
          <div style="background:#1e293b;padding:24px 32px;border-radius:8px 8px 0 0">
            <h1 style="color:#fff;margin:0;font-size:20px">MinaPay Crypto</h1>
            <p style="color:#94a3b8;margin:4px 0 0;font-size:13px">手数料請求書</p>
          </div>
          <div style="background:#fff;border:1px solid #e2e8f0;border-top:none;padding:32px;border-radius:0 0 8px 8px">
            <p>'.htmlspecialchars($toName).' 御中</p>
            <p>いつもMinaPay Cryptoをご利用いただきありがとうございます。<br>
            以下の通り、暗号資産決済手数料をご請求申し上げます。</p>

            <table style="width:100%;border-collapse:collapse;margin:24px 0">
              <tr style="border-bottom:2px solid #e2e8f0">
                <td style="padding:10px 12px;color:#64748b;font-size:13px">請求書番号</td>
                <td style="padding:10px 12px;font-weight:600">'.htmlspecialchars($invoiceNo).'</td>
              </tr>
              <tr style="border-bottom:1px solid #e2e8f0">
                <td style="padding:10px 12px;color:#64748b;font-size:13px">対象期間</td>
                <td style="padding:10px 12px">'.htmlspecialchars($period).'</td>
              </tr>
              <tr style="border-bottom:1px solid #e2e8f0">
                <td style="padding:10px 12px;color:#64748b;font-size:13px">お支払期限</td>
                <td style="padding:10px 12px">'.htmlspecialchars($due).'</td>
              </tr>
              <tr style="background:#f8fafc">
                <td style="padding:14px 12px;color:#1e293b;font-weight:700;font-size:16px">ご請求金額（税込）</td>
                <td style="padding:14px 12px;color:#2563eb;font-weight:700;font-size:20px">¥'.$amount.'</td>
              </tr>
            </table>

            <div style="background:#fef9c3;border:1px solid #fde68a;border-radius:6px;padding:14px 16px;margin-bottom:24px">
              <p style="margin:0;font-size:13px;color:#92400e">
                ご入金確認後、管理画面にて消し込み処理を行います。<br>
                お振込の際は請求書番号をご記載ください。
              </p>
            </div>

            <p style="color:#94a3b8;font-size:12px;border-top:1px solid #e2e8f0;padding-top:16px;margin-bottom:0">
              このメールはシステムより自動送信されています。<br>
              MinaPay Crypto 運営事務局
            </p>
          </div>
        </div>';

        self::send($to, "【MinaPay Crypto】手数料請求書 {$invoiceNo}", $html, $toName);
    }
}
