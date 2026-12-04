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
        require MERCHANT_BASE . '/src/View/forgot_password.php';
    }

    // ── POST /merchant/index.php?page=forgot-password ────────────────────────
    public function forgotPost(): void
    {
        // Placeholder: in production, send reset email
        $email = trim($_POST['email'] ?? '');
        // Always show success to avoid user enumeration
        $_SESSION['merchant_forgot_sent'] = true;
        header('Location: /merchant/index.php?page=forgot-password');
        exit;
    }
}
