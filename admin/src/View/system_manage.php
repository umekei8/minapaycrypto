<?php
declare(strict_types=1);
/**
 * System Management page — ZIP deploy + DB migration (unified)
 * Variables from AdminController::systemManage():
 *   $history  — newline-separated migration history string
 */
$history = $history ?? '';

// SQL presets for one-click migration
$SQL_PRESETS = [
    'migrate_v2' => [
        'label'   => 'migrate_v2',
        'desc'    => 'Payments, merchants, wallets テーブル作成',
        'danger'  => false,
        'sql'     => <<<'SQL'
CREATE TABLE IF NOT EXISTS merchants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  email VARCHAR(255),
  api_key VARCHAR(64) UNIQUE,
  status ENUM('pending','active','suspended') DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  merchant_id INT NOT NULL,
  currency ENUM('BTC','ETH','XRP','USDT') NOT NULL,
  fiat_amount DECIMAL(14,2) NOT NULL,
  crypto_amount VARCHAR(40) NOT NULL,
  rate VARCHAR(40) NOT NULL,
  fee_percent DECIMAL(6,4) NOT NULL DEFAULT 5.0,
  merchant_amount VARCHAR(40),
  operator_fee_amount VARCHAR(40),
  wallet_address VARCHAR(255),
  tx_hash VARCHAR(255),
  status ENUM('pending','confirmed','expired','failed') DEFAULT 'pending',
  expires_at DATETIME,
  confirmed_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_merchant (merchant_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS merchant_wallets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  merchant_id INT NOT NULL,
  currency ENUM('BTC','ETH','XRP','USDT') NOT NULL,
  address VARCHAR(255) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_merchant_currency (merchant_id, currency)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL,
    ],
    'migrate_v3' => [
        'label'   => 'migrate_v3',
        'desc'    => 'ウォレット管理テーブル拡張',
        'danger'  => false,
        'sql'     => <<<'SQL'
ALTER TABLE merchant_wallets
  ADD COLUMN IF NOT EXISTS label VARCHAR(100) AFTER address,
  ADD COLUMN IF NOT EXISTS is_default TINYINT(1) NOT NULL DEFAULT 0 AFTER label;
SQL,
    ],
    'migrate_v4' => [
        'label'   => 'migrate_v4',
        'desc'    => 'Agents テーブル作成',
        'danger'  => false,
        'sql'     => <<<'SQL'
CREATE TABLE IF NOT EXISTS agents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  email VARCHAR(255) UNIQUE,
  phone VARCHAR(50),
  commission_rate DECIMAL(6,4) NOT NULL DEFAULT 0.0000,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE merchants
  ADD COLUMN IF NOT EXISTS agent_id INT AFTER id,
  ADD INDEX IF NOT EXISTS idx_agent (agent_id);

CREATE TABLE IF NOT EXISTS agent_commissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  agent_id INT NOT NULL,
  merchant_id INT NOT NULL,
  period CHAR(7) NOT NULL,
  payment_count INT NOT NULL DEFAULT 0,
  total_fiat DECIMAL(16,2) NOT NULL DEFAULT 0,
  commission_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agent_merchant_period (agent_id, merchant_id, period),
  INDEX idx_agent (agent_id),
  INDEX idx_period (period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL,
    ],
    'migrate_v5' => [
        'label'   => 'migrate_v5',
        'desc'    => 'settlement_invoices テーブル作成',
        'danger'  => false,
        'sql'     => <<<'SQL'
CREATE TABLE IF NOT EXISTS settlement_invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  merchant_id INT NOT NULL,
  period CHAR(7) NOT NULL,
  payment_count INT NOT NULL DEFAULT 0,
  total_fiat DECIMAL(16,2) NOT NULL DEFAULT 0,
  fee_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  jpy_amount DECIMAL(14,2),
  status ENUM('draft','sent','paid','cancelled') DEFAULT 'draft',
  pdf_path VARCHAR(500),
  sent_at DATETIME,
  paid_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_merchant_period (merchant_id, period),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL,
    ],
    'admins_status' => [
        'label'   => 'admins_status カラム追加',
        'desc'    => 'admins テーブルに status カラムを追加',
        'danger'  => false,
        'sql'     => "ALTER TABLE admins ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER role;",
    ],
    'migrate_v6' => [
        'label'   => 'migrate_v6',
        'desc'    => 'agents 拡張 + settlement_invoices カラム追加',
        'danger'  => false,
        'sql'     => <<<'SQL'
-- agents: add missing columns (code, rank, parent_agent_id)
ALTER TABLE agents
  ADD COLUMN IF NOT EXISTS code VARCHAR(50) UNIQUE AFTER name,
  ADD COLUMN IF NOT EXISTS rank ENUM('standard','silver','gold','platinum') NOT NULL DEFAULT 'standard' AFTER commission_rate,
  ADD COLUMN IF NOT EXISTS parent_agent_id INT NULL AFTER rank,
  ADD INDEX IF NOT EXISTS idx_parent (parent_agent_id);

-- settlement_invoices: add missing columns
ALTER TABLE settlement_invoices
  ADD COLUMN IF NOT EXISTS invoice_amount_jpy DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER net_amount,
  ADD COLUMN IF NOT EXISTS tx_count INT NOT NULL DEFAULT 0 AFTER payment_count,
  ADD COLUMN IF NOT EXISTS tts_rate_json TEXT NULL AFTER invoice_amount_jpy,
  ADD COLUMN IF NOT EXISTS due_date DATE NULL AFTER sent_at,
  MODIFY COLUMN IF EXISTS status ENUM('draft','sent','unpaid','paid','overdue','partial','cancelled') DEFAULT 'draft';
SQL,
    ],
];

// Determine which presets have already been executed.
// Primary check: query the DB for tables/columns that each preset creates.
// Fallback: check migration_history string for preset key (for history-based approach).
$executedPresets = [];

// Map each preset key to a SQL check that returns 1 row if already applied
$PRESET_CHECKS = [
    'migrate_v2'    => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'merchants'",
    'migrate_v3'    => "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'merchant_wallets' AND COLUMN_NAME = 'is_default'",
    'migrate_v4'    => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agents'",
    'migrate_v5'    => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settlement_invoices'",
    'admins_status' => "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'status'",
    'migrate_v6'    => "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agents' AND COLUMN_NAME = 'code'",
];

$db = Database::getInstance();
foreach ($PRESET_CHECKS as $key => $checkSql) {
    try {
        $count = (int)$db->query($checkSql)->fetchColumn();
        if ($count > 0) {
            $executedPresets[$key] = true;
        }
    } catch (\Throwable $e) {
        // If check fails, fall back to history string
        if (!empty($history) && str_contains($history, $key)) {
            $executedPresets[$key] = true;
        }
    }
}

// Collect pending (not yet executed) presets
$pendingPresets = array_filter($SQL_PRESETS, fn($k) => !isset($executedPresets[$k]), ARRAY_FILTER_USE_KEY);

$csrf = Auth::csrfToken();

// System health check data
$requiredTables = ['admins','settings','merchants','payments','merchant_wallets','agents','agent_commissions','settlement_invoices','devices'];
$existingTablesRaw = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(\PDO::FETCH_COLUMN);
$existingTablesSet = array_flip($existingTablesRaw);
$tableHealth = [];
foreach ($requiredTables as $t) {
    $tableHealth[$t] = isset($existingTablesSet[$t]);
}
$tablesOk    = count(array_filter($tableHealth));
$tablesTotal = count($requiredTables);

$maintenanceMode = ($db->query("SELECT `value` FROM settings WHERE `key`='maintenance_mode'")->fetchColumn() === '1');
$deployHistoryRaw = $db->query("SELECT `value` FROM settings WHERE `key`='deploy_history'")->fetchColumn() ?: '';
$deployLines = array_values(array_filter(explode("\n", $deployHistoryRaw)));
?>

<style>
/* ── System Manage — modern redesign ─────────────────────────── */
.sm-wrap {
  max-width: 960px;
}

/* Page header */
.sm-page-header {
  margin-bottom: 32px;
}
.sm-page-header h1 {
  font-size: 26px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.025em;
  margin: 0 0 6px;
}
.sm-page-header p {
  font-size: 14px;
  color: var(--text-muted);
  margin: 0;
}

/* Alert banner when all done */
.sm-all-done {
  display: flex;
  align-items: center;
  gap: 14px;
  background: #e9f7ef;
  border: 1.5px solid #a8d5ba;
  border-radius: 14px;
  padding: 18px 22px;
  margin-bottom: 28px;
  color: #1a7a44;
  font-size: 14px;
  font-weight: 600;
}
.sm-all-done svg {
  width: 22px; height: 22px;
  flex-shrink: 0;
  color: #1a7a44;
}

/* Pending run top-banner */
.sm-pending-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  background: #fff8f7;
  border: 1.5px solid var(--primary);
  border-radius: 14px;
  padding: 18px 22px;
  margin-bottom: 28px;
}
.sm-pending-banner-left {
  display: flex;
  align-items: center;
  gap: 12px;
}
.sm-pending-banner-left svg {
  width: 22px; height: 22px;
  color: var(--primary);
  flex-shrink: 0;
}
.sm-pending-banner-text strong {
  display: block;
  font-size: 14px;
  font-weight: 700;
  color: var(--text);
}
.sm-pending-banner-text span {
  font-size: 12px;
  color: var(--text-muted);
}

/* Card */
.sm-card {
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: 18px;
  padding: 28px;
  box-shadow: 0 2px 12px rgba(0,0,0,.04);
  transition: border-color .2s, box-shadow .2s;
  margin-bottom: 20px;
}
.sm-card:hover {
  border-color: var(--primary);
  box-shadow: 0 8px 32px rgba(192,57,43,.08);
}

.sm-card-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 20px;
}
.sm-card-icon {
  width: 40px; height: 40px;
  border-radius: 10px;
  background: rgba(192,57,43,.08);
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--primary);
  flex-shrink: 0;
}
.sm-card-icon svg { width: 20px; height: 20px; stroke-width: 2; }
.sm-card-title {
  font-size: 16px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.015em;
}
.sm-card-desc {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 2px;
}

