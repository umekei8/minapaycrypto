<?php
declare(strict_types=1);

class MerchantProfileController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function fetchMerchant(): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, store_name, email, code, phone, address, status, created_at
             FROM merchants WHERE id = ? LIMIT 1'
        );
        $stmt->execute([MerchantAuth::id()]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    public function index(): void
    {
        $merchant   = $this->fetchMerchant();
        $success    = $_SESSION['merchant_profile_success'] ?? null;
        $error      = $_SESSION['merchant_profile_error']   ?? null;
        unset($_SESSION['merchant_profile_success'], $_SESSION['merchant_profile_error']);

        $pageTitle  = 'プロフィール';
        $activePage = 'profile';

        ob_start();
        require MERCHANT_BASE . '/src/View/profile.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    public function save(): void
    {
        $merchantId = MerchantAuth::id();
        $storeName  = trim($_POST['store_name'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $address    = trim($_POST['address'] ?? '');

        if (!$storeName) {
            echo json_encode(['ok' => false, 'error' => '店舗名は必須です。']);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE merchants SET store_name = ?, phone = ?, address = ? WHERE id = ?'
        );
        $stmt->execute([$storeName, $phone, $address, $merchantId]);

        // Update session name
        $_SESSION['merchant_name'] = $storeName;
        echo json_encode(['ok' => true]);
    }

    public function changePassword(): void
    {
        $merchantId  = MerchantAuth::id();
        $currentPw   = $_POST['current_password'] ?? '';
        $newPw       = $_POST['new_password'] ?? '';
        $confirmPw   = $_POST['confirm_password'] ?? '';

        if (!$currentPw || !$newPw || !$confirmPw) {
            echo json_encode(['ok' => false, 'error' => 'すべての項目を入力してください。']);
            return;
        }

        if ($newPw !== $confirmPw) {
            echo json_encode(['ok' => false, 'error' => '新しいパスワードが一致しません。']);
            return;
        }

        if (strlen($newPw) < 8) {
            echo json_encode(['ok' => false, 'error' => 'パスワードは8文字以上にしてください。']);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT portal_password FROM merchants WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$merchantId]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($currentPw, $hash)) {
            echo json_encode(['ok' => false, 'error' => '現在のパスワードが正しくありません。']);
            return;
        }

        $newHash = password_hash($newPw, PASSWORD_BCRYPT);
        $this->db->prepare('UPDATE merchants SET portal_password = ? WHERE id = ?')
                 ->execute([$newHash, $merchantId]);

        echo json_encode(['ok' => true]);
    }
}
