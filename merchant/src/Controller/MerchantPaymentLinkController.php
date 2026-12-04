<?php
declare(strict_types=1);

class MerchantPaymentLinkController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── GET ?page=payment-links ──────────────────────────────────────────
    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        $stmt = $this->db->prepare(
            "SELECT pl.*,
                    (SELECT COUNT(*) FROM payments p WHERE p.payment_link_id = pl.id) AS payment_count,
                    (SELECT COALESCE(SUM(p.amount_jpy),0) FROM payments p
                     WHERE p.payment_link_id = pl.id AND p.status='confirmed') AS total_jpy
             FROM payment_links pl
             WHERE pl.merchant_id = ?
             ORDER BY pl.created_at DESC"
        );
        $stmt->execute([$merchantId]);
        $links = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Build base URL from settings
        $baseUrl = $this->baseUrl();
        foreach ($links as &$link) {
            $link['public_url'] = $baseUrl . '/pay.php?token=' . $link['token'];
        }
        unset($link);

        $pageTitle  = '決済リンク';
        $activePage = 'payment-links';

        ob_start();
        require MERCHANT_BASE . '/src/View/payment_links.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── POST ?page=payment-link-create ──────────────────────────────────
    public function create(): void
    {
        $merchantId = MerchantAuth::id();

        $title       = trim($_POST['title']       ?? '');
        $description = trim($_POST['description'] ?? '');
        $amountJpy   = (int)($_POST['amount_jpy'] ?? 0);
        $currency    = strtoupper(trim($_POST['currency'] ?? 'BTC'));
        $maxUses     = ($_POST['max_uses'] ?? '') !== '' ? (int)$_POST['max_uses'] : null;
        $expiresAt   = trim($_POST['expires_at'] ?? '') ?: null;

        if (!$title) {
            echo json_encode(['ok' => false, 'error' => 'タイトルは必須です。']);
            return;
        }

        if ($amountJpy < 100) {
            echo json_encode(['ok' => false, 'error' => '金額は100円以上を設定してください。']);
            return;
        }

        $allowed = ['BTC', 'ETH', 'XRP'];
        if (!in_array($currency, $allowed, true)) {
            $currency = 'BTC';
        }

        $token = bin2hex(random_bytes(16));

        $stmt = $this->db->prepare(
            "INSERT INTO payment_links
               (merchant_id, token, title, description, amount_jpy, currency, max_uses, expires_at, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())"
        );
        $stmt->execute([
            $merchantId,
            $token,
            $title,
            $description ?: null,
            $amountJpy,
            $currency,
            $maxUses,
            $expiresAt,
        ]);

        $id  = $this->db->lastInsertId();
        $url = $this->baseUrl() . '/pay.php?token=' . $token;

        echo json_encode(['ok' => true, 'id' => $id, 'token' => $token, 'url' => $url]);
    }

    // ── POST ?page=payment-link-toggle ──────────────────────────────────
    public function toggle(): void
    {
        $merchantId = MerchantAuth::id();
        $id         = (int)($_POST['id'] ?? 0);

        $stmt = $this->db->prepare(
            "SELECT id, status FROM payment_links WHERE id = ? AND merchant_id = ?"
        );
        $stmt->execute([$id, $merchantId]);
        $link = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$link) {
            echo json_encode(['ok' => false, 'error' => '見つかりません。']);
            return;
        }

        $newStatus = $link['status'] === 'active' ? 'inactive' : 'active';
        $this->db->prepare("UPDATE payment_links SET status = ? WHERE id = ?")
                 ->execute([$newStatus, $id]);

        echo json_encode(['ok' => true, 'status' => $newStatus]);
    }

    // ── POST ?page=payment-link-delete ──────────────────────────────────
    public function delete(): void
    {
        $merchantId = MerchantAuth::id();
        $id         = (int)($_POST['id'] ?? 0);

        $stmt = $this->db->prepare(
            "SELECT id FROM payment_links WHERE id = ? AND merchant_id = ?"
        );
        $stmt->execute([$id, $merchantId]);
        if (!$stmt->fetch()) {
            echo json_encode(['ok' => false, 'error' => '見つかりません。']);
            return;
        }

        $this->db->prepare("UPDATE payment_links SET status = 'deleted' WHERE id = ?")
                 ->execute([$id]);

        echo json_encode(['ok' => true]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────
    private function baseUrl(): string
    {
        $st = $this->db->prepare("SELECT `value` FROM settings WHERE `key` = 'app_url' LIMIT 1");
        $st->execute();
        $url = $st->fetchColumn();
        return $url ? rtrim($url, '/') : '';
    }
}