/* Migration preset rows */
.preset-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.preset-row {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 16px;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  background: var(--bg-secondary);
  transition: border-color .15s;
}
.preset-row.is-done {
  background: #f8fdfb;
  border-color: #c3e6d0;
}
.preset-row-info { flex: 1; min-width: 0; }
.preset-row-name {
  font-size: 13px;
  font-weight: 700;
  color: var(--text);
  font-family: 'Courier New', monospace;
}
.preset-row-desc {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 3px;
}

/* Status chips */
.chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11px;
  font-weight: 700;
  padding: 4px 10px;
  border-radius: 999px;
  white-space: nowrap;
  flex-shrink: 0;
}
.chip-done {
  background: #e2f4ea;
  color: #1a7a44;
}
.chip-done svg { width: 11px; height: 11px; }
.chip-pending {
  background: #fff0ee;
  color: var(--primary);
}

/* Drop zone */
.drop-zone {
  border: 2px dashed var(--border);
  border-radius: 12px;
  padding: 36px 20px;
  text-align: center;
  cursor: pointer;
  transition: border-color .15s, background .15s;
  position: relative;
}
.drop-zone:hover, .drop-zone.drag-over {
  border-color: var(--primary);
  background: rgba(192,57,43,.03);
}
.drop-zone input[type="file"] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%; height: 100%;
}
.drop-zone-icon { font-size: 32px; margin-bottom: 10px; }
.drop-zone-label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
  margin-bottom: 4px;
}
.drop-zone-hint { font-size: 11px; color: var(--text-muted); }
.drop-zone-filename {
  margin-top: 10px;
  font-size: 12px;
  color: var(--primary);
  font-weight: 700;
}

