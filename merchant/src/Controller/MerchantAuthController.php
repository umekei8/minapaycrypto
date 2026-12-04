<?php
declare(strict_types=1);

class MerchantAuthController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── GET /merchant/index.php?page=login ───────────────────────────────────
    public function loginPage(): void
    {
        if (MerchantAuth::check()) {
            header('Location: /merchant/index.php?page=dashboard');
            exit;
        }
        $error = $_SESSION['merchant_login_error'] ?? null;
        unset($_SESSION['merchant_login_error']);
        require MERCHANT_BASE . '/src/View/login.php';
    }

    // ── POST /merchant/index.php?page=login ──────────────────────────────────
    public function loginPost(): void
    {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            $_SESSION['merchant_login_error'] = 'メールアドレスとパスワードを入力してください。';
            header('Location: /merchant/index.php?page=login');
            exit;
        }

        $stmt = $this->db->prepare(
            'SELECT id, name, store_name, email, code, portal_password, status
             FROM merchants WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        $merchant = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$merchant || empty($merchant['portal_password']) ||
            !password_verify($password, $merchant['portal_password'])) {
            $_SESSION['merchant_login_error'] = 'メールアドレスまたはパスワードが正しくありません。';
            header('Location: /merchant/index.php?page=login');
            exit;
        }

        if (($merchant['status'] ?? '') === 'inactive') {
            $_SESSION['merchant_login_error'] = 'このアカウントは無効です。管理者にお問い合わせください。';
            header('Location: /merchant/index.php?page=login');
            exit;
        }

        MerchantAuth::login($merchant);
        header('Location: /merchant/index.php?page=dashboard');
        exit;
    }

    // ── GET/POST /merchant/index.php?page=logout ─────────────────────────────
    public function logout(): void
    {
        MerchantAuth::logout();
        header('Location: /merchant/index.php?page=login');
        exit;
    }

    // ── GET /merchant/index.php?page=forgot-password ─────────────────────────
    public function forgotPage(): void
    {
        $sent  = !empty($_SESSION['merchant_forgot_sent']);
        $error = $_SESSION['merchant_forgot_error'] ?? null;
        unset($_SESSION['merchant_forgot_sent'], $_SESSION['merchant_forgot_error']);
        require MERCHANT_BASE . '/src/View/forgot_password.php';
    }

    // ── POST /merchant/index.php?page=forgot-password ────────────────────────
    public function forgotPost(): void
    {
        $email = strtolower(trim($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['merchant_forgot_error'] = '有効なメールアドレスを入力してください。';
            header('Location: /merchant/index.php?page=forgot-password');
            exit;
        }

        // Look up merchant — always redirect with success to prevent email enumeration
        $st = $this->db->prepare(
            "SELECT id, name, email FROM merchants WHERE email = ? AND portal_enabled = 1 LIMIT 1"
        );
        $st->execute([$email]);
        $merchant = $st->fetch(\PDO::FETCH_ASSOC);

        if ($merchant) {
            // Invalidate old tokens for this email
            $this->db->prepare(
                "UPDATE merchant_password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL"
            )->execute([$email]);

            // Create new token (expires in 1 hour)
            $token = bin2hex(random_bytes(32));
            $this->db->prepare(
                "INSERT INTO merchant_password_resets (email, token, created_at) VALUES (?, ?, NOW())"
            )->execute([$email, $token]);

            // Build reset URL
            $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $resetUrl = $scheme . '://' . $host . '/merchant/index.php?page=reset-password&token=' . $token;

            // Send reset email via MailService
            $html = $this->buildResetEmail($merchant['name'], $resetUrl);
            try {
                MailService::send($email, '【MinaPay Crypto】パスワードリセットのご案内', $html, $merchant['name']);
            } catch (\Throwable $e) {
                // Log silently — do not reveal to user whether email was sent
                error_log('Password reset email failed: ' . $e->getMessage());
            }
        }

        // Always show success (prevents user enumeration)
        $_SESSION['merchant_forgot_sent'] = true;
        header('Location: /merchant/index.php?page=forgot-password');
        exit;
    }

    // ── GET /merchant/index.php?page=reset-password&token=X ─────────────────
    public function resetPage(): void
    {
        $token = trim($_GET['token'] ?? '');
        $valid = $this->validateResetToken($token);
        $error = $_SESSION['merchant_reset_error'] ?? null;
        unset($_SESSION['merchant_reset_error']);
        require MERCHANT_BASE . '/src/View/reset_password.php';
    }

    // ── POST /merchant/index.php?page=reset-password ─────────────────────────
    public function resetPost(): void
    {
        $token    = trim($_POST['token'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['password_confirm'] ?? '';

        if (strlen($password) < 8) {
            $_SESSION['merchant_reset_error'] = 'パスワードは8文字以上で入力してください。';
            header('Location: /merchant/index.php?page=reset-password&token=' . urlencode($token));
            exit;
        }

        if ($password !== $confirm) {
            $_SESSION['merchant_reset_error'] = 'パスワードが一致しません。';
            header('Location: /merchant/index.php?page=reset-password&token=' . urlencode($token));
            exit;
        }

        $row = $this->validateResetToken($token);
        if (!$row) {
            $_SESSION['merchant_reset_error'] = 'リンクが無効または期限切れです。もう一度お試しください。';
            header('Location: /merchant/index.php?page=forgot-password');
            exit;
        }

        // Update password
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->db->prepare(
            "UPDATE merchants SET portal_password = ? WHERE email = ?"
        )->execute([$hash, $row['email']]);

        // Mark token as used
        $this->db->prepare(
            "UPDATE merchant_password_resets SET used_at = NOW() WHERE token = ?"
        )->execute([$token]);

        $_SESSION['merchant_login_error'] = null;
        $_SESSION['merchant_flash'] = ['type' => 'success', 'message' => 'パスワードを変更しました。新しいパスワードでログインしてください。'];
        header('Location: /merchant/index.php?page=login');
        exit;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Returns the reset token row if valid (not used, within 1 hour), or null.
     */
    private function validateResetToken(string $token): ?array
    {
        if (strlen($token) !== 64) return null;

        $st = $this->db->prepare(
            "SELECT * FROM merchant_password_resets
             WHERE token = ? AND used_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
             LIMIT 1"
        );
        $st->execute([$token]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function buildResetEmail(string $name, string $resetUrl): string
    {
        $safeName = htmlspecialchars($name);
        $safeUrl  = htmlspecialchars($resetUrl);
        return <<<HTML
<div style="font-family:'Noto Sans JP',sans-serif;max-width:600px;margin:0 auto;padding:0">
  <div style="background:#1e293b;padding:24px 32px;border-radius:8px 8px 0 0">
    <h1 style="color:#fff;margin:0;font-size:20px">MinaPay Crypto</h1>
    <p style="color:#94a3b8;margin:4px 0 0;font-size:13px">加盟店ポータル</p>
  </div>
  <div style="background:#fff;border:1px solid #e2e8f0;border-top:none;padding:32px;border-radius:0 0 8px 8px">
    <p>{$safeName} 様</p>
    <p>パスワードリセットのリクエストを受け付けました。<br>
    下記のボタンをクリックして、新しいパスワードを設定してください。</p>
    <div style="text-align:center;margin:32px 0">
      <a href="{$safeUrl}"
         style="display:inline-block;padding:14px 32px;background:#2563eb;color:#fff;
                border-radius:8px;font-size:16px;font-weight:600;text-decoration:none;">
        パスワードをリセットする
      </a>
    </div>
    <p style="font-size:13px;color:#64748b">
      ※ このリンクは1時間のみ有効です。<br>
      ※ このメールに心当たりがない場合は、無視してください。
    </p>
    <p style="font-size:12px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:16px;margin-bottom:0">
      MinaPay Crypto 運営事務局
    </p>
  </div>
</div>
HTML;
    }
}
