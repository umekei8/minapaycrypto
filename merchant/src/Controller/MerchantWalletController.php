<?php
declare(strict_types=1);

class MerchantWalletController
{
    private \PDO $db;

    // Supported currencies (match Android app config)
    private const CURRENCIES = ['BTC', 'ETH', 'XRP', 'USDT_ERC20', 'USDT_BEP20', 'USDT_TRC20'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $merchantId = MerchantAuth::id();

        // Load existing wallets
        $stmt = $this->db->prepare(
            'SELECT currency, address AS wallet_address, updated_at FROM wallets WHERE merchant_id = ? AND status = ?'
        );
        $stmt->execute([$merchantId, 'active']);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Index by currency
        $wallets = [];
        foreach ($rows as $r) {
            $wallets[$r['currency']] = $r;
        }

        $currencies = self::CURRENCIES;
        $pageTitle  = 'ウォレット管理';
        $activePage = 'wallets';

        ob_start();
        require MERCHANT_BASE . '/src/View/wallets.php';
        $pageBody = ob_get_clean();
        require MERCHANT_BASE . '/src/View/layout.php';
    }

    public function save(): void
    {
        $merchantId = MerchantAuth::id();
        $currency   = strtoupper(trim($_POST['currency'] ?? ''));
        $address    = trim($_POST['address'] ?? '');

        if (!in_array($currency, self::CURRENCIES, true)) {
            echo json_encode(['ok' => false, 'error' => '不正な通貨です。']);
            return;
        }

        // Upsert: insert or update address for this merchant+currency
        $stmt = $this->db->prepare("
            INSERT INTO wallets (merchant_id, currency, address, status, set_by, updated_at)
            VALUES (?, ?, ?, 'active', 'merchant', NOW())
            ON DUPLICATE KEY UPDATE address = VALUES(address), updated_at = NOW(), set_by = 'merchant'
        ");
        $stmt->execute([$merchantId, $currency, $address]);

        echo json_encode(['ok' => true]);
    }
}