/* Buttons */
.btn-sm-primary {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 10px 20px;
  font-size: 13px;
  font-weight: 700;
  background: var(--primary);
  color: #fff;
  border: none;
  border-radius: 999px;
  cursor: pointer;
  transition: background .15s, transform .1s;
  white-space: nowrap;
}
.btn-sm-primary:hover { background: var(--primary-dark); }
.btn-sm-primary:active { transform: scale(.97); }
.btn-sm-primary svg { width: 14px; height: 14px; }

.btn-sm-block {
  width: 100%;
  justify-content: center;
  padding: 13px 20px;
  font-size: 14px;
  border-radius: 12px;
  margin-top: 14px;
}

/* Custom SQL */
.custom-sql-wrap { margin-top: 20px; }
.custom-sql-label {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  letter-spacing: .06em;
  text-transform: uppercase;
  margin-bottom: 7px;
  display: block;
}
.custom-sql-wrap textarea {
  width: 100%;
  height: 100px;
  padding: 10px 12px;
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-family: 'Courier New', monospace;
  font-size: 12px;
  color: var(--text);
  background: var(--bg-secondary);
  resize: vertical;
  outline: none;
  transition: border-color .15s;
  box-sizing: border-box;
}
.custom-sql-wrap textarea:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(192,57,43,.08);
}

/* Log output */
.sm-log {
  margin-top: 14px;
  display: none;
  background: #0f172a;
  color: #e2e8f0;
  border-radius: 10px;
  padding: 14px 16px;
  font-family: 'Courier New', monospace;
  font-size: 12px;
  line-height: 1.6;
  max-height: 200px;
  overflow-y: auto;
  white-space: pre-wrap;
  word-break: break-all;
}

