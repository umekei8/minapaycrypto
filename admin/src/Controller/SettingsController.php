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

        // Cache fetched rates to the `rates` table for use by pay.php and API
        $upsert = $this->db->prepare(
            "INSERT INTO rates (currency, rate_jpy, source, fetched_at)
             VALUES (?, ?, 'avg', NOW())
             ON DUPLICATE KEY UPDATE rate_jpy=VALUES(rate_jpy), source='avg', fetched_at=NOW()"
        );
        foreach ($rates as $currency => $info) {
            if ($info['avg'] > 0) {
                $upsert->execute([$currency, (string)$info['avg']]);
            }
        }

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

        $apkHistory = $this->db->query(
            "SELECT r.*, a.username AS uploaded_by_name
             FROM apk_releases r
             LEFT JOIN admins a ON a.id = r.uploaded_by
             ORDER BY r.uploaded_at DESC
             LIMIT 20"
        )->fetchAll();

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

    // ── APK distribution ────────────────────────────────────────────────────
    public function apkUpload(): void
    {
        Auth::requireSuperAdmin();
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            return;
        }

        $file = $_FILES['apk_file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ファイルのアップロードに失敗しました。']);
            return;
        }

        // Validate .apk extension
        $origName = $file['name'];
        if (!str_ends_with(strtolower($origName), '.apk')) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => '.apkファイルのみアップロード可能です。']);
            return;
        }

        // Size limit: 100 MB
        if ($file['size'] > 100 * 1024 * 1024) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ファイルサイズは100MB以下にしてください。']);
            return;
        }

        $version = trim($_POST['apk_version'] ?? '');
        $note    = trim($_POST['apk_note']    ?? '');

        if ($version === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'バージョン番号を入力してください。']);
            return;
        }

        // Store in uploads/apk/
        $uploadDir = BASE_DIR . '/../uploads/apk/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $safeVersion = preg_replace('/[^a-zA-Z0-9._-]/', '', $version);
        $filename    = 'minapay-' . $safeVersion . '-' . date('Ymd') . '.apk';
        $destPath    = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'ファイルの保存に失敗しました。']);
            return;
        }

        $baseUrl     = rtrim($this->getSetting('app_url') ?? '', '/');
        $downloadUrl = $baseUrl . '/uploads/apk/' . $filename;

        $st = $this->db->prepare(
            "INSERT INTO apk_releases (filename, version, file_size, note, download_url, uploaded_by)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $st->execute([$filename, $version, $file['size'], $note ?: null, $downloadUrl, Auth::id()]);

        echo json_encode([
            'success'      => true,
            'message'      => 'APKをアップロードしました。',
            'filename'     => $filename,
            'version'      => $version,
            'download_url' => $downloadUrl,
        ]);
    }

    public function apkDelete(): void
    {
        Auth::requireSuperAdmin();
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => '不正なID。']);
            return;
        }

        $st = $this->db->prepare("SELECT filename FROM apk_releases WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => '見つかりません。']);
            return;
        }

        // Remove physical file
        $filePath = BASE_DIR . '/../uploads/apk/' . $row['filename'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }

        $this->db->prepare("DELETE FROM apk_releases WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true, 'message' => '削除しました。']);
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
