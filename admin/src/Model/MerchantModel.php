<?php
declare(strict_types=1);

class MerchantModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT * FROM merchants ORDER BY created_at DESC'
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM merchants WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function findBySlug(string $slug): ?array
    {
        $st = $this->db->prepare('SELECT * FROM merchants WHERE slug = ?');
        $st->execute([$slug]);
        return $st->fetch() ?: null;
    }

    public function create(array $data): int
    {
        $code  = $this->nextCode();
        $token = $this->generateToken();

        $st = $this->db->prepare('
            INSERT INTO merchants (
                code, name, name_kana, business_type, corporate_number,
                representative, representative_kana,
                email, phone, postal_code, address, website,
                business_category,
                contact_name, contact_name_kana, contact_phone,
                store_name, store_name_kana,
                products_services, sales_channels,
                monthly_volume_jpy, avg_ticket_jpy,
                requested_methods, terminal_requested, terminal_count,
                fee_percent, api_token, memo
            ) VALUES (
                :code, :name, :name_kana, :business_type, :corporate_number,
                :representative, :representative_kana,
                :email, :phone, :postal_code, :address, :website,
                :business_category,
                :contact_name, :contact_name_kana, :contact_phone,
                :store_name, :store_name_kana,
                :products_services, :sales_channels,
                :monthly_volume_jpy, :avg_ticket_jpy,
                :requested_methods, :terminal_requested, :terminal_count,
                :fee, :token, :memo
            )
        ');
        $st->execute([
            ':code'               => $code,
            ':name'               => $data['name'],
            ':name_kana'          => $data['name_kana'] ?? null,
            ':business_type'      => $data['business_type'] ?? 'individual',
            ':corporate_number'   => $data['corporate_number'] ?? null,
            ':representative'     => $data['representative'] ?? null,
            ':representative_kana'=> $data['representative_kana'] ?? null,
            ':email'              => $data['email'],
            ':phone'              => $data['phone'] ?? null,
            ':postal_code'        => $data['postal_code'] ?? null,
            ':address'            => $data['address'] ?? null,
            ':website'            => $data['website'] ?? null,
            ':business_category'  => $data['business_category'] ?? null,
            ':contact_name'       => $data['contact_name'] ?? null,
            ':contact_name_kana'  => $data['contact_name_kana'] ?? null,
            ':contact_phone'      => $data['contact_phone'] ?? null,
            ':store_name'         => $data['store_name'] ?? null,
            ':store_name_kana'    => $data['store_name_kana'] ?? null,
            ':products_services'  => $data['products_services'] ?? null,
            ':sales_channels'     => $data['sales_channels'] ?? null,
            ':monthly_volume_jpy' => $data['monthly_volume_jpy'] ?? null,
            ':avg_ticket_jpy'     => $data['avg_ticket_jpy'] ?? null,
            ':requested_methods'  => $data['requested_methods'] ?? null,
            ':terminal_requested' => $data['terminal_requested'] ?? 0,
            ':terminal_count'     => $data['terminal_count'] ?? 1,
            ':fee'                => $data['fee_percent'] ?? 6.50,
            ':token'              => $token,
            ':memo'               => $data['memo'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $st = $this->db->prepare('
            UPDATE merchants
            SET name=:name, name_kana=:name_kana,
                business_type=:business_type, corporate_number=:corporate_number,
                representative=:representative, representative_kana=:representative_kana,
                email=:email, phone=:phone, postal_code=:postal_code,
                address=:address, website=:website, business_category=:business_category,
                contact_name=:contact_name, contact_name_kana=:contact_name_kana,
                contact_phone=:contact_phone,
                store_name=:store_name, store_name_kana=:store_name_kana,
                products_services=:products_services, sales_channels=:sales_channels,
                monthly_volume_jpy=:monthly_volume_jpy, avg_ticket_jpy=:avg_ticket_jpy,
                requested_methods=:requested_methods,
                terminal_requested=:terminal_requested, terminal_count=:terminal_count,
                fee_percent=:fee, memo=:memo
            WHERE id=:id
        ');
        $st->execute([
            ':name'               => $data['name'],
            ':name_kana'          => $data['name_kana'] ?? null,
            ':business_type'      => $data['business_type'] ?? 'individual',
            ':corporate_number'   => $data['corporate_number'] ?? null,
            ':representative'     => $data['representative'] ?? null,
            ':representative_kana'=> $data['representative_kana'] ?? null,
            ':email'              => $data['email'],
            ':phone'              => $data['phone'] ?? null,
            ':postal_code'        => $data['postal_code'] ?? null,
            ':address'            => $data['address'] ?? null,
            ':website'            => $data['website'] ?? null,
            ':business_category'  => $data['business_category'] ?? null,
            ':contact_name'       => $data['contact_name'] ?? null,
            ':contact_name_kana'  => $data['contact_name_kana'] ?? null,
            ':contact_phone'      => $data['contact_phone'] ?? null,
            ':store_name'         => $data['store_name'] ?? null,
            ':store_name_kana'    => $data['store_name_kana'] ?? null,
            ':products_services'  => $data['products_services'] ?? null,
            ':sales_channels'     => $data['sales_channels'] ?? null,
            ':monthly_volume_jpy' => $data['monthly_volume_jpy'] ?? null,
            ':avg_ticket_jpy'     => $data['avg_ticket_jpy'] ?? null,
            ':requested_methods'  => $data['requested_methods'] ?? null,
            ':terminal_requested' => $data['terminal_requested'] ?? 0,
            ':terminal_count'     => $data['terminal_count'] ?? 1,
            ':fee'                => $data['fee_percent'] ?? 6.50,
            ':memo'               => $data['memo'] ?? null,
            ':id'                 => $id,
        ]);
    }

    public function stats(int $id): array
    {
        $st = $this->db->prepare('
            SELECT
                COUNT(*)                             AS total_count,
                COALESCE(SUM(amount_jpy),0)          AS total_jpy,
                SUM(status = "confirmed")            AS confirmed_count,
                SUM(status = "failed")               AS failed_count
            FROM payments
            WHERE merchant_id = ?
              AND YEAR(created_at) = YEAR(CURDATE())
              AND MONTH(created_at) = MONTH(CURDATE())
        ');
        $st->execute([$id]);
        return $st->fetch() ?: [];
    }

    public function deviceCount(int $id): int
    {
        $st = $this->db->prepare(
            "SELECT COUNT(*) FROM devices WHERE merchant_id=? AND status != 'disabled'"
        );
        $st->execute([$id]);
        return (int)$st->fetchColumn();
    }

    // ── Document (file upload) methods ─────────────────────────────────────

    /**
     * Save an uploaded document record and move file to storage.
     * Returns the new document id, or throws on failure.
     */
    public function saveDocument(
        int    $merchantId,
        string $docType,
        array  $file,       // $_FILES element
        int    $uploadedById,
        string $uploadedByRole = 'admin'
    ): int {
        $allowed = ['image/jpeg','image/png','image/gif','application/pdf'];
        if (!in_array($file['type'], $allowed, true)) {
            throw new \InvalidArgumentException('不正なファイル形式です。PDF/JPG/PNG/GIF のみ対応しています。');
        }
        $maxBytes = 10 * 1024 * 1024; // 10 MB
        if ($file['size'] > $maxBytes) {
            throw new \InvalidArgumentException('ファイルサイズが10MBを超えています。');
        }

        $ext        = pathinfo($file['name'], PATHINFO_EXTENSION);
        $stored     = bin2hex(random_bytes(16)) . '.' . strtolower($ext);
        $uploadDir  = BASE_DIR . '/storage/merchant_docs/' . $merchantId;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0750, true);
        }
        $dest = $uploadDir . '/' . $stored;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            throw new \RuntimeException('ファイルの保存に失敗しました。');
        }

        $st = $this->db->prepare('
            INSERT INTO merchant_documents
                (merchant_id, doc_type, original_name, stored_name, mime_type, file_size, uploaded_by, uploaded_by_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $st->execute([
            $merchantId,
            $docType,
            $file['name'],
            $stored,
            $file['type'],
            $file['size'],
            $uploadedByRole,
            $uploadedById,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Return all documents for a merchant, newest first. */
    public function getDocuments(int $merchantId): array
    {
        $st = $this->db->prepare(
            'SELECT * FROM merchant_documents WHERE merchant_id=? ORDER BY created_at DESC'
        );
        $st->execute([$merchantId]);
        return $st->fetchAll();
    }

    /** Delete a document record and its file on disk. */
    public function deleteDocument(int $docId, int $merchantId): void
    {
        $st = $this->db->prepare(
            'SELECT * FROM merchant_documents WHERE id=? AND merchant_id=?'
        );
        $st->execute([$docId, $merchantId]);
        $doc = $st->fetch();
        if (!$doc) return;

        $path = BASE_DIR . '/storage/merchant_docs/' . $merchantId . '/' . $doc['stored_name'];
        if (file_exists($path)) {
            @unlink($path);
        }
        $del = $this->db->prepare('DELETE FROM merchant_documents WHERE id=?');
        $del->execute([$docId]);
    }

    // ── Private helpers ────────────────────────────────────────────────────

    private function nextCode(): string
    {
        $row = $this->db->query(
            "SELECT code FROM merchants ORDER BY id DESC LIMIT 1"
        )->fetch();
        if (!$row) return 'M001';
        $n = (int)ltrim(substr($row['code'], 1), '0') + 1;
        return 'M' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    private function generateToken(): string
    {
        return 'mp_live_' . bin2hex(random_bytes(16));
    }
}
