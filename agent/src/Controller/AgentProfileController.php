<?php
declare(strict_types=1);

class AgentProfileController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $agentId = AgentAuth::id();

        $stmt = $this->db->prepare(
            'SELECT id, code, name, name_kana, email, phone,
                    zip_code, address, business_type, company, corporation_number,
                    representative_name, representative_kana,
                    contact_name, contact_kana, contact_phone, contact_email,
                    industry, website, rank, status, created_at
             FROM agents WHERE id = ?'
        );
        $stmt->execute([$agentId]);
        $agent = $stmt->fetch(\PDO::FETCH_ASSOC);

        $success = $_SESSION['agent_profile_success'] ?? null;
        $error   = $_SESSION['agent_profile_error']   ?? null;
        unset($_SESSION['agent_profile_success'], $_SESSION['agent_profile_error']);

        ob_start();
        require AGENT_BASE . '/src/View/profile.php';
        $pageBody   = ob_get_clean();
        $pageTitle  = 'プロフィール';
        $activePage = 'profile';
        require AGENT_BASE . '/src/View/layout.php';
    }

    public function updatePost(): void
    {
        $agentId = AgentAuth::id();

        if (!AgentAuth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            exit('CSRF error');
        }

        // Password change
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';

        if ($newPass !== '') {
            if (strlen($newPass) < 8) {
                $_SESSION['agent_profile_error'] = 'パスワードは8文字以上で設定してください。';
                header('Location: /agent/index.php?page=profile');
                exit;
            }
            if ($newPass !== $confirm) {
                $_SESSION['agent_profile_error'] = 'パスワードが一致しません。';
                header('Location: /agent/index.php?page=profile');
                exit;
            }
            $this->db->prepare(
                'UPDATE agents SET portal_password = ? WHERE id = ?'
            )->execute([password_hash($newPass, PASSWORD_DEFAULT), $agentId]);
        }

        // Profile fields (read-only fields like code/rank are not updated here)
        $this->db->prepare(
            'UPDATE agents SET
                phone = ?, zip_code = ?, address = ?,
                contact_name = ?, contact_kana = ?, contact_phone = ?, contact_email = ?,
                website = ?
             WHERE id = ?'
        )->execute([
            trim($_POST['phone'] ?? ''),
            trim($_POST['zip_code'] ?? ''),
            trim($_POST['address'] ?? ''),
            trim($_POST['contact_name'] ?? ''),
            trim($_POST['contact_kana'] ?? ''),
            trim($_POST['contact_phone'] ?? ''),
            trim($_POST['contact_email'] ?? ''),
            trim($_POST['website'] ?? ''),
            $agentId,
        ]);

        $_SESSION['agent_profile_success'] = 'プロフィールを更新しました。';
        header('Location: /agent/index.php?page=profile');
        exit;
    }
}
