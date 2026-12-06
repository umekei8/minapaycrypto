<?php
declare(strict_types=1);

/**
 * Admin Change Request Controller
 * Reviews merchant profile change requests (name, email, etc.)
 * submitted via the merchant portal's settings page.
 */
class ChangeRequestController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Page: pending change request list ─────────────────────────────
    public function index(): void
    {
        $status = $_GET['status'] ?? 'pending';
        $allowed = ['pending', 'approved', 'rejected', 'all'];
        if (!in_array($status, $allowed, true)) {
            $status = 'pending';
        }

        $whereStatus = $status === 'all' ? '' : 'AND cr.status = ?';
        $params = $status === 'all' ? [] : [$status];

        $stmt = $this->db->prepare(
            "SELECT cr.*,
                    m.name        AS merchant_name,
                    m.code        AS merchant_code,
                    a.name        AS reviewer_name
             FROM merchant_change_requests cr
             JOIN merchants m ON m.id = cr.merchant_id
             LEFT JOIN admins a ON a.id = cr.reviewed_by
             WHERE 1=1 $whereStatus
             ORDER BY cr.requested_at DESC
             LIMIT 200"
        );
        $stmt->execute($params);
        $requests = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Count by status for tab badges
        $stCount = $this->db->query(
            "SELECT status, COUNT(*) AS cnt
             FROM merchant_change_requests
             GROUP BY status"
        );
        $counts = [];
        foreach ($stCount->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $counts[$r['status']] = (int)$r['cnt'];
        }
        $counts['all'] = array_sum($counts);

        $pageTitle  = '変更申請管理';
        $activePage = 'merchants';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '加盟店管理',     'url' => 'index.php?page=merchants'],
            ['label' => '変更申請管理'],
        ];

        ob_start();
        require BASE_DIR . '/src/View/change_requests.php';
        $pageBody = ob_get_clean();
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── AJAX: list requests for one merchant (merchant detail panel) ───
    public function byMerchant(): void
    {
        header('Content-Type: application/json');
        $merchantId = (int)($_GET['merchant_id'] ?? 0);
        if (!$merchantId) {
            echo json_encode(['ok' => false, 'error' => '不正なリクエストです']);
            return;
        }

        $stmt = $this->db->prepare(
            "SELECT cr.*,
                    a.name AS reviewer_name
             FROM merchant_change_requests cr
             LEFT JOIN admins a ON a.id = cr.reviewed_by
             WHERE cr.merchant_id = ?
             ORDER BY cr.requested_at DESC
             LIMIT 100"
        );
        $stmt->execute([$merchantId]);
        $requests = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode(['ok' => true, 'requests' => $requests]);
    }

    // ── AJAX: approve a request ────────────────────────────────────────
    public function approve(): void
    {
        header('Content-Type: application/json');
        $id   = (int)($_POST['id']   ?? 0);
        $note = trim($_POST['note']  ?? '');

        if (!$id) {
            echo json_encode(['ok' => false, 'error' => '不正なリクエストです']);
            return;
        }

        // Fetch request
        $stmt = $this->db->prepare(
            'SELECT cr.*, m.id AS mid
             FROM merchant_change_requests cr
             JOIN merchants m ON m.id = cr.merchant_id
             WHERE cr.id = ? AND cr.status = "pending"'
        );
        $stmt->execute([$id]);
        $req = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$req) {
            echo json_encode(['ok' => false, 'error' => '申請が見つかりません（処理済みの可能性があります）']);
            return;
        }

        // Apply change to merchants table
        $col  = $req['field_name'];
        $val  = $req['new_value'];

        // Safety: only allow known merchant columns
        // Must match the fields the merchant portal submits
        // (merchant/src/Controller/MerchantSettingsController.php::requestChange)
        $allowedCols = [
            'store_name', 'phone', 'postal_code', 'address',
            'website', 'contact_name', 'contact_phone',
        ];
        if (!in_array($col, $allowedCols, true)) {
            echo json_encode(['ok' => false, 'error' => '許可されていない項目です: ' . htmlspecialchars($col)]);
            return;
        }

        $this->db->beginTransaction();
        try {
            // Update the merchant record
            $upd = $this->db->prepare("UPDATE merchants SET `$col` = ? WHERE id = ?");
            $upd->execute([$val, $req['merchant_id']]);

            // Mark request approved
            $rev = $this->db->prepare(
                'UPDATE merchant_change_requests
                 SET status = "approved", reviewed_by = ?, reviewed_at = NOW(), review_note = ?
                 WHERE id = ?'
            );
            $rev->execute([Auth::id(), $note, $id]);

            $this->db->commit();
            echo json_encode(['ok' => true, 'message' => '申請を承認しました']);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            echo json_encode(['ok' => false, 'error' => 'DB更新エラー: ' . $e->getMessage()]);
        }
    }

    // ── AJAX: reject a request ─────────────────────────────────────────
    public function reject(): void
    {
        header('Content-Type: application/json');
        $id   = (int)($_POST['id']   ?? 0);
        $note = trim($_POST['note']  ?? '');

        if (!$id) {
            echo json_encode(['ok' => false, 'error' => '不正なリクエストです']);
            return;
        }

        if ($note === '') {
            echo json_encode(['ok' => false, 'error' => '却下理由を入力してください']);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM merchant_change_requests WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            echo json_encode(['ok' => false, 'error' => '申請が見つかりません（処理済みの可能性があります）']);
            return;
        }

        $rev = $this->db->prepare(
            'UPDATE merchant_change_requests
             SET status = "rejected", reviewed_by = ?, reviewed_at = NOW(), review_note = ?
             WHERE id = ?'
        );
        $rev->execute([Auth::id(), $note, $id]);

        echo json_encode(['ok' => true, 'message' => '申請を却下しました']);
    }
}