/* History card */
.sm-history-card {
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: 18px;
  padding: 24px 28px;
  box-shadow: 0 2px 12px rgba(0,0,0,.04);
  margin-top: 24px;
}
.sm-history-label {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  letter-spacing: .06em;
  text-transform: uppercase;
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  gap: 7px;
}
.sm-history-label svg { width: 14px; height: 14px; color: var(--primary); }
.sm-history-body {
  background: var(--bg-secondary);
  border: 1.5px solid var(--border);
  border-radius: 10px;
  padding: 12px 14px;
  font-family: 'Courier New', monospace;
  font-size: 11px;
  color: var(--text-secondary);
  line-height: 1.8;
  max-height: 180px;
  overflow-y: auto;
  white-space: pre-wrap;
}
.sm-history-empty {
  color: var(--text-muted);
  font-size: 13px;
  font-style: italic;
  text-align: center;
  padding: 16px 0;
}

/* Two-column layout for deploy + migration */
.sm-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
}
@media (max-width: 860px) {
  .sm-grid { grid-template-columns: 1fr; }
}

/* ── Health Dashboard ───────────────────────────────────────── */
.health-dashboard {
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: 18px;
  padding: 24px 28px;
  margin-bottom: 20px;
  box-shadow: 0 2px 12px rgba(0,0,0,.04);
}
.health-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.health-title {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 15px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.015em;
}
.health-title svg { width: 18px; height: 18px; color: var(--primary); }
.health-refresh-btn {
  font-size: 11px;
  font-weight: 700;
  color: var(--primary);
  background: none;
  border: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  border-radius: 8px;
  transition: background .15s;
}
.health-refresh-btn:hover { background: rgba(192,57,43,.08); }
.health-refresh-btn svg { width: 13px; height: 13px; }

