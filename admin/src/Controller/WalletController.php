<?php
declare(strict_types=1);

/**
 * WalletController
 * - Operator wallet settings (admin-side receiving addresses per currency)
 * - Merchant wallet list / save (existing functionality preserved)
 */
class WalletController
{
    private \PDO $db;
    private WalletModel $model;

    public function __construct()
    {
        $this->db    = Database::getInstance();
        $this->model = new WalletModel();
    }

    // ── Operator wallet settings page ───────────────────────────────────────
    public function index(): void
    {
        Auth::require();

        // Load operator wallet addresses from settings table
        $currencies = ['BTC', 'ETH', 'XRP', 'SOL', 'JPYC'];
        $operatorWallets = [];
        foreach ($currencies as $cur) {
            $operatorWallets[$cur] = [
                'merchant_address' => $this->getSetting("wallet_{$cur}_merchant") ?? '',
                'operator_address' => $this->getSetting("wallet_{$cur}_operator") ?? '',
                'network'          => $this->getSetting("wallet_{$cur}_network")  ?? $this->defaultNetwork($cur),
            ];
        }

        // Merchant wallets list
        $wallets   = $this->model->allWithMerchant();
        $merchants = (new MerchantModel())->all();

        ob_start();
        require BASE_DIR . '/src/View/wallets.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = 'ウォレット管理';
        $activePage  = 'wallets';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'ウォレット管理'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Save operator wallet addresses ──────────────────────────────────────
    public function saveOperator(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $currencies = ['BTC', 'ETH', 'XRP', 'SOL', 'JPYC'];
        $st = $this->db->prepare(
            "INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?"
        );

        foreach ($currencies as $cur) {
            $merchantAddr = trim($_POST["wallet_{$cur}_merchant"] ?? '');
            $operatorAddr = trim($_POST["wallet_{$cur}_operator"] ?? '');
            $network      = trim($_POST["wallet_{$cur}_network"]  ?? '');

            // Basic address sanity checks (non-empty validation only; full validation is chain-specific)
            foreach ([
                "wallet_{$cur}_merchant" => $merchantAddr,
                "wallet_{$cur}_operator" => $operatorAddr,
                "wallet_{$cur}_network"  => $network,
            ] as $key => $val) {
                if ($val !== '') {
                    $st->execute([$key, $val, $val]);
                }
            }
        }

        // Also sync to Android demo_config style keys so config export works
        $st2 = $this->db->prepare(
            "INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?"
        );
        foreach ($currencies as $cur) {
            $mAddr = trim($_POST["wallet_{$cur}_merchant"] ?? '');
            $oAddr = trim($_POST["wallet_{$cur}_operator"] ?? '');
            if ($mAddr) { $st2->execute(["merchant_" . strtolower($cur) . "_address", $mAddr, $mAddr]); }
            if ($oAddr) { $st2->execute(["operator_" . strtolower($cur) . "_address", $oAddr, $oAddr]); }
        }

        echo json_encode(['success' => true, 'message' => 'ウォレットアドレスを保存しました。']);
    }

    // ── Merchant wallet save (existing) ─────────────────────────────────────
    public function save(): void
    {
        Auth::require();
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) { http_response_code(403); exit; }

        $address = trim($_POST['address'] ?? '');
        if (!$address) { $this->jsonError('アドレスを入力してください。'); return; }

        $this->model->save([
            'merchant_id' => (int)($_POST['merchant_id'] ?? 0),
            'currency'    => $_POST['currency'] ?? '',
            'address'     => $address,
            'label'       => trim($_POST['label'] ?? ''),
            'status'      => $_POST['status'] ?? 'active',
        ]);
        $this->jsonOk(['message' => 'ウォレットアドレスを保存しました。']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────
    private function defaultNetwork(string $currency): string
    {
        return match ($currency) {
            'BTC'  => 'mainnet',
            'ETH'  => 'ERC-20 (mainnet)',
            'XRP'  => 'XRPL mainnet',
            'SOL'  => 'Solana mainnet',
            'JPYC' => 'ERC-20 (mainnet)',
            default => 'mainnet',
        };
    }

    private function getSetting(string $key): ?string
    {
        $st = $this->db->prepare("SELECT `value` FROM settings WHERE `key`=?");
        $st->execute([$key]);
        $r = $st->fetch();
        return $r ? $r['value'] : null;
    }

    private function jsonOk(array $data): void
    {
        header('Content-Type: application/json');
        echo json_encode(['success' => true] + $data);
    }

    private function jsonError(string $msg): void
    {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $msg]);
    }
}
