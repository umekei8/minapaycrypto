<?php
declare(strict_types=1);

class AgentAuth
{
    private const SESSION_KEY = 'agent_id';
    private const CSRF_KEY    = 'agent_csrf';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public static function login(array $agent): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = $agent['id'];
        $_SESSION['agent_name']      = $agent['name'];
        $_SESSION['agent_email']     = $agent['email'];
        $_SESSION['agent_code']      = $agent['code'];
        $_SESSION['agent_rank']      = $agent['rank'];
        $_SESSION['login_at']        = time();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function check(): bool
    {
        return !empty($_SESSION[self::SESSION_KEY]);
    }

    public static function require(): void
    {
        if (!self::check()) {
            header('Location: /agent/index.php?page=login');
            exit;
        }
    }

    public static function id(): ?int
    {
        return isset($_SESSION[self::SESSION_KEY])
            ? (int)$_SESSION[self::SESSION_KEY]
            : null;
    }

    public static function name(): string
    {
        return $_SESSION['agent_name'] ?? '';
    }

    public static function email(): string
    {
        return $_SESSION['agent_email'] ?? '';
    }

    public static function code(): string
    {
        return $_SESSION['agent_code'] ?? '';
    }

    public static function rank(): string
    {
        return $_SESSION['agent_rank'] ?? '';
    }

    // ─── CSRF ───────────────────────────────────────────────────────────────

    public static function csrfToken(): string
    {
        if (empty($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CSRF_KEY];
    }

    public static function verifyCsrf(string $token): bool
    {
        return !empty($_SESSION[self::CSRF_KEY])
            && hash_equals($_SESSION[self::CSRF_KEY], $token);
    }

    public static function csrfInput(): string
    {
        return '<input type="hidden" name="_csrf" value="'
            . htmlspecialchars(self::csrfToken()) . '">';
    }
}
