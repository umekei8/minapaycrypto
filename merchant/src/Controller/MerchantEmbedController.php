<?php
declare(strict_types=1);

/**
 * Merchant Embed Controller
 * Merchants can generate HTML payment button snippets (modal or redirect mode)
 * to embed on their own websites.
 */
class MerchantEmbedController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: embed config list ───────────────────────────────────────
    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        $stmt = $this->db->prepare(
            'SELECT * FROM merchant_embed_configs WHERE merchant_id = ? ORDER BY created_at DESC'
        );
        $stmt->execute([$merchantId]);
        $configs = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Payment base URL for generating snippets
        $stSetting = $this->db->prepare(
            "SELECT value FROM settings WHERE key_name = 'payment_base_url' LIMIT 1"
        );
        $stSetting->execute();
        $payBaseUrl = $stSetting->fetchColumn() ?: 'https://pay.example.com';

        $currencies = ['BTC', 'ETH', 'XRP', 'SOL', 'JPYC'];

        $pageTitle  = 'HTMLタグ決済';
        $activePage = 'embed';
        $breadcrumb = '<a href="/merchant/index.php?page=dashboard">ダッシュボード</a> &rsaquo; HTMLタグ決済';

        ob_start();
        require MERCHANT_BASE . '/src/View/embed.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── AJAX: Create embed config ─────────────────────────────────────
    public function create(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();

        $name        = trim($_POST['name']         ?? '');
        $amountJpy   = $_POST['amount_jpy']        ?? '';
        $currency    = $_POST['currency']           ?? '';
        $buttonLabel = trim($_POST['button_label']  ?? '暗号資産で支払う');
        $buttonColor = trim($_POST['button_color']  ?? '#c0392b');
        $mode        = $_POST['mode']               ?? 'modal';
        $successUrl  = trim($_POST['success_url']   ?? '');
        $cancelUrl   = trim($_POST['cancel_url']    ?? '');

        if (!$name) {
            echo json_encode(['ok' => false, 'error' => '設定名を入力してください。']); return;
        }
        if (!in_array($mode, ['modal', 'redirect'], true)) {
            echo json_encode(['ok' => false, 'error' => '無効なモードです。']); return;
        }

        // Validate / sanitize
        $amountJpy = $amountJpy !== '' ? (int)$amountJpy : null;
        if ($amountJpy !== null && $amountJpy <= 0) {
            echo json_encode(['ok' => false, 'error' => '金額は1以上を指定してください。']); return;
        }
        $validCurrencies = ['BTC', 'ETH', 'XRP', 'SOL', 'JPYC'];
        $currency = in_array($currency, $validCurrencies, true) ? $currency : null;

        // Sanitize color
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $buttonColor)) {
            $buttonColor = '#c0392b';
        }

        // Generate a unique public embed key
        $embedKey = bin2hex(random_bytes(24));

        $ins = $this->db->prepare(
            'INSERT INTO merchant_embed_configs
               (merchant_id, name, amount_jpy, currency, button_label,
                button_color, mode, success_url, cancel_url, embed_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $merchantId, $name, $amountJpy, $currency, $buttonLabel,
            $buttonColor, $mode, $successUrl ?: null, $cancelUrl ?: null, $embedKey,
        ]);
        $configId = (int)$this->db->lastInsertId();

        echo json_encode([
            'ok'        => true,
            'config_id' => $configId,
            'embed_key' => $embedKey,
            'message'   => "「{$name}」の埋め込みコードを生成しました。",
        ]);
    }

    // ── AJAX: Toggle active ───────────────────────────────────────────
    public function toggle(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $configId   = (int)($_POST['config_id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT id, active FROM merchant_embed_configs WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$configId, $merchantId]);
        $config = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$config) {
            echo json_encode(['ok' => false, 'error' => '設定が見つかりません。']); return;
        }

        $newActive = $config['active'] ? 0 : 1;
        $this->db->prepare(
            'UPDATE merchant_embed_configs SET active = ? WHERE id = ?'
        )->execute([$newActive, $configId]);

        echo json_encode([
            'ok'     => true,
            'active' => $newActive,
            'message' => $newActive ? '有効化しました。' : '無効化しました。',
        ]);
    }

    // ── AJAX: Delete config ───────────────────────────────────────────
    public function delete(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $configId   = (int)($_POST['config_id'] ?? 0);

        $stmt = $this->db->prepare(
            'SELECT id FROM merchant_embed_configs WHERE id = ? AND merchant_id = ? LIMIT 1'
        );
        $stmt->execute([$configId, $merchantId]);
        if (!$stmt->fetch()) {
            echo json_encode(['ok' => false, 'error' => '設定が見つかりません。']); return;
        }

        $this->db->prepare('DELETE FROM merchant_embed_configs WHERE id = ?')->execute([$configId]);
        echo json_encode(['ok' => true, 'message' => '削除しました。']);
    }
}
