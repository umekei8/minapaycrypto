<?php
declare(strict_types=1);

/**
 * Merchant Device Controller
 * Merchants can view their registered POS terminals and their API tokens.
 * Device registration/deletion is managed by admin; merchants can only
 * view, regenerate their API token, and update the device location/name.
 */
class MerchantDeviceController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: device list ─────────────────────────────────────────────
    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        $stmt = $this->db->prepare(
            'SELECT d.*,
                    (SELECT COUNT(*) FROM payments p
                     WHERE p.device_id = d.id AND DATE(p.created_at) = CURDATE()) AS today_count,
                    (SELECT SUM(p.amount_jpy) FROM payments p
                     WHERE p.device_id = d.id AND DATE(p.created_at) = CURDATE()) AS today_amount
             FROM devices d
             WHERE d.merchant_id = ?
             ORDER BY d.created_at DESC'
        );
        $stmt->execute([$merchantId]);
        $devices = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $pageTitle  = '端末管理';
        $activePage = 'devices';
        $breadcrumb = '<a href="/merchant/index.php?page=dashboard">ダッシュボード</a> &rsaquo; 端末管理';

        ob_start();
        require MERCHANT_BASE . '/src/View/devices.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── AJAX: Update device name/location ─────────────────────────────
    public function update(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $deviceId   = (int)($_POST['device_id'] ?? 0);
        $name       = trim($_POST['name']     ?? '');
        $location   = trim($_POST['location'] ?? '');

        if (!$name) {
            echo json_encode(['ok' => false, 'error' => '端末名を入力してください。']); return;
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM devices WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$deviceId, $merchantId]);
        if (!$stmt->fetch()) {
            echo json_encode(['ok' => false, 'error' => '端末が見つかりません。']); return;
        }

        $this->db->prepare(
            'UPDATE devices SET name = ?, location = ? WHERE id = ?'
        )->execute([$name, $location ?: null, $deviceId]);

        echo json_encode(['ok' => true, 'message' => '端末情報を更新しました。']);
    }

    // ── AJAX: Regenerate API token ─────────────────────────────────────
    public function regenerateToken(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $deviceId   = (int)($_POST['device_id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT id, name FROM devices WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$deviceId, $merchantId]);
        $device = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$device) {
            echo json_encode(['ok' => false, 'error' => '端末が見つかりません。']); return;
        }

        $newToken = bin2hex(random_bytes(32));
        $this->db->prepare(
            'UPDATE devices SET api_token = ? WHERE id = ?'
        )->execute([$newToken, $deviceId]);

        echo json_encode([
            'ok'        => true,
            'api_token' => $newToken,
            'message'   => "「{$device['name']}」のAPIトークンを再発行しました。端末アプリで設定してください。",
        ]);
    }
}
