<?php
declare(strict_types=1);

/**
 * AdminController
 * - Sub-admin (staff) management  → GET  ?page=admins
 * - Database migration runner     → GET  ?page=db-migrate
 */
class AdminController
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Sub-admin list ──────────────────────────────────────────────────────
    public function index(): void
    {
        Auth::require();

        $admins = $this->db->query(
            "SELECT id, name, email, role, status, last_login_at, created_at
               FROM admins
              ORDER BY role ASC, created_at ASC"
        )->fetchAll();

        ob_start();
        require BASE_DIR . '/src/View/admins.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = '担当者管理';
        $activePage  = 'admins';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'担当者管理'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Create / update sub-admin ───────────────────────────────────────────
    public function save(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role  = in_array($_POST['role'] ?? '', ['super', 'admin', 'viewer']) ? $_POST['role'] : 'admin';
        $pw    = $_POST['password'] ?? '';

        if (!$name || !$email) {
            echo json_encode(['success' => false, 'message' => '名前とメールアドレスは必須です。']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'メールアドレスの形式が正しくありません。']);
            exit;
        }

        try {
            if ($id > 0) {
                // Update existing
                if ($pw !== '') {
                    if (strlen($pw) < 8) {
                        echo json_encode(['success' => false, 'message' => 'パスワードは8文字以上が必要です。']);
                        exit;
                    }
                    $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
                    $st = $this->db->prepare(
                        "UPDATE admins SET name=?, email=?, role=?, password=? WHERE id=?"
                    );
                    $st->execute([$name, $email, $role, $hash, $id]);
                } else {
                    $st = $this->db->prepare(
                        "UPDATE admins SET name=?, email=?, role=? WHERE id=?"
                    );
                    $st->execute([$name, $email, $role, $id]);
                }
                echo json_encode(['success' => true, 'message' => '担当者情報を更新しました。']);
            } else {
                // Create new
                if (strlen($pw) < 8) {
                    echo json_encode(['success' => false, 'message' => '初期パスワードは8文字以上が必要です。']);
                    exit;
                }
                $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
                $st = $this->db->prepare(
                    "INSERT INTO admins (name, email, password, role, status) VALUES (?,?,?,?,'active')"
                );
                $st->execute([$name, $email, $hash, $role]);
                echo json_encode(['success' => true, 'message' => '担当者を追加しました。']);
            }
        } catch (\PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                echo json_encode(['success' => false, 'message' => 'そのメールアドレスは既に使用されています。']);
            } else {
                echo json_encode(['success' => false, 'message' => 'DBエラー: ' . $e->getMessage()]);
            }
        }
    }

    // ── Toggle active / inactive ────────────────────────────────────────────
    public function toggleStatus(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);

        // Cannot deactivate yourself
        if ($id === Auth::id()) {
            echo json_encode(['success' => false, 'message' => '自分自身を無効化することはできません。']);
            exit;
        }

        $st = $this->db->prepare("SELECT status FROM admins WHERE id=?");
        $st->execute([$id]);
        $admin = $st->fetch();
        if (!$admin) {
            echo json_encode(['success' => false, 'message' => '担当者が見つかりません。']);
            exit;
        }

        $newStatus = $admin['status'] === 'active' ? 'inactive' : 'active';
        $this->db->prepare("UPDATE admins SET status=? WHERE id=?")->execute([$newStatus, $id]);
        $label = $newStatus === 'active' ? '有効' : '無効';
        echo json_encode(['success' => true, 'message' => "担当者を{$label}にしました。", 'status' => $newStatus]);
    }

    // ── Delete sub-admin ────────────────────────────────────────────────────
    public function delete(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);

        if ($id === Auth::id()) {
            echo json_encode(['success' => false, 'message' => '自分自身を削除することはできません。']);
            exit;
        }

        $this->db->prepare("DELETE FROM admins WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true, 'message' => '担当者を削除しました。']);
    }

    // ── DB Migration runner ─────────────────────────────────────────────────
    public function dbMigrate(): void
    {
        Auth::requireSuperAdmin();

        $history = $this->getMigrationHistory();

        ob_start();
        require BASE_DIR . '/src/View/db_migrate.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = 'DBマイグレーション';
        $activePage  = 'db-migrate';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'システム管理'],
            ['label'=>'DBマイグレーション'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    public function dbMigrateRun(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $sqlRaw = trim($_POST['sql'] ?? '');
        if (!$sqlRaw) {
            echo json_encode(['success' => false, 'message' => 'SQLが空です。']);
            exit;
        }

        // Safety: allow only DDL + DML on own schema; forbid DROP DATABASE / TRUNCATE admins etc.
        $forbidden = ['drop database', 'drop schema', 'truncate admins'];
        $lowerSql  = strtolower($sqlRaw);
        foreach ($forbidden as $f) {
            if (str_contains($lowerSql, $f)) {
                echo json_encode(['success' => false, 'message' => "危険なSQL: \"{$f}\" は使用できません。"]);
                exit;
            }
        }

        // Set execution time limit for DDL/DML
        set_time_limit(60);

        // Split by semicolon and execute each statement individually (no transaction — DDL auto-commits in MySQL)
        $statements = array_filter(array_map('trim', explode(';', $sqlRaw)));
        $log        = [];

        try {
            foreach ($statements as $stmt) {
                if (!$stmt) continue;
                $preview = strlen($stmt) > 80 ? substr($stmt, 0, 80) . '…' : $stmt;
                $firstWord = strtolower(strtok(ltrim($stmt), " \t\n\r"));
                if ($firstWord === 'select' || $firstWord === 'show' || $firstWord === 'describe' || $firstWord === 'explain') {
                    // Use query() and fetchAll() for SELECT-like statements to avoid unbuffered query errors
                    $st = $this->db->query($stmt);
                    $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
                    $log[] = "✓ [SELECT] " . $preview . " → " . count($rows) . " rows";
                    // Append result rows (up to 50) to log for inspection
                    foreach (array_slice($rows, 0, 50) as $row) {
                        $log[] = "  " . json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                } else {
                    $this->db->exec($stmt);
                    $log[] = "✓ " . $preview;
                }
            }
        } catch (\PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'エラー: ' . $e->getMessage(), 'log' => $log]);
            exit;
        }

        // Record in settings as migration history (include preset key when provided)
        $presetKey = trim($_POST['preset_key'] ?? '');
        $keyPart   = $presetKey ? " [{$presetKey}]" : '';
        $entry     = date('Y-m-d H:i:s') . ' by admin#' . Auth::id() . $keyPart . ' (' . count($statements) . ' statements)';
        $existing  = $this->getSetting('migration_history') ?? '';
        $newHistory = $entry . "\n" . $existing;
        $this->db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('migration_history',?) ON DUPLICATE KEY UPDATE `value`=?")
            ->execute([$newHistory, $newHistory]);

        echo json_encode(['success' => true, 'message' => count($statements) . '件のSQL文を実行しました。', 'log' => $log]);
    }

    // ── System management page (ZIP deploy + DB migrate unified) ───────────
    public function systemManage(): void
    {
        Auth::requireSuperAdmin();
        $history = $this->getMigrationHistory();

        ob_start();
        require BASE_DIR . '/src/View/system_manage.php';
        $pageBody   = ob_get_clean();
        $pageTitle   = 'システム管理';
        $activePage  = 'system-manage';
        $breadcrumbs = [
            ['label'=>'ダッシュボード','url'=>'index.php?page=dashboard'],
            ['label'=>'システム管理'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── System status JSON (health check for the manage page) ──────────────
    public function systemStatus(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        $status = [];

        // DB connectivity
        try {
            $this->db->query('SELECT 1');
            $status['db'] = ['ok' => true, 'message' => 'DB接続OK'];
        } catch (\Throwable $e) {
            $status['db'] = ['ok' => false, 'message' => 'DB接続エラー: ' . $e->getMessage()];
        }

        // Required tables
        $required = [
            'admins', 'settings', 'merchants', 'payments', 'merchant_wallets',
            'agents', 'agent_commissions', 'settlement_invoices', 'devices',
        ];
        $existing = $this->db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $existingSet = array_flip($existing);

        $tableStatus = [];
        foreach ($required as $t) {
            $tableStatus[$t] = isset($existingSet[$t]);
        }
        $status['tables'] = $tableStatus;
        $status['tables_ok']    = count(array_filter($tableStatus));
        $status['tables_total'] = count($required);

        // Maintenance mode
        $status['maintenance'] = ($this->getSetting('maintenance_mode') === '1');

        // Deploy history (last 5 entries)
        $deployHistory = $this->getSetting('deploy_history') ?? '';
        $lines = array_filter(explode("\n", $deployHistory));
        $status['deploy_history'] = array_values(array_slice($lines, 0, 5));

        // Migration history (last 5 entries)
        $migHistory = $this->getSetting('migration_history') ?? '';
        $mlines = array_filter(explode("\n", $migHistory));
        $status['migration_history'] = array_values(array_slice($mlines, 0, 5));

        // Server info
        $status['php_version']  = PHP_VERSION;
        $status['app_version']  = defined('APP_VERSION') ? APP_VERSION : 'unknown';
        $status['server_time']  = date('Y-m-d H:i:s');

        echo json_encode($status);
    }

    // ── Maintenance mode toggle ─────────────────────────────────────────────
    public function maintenanceToggle(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $enable  = ($_POST['enable'] ?? '0') === '1';
        $message = trim($_POST['message'] ?? 'システムメンテナンス中です。しばらくお待ちください。');
        $value   = $enable ? '1' : '0';

        $this->db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('maintenance_mode',?) ON DUPLICATE KEY UPDATE `value`=?")
            ->execute([$value, $value]);
        $this->db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('maintenance_message',?) ON DUPLICATE KEY UPDATE `value`=?")
            ->execute([$message, $message]);

        $label = $enable ? 'ON' : 'OFF';
        echo json_encode(['success' => true, 'maintenance' => $enable, 'message' => "メンテナンスモードを {$label} にしました。"]);
    }

    // ── ZIP file deploy ─────────────────────────────────────────────────────
    public function deployZip(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $file = $_FILES['zipfile'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'ファイルのアップロードに失敗しました。']);
            exit;
        }

        // Validate MIME type and extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') {
            echo json_encode(['success' => false, 'message' => 'ZIPファイルのみアップロード可能です。']);
            exit;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        if (!in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'], true)) {
            echo json_encode(['success' => false, 'message' => 'ファイル形式が不正です。ZIPファイルを選択してください。']);
            exit;
        }

        // Target directory: admin root (one level up from public/)
        $targetBase = realpath(BASE_DIR . '/..');
        if ($targetBase === false) {
            echo json_encode(['success' => false, 'message' => 'デプロイ先ディレクトリが見つかりません。']);
            exit;
        }

        // Open ZIP
        $zip = new \ZipArchive();
        $res = $zip->open($file['tmp_name']);
        if ($res !== true) {
            echo json_encode(['success' => false, 'message' => 'ZIPファイルを開けませんでした。(code: ' . $res . ')']);
            exit;
        }

        // Security: check for path traversal in zip entries; collect file list
        $count     = $zip->numFiles;
        $fileNames = [];
        for ($i = 0; $i < $count; $i++) {
            $name = $zip->getNameIndex($i);
            // Reject entries with absolute paths or traversal sequences
            if (str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, '..\\')) {
                $zip->close();
                echo json_encode(['success' => false, 'message' => "危険なパスが含まれています: {$name}"]);
                exit;
            }
            $fileNames[] = $name;
        }

        // Extract to target directory
        set_time_limit(120);
        $ok = $zip->extractTo($targetBase);
        $zip->close();

        if (!$ok) {
            echo json_encode(['success' => false, 'message' => '展開に失敗しました。サーバーの書き込み権限を確認してください。']);
            exit;
        }

        // Build a summary of deployed files (top 20 for the log entry)
        $previewFiles = array_slice($fileNames, 0, 20);

        // Record deploy log
        $timestamp  = date('Y-m-d H:i:s');
        $entry      = $timestamp . ' deploy:' . basename($file['name']) . ' by admin#' . Auth::id() . ' (' . $count . ' files)';
        $existing   = $this->getSetting('deploy_history') ?? '';
        $newHistory = $entry . "\n" . $existing;
        $this->db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('deploy_history',?) ON DUPLICATE KEY UPDATE `value`=?")
            ->execute([$newHistory, $newHistory]);

        echo json_encode([
            'success'      => true,
            'message'      => basename($file['name']) . ' を展開しました。(' . $count . ' ファイル)',
            'count'        => $count,
            'timestamp'    => $timestamp,
            'target_dir'   => $targetBase,
            'zip_name'     => basename($file['name']),
            'files'        => $previewFiles,
            'files_total'  => count($fileNames),
        ]);
    }

    // ── Pending migrations list ─────────────────────────────────────────────
    /**
     * Returns JSON list of migration files that have not yet been applied.
     * Checks the migration_history setting for applied keys (e.g. "v6_online_payments").
     */
    public function migrationStatus(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        $migDir = BASE_DIR . '/../migrations';
        $files  = glob($migDir . '/*.sql') ?: [];
        sort($files);

        // Build set of applied migration keys from history
        $history   = $this->getSetting('migration_history') ?? '';
        $appliedSet = [];
        foreach (explode("\n", $history) as $line) {
            if (preg_match('/\[([^\]]+)\]/', $line, $m)) {
                $appliedSet[$m[1]] = true;
            }
        }

        $pending = [];
        $applied = [];
        foreach ($files as $f) {
            $key  = pathinfo($f, PATHINFO_FILENAME); // e.g. "v6_online_payments"
            $item = ['key' => $key, 'filename' => basename($f)];
            if (isset($appliedSet[$key])) {
                $applied[] = $item;
            } else {
                $pending[] = $item;
            }
        }

        echo json_encode([
            'pending' => $pending,
            'applied' => $applied,
        ]);
    }

    /**
     * Run a named migration file (by key) in one click.
     */
    public function migrationRunFile(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRF error']);
            exit;
        }

        $key    = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['key'] ?? '');
        $migDir = BASE_DIR . '/../migrations';
        $file   = $migDir . '/' . $key . '.sql';

        if (!$key || !file_exists($file)) {
            echo json_encode(['success' => false, 'message' => 'マイグレーションファイルが見つかりません: ' . $key]);
            exit;
        }

        $sqlRaw = file_get_contents($file);
        // Strip SQL comments before splitting
        $sqlRaw = preg_replace('/--[^\n]*/', '', $sqlRaw);
        $sqlRaw = preg_replace('/\/\*.*?\*\//s', '', $sqlRaw);
        $statements = array_filter(array_map('trim', explode(';', $sqlRaw)));

        $log = [];
        set_time_limit(60);

        try {
            foreach ($statements as $stmt) {
                if (!$stmt) continue;
                $preview = strlen($stmt) > 100 ? substr($stmt, 0, 100) . '…' : $stmt;
                $firstWord = strtolower(strtok(ltrim($stmt), " \t\n\r"));
                if (in_array($firstWord, ['select', 'show', 'describe', 'explain'], true)) {
                    $st   = $this->db->query($stmt);
                    $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
                    $log[] = '✓ [SELECT] ' . $preview . ' → ' . count($rows) . ' rows';
                } else {
                    $this->db->exec($stmt);
                    $log[] = '✓ ' . $preview;
                }
            }
        } catch (\PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'エラー: ' . $e->getMessage(), 'log' => $log]);
            exit;
        }

        // Record in migration_history with the key tag so it won't appear as pending again
        $entry      = date('Y-m-d H:i:s') . ' by admin#' . Auth::id() . ' [' . $key . '] (' . count($statements) . ' statements)';
        $existing   = $this->getSetting('migration_history') ?? '';
        $newHistory = $entry . "\n" . $existing;
        $this->db->prepare("INSERT INTO settings (`key`,`value`) VALUES ('migration_history',?) ON DUPLICATE KEY UPDATE `value`=?")
            ->execute([$newHistory, $newHistory]);

        echo json_encode([
            'success' => true,
            'message' => $key . ' を適用しました。(' . count($statements) . ' statements)',
            'log'     => $log,
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────
    private function getMigrationHistory(): string
    {
        return $this->getSetting('migration_history') ?? '（実行履歴なし）';
    }

    private function getSetting(string $key): ?string
    {
        $st = $this->db->prepare("SELECT `value` FROM settings WHERE `key`=?");
        $st->execute([$key]);
        $r = $st->fetch();
        return $r ? $r['value'] : null;
    }
}
