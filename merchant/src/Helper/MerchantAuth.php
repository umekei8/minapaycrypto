<?php
declare(strict_types=1);

class MerchantAuth
{
    private const SESSION_KEY = 'merchant_id';
    private const CSRF_KEY    = 'merchant_csrf';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public static function login(array $merchant): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY]  = $merchant['id'];
        $_SESSION['merchant_name']    = $merchant['store_name'] ?: $merchant['name'];
        $_SESSION['merchant_email']   = $merchant['email'];
        $_SESSION['merchant_code']    = $merchant['code'];
        $_SESSION['login_at']         = time();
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
            header('Location: /merchant/index.php?page=login');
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
        return $_SESSION['merchant_name'] ?? '';
    }

    public static function email(): string
    {
        return $_SESSION['merchant_email'] ?? '';
    }

    public static function code(): string
    {
        return $_SESSION['merchant_code'] ?? '';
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
