<?php
declare(strict_types=1);

class SettingsController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Exchange rate page ────────────────────────────────────────────────
    public function rates(): void
    {
        $supported = $this->getSupportedCurrencies();
        $rates     = RateService::fetchRates($supported);
        $markup    = (float)($this->getSetting('rate_markup_percent') ?? 1.0);

        ob_start();
        require BASE_DIR . '/src/View/rates.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = '為替レート';
        $activePage  = 'rates';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'為替レート'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Settings page ─────────────────────────────────────────────────────
    public function index(): void
    {
        $settings = [];
        foreach ($this->db->query("SELECT `key`, `value` FROM settings ORDER BY `key`")->fetchAll() as $row) {
            $settings[$row['key']] = $row['value'];
        }

        ob_start();
        require BASE_DIR . '/src/View/settings.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = '設定';
        $activePage  = 'settings';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'設定'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Save settings ─────────────────────────────────────────────────────
    public function save(): void
    {
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit('CSRF error');
        }

        $allowed = [
            'default_fee_percent', 'rate_markup_percent', 'payment_timeout_minutes',
            'min_payment_jpy', 'coingecko_api_key', 'notify_email',
            'notify_on_fail', 'notify_on_rate_spike', 'notify_daily_report',
            'notify_new_merchant', 'supported_currencies',
        ];

        $st = $this->db->prepare("INSERT INTO settings (`key`, `value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?");

        foreach ($allowed as $key) {
            if (isset($_POST[$key])) {
                $val = trim($_POST[$key]);
                $st->execute([$key, $val, $val]);
            }
        }

        $_SESSION['flash'] = ['type' => 'success', 'message' => '設定を保存しました。'];
        header('Location: index.php?page=settings');
        exit;
    }

    // ── SMTP settings page ────────────────────────────────────────────────
    public function smtpSettings(): void
    {
        Auth::requireSuperAdmin();

        $smtp = MailService::loadConfig();

        ob_start();
        require BASE_DIR . '/src/View/smtp_settings.php';
        $pageBody    = ob_get_clean();
        $pageTitle   = 'SMTP設定';
        $activePage  = 'smtp-settings';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => 'システム管理',  'url' => 'index.php?page=db-migrate'],
            ['label' => 'SMTP設定'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Save SMTP settings ────────────────────────────────────────────────
    public function smtpSettingsSave(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit('CSRF error');
        }

        $keys = [
            'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass',
            'smtp_encryption', 'smtp_from_email', 'smtp_from_name',
        ];

        foreach ($keys as $key) {
            $val = trim($_POST[$key] ?? '');
            $st  = $this->db->prepare(
                "INSERT INTO settings (`key`,`value`) VALUES (?,?)
                 ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)"
            );
            $st->execute([$key, $val]);
        }

        echo json_encode(['success' => true, 'message' => 'SMTP設定を保存しました。']);
    }

    // ── Send SMTP test email ──────────────────────────────────────────────
    public function smtpTest(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit;
        }

        $to = trim($_POST['to'] ?? '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => '有効なメールアドレスを入力してください。']);
            return;
        }

        try {
            MailService::sendTest($to);
            echo json_encode(['success' => true, 'message' => 'テストメールを送信しました。']);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ── Helpers ─────────────────────────────────────────────────────────────
    private function getSupportedCurrencies(): array
    {
        $v = $this->getSetting('supported_currencies') ?? 'BTC,ETH,XRP'; // USDT removed per Japanese regulations
        return array_map('trim', explode(',', $v));
    }

    private function getSetting(string $key): ?string
    {
        $st = $this->db->prepare("SELECT `value` FROM settings WHERE `key`=?");
        $st->execute([$key]);
        $r = $st->fetch();
        return $r ? $r['value'] : null;
    }

}