.health-kpi-row {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin-bottom: 20px;
}
@media (max-width: 700px) {
  .health-kpi-row { grid-template-columns: repeat(2, 1fr); }
}
.health-kpi {
  background: var(--bg-secondary);
  border: 1.5px solid var(--border);
  border-radius: 12px;
  padding: 14px 16px;
  transition: border-color .15s;
}
.health-kpi.ok   { border-color: #c3e6d0; background: #f4fbf7; }
.health-kpi.warn { border-color: #f5c6cb; background: #fff5f5; }
.health-kpi-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  letter-spacing: .04em;
  margin-bottom: 6px;
  text-transform: uppercase;
}
.health-kpi-value {
  font-size: 22px;
  font-weight: 800;
  color: var(--text);
  line-height: 1;
}
.health-kpi-value.ok-text   { color: #1a7a44; }
.health-kpi-value.warn-text { color: #c0392b; }
.health-kpi-sub {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 4px;
}

/* Table health grid */
.health-tables-label {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-muted);
  letter-spacing: .06em;
  text-transform: uppercase;
  margin-bottom: 10px;
}
.health-tables-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.health-table-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11px;
  font-weight: 700;
  padding: 5px 11px;
  border-radius: 999px;
  font-family: 'Courier New', monospace;
  letter-spacing: 0;
}
.health-table-chip.exists {
  background: #e2f4ea;
  color: #1a7a44;
}
.health-table-chip.missing {
  background: #fff0ee;
  color: #c0392b;
}
.health-table-chip svg { width: 11px; height: 11px; }

/* ── Maintenance Mode Card ──────────────────────────────────── */
.maintenance-card {
  background: var(--bg-card);
  border: 1.5px solid var(--border);
  border-radius: 18px;
  padding: 24px 28px;
  margin-bottom: 20px;
  box-shadow: 0 2px 12px rgba(0,0,0,.04);
  transition: border-color .2s;
}
.maintenance-card.is-on {
  border-color: #e74c3c;
  background: #fff8f7;
}
.maintenance-row {
  display: flex;
  align-items: center;
  gap: 16px;
}
.maintenance-info { flex: 1; }
.maintenance-label {
  font-size: 15px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: -.015em;
  display: flex;
  align-items: center;
  gap: 8px;
}
.maintenance-label svg { width: 18px; height: 18px; color: var(--primary); }
.maintenance-desc {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 4px;
}
.maintenance-status-badge {
  font-size: 11px;
  font-weight: 800;
  padding: 3px 10px;
  border-radius: 999px;
  letter-spacing: .04em;
  text-transform: uppercase;
}
.maintenance-status-badge.on  { background: #fce4e4; color: #c0392b; }
.maintenance-status-badge.off { background: #e2f4ea; color: #1a7a44; }

/* Toggle switch */
.toggle-wrap {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-shrink: 0;
}
.toggle-switch {
  position: relative;
  width: 52px;
  height: 28px;
  flex-shrink: 0;
}
.toggle-switch input {
  opacity: 0;
  width: 0;
  height: 0;
  position: absolute;
}
.toggle-track {
  position: absolute;
  inset: 0;
  background: #d1d5db;
  border-radius: 999px;
  cursor: pointer;
  transition: background .25s;
}
.toggle-track::after {
  content: '';
  position: absolute;
  top: 3px;
  left: 3px;
  width: 22px;
  height: 22px;
  background: #fff;
  border-radius: 50%;
  box-shadow: 0 2px 6px rgba(0,0,0,.2);
  transition: transform .25s;
}
.toggle-switch input:checked + .toggle-track {
  background: #e74c3c;
}
.toggle-switch input:checked + .toggle-track::after {
  transform: translateX(24px);
}
.toggle-label-text {
  font-size: 12px;
  font-weight: 700;
  color: var(--text-muted);
  min-width: 24px;
}

/* Deploy result detail */
.deploy-detail-box {
  margin-top: 14px;
  display: none;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  overflow: hidden;
}
.deploy-detail-header {
  background: #f8fafb;
  border-bottom: 1.5px solid var(--border);
  padding: 10px 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.deploy-detail-header-left {
  display: flex;
  align-items: center;
  gap: 8px;
}
.deploy-detail-status {
  font-size: 12px;
  font-weight: 800;
  color: #1a7a44;
  display: flex;
  align-items: center;
  gap: 5px;
}
.deploy-detail-status svg { width: 13px; height: 13px; }
.deploy-detail-meta {
  font-size: 11px;
  color: var(--text-muted);
}
.deploy-detail-files {
  padding: 12px 16px;
  font-family: 'Courier New', monospace;
  font-size: 11px;
  color: var(--text-secondary);
  line-height: 1.8;
  max-height: 160px;
  overflow-y: auto;
  background: var(--bg-secondary);
}
.deploy-detail-more {
  font-size: 11px;
  color: var(--text-muted);
  font-style: italic;
  padding-top: 6px;
  border-top: 1px solid var(--border);
  margin-top: 6px;
}

/* Deploy history list */
.deploy-history-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-top: 16px;
}
.deploy-history-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 12px;
  background: var(--bg-secondary);
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-size: 11px;
  color: var(--text-secondary);
  font-family: 'Courier New', monospace;
}
.deploy-history-item::before {
  content: '📦';
  font-size: 13px;
  flex-shrink: 0;
}
</style>

<div class="sm-wrap">

  <!-- Page heading -->
  <div class="sm-page-header">
    <h1>システム管理 <span style="font-size:14px;font-weight:600;color:var(--text-muted);letter-spacing:0;margin-left:8px;">v<?= APP_VERSION ?></span></h1>
    <p>システム状態の確認・DBマイグレーション・ZIPデプロイ・メンテナンスモード管理</p>
  </div>

  <!-- ── Health Dashboard ──────────────────────────────── -->
  <div class="health-dashboard">
    <div class="health-header">
      <div class="health-title">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        システム健全性チェック
      </div>
      <button class="health-refresh-btn" onclick="location.reload()">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
        更新
      </button>
    </div>

    <!-- KPI row -->
    <div class="health-kpi-row">
      <div class="health-kpi ok">
        <div class="health-kpi-label">アプリ バージョン</div>
        <div class="health-kpi-value ok-text" style="font-size:18px;">v<?= APP_VERSION ?></div>
        <div class="health-kpi-sub">DB接続 ✓ OK</div>
      </div>
      <div class="health-kpi <?= ($tablesOk === $tablesTotal) ? 'ok' : 'warn' ?>">
        <div class="health-kpi-label">テーブル</div>
        <div class="health-kpi-value <?= ($tablesOk === $tablesTotal) ? 'ok-text' : 'warn-text' ?>"><?= $tablesOk ?> / <?= $tablesTotal ?></div>
        <div class="health-kpi-sub"><?= ($tablesOk === $tablesTotal) ? '全テーブル存在' : ($tablesTotal - $tablesOk) . '件 未作成' ?></div>
      </div>
      <div class="health-kpi <?= (count($pendingPresets) === 0) ? 'ok' : 'warn' ?>">
        <div class="health-kpi-label">マイグレーション</div>
        <div class="health-kpi-value <?= (count($pendingPresets) === 0) ? 'ok-text' : 'warn-text' ?>"><?= count($pendingPresets) === 0 ? '完了' : count($pendingPresets) . '件 残' ?></div>
        <div class="health-kpi-sub"><?= count($SQL_PRESETS) ?>件中 <?= count($executedPresets) ?>件実行済み</div>
      </div>
      <div class="health-kpi <?= $maintenanceMode ? 'warn' : 'ok' ?>">
        <div class="health-kpi-label">メンテナンス</div>
        <div class="health-kpi-value <?= $maintenanceMode ? 'warn-text' : 'ok-text' ?>"><?= $maintenanceMode ? '稼働中' : '通常' ?></div>
        <div class="health-kpi-sub"><?= $maintenanceMode ? 'メンテモードON' : '公開中' ?></div>
      </div>
    </div>

    <!-- Table health chips -->
    <div class="health-tables-label">テーブル一覧</div>
    <div class="health-tables-grid">
      <?php foreach ($tableHealth as $tname => $exists): ?>
      <span class="health-table-chip <?= $exists ? 'exists' : 'missing' ?>">
        <?php if ($exists): ?>
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        <?php else: ?>
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        <?php endif; ?>
        <?= htmlspecialchars($tname) ?>
      </span>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ── Maintenance Mode Card ────────────────────────── -->
  <div class="maintenance-card <?= $maintenanceMode ? 'is-on' : '' ?>" id="maintenanceCard">
    <div class="maintenance-row">
      <div class="maintenance-info">
        <div class="maintenance-label">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
          メンテナンスモード
          <span class="maintenance-status-badge <?= $maintenanceMode ? 'on' : 'off' ?>" id="maintenanceBadge"><?= $maintenanceMode ? 'ON' : 'OFF' ?></span>
        </div>
        <div class="maintenance-desc" id="maintenanceDesc">
          <?= $maintenanceMode ? '現在メンテナンスモードがONです。フロントエンドへのアクセスがブロックされています。' : 'OFFにしています。フロントエンドは通常通り公開中です。' ?>
        </div>
      </div>
      <div class="toggle-wrap">
        <span class="toggle-label-text" id="toggleLabel"><?= $maintenanceMode ? 'ON' : 'OFF' ?></span>
        <label class="toggle-switch">
          <input type="checkbox" id="maintenanceToggle" <?= $maintenanceMode ? 'checked' : '' ?>>
          <span class="toggle-track"></span>
        </label>
      </div>
    </div>
  </div>

  <?php
  $allDone   = count($pendingPresets) === 0;
  $hasPending = count($pendingPresets) > 0;
  ?>

  <?php if ($allDone): ?>
  <!-- All migrations done: no button needed -->
  <div class="sm-all-done">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <span>DBマイグレーション：実行はいりません。すべてのプリセットは実行済みです。</span>
  </div>
  <?php elseif ($hasPending): ?>
  <!-- Pending migrations exist: show one run button at top -->
  <div class="sm-pending-banner">
    <div class="sm-pending-banner-left">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div class="sm-pending-banner-text">
        <strong>未実行のマイグレーションがあります（<?= count($pendingPresets) ?>件）</strong>
        <span>下記プリセットの実行が必要です</span>
      </div>
    </div>
    <button class="btn-sm-primary" id="runAllPending">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
      まとめて実行
    </button>
  </div>
  <?php endif; ?>

  <div class="sm-grid">

    <!-- ZIP Deploy -->
    <div class="sm-card">
      <div class="sm-card-header">
        <div class="sm-card-icon">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
        </div>
        <div>
          <div class="sm-card-title">ZIPデプロイ</div>
          <div class="sm-card-desc">ZIPをアップロードしてサーバーに展開</div>
        </div>
      </div>

      <form id="deployForm">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
        <div class="drop-zone" id="dropZone">
          <input type="file" name="zipfile" id="zipInput" accept=".zip">
          <div class="drop-zone-icon">📦</div>
          <div class="drop-zone-label">クリックまたはドラッグ＆ドロップ</div>
          <div class="drop-zone-hint">ZIPファイルのみ（最大50MB）</div>
          <div class="drop-zone-filename" id="zipFilename"></div>
        </div>
        <button type="submit" class="btn-sm-primary btn-sm-block" id="deployBtn">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
          デプロイ実行
        </button>
      </form>

      <!-- Deploy result detail box -->
      <div class="deploy-detail-box" id="deployDetailBox">
        <div class="deploy-detail-header">
          <div class="deploy-detail-header-left">
            <div class="deploy-detail-status" id="deployDetailStatus">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
              インストール完了
            </div>
          </div>
          <div class="deploy-detail-meta" id="deployDetailMeta"></div>
        </div>
        <div class="deploy-detail-files" id="deployDetailFiles"></div>
      </div>

      <!-- Deploy history -->
      <?php if (!empty($deployLines)): ?>
      <div style="margin-top:20px">
        <div class="sm-history-label">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 1 .5 4"/><polyline points="3 16 3 11 8 11"/></svg>
          デプロイ履歴
        </div>
        <div class="deploy-history-list">
          <?php foreach (array_slice($deployLines, 0, 5) as $dline): ?>
          <div class="deploy-history-item"><?= htmlspecialchars($dline) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- DB Migration -->
    <div class="sm-card">
      <div class="sm-card-header">
        <div class="sm-card-icon">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
        </div>
        <div>
          <div class="sm-card-title">DBマイグレーション</div>
          <div class="sm-card-desc">プリセットSQLの実行状況</div>
        </div>
      </div>

      <div class="preset-list">
        <?php foreach ($SQL_PRESETS as $key => $preset):
          $done = isset($executedPresets[$key]);
        ?>
        <div class="preset-row <?= $done ? 'is-done' : '' ?>"
             <?php if (!$done): ?>
             data-sql="<?= htmlspecialchars($preset['sql']) ?>"
             data-label="<?= htmlspecialchars($preset['label']) ?>"
             data-key="<?= htmlspecialchars($key) ?>"
             <?php endif; ?>>
          <div class="preset-row-info">
            <div class="preset-row-name"><?= htmlspecialchars($preset['label']) ?></div>
            <div class="preset-row-desc"><?= htmlspecialchars($preset['desc']) ?></div>
          </div>
          <?php if ($done): ?>
            <span class="chip chip-done">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
              実行済み
            </span>
          <?php else: ?>
            <span class="chip chip-pending">未実行</span>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Custom SQL -->
      <div class="custom-sql-wrap">
        <label class="custom-sql-label" for="customSql">カスタムSQL</label>
        <textarea id="customSql" placeholder="ALTER TABLE ... / CREATE TABLE ... など&#10;複数ステートメントはセミコロン区切り"></textarea>
        <button class="btn-sm-primary btn-sm-block" id="runCustomSql">
          カスタムSQL実行
        </button>
      </div>
      <div class="sm-log" id="migrateLog"></div>
    </div>

  </div><!-- /.sm-grid -->

  <!-- Migration history -->
  <div class="sm-history-card">
    <div class="sm-history-label">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 1 .5 4"/><polyline points="3 16 3 11 8 11"/></svg>
      マイグレーション実行履歴
    </div>
    <?php if (empty(trim($history))): ?>
      <div class="sm-history-empty">実行履歴はありません</div>
    <?php else: ?>
      <div class="sm-history-body"><?= htmlspecialchars($history) ?></div>
    <?php endif; ?>
  </div>

</div><!-- /.sm-wrap -->

<script>
(function () {
  const csrf = <?= json_encode($csrf) ?>;

  // ── ZIP drop zone ────────────────────────────────────────────
  const dropZone   = document.getElementById('dropZone');
  const zipInput   = document.getElementById('zipInput');
  const zipFnLabel = document.getElementById('zipFilename');

  zipInput.addEventListener('change', () => {
    zipFnLabel.textContent = zipInput.files[0]?.name ?? '';
  });
  dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('drag-over'); });
  dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
  dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('drag-over');
    if (e.dataTransfer.files[0]) {
      const dt = new DataTransfer();
      dt.items.add(e.dataTransfer.files[0]);
      zipInput.files = dt.files;
      zipFnLabel.textContent = e.dataTransfer.files[0].name;
    }
  });

  // ── Deploy form ──────────────────────────────────────────────
  document.getElementById('deployForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!zipInput.files[0]) { showToast('ZIPファイルを選択してください', 'error'); return; }
    const fd = new FormData(e.target);
    fd.set('_csrf', csrf);
    fd.set('zipfile', zipInput.files[0]);
    const btn        = document.getElementById('deployBtn');
    const detailBox  = document.getElementById('deployDetailBox');
    const detailFiles = document.getElementById('deployDetailFiles');
    const detailMeta  = document.getElementById('deployDetailMeta');
    const detailStatus = document.getElementById('deployDetailStatus');
    btn.disabled = true;
    btn.textContent = '展開中…';
    detailBox.style.display = 'none';
    try {
      const r = await fetch('index.php?page=deploy-zip', { method: 'POST', body: fd });
      const j = await r.json();
      if (j.success) {
        // Show detail box
        detailBox.style.display = 'block';
        detailStatus.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><polyline points="20 6 9 17 4 12"/></svg> インストール完了`;
        detailStatus.style.color = '#1a7a44';
        detailMeta.textContent   = `${j.timestamp}  ${j.zip_name}  ${j.count}ファイル`;
        // File list
        const lines = (j.files || []).map(f => '  ' + f);
        const extra = (j.files_total || 0) - lines.length;
        let html = lines.map(l => `<div>${l}</div>`).join('');
        if (extra > 0) html += `<div class="deploy-detail-more">... 他 ${extra} ファイル</div>`;
        detailFiles.innerHTML = html;
        showToast(j.message, 'success');
        setTimeout(() => location.reload(), 1200);
      } else {
        showToast(j.message, 'error');
      }
    } catch (err) {
      showToast('通信エラー: ' + err.message, 'error');
    } finally {
      btn.disabled = false;
      btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg> デプロイ実行`;
    }
  });

  // ── Maintenance mode toggle ──────────────────────────────────
  const maintenanceToggle = document.getElementById('maintenanceToggle');
  if (maintenanceToggle) {
    maintenanceToggle.addEventListener('change', async () => {
      const enable = maintenanceToggle.checked;
      const fd = new FormData();
      fd.append('_csrf', csrf);
      fd.append('enable', enable ? '1' : '0');
      try {
        const r = await fetch('index.php?page=maintenance-toggle', { method: 'POST', body: fd });
        const j = await r.json();
        if (j.success) {
          // Update UI
          const card   = document.getElementById('maintenanceCard');
          const badge  = document.getElementById('maintenanceBadge');
          const desc   = document.getElementById('maintenanceDesc');
          const label  = document.getElementById('toggleLabel');
          if (enable) {
            card.classList.add('is-on');
            badge.className = 'maintenance-status-badge on';
            badge.textContent = 'ON';
            desc.textContent = '現在メンテナンスモードがONです。フロントエンドへのアクセスがブロックされています。';
            label.textContent = 'ON';
          } else {
            card.classList.remove('is-on');
            badge.className = 'maintenance-status-badge off';
            badge.textContent = 'OFF';
            desc.textContent = 'OFFにしています。フロントエンドは通常通り公開中です。';
            label.textContent = 'OFF';
          }
          showToast(j.message, 'success');
        } else {
          maintenanceToggle.checked = !enable; // revert
          showToast(j.message, 'error');
        }
      } catch (err) {
        maintenanceToggle.checked = !enable;
        showToast('通信エラー: ' + err.message, 'error');
      }
    });
  }

  // ── SQL runner ───────────────────────────────────────────────
  // reloadAfter=true only when this is the final call in a sequence
  async function runSql(sql, label, reloadAfter = true, presetKey = '') {
    const log = document.getElementById('migrateLog');
    log.textContent = `[${label}] 実行中…`;
    log.style.display = 'block';
    const fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('sql', sql);
    if (presetKey) fd.append('preset_key', presetKey);
    try {
      const r = await fetch('index.php?page=db-migrate-run', { method: 'POST', body: fd });
      const j = await r.json();
      log.textContent += `\n[${label}] ${j.message}`;
      showToast(j.message, j.success ? 'success' : 'error');
      if (!j.success) throw new Error(j.message);
      if (reloadAfter) setTimeout(() => location.reload(), 800);
      return true;
    } catch (err) {
      log.textContent += '\nエラー: ' + err.message;
      showToast('エラー: ' + err.message, 'error');
      return false;
    }
  }

  // ── Run all pending presets sequentially ─────────────────────
  const runAllBtn = document.getElementById('runAllPending');
  if (runAllBtn) {
    runAllBtn.addEventListener('click', async () => {
      const pendingRows = [...document.querySelectorAll('.preset-row:not(.is-done)')];
      if (!pendingRows.length) return;

      const labels = pendingRows.map(r => r.dataset.label).join('、');
      if (!confirm(`以下のマイグレーションを実行しますか？\n${labels}\n\nこの操作は取り消せません。`)) return;

      runAllBtn.disabled = true;
      runAllBtn.textContent = '実行中…';

      const log = document.getElementById('migrateLog');
      log.textContent = '開始します…';
      log.style.display = 'block';

      let allOk = true;
      for (let i = 0; i < pendingRows.length; i++) {
        const row = pendingRows[i];
        const isLast = (i === pendingRows.length - 1);
        // Pass reloadAfter=false for all but last; last one reloads
        const ok = await runSql(row.dataset.sql, row.dataset.label, isLast, row.dataset.key);
        if (!ok) { allOk = false; break; }
      }

      if (!allOk) {
        runAllBtn.disabled = false;
        runAllBtn.textContent = '再試行';
      }
    });
  }

  // ── Custom SQL ────────────────────────────────────────────────
  document.getElementById('runCustomSql').addEventListener('click', () => {
    const sql = document.getElementById('customSql').value.trim();
    if (!sql) { showToast('SQLを入力してください', 'error'); return; }
    if (!confirm('カスタムSQLを実行しますか？この操作は取り消せません。')) return;
    runSql(sql, 'custom');
  });
})();
</script>
