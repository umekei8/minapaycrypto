<?php
declare(strict_types=1);

class AgentAuthController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── GET /agent/index.php?page=login ─────────────────────────────────────
    public function loginPage(): void
    {
        if (AgentAuth::check()) {
            header('Location: /agent/index.php?page=dashboard');
            exit;
        }
        $error = $_SESSION['agent_login_error'] ?? null;
        unset($_SESSION['agent_login_error']);
        require AGENT_BASE . '/src/View/login.php';
    }

    // ── POST /agent/index.php?page=login ────────────────────────────────────
    public function loginPost(): void
    {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            $_SESSION['agent_login_error'] = 'メールアドレスとパスワードを入力してください。';
            header('Location: /agent/index.php?page=login');
            exit;
        }

        $stmt = $this->db->prepare(
            'SELECT id, name, email, code, rank, status, portal_password
             FROM agents WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        $agent = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$agent || empty($agent['portal_password']) ||
            !password_verify($password, $agent['portal_password'])) {
            $_SESSION['agent_login_error'] = 'メールアドレスまたはパスワードが正しくありません。';
            header('Location: /agent/index.php?page=login');
            exit;
        }

        if (($agent['status'] ?? '') === 'inactive') {
            $_SESSION['agent_login_error'] = 'このアカウントは無効です。管理者にお問い合わせください。';
            header('Location: /agent/index.php?page=login');
            exit;
        }

        AgentAuth::login($agent);
        header('Location: /agent/index.php?page=dashboard');
        exit;
    }

    // ── Logout ───────────────────────────────────────────────────────────────
    public function logout(): void
    {
        AgentAuth::logout();
        header('Location: /agent/index.php?page=login');
        exit;
    }

    // ── GET /agent/index.php?page=forgot-password ────────────────────────────
    public function forgotPage(): void
    {
        $sent  = !empty($_SESSION['agent_forgot_sent']);
        $error = $_SESSION['agent_forgot_error'] ?? null;
        unset($_SESSION['agent_forgot_sent'], $_SESSION['agent_forgot_error']);
        require AGENT_BASE . '/src/View/forgot_password.php';
    }

    // ── POST /agent/index.php?page=forgot-password ───────────────────────────
    public function forgotPost(): void
    {
        $email = trim($_POST['email'] ?? '');
        if (!$email) {
            $_SESSION['agent_forgot_error'] = 'メールアドレスを入力してください。';
            header('Location: /agent/index.php?page=forgot-password');
            exit;
        }

        // Look up agent (don't reveal existence — always show success)
        $stmt = $this->db->prepare('SELECT id, name FROM agents WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $agent = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($agent) {
            $token     = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

            $this->db->prepare(
                'UPDATE agents SET reset_token = ?, reset_token_expires_at = ? WHERE id = ?'
            )->execute([$token, $expiresAt, $agent['id']]);

            // TODO: send reset email via mailer
            // Mail::send($email, 'パスワードリセット', view('reset_email', ['token' => $token]));
        }

        $_SESSION['agent_forgot_sent'] = true;
        header('Location: /agent/index.php?page=forgot-password');
        exit;
    }

    // ── GET /agent/index.php?page=reset-password ─────────────────────────────
    public function resetPage(): void
    {
        $token = $_GET['token'] ?? '';
        $error = $_SESSION['agent_reset_error'] ?? null;
        unset($_SESSION['agent_reset_error']);

        if (!$token) {
            header('Location: /agent/index.php?page=login');
            exit;
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM agents WHERE reset_token = ? AND reset_token_expires_at > NOW() LIMIT 1'
        );
        $stmt->execute([$token]);
        $valid = $stmt->fetch();

        if (!$valid) {
            $_SESSION['agent_login_error'] = 'リセットリンクが無効または期限切れです。';
            header('Location: /agent/index.php?page=login');
            exit;
        }

        require AGENT_BASE . '/src/View/reset_password.php';
    }

    // ── POST /agent/index.php?page=reset-password ────────────────────────────
    public function resetPost(): void
    {
        $token    = $_POST['token'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['password_confirm'] ?? '';

        if (strlen($password) < 8) {
            $_SESSION['agent_reset_error'] = 'パスワードは8文字以上で設定してください。';
            header('Location: /agent/index.php?page=reset-password&token=' . urlencode($token));
            exit;
        }
        if ($password !== $confirm) {
            $_SESSION['agent_reset_error'] = 'パスワードが一致しません。';
            header('Location: /agent/index.php?page=reset-password&token=' . urlencode($token));
            exit;
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM agents WHERE reset_token = ? AND reset_token_expires_at > NOW() LIMIT 1'
        );
        $stmt->execute([$token]);
        $agent = $stmt->fetch();

        if (!$agent) {
            $_SESSION['agent_login_error'] = 'リセットリンクが無効または期限切れです。';
            header('Location: /agent/index.php?page=login');
            exit;
        }

        $this->db->prepare(
            'UPDATE agents SET portal_password = ?, reset_token = NULL, reset_token_expires_at = NULL WHERE id = ?'
        )->execute([password_hash($password, PASSWORD_DEFAULT), $agent['id']]);

        $_SESSION['agent_login_error'] = 'パスワードを変更しました。新しいパスワードでログインしてください。';
        header('Location: /agent/index.php?page=login');
        exit;
    }
}
