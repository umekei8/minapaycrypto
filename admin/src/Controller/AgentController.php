<?php
declare(strict_types=1);

/**
 * AgentController — Distributor (agent) management
 *
 * Ranks:
 *   L1 Basic / L2 Standard / L3 Premium / L4 Executive / L5 Master
 *
 * Reward types:
 *   1) terminal_reward    — one-time reward per device sold
 *   2) monthly_commission — recurring reward (% of merchant monthly JPY volume)
 *   3) referral_reward    — reward for introducing a new agent (% of their admission fee)
 */
class AgentController
{
    private \PDO $db;

    // Rank master data (matches DB enum)
    public const RANKS = [
        'L1' => [
            'label'              => 'L1 ベーシック',
            'admission_fee'      => 0,
            'monthly_fee'        => 3000,
            'terminal_reward'    => 20000,
            'commission_rate'    => 0.20,   // %
            'referral_rate'      => 5.0,    // %
        ],
        'L2' => [
            'label'              => 'L2 スタンダード',
            'admission_fee'      => 398000,
            'monthly_fee'        => 10000,
            'terminal_reward'    => 30000,
            'commission_rate'    => 0.40,
            'referral_rate'      => 6.0,
        ],
        'L3' => [
            'label'              => 'L3 プレミアム',
            'admission_fee'      => 980000,
            'monthly_fee'        => 30000,
            'terminal_reward'    => 40000,
            'commission_rate'    => 0.60,
            'referral_rate'      => 7.0,
        ],
        'L4' => [
            'label'              => 'L4 エグゼクティブ',
            'admission_fee'      => 5000000,
            'monthly_fee'        => 50000,
            'terminal_reward'    => 50000,
            'commission_rate'    => 0.80,
            'referral_rate'      => 8.0,
        ],
        'L5' => [
            'label'              => 'L5 マスター',
            'admission_fee'      => 10000000,
            'monthly_fee'        => 0,
            'terminal_reward'    => 60000,
            'commission_rate'    => 1.00,
            'referral_rate'      => 10.0,
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Index (list) ───────────────────────────────────────────────────────
    public function index(): void
    {
        $q      = trim($_GET['q'] ?? '');
        $rank   = $_GET['rank'] ?? '';
        $status = $_GET['status'] ?? '';
        $page   = max(1, (int)($_GET['p'] ?? 1));
        $limit  = 25;
        $offset = ($page - 1) * $limit;

        $dateFrom   = $_GET['date_from'] ?? '';
        $dateTo     = $_GET['date_to']   ?? '';
        $parentId   = (int)($_GET['parent_agent_id'] ?? 0);

        $where  = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[]  = '(a.name LIKE ? OR a.email LIKE ? OR a.code LIKE ? OR a.phone LIKE ? OR a.company LIKE ?)';
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
            $params[] = "%{$q}%";
        }
        if ($rank !== '') {
            $where[]  = 'a.rank = ?';
            $params[] = $rank;
        }
        if ($status !== '') {
            $where[]  = 'a.status = ?';
            $params[] = $status;
        }
        if ($parentId) {
            $where[]  = 'a.parent_agent_id = ?';
            $params[] = $parentId;
        }
        if ($dateFrom !== '') {
            $where[]  = 'DATE(a.created_at) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[]  = 'DATE(a.created_at) <= ?';
            $params[] = $dateTo;
        }
        $whereStr = implode(' AND ', $where);

        $total = $this->db->prepare("SELECT COUNT(*) FROM agents a WHERE {$whereStr}");
        $total->execute($params);
        $totalCount = (int)$total->fetchColumn();

        $csvMode  = isset($_GET['csv']);
        $limitSql = $csvMode ? '' : "LIMIT {$limit} OFFSET {$offset}";

        $st = $this->db->prepare(
            "SELECT a.*,
                    p.name AS parent_name,
                    p.code AS parent_code,
                    (SELECT COUNT(*) FROM merchants m WHERE m.agent_id=a.id AND m.status='active') AS merchant_count,
                    (SELECT COUNT(*) FROM devices d JOIN merchants m ON m.id=d.merchant_id WHERE m.agent_id=a.id AND d.status='active') AS device_count,
                    (SELECT COALESCE(SUM(p2.amount_jpy),0) FROM payments p2 JOIN merchants m2 ON m2.id=p2.merchant_id WHERE m2.agent_id=a.id AND p2.status='confirmed') AS total_jpy
             FROM agents a
             LEFT JOIN agents p ON p.id = a.parent_agent_id
             WHERE {$whereStr}
             ORDER BY a.created_at DESC
             {$limitSql}"
        );
        $st->execute($params);
        $agents = $st->fetchAll();

        if ($csvMode) {
            $this->exportCsv($agents);
            return;
        }

        // Parent agent list for filter dropdown
        $parentAgents = $this->db->query(
            "SELECT id, name, code FROM agents WHERE parent_agent_id IS NULL ORDER BY name"
        )->fetchAll();

        $totalPages = max(1, (int)ceil($totalCount / $limit));
        $ranks      = self::RANKS;

        // If ?edit=<id> is set (redirected from detail page), pre-load agent data for modal
        $editAgent = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId > 0) {
            $stEdit = $this->db->prepare("SELECT * FROM agents WHERE id=?");
            $stEdit->execute([$editId]);
            $editAgent = $stEdit->fetch() ?: null;
        }

        ob_start();
        require BASE_DIR . '/src/View/agents.php';
        $pageBody    = ob_get_clean();
        $pageTitle   = '代理店管理';
        $activePage  = 'agents';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '代理店管理'],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Detail view ────────────────────────────────────────────────────────
    public function detail(): void
    {
        $id    = (int)($_GET['id'] ?? 0);
        $agent = $this->findOrAbort($id);

        // Merchants introduced by this agent
        $stM = $this->db->prepare(
            "SELECT m.id, m.name, m.code, m.status, m.created_at,
                    (SELECT SUM(amount_jpy) FROM payments WHERE merchant_id=m.id AND status='confirmed') AS total_jpy
             FROM merchants m WHERE m.agent_id=? ORDER BY m.created_at DESC"
        );
        $stM->execute([$id]);
        $merchants = $stM->fetchAll();

        // Terminal sale reward history
        $stT = $this->db->prepare(
            "SELECT atr.*, d.name AS device_name, m.name AS merchant_name
             FROM agent_terminal_rewards atr
             JOIN devices d ON d.id = atr.device_id
             JOIN merchants m ON m.id = atr.merchant_id
             WHERE atr.agent_id=? ORDER BY atr.created_at DESC LIMIT 50"
        );
        $stT->execute([$id]);
        $terminalRewards = $stT->fetchAll();

        // Monthly commission history (last 12 months)
        $stC = $this->db->prepare(
            "SELECT amc.*, m.name AS merchant_name
             FROM agent_monthly_commissions amc
             JOIN merchants m ON m.id = amc.merchant_id
             WHERE amc.agent_id=? ORDER BY amc.year_month DESC LIMIT 60"
        );
        $stC->execute([$id]);
        $commissions = $stC->fetchAll();

        // Referral reward history
        $stR = $this->db->prepare(
            "SELECT arr.*, c.name AS child_name
             FROM agent_referral_rewards arr
             JOIN agents c ON c.id = arr.child_agent_id
             WHERE arr.agent_id=? ORDER BY arr.created_at DESC LIMIT 30"
        );
        $stR->execute([$id]);
        $referralRewards = $stR->fetchAll();

        // Child agents introduced by this agent
        $stCh = $this->db->prepare(
            "SELECT id, name, code, rank, status, created_at FROM agents WHERE parent_agent_id=? ORDER BY created_at DESC"
        );
        $stCh->execute([$id]);
        $childAgents = $stCh->fetchAll();

        $ranks = self::RANKS;

        ob_start();
        require BASE_DIR . '/src/View/agent_detail.php';
        $pageBody    = ob_get_clean();
        $pageTitle   = '代理店詳細: ' . $agent['name'];
        $activePage  = 'agents';
        $breadcrumbs = [
            ['label' => 'ダッシュボード', 'url' => 'index.php?page=dashboard'],
            ['label' => '代理店管理',    'url' => 'index.php?page=agents'],
            ['label' => $agent['name']],
        ];
        require BASE_DIR . '/src/View/layout.php';
    }

