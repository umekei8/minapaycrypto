<?php
declare(strict_types=1);

class SettingsController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── 為替レートページ ───────────────────────────────────────────────────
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

    // ── 設定ページ ─────────────────────────────────────────────────────────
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

    // ── 設定保存 ──────────────────────────────────────────────────────────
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
