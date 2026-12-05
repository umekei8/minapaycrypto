<?php
declare(strict_types=1);

/**
 * Merchant Settings Controller
 * Handles payment mode, general settings, and profile change requests.
 */
class MerchantSettingsController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function fetchMerchant(): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, code, name, store_name, email, phone, postal_code, address,
                    website, business_type, representative, representative_kana,
                    contact_name, contact_phone, fee_percent, payment_mode, status
             FROM merchants WHERE id = ? LIMIT 1'
        );
        $stmt->execute([MerchantAuth::id()]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    // ── Page: Settings (payment mode + profile) ──────────────────────
    public function index(): void
    {
        $merchant   = $this->fetchMerchant();
        $pageTitle  = '設定';
        $activePage = 'settings';
        $breadcrumb = '<a href="/merchant/index.php?page=dashboard">ダッシュボード</a> &rsaquo; 設定';

        // Pending change requests
        $stmt = $this->db->prepare(
            'SELECT field_name, new_value, status, requested_at
             FROM merchant_change_requests
             WHERE merchant_id = ? AND status = "pending"
             ORDER BY requested_at DESC'
        );
        $stmt->execute([MerchantAuth::id()]);
        $pendingChanges = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        ob_start();
        require MERCHANT_BASE . '/src/View/settings.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    // ── AJAX: Save payment mode ───────────────────────────────────────
    public function savePaymentMode(): void
    {
        header('Content-Type: application/json');
        $mode = $_POST['payment_mode'] ?? '';
        if (!in_array($mode, ['speed', 'normal', 'security'], true)) {
            echo json_encode(['ok' => false, 'error' => '無効なモードです。']);
            return;
        }
        $this->db->prepare('UPDATE merchants SET payment_mode = ? WHERE id = ?')
                 ->execute([$mode, MerchantAuth::id()]);
        echo json_encode(['ok' => true, 'message' => '決済モードを更新しました。']);
    }

    // ── AJAX: Request profile change (goes to admin for approval) ────
    public function requestChange(): void
    {
        header('Content-Type: application/json');
        $merchantId = MerchantAuth::id();
        $merchant   = $this->fetchMerchant();

        $allowed = [
            'store_name', 'phone', 'postal_code', 'address',
            'website', 'contact_name', 'contact_phone',
        ];

        $changes = [];
        foreach ($allowed as $field) {
            $newVal = trim($_POST[$field] ?? '');
            $oldVal = $merchant[$field] ?? '';
            if ($newVal !== $oldVal) {
                $changes[] = ['field' => $field, 'old' => $oldVal, 'new' => $newVal];
            }
        }

        if (empty($changes)) {
            echo json_encode(['ok' => false, 'error' => '変更項目がありません。']);
            return;
        }

        // Cancel any previous pending requests for the same field
        $stmt = $this->db->prepare(
            'UPDATE merchant_change_requests
             SET status = "rejected", review_note = "新しいリクエストに置き換えられました"
             WHERE merchant_id = ? AND status = "pending" AND field_name = ?'
        );

        $ins = $this->db->prepare(
            'INSERT INTO merchant_change_requests
               (merchant_id, field_name, old_value, new_value)
             VALUES (?, ?, ?, ?)'
        );

        foreach ($changes as $c) {
            $stmt->execute([$merchantId, $c['field']]);
            $ins->execute([$merchantId, $c['field'], $c['old'], $c['new']]);
        }

        echo json_encode([
            'ok'      => true,
            'message' => '変更申請を送信しました。管理者の承認をお待ちください。',
            'count'   => count($changes),
        ]);
    }
}