    // ── Create / Update ───────────────────────────────────────────────────
    public function save(): void
    {
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit('CSRF error');
        }
        header('Content-Type: application/json');

        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email= trim($_POST['email'] ?? '');
        $rank = $_POST['rank'] ?? 'L1';
        $parentId = (int)($_POST['parent_agent_id'] ?? 0) ?: null;

        if (!$name || !$email) {
            echo json_encode(['success'=>false,'message'=>'名前とメールアドレスは必須です。']);
            return;
        }
        if (!array_key_exists($rank, self::RANKS)) {
            echo json_encode(['success'=>false,'message'=>'ランクが正しくありません。']);
            return;
        }

        $fields = [
            'name'                => $name,
            'email'               => $email,
            'phone'               => trim($_POST['phone']               ?? ''),
            'rank'                => $rank,
            'parent_agent_id'     => $parentId,
            'memo'                => trim($_POST['memo']                ?? ''),
            // Extended profile fields added via migrate_v5 / migrate_v9
            'name_kana'           => trim($_POST['name_kana']           ?? '') ?: null,
            'business_type'       => in_array($_POST['business_type'] ?? '', ['individual','corporation'], true)
                                     ? $_POST['business_type'] : 'corporation',
            'company'             => trim($_POST['company']             ?? '') ?: null,
            'corporation_number'  => trim($_POST['corporation_number']  ?? '') ?: null,
            'representative_name' => trim($_POST['representative_name'] ?? '') ?: null,
            'representative_kana' => trim($_POST['representative_kana'] ?? '') ?: null,
            'zip_code'            => trim($_POST['zip_code']            ?? '') ?: null,
            'industry'            => trim($_POST['industry']            ?? '') ?: null,
            'address'             => trim($_POST['address']             ?? '') ?: null,
            'website'             => trim($_POST['website']             ?? '') ?: null,
            'contact_name'        => trim($_POST['contact_name']        ?? '') ?: null,
            'contact_kana'        => trim($_POST['contact_kana']        ?? '') ?: null,
            'contact_phone'       => trim($_POST['contact_phone']       ?? '') ?: null,
            'contact_email'       => trim($_POST['contact_email']       ?? '') ?: null,
            'line_id'             => trim($_POST['line_id']             ?? '') ?: null,
            'bank_name'           => trim($_POST['bank_name']           ?? '') ?: null,
            'bank_branch'         => trim($_POST['bank_branch']         ?? '') ?: null,
            'bank_account'        => trim($_POST['bank_account']        ?? '') ?: null,
            'bank_holder'         => trim($_POST['bank_holder']         ?? '') ?: null,
        ];

        if ($id) {
            $this->findOrAbort($id);
            // Allow status update when editing an existing agent
            $allowed_statuses = ['active', 'inactive', 'suspended'];
            $newStatus = $_POST['status'] ?? '';
            if ($newStatus && in_array($newStatus, $allowed_statuses, true)) {
                $fields['status'] = $newStatus;
            }
            $set    = implode(', ', array_map(fn($k) => "`{$k}`=?", array_keys($fields)));
            $values = array_values($fields);
            $values[] = $id;
            $this->db->prepare("UPDATE agents SET {$set}, updated_at=NOW() WHERE id=?")->execute($values);
            echo json_encode(['success'=>true,'message'=>'代理店情報を更新しました。','id'=>$id]);
        } else {
            // Trigger referral reward if a parent agent exists
            $fields['code']   = $this->generateCode();
            $fields['status'] = 'active';
            $cols  = implode(',', array_map(fn($k) => "`{$k}`", array_keys($fields)));
            $phs   = implode(',', array_fill(0, count($fields), '?'));
            $this->db->prepare("INSERT INTO agents ({$cols}) VALUES ({$phs})")->execute(array_values($fields));
            $newId = (int)$this->db->lastInsertId();

            // Record the referral reward
            if ($parentId) {
                $this->recordReferralReward($parentId, $newId, $rank);
            }

            echo json_encode(['success'=>true,'message'=>'代理店を登録しました。','id'=>$newId]);
        }
    }

    // ── Toggle status ─────────────────────────────────────────────────────
    public function toggleStatus(): void
    {
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403); exit;
        }
        header('Content-Type: application/json');

        $id     = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['active','suspended'], true)) {
            echo json_encode(['success'=>false,'message'=>'不正なステータス']);
            return;
        }
        $this->findOrAbort($id);
        $this->db->prepare("UPDATE agents SET status=? WHERE id=?")->execute([$status, $id]);
        echo json_encode(['success'=>true,'message'=>'ステータスを変更しました。']);
    }

    // ── Record terminal sale reward (called from MerchantController) ─────
    public static function recordTerminalReward(int $agentId, int $deviceId, int $merchantId): void
    {
        $db = Database::getInstance();
        $st = $db->prepare("SELECT rank FROM agents WHERE id=?");
        $st->execute([$agentId]);
        $row  = $st->fetch();
        if (!$row) return;

        $amount = self::RANKS[$row['rank']]['terminal_reward'] ?? 20000;

        // Prevent duplicate reward for the same device
        $dup = $db->prepare("SELECT id FROM agent_terminal_rewards WHERE device_id=? AND agent_id=?");
        $dup->execute([$deviceId, $agentId]);
        if ($dup->fetch()) return;

        $db->prepare(
            "INSERT INTO agent_terminal_rewards (agent_id,device_id,merchant_id,amount,status)
             VALUES (?,?,?,?,'pending')"
        )->execute([$agentId, $deviceId, $merchantId, $amount]);
    }

    // ── HTTP handler: manually record a terminal reward from agent detail page ──
    public function recordTerminalRewardHttp(): void
    {
        header('Content-Type: application/json');
        if (!Auth::verifyCsrf($_POST['_csrf'] ?? '')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'CSRFエラー']);
            return;
        }
        $agentId    = (int)($_POST['agent_id']    ?? 0);
        $deviceId   = (int)($_POST['device_id']   ?? 0);
        $merchantId = (int)($_POST['merchant_id'] ?? 0);
        $amountJpy  = (int)($_POST['amount_jpy']  ?? 0);
        if (!$agentId || !$deviceId || !$merchantId || $amountJpy <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => '入力値が不正です。']);
            return;
        }
        $db  = Database::getInstance();
        $dup = $db->prepare('SELECT id FROM agent_terminal_rewards WHERE device_id=? AND agent_id=?');
        $dup->execute([$deviceId, $agentId]);
        if ($dup->fetch()) {
            echo json_encode(['success' => false, 'message' => 'この端末の報酬はすでに記録されています。']);
            return;
        }
        $db->prepare(
            "INSERT INTO agent_terminal_rewards
                (agent_id, device_id, merchant_id, amount, status)
             VALUES (?, ?, ?, ?, 'pending')"
        )->execute([$agentId, $deviceId, $merchantId, $amountJpy]);
        echo json_encode(['success' => true, 'message' => '端末販売報酬を記録しました。']);
    }

    // ── CSV export ────────────────────────────────────────────────────────
    private function exportCsv(array $rows): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="agents_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF"); // BOM for Excel
        fputcsv($out, [
            '代理店コード','代理店名','フリガナ','法人区分',
            '会社名・屋号','法人番号',
            '代表者名','代表者フリガナ',
            'ランク','ステータス',
            'メール','電話',
            '郵便番号','住所','業種','ウェブサイト',
            '担当者名','担当者フリガナ','担当者電話','担当者メール',
            '上位代理店','上位代理店コード',
            '紹介加盟店数','稼働端末数','累計決済(JPY)',
            '登録日',
        ]);
        foreach ($rows as $r) {
            $bizType = ($r['business_type'] ?? 'corporation') === 'individual' ? '個人' : '法人';
            fputcsv($out, [
                $r['code'],
                $r['name'],
                $r['name_kana']           ?? '',
                $bizType,
                $r['company']             ?? '',
                $r['corporation_number']  ?? '',
                $r['representative_name'] ?? '',
                $r['representative_kana'] ?? '',
                self::RANKS[$r['rank']]['label'] ?? $r['rank'],
                $r['status'],
                $r['email'],
                $r['phone']               ?? '',
                $r['zip_code']            ?? '',
                $r['address']             ?? '',
                $r['industry']            ?? '',
                $r['website']             ?? '',
                $r['contact_name']        ?? '',
                $r['contact_kana']        ?? '',
                $r['contact_phone']       ?? '',
                $r['contact_email']       ?? '',
                $r['parent_name']         ?? '',
                $r['parent_code']         ?? '',
                $r['merchant_count']      ?? 0,
                $r['device_count']        ?? 0,
                $r['total_jpy']           ?? 0,
                date('Y/m/d', strtotime($r['created_at'])),
            ]);
        }
        fclose($out);
    }

    // ── Calculate monthly commissions (cron or manual) ────────────────────
    public function calcMonthlyCommissions(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        $ym    = $_POST['year_month'] ?? date('Y-m', strtotime('-1 month')); // defaults to previous month
        $ymDay = $ym . '-01';

        // Aggregate confirmed transactions per active agent and their referred merchants
        $rows = $this->db->prepare(
            "SELECT m.agent_id, m.id AS merchant_id,
                    SUM(p.amount_jpy) AS total_jpy
             FROM payments p
             JOIN merchants m ON m.id = p.merchant_id
             WHERE p.status='confirmed'
               AND DATE_FORMAT(p.created_at,'%Y-%m') = ?
               AND m.agent_id IS NOT NULL
             GROUP BY m.agent_id, m.id"
        );
        $rows->execute([$ym]);
        $data = $rows->fetchAll();

        $count = 0;
        foreach ($data as $r) {
            $st = $this->db->prepare("SELECT rank FROM agents WHERE id=? AND status='active'");
            $st->execute([$r['agent_id']]);
            $agent = $st->fetch();
            if (!$agent) continue;

            $rate   = self::RANKS[$agent['rank']]['commission_rate'] ?? 0;
            $amount = (int)round($r['total_jpy'] * $rate / 100);
            if ($amount <= 0) continue;

            // upsert
            $dup = $this->db->prepare(
                "SELECT id FROM agent_monthly_commissions WHERE agent_id=? AND merchant_id=? AND year_month=?"
            );
            $dup->execute([$r['agent_id'], $r['merchant_id'], $ym]);
            if ($dup->fetch()) continue;

            $this->db->prepare(
                "INSERT INTO agent_monthly_commissions (agent_id,merchant_id,year_month,base_jpy,rate,amount,status)
                 VALUES (?,?,?,?,?,?,'pending')"
            )->execute([$r['agent_id'], $r['merchant_id'], $ym, $r['total_jpy'], $rate, $amount]);
            $count++;
        }

        echo json_encode(['success'=>true,'message'=>"{$ym} の継続報酬を {$count} 件計算しました。"]);
    }

    // ── Mark reward as paid ──────────────────────────────────────────────────
    // POST: type (commission|terminal|referral), id, _csrf
    public function markRewardPaid(): void
    {
        Auth::requireSuperAdmin();
        header('Content-Type: application/json');

        if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf_token'] ?? '')) {
            http_response_code(403); exit('CSRF error');
        }

        $type = $_POST['type'] ?? '';
        $id   = (int)($_POST['id'] ?? 0);

        $tableMap = [
            'commission' => 'agent_monthly_commissions',
            'terminal'   => 'agent_terminal_rewards',
            'referral'   => 'agent_referral_rewards',
        ];

        if (!isset($tableMap[$type]) || $id <= 0) {
            echo json_encode(['success' => false, 'message' => '不正なパラメーターです。']);
            return;
        }

        $table = $tableMap[$type];
        $st = $this->db->prepare("SELECT status FROM `$table` WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch();

        if (!$row) {
            echo json_encode(['success' => false, 'message' => '対象が見つかりません。']);
            return;
        }
        if ($row['status'] === 'paid') {
            echo json_encode(['success' => false, 'message' => '既に支払済みです。']);
            return;
        }
        if ($row['status'] === 'cancelled') {
            echo json_encode(['success' => false, 'message' => 'キャンセル済みのため変更できません。']);
            return;
        }

        $this->db->prepare(
            "UPDATE `$table` SET status='paid', paid_at=NOW() WHERE id=?"
        )->execute([$id]);

        $labels = [
            'commission' => '継続報酬',
            'terminal'   => '端末報酬',
            'referral'   => '紹介報酬',
        ];
        echo json_encode(['success' => true, 'message' => $labels[$type] . ' を支払済みにしました。']);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────
    private function findOrAbort(int $id): array
    {
        $st = $this->db->prepare("SELECT * FROM agents WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) { http_response_code(404); exit('Agent not found'); }
        return $row;
    }

    private function generateCode(): string
    {
        $row = $this->db->query(
            "SELECT MAX(CAST(SUBSTRING(code,2) AS UNSIGNED)) AS n FROM agents WHERE code LIKE 'A%'"
        )->fetch();
        $n = (int)($row['n'] ?? 0) + 1;
        return 'A' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
    }

    private function recordReferralReward(int $parentId, int $childId, string $childRank): void
    {
        $st = $this->db->prepare("SELECT rank FROM agents WHERE id=?");
        $st->execute([$parentId]);
        $parent = $st->fetch();
        if (!$parent) return;

        $rate        = self::RANKS[$parent['rank']]['referral_rate'] ?? 5.0;
        $admissionFee= self::RANKS[$childRank]['admission_fee']      ?? 0;
        $amount      = (int)round($admissionFee * $rate / 100);
        if ($amount <= 0) return;

        $this->db->prepare(
            "INSERT INTO agent_referral_rewards (agent_id,child_agent_id,child_rank,admission_fee,rate,amount,status)
             VALUES (?,?,?,?,?,?,'pending')"
        )->execute([$parentId, $childId, $childRank, $admissionFee, $rate, $amount]);
    }
}
