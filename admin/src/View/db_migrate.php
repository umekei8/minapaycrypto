<?php
declare(strict_types=1);
// Variables provided by the controller:
//   $history  — newline-separated string of past migration log lines
//   $lastRunAt — string|null e.g. "2026-11-30 14:22" (most recent run timestamp)
//   $runCount  — int total number of successful SQL executions
//   $schemaVersion — string e.g. "v5" or "unknown"
$lastRunAt     = $lastRunAt     ?? null;
$runCount      = $runCount      ?? 0;
$schemaVersion = $schemaVersion ?? 'unknown';
?>

<style>
/* ── KPI row (SWAPay-style) ───────────────────────────────── */
.migrate-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}
.migrate-kpi {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  box-shadow: var(--shadow-sm);
}
.migrate-kpi-label {
  font-size: 11px;
  color: var(--text-secondary);
  text-transform: uppercase;
  letter-spacing: .06em;
  margin-bottom: 8px;
}
.migrate-kpi-value {
  font-size: 24px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.2;
}
.migrate-kpi-sub {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 4px;
}

/* ── 4-step progress bar (SWAPay-style) ─────────────────── */
.migrate-steps {
  display: flex;
  align-items: flex-start;
  gap: 0;
  margin-bottom: 24px;
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  box-shadow: var(--shadow-sm);
}
.migrate-step {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  position: relative;
}
.migrate-step + .migrate-step::before {
  content: '';
  position: absolute;
  left: -50%;
  top: 15px;
  width: 100%;
  height: 2px;
  background: var(--border);
  z-index: 0;
}
.migrate-step.done + .migrate-step::before { background: var(--green); }
.migrate-step-num {
  width: 32px; height: 32px;
  border-radius: 50%;
  background: var(--border);
  color: var(--text-muted);
  display: flex; align-items: center; justify-content: center;
  font-size: 13px; font-weight: 700;
  position: relative; z-index: 1;
  transition: background .2s, color .2s;
}
.migrate-step.done .migrate-step-num  { background: var(--green); color: #fff; }
.migrate-step.active .migrate-step-num{ background: var(--primary); color: #fff; }
.migrate-step-label {
  font-size: 11px;
  color: var(--text-secondary);
  margin-top: 8px;
  text-align: center;
}
.migrate-step.done .migrate-step-label  { color: var(--green-text); }
.migrate-step.active .migrate-step-label{ color: var(--primary); font-weight: 600; }

/* ── SQL editor ──────────────────────────────────────────── */
.migrate-editor {
  width: 100%; min-height: 220px;
  font-family: 'Courier New', monospace;
  font-size: 13px; line-height: 1.6;
  padding: 14px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--bg-secondary);
  color: var(--text);
  resize: vertical; outline: none;
}
.migrate-editor:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(192,57,43,.1);
}

/* ── Log output ──────────────────────────────────────────── */
.migrate-log {
  background: #0f172a; color: #94a3b8;
  border-radius: var(--radius);
  padding: 16px;
  font-family: monospace; font-size: 12px; line-height: 1.8;
  max-height: 280px; overflow-y: auto;
  white-space: pre-wrap;
}
.migrate-log .log-ok   { color: #4ade80; }
.migrate-log .log-err  { color: #f87171; }
.migrate-log .log-info { color: #60a5fa; }

.history-list { font-family: monospace; font-size: 12px; color: var(--text-secondary); line-height: 2; }

/* ── Schema version badge ────────────────────────────────── */
.schema-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 2px 10px;
  border-radius: 20px;
  font-size: 12px; font-weight: 600;
  background: var(--blue-bg); color: var(--blue-text);
}
</style>

<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
    <span>DBマイグレーション</span>
  </div>
</div>

<!-- KPI Cards (SWAPay-style) -->
<div class="migrate-kpis">
  <div class="migrate-kpi">
    <div class="migrate-kpi-label">スキーマバージョン</div>
    <div class="migrate-kpi-value">
      <span class="schema-badge"><?= htmlspecialchars($schemaVersion) ?></span>
    </div>
    <div class="migrate-kpi-sub">schema.sql ベース</div>
  </div>
  <div class="migrate-kpi">
    <div class="migrate-kpi-label">最終実行</div>
    <div class="migrate-kpi-value" style="font-size:16px">
      <?= $lastRunAt ? htmlspecialchars($lastRunAt) : '—' ?>
    </div>
    <div class="migrate-kpi-sub">このセッションの実行ログより</div>
  </div>
  <div class="migrate-kpi">
    <div class="migrate-kpi-label">累計実行SQL数</div>
    <div class="migrate-kpi-value"><?= (int)$runCount ?></div>
    <div class="migrate-kpi-sub">エラーなし完了のみカウント</div>
  </div>
</div>

<!-- 4-step progress (SWAPay-style) -->
<div class="migrate-steps" id="migrateSteps">
  <div class="migrate-step done" id="step1">
    <div class="migrate-step-num">✓</div>
    <div class="migrate-step-label">プリセット選択<br>または SQL 入力</div>
  </div>
  <div class="migrate-step" id="step2">
    <div class="migrate-step-num">2</div>
    <div class="migrate-step-label">内容確認・<br>実行ボタン押下</div>
  </div>
  <div class="migrate-step" id="step3">
    <div class="migrate-step-num">3</div>
    <div class="migrate-step-label">DB 実行中</div>
  </div>
  <div class="migrate-step" id="step4">
    <div class="migrate-step-num">4</div>
    <div class="migrate-step-label">完了・履歴に記録</div>
  </div>
</div>

<div class="alert-box alert-warning" style="margin-bottom:20px">
  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
  <div>
    <strong>スーパー管理者専用機能</strong> — 誤ったSQLを実行するとデータが失われる可能性があります。
    実行前に必ずバックアップを取得してください。<code>DROP DATABASE</code>・<code>TRUNCATE admins</code>は安全のためブロックされています。
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">

  <!-- Left: SQL editor -->
  <div class="card">
    <div class="card-header">
      <span style="font-weight:600">SQLを実行</span>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="btn btn-primary btn-sm" onclick="loadPreset('migrate_v6')">
          migrate_v6 ★
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v5')">
          migrate_v5
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v4')">
          migrate_v4
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v3')">
          migrate_v3
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v2')">
          migrate_v2
        </button>
        <button class="btn btn-secondary btn-sm" onclick="clearSql()">クリア</button>
      </div>
    </div>
    <div class="card-body">
      <textarea id="sqlEditor" class="migrate-editor"
        placeholder="ALTER TABLE merchants ADD COLUMN ...;
CREATE TABLE IF NOT EXISTS ...;"
        oninput="onSqlInput()"></textarea>

      <div style="margin-top:12px;display:flex;align-items:center;gap:10px">
        <button class="btn btn-primary" id="runBtn" onclick="runMigration()" disabled>
          <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="5 3 19 12 5 21 5 3"/></svg>
          実行する
        </button>
        <span id="runStatus" style="font-size:13px;color:var(--text-secondary)"></span>
      </div>

      <!-- Log output -->
      <div id="migrateLog" class="migrate-log" style="margin-top:16px;display:none"></div>
    </div>
  </div>

  <!-- Right: Presets + History -->
  <div style="display:flex;flex-direction:column;gap:16px">

    <div class="card">
      <div class="card-header" style="font-size:13px;font-weight:600">よく使うSQL</div>
      <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
        <button class="btn btn-secondary btn-sm" style="justify-content:flex-start" onclick="loadPreset('add_column')">
          カラム追加テンプレート
        </button>
        <button class="btn btn-secondary btn-sm" style="justify-content:flex-start" onclick="loadPreset('add_index')">
          インデックス追加
        </button>
        <button class="btn btn-secondary btn-sm" style="justify-content:flex-start" onclick="loadPreset('show_tables')">
          テーブル一覧を確認
        </button>
        <button class="btn btn-secondary btn-sm" style="justify-content:flex-start" onclick="loadPreset('show_columns')">
          カラム一覧 (payments)
        </button>
      </div>
    </div>

    <div class="card">
      <div class="card-header" style="font-size:13px;font-weight:600">実行履歴</div>
      <div class="card-body">
        <?php if (trim($history) && $history !== '（実行履歴なし）'): ?>
        <div class="history-list">
          <?php foreach (array_slice(array_filter(explode("\n", $history)), 0, 15) as $line): ?>
            <div><?= htmlspecialchars($line) ?></div>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p style="font-size:13px;color:var(--text-secondary)">実行履歴はありません。</p>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

<script>
const SQL_PRESETS = {
  migrate_v6: `-- migrate_v6: Online payments, payment links, recurring billing
-- Run via System > DB Migrate in admin

-- 1. payments: add origin, payment_link_id, customer fields
ALTER TABLE \`payments\`
  ADD COLUMN IF NOT EXISTS \`origin\` ENUM('terminal','online','api') NOT NULL DEFAULT 'terminal' AFTER \`device_id\`,
  ADD COLUMN IF NOT EXISTS \`payment_link_id\` INT NULL AFTER \`origin\`,
  ADD COLUMN IF NOT EXISTS \`customer_name\` VARCHAR(200) NULL AFTER \`payment_link_id\`,
  ADD COLUMN IF NOT EXISTS \`customer_email\` VARCHAR(255) NULL AFTER \`customer_name\`,
  ADD COLUMN IF NOT EXISTS \`customer_memo\` VARCHAR(500) NULL AFTER \`customer_email\`;

-- 2. payment_links table
CREATE TABLE IF NOT EXISTS \`payment_links\` (
  \`id\`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  \`merchant_id\`       INT            NOT NULL,
  \`token\`             VARCHAR(64)    NOT NULL UNIQUE,
  \`title\`             VARCHAR(200)   NOT NULL,
  \`description\`       TEXT           NULL,
  \`amount_jpy\`        INT            NOT NULL DEFAULT 0,
  \`currency\`          VARCHAR(10)    NOT NULL DEFAULT 'XRP',
  \`receiving_address\` VARCHAR(200)   NOT NULL,
  \`network\`           VARCHAR(30)    NULL,
  \`type\`              ENUM('one_time','reusable','recurring') NOT NULL DEFAULT 'one_time',
  \`max_uses\`          INT            NULL,
  \`use_count\`         INT            NOT NULL DEFAULT 0,
  \`expires_at\`        DATETIME       NULL,
  \`status\`            ENUM('active','inactive','expired') NOT NULL DEFAULT 'active',
  \`memo\`              TEXT           NULL,
  \`created_at\`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  KEY \`idx_merchant\` (\`merchant_id\`),
  KEY \`idx_token\` (\`token\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. recurring_billings table
CREATE TABLE IF NOT EXISTS \`recurring_billings\` (
  \`id\`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  \`merchant_id\`       INT            NOT NULL,
  \`payment_link_id\`   INT UNSIGNED   NOT NULL,
  \`customer_name\`     VARCHAR(200)   NOT NULL,
  \`customer_email\`    VARCHAR(255)   NOT NULL,
  \`amount_jpy\`        INT            NOT NULL,
  \`currency\`          VARCHAR(10)    NOT NULL DEFAULT 'XRP',
  \`cycle\`             ENUM('weekly','monthly','yearly') NOT NULL DEFAULT 'monthly',
  \`next_billing_at\`   DATETIME       NOT NULL,
  \`last_billed_at\`    DATETIME       NULL,
  \`status\`            ENUM('active','paused','cancelled') NOT NULL DEFAULT 'active',
  \`memo\`              TEXT           NULL,
  \`created_at\`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  KEY \`idx_merchant\` (\`merchant_id\`),
  KEY \`idx_next_billing\` (\`next_billing_at\`, \`status\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. email_logs table
CREATE TABLE IF NOT EXISTS \`email_logs\` (
  \`id\`              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  \`merchant_id\`     INT            NOT NULL,
  \`type\`            ENUM('invoice','recurring','manual') NOT NULL DEFAULT 'manual',
  \`to_email\`        VARCHAR(255)   NOT NULL,
  \`to_name\`         VARCHAR(200)   NULL,
  \`subject\`         VARCHAR(500)   NOT NULL,
  \`body_html\`       TEXT           NULL,
  \`payment_link_id\` INT UNSIGNED   NULL,
  \`status\`          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  \`error_message\`   TEXT           NULL,
  \`sent_at\`         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  KEY \`idx_merchant\` (\`merchant_id\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. merchants: add feature-enable flags
ALTER TABLE \`merchants\`
  ADD COLUMN IF NOT EXISTS \`online_payment_enabled\` TINYINT(1) NOT NULL DEFAULT 0 AFTER \`status\`,
  ADD COLUMN IF NOT EXISTS \`terminal_enabled\` TINYINT(1) NOT NULL DEFAULT 1 AFTER \`online_payment_enabled\`,
  ADD COLUMN IF NOT EXISTS \`api_enabled\` TINYINT(1) NOT NULL DEFAULT 0 AFTER \`terminal_enabled\`;
`,
  migrate_v5: `-- migrate_v5: Settlement management tables
CREATE TABLE IF NOT EXISTS \`settlement_invoices\` (
  \`id\`                 INT           NOT NULL AUTO_INCREMENT,
  \`invoice_no\`         VARCHAR(30)   NOT NULL COMMENT 'INV-YYYYMM-NNN',
  \`merchant_id\`        INT           NOT NULL,
  \`billing_period\`     CHAR(7)       NOT NULL COMMENT 'YYYY-MM',
  \`total_sales_jpy\`    BIGINT        NOT NULL DEFAULT 0,
  \`fee_percent\`        DECIMAL(5,2)  NOT NULL DEFAULT 5.00,
  \`invoice_amount_jpy\` BIGINT        NOT NULL DEFAULT 0,
  \`tx_count\`           INT           NOT NULL DEFAULT 0,
  \`tts_rate_json\`      TEXT          NULL,
  \`due_date\`           DATE          NULL,
  \`status\`             ENUM('unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid',
  \`notified_at\`        DATETIME      NULL,
  \`paid_at\`            DATETIME      NULL,
  \`created_at\`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_invoice_no (\`invoice_no\`),
  UNIQUE KEY uq_merchant_period (\`merchant_id\`, \`billing_period\`),
  INDEX idx_status (\`status\`),
  INDEX idx_billing_period (\`billing_period\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS \`settlement_receipts\` (
  \`id\`             INT           NOT NULL AUTO_INCREMENT,
  \`invoice_id\`     INT           NOT NULL,
  \`amount_jpy\`     BIGINT        NOT NULL,
  \`payment_method\` ENUM('bank_transfer','cash','credit_card','other') NOT NULL DEFAULT 'bank_transfer',
  \`reference\`      VARCHAR(255)  NULL,
  \`received_at\`    DATE          NOT NULL,
  \`note\`           TEXT          NULL,
  \`created_by\`     INT           NULL,
  \`created_at\`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  INDEX idx_invoice (\`invoice_id\`),
  INDEX idx_received_at (\`received_at\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;`,

  migrate_v4: `-- migrate_v4: Agency & Merchant cashback system
CREATE TABLE IF NOT EXISTS \`agents\` (
  \`id\`              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  \`code\`            VARCHAR(10)    NOT NULL UNIQUE,
  \`name\`            VARCHAR(200)   NOT NULL,
  \`email\`           VARCHAR(255)   NOT NULL,
  \`phone\`           VARCHAR(30)    NULL,
  \`company\`         VARCHAR(200)   NULL,
  \`rank\`            ENUM('L1','L2','L3','L4','L5') NOT NULL DEFAULT 'L1',
  \`parent_agent_id\` INT UNSIGNED   NULL,
  \`status\`          ENUM('active','suspended') NOT NULL DEFAULT 'active',
  \`memo\`            TEXT           NULL,
  \`created_at\`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  INDEX idx_rank (\`rank\`),
  INDEX idx_status (\`status\`),
  INDEX idx_parent (\`parent_agent_id\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE \`merchants\`
  ADD COLUMN IF NOT EXISTS \`agent_id\` INT UNSIGNED NULL AFTER \`memo\`;

CREATE TABLE IF NOT EXISTS \`agent_terminal_rewards\` (
  \`id\`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`    INT UNSIGNED NOT NULL,
  \`device_id\`   INT UNSIGNED NOT NULL,
  \`merchant_id\` INT UNSIGNED NOT NULL,
  \`amount\`      INT          NOT NULL,
  \`status\`      ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`     DATETIME NULL,
  \`created_at\`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_device_agent (\`device_id\`,\`agent_id\`),
  INDEX idx_agent (\`agent_id\`),
  INDEX idx_status (\`status\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS \`agent_monthly_commissions\` (
  \`id\`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`    INT UNSIGNED NOT NULL,
  \`merchant_id\` INT UNSIGNED NOT NULL,
  \`year_month\`  CHAR(7)      NOT NULL,
  \`base_jpy\`    BIGINT       NOT NULL,
  \`rate\`        DECIMAL(5,2) NOT NULL,
  \`amount\`      INT          NOT NULL,
  \`status\`      ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`     DATETIME NULL,
  \`created_at\`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_agent_merchant_month (\`agent_id\`,\`merchant_id\`,\`year_month\`),
  INDEX idx_agent (\`agent_id\`),
  INDEX idx_ym (\`year_month\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS \`agent_referral_rewards\` (
  \`id\`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`       INT UNSIGNED NOT NULL,
  \`child_agent_id\` INT UNSIGNED NOT NULL,
  \`child_rank\`     ENUM('L1','L2','L3','L4','L5') NOT NULL,
  \`admission_fee\`  INT          NOT NULL,
  \`rate\`           DECIMAL(5,2) NOT NULL,
  \`amount\`         INT          NOT NULL,
  \`status\`         ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`        DATETIME NULL,
  \`created_at\`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_child (\`child_agent_id\`),
  INDEX idx_agent (\`agent_id\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS \`merchant_cashback\` (
  \`id\`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`merchant_id\`    INT UNSIGNED NOT NULL,
  \`year_month\`     CHAR(7)      NOT NULL,
  \`tx_count\`       INT          NOT NULL,
  \`rate\`           DECIMAL(5,2) NOT NULL,
  \`base_jpy\`       BIGINT       NOT NULL,
  \`amount\`         INT          NOT NULL,
  \`status\`         ENUM('pending','paid','skipped') NOT NULL DEFAULT 'pending',
  \`paid_at\`        DATETIME NULL,
  \`created_at\`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_merchant_month (\`merchant_id\`,\`year_month\`),
  INDEX idx_status (\`status\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;`,

  migrate_v3: `-- migrate_v3: Add viewer role + operator wallet settings keys
ALTER TABLE \`admins\`
  MODIFY COLUMN \`role\` ENUM('super','admin','viewer') NOT NULL DEFAULT 'admin';

INSERT IGNORE INTO \`settings\` (\`key\`, \`value\`) VALUES
  ('wallet_BTC_merchant', ''),
  ('wallet_BTC_operator', ''),
  ('wallet_BTC_network',  'mainnet'),
  ('wallet_ETH_merchant', ''),
  ('wallet_ETH_operator', ''),
  ('wallet_ETH_network',  'ERC-20 (mainnet)'),
  ('wallet_XRP_merchant', ''),
  ('wallet_XRP_operator', ''),
  ('wallet_XRP_network',  'XRPL mainnet');

INSERT IGNORE INTO \`settings\` (\`key\`, \`value\`) VALUES ('migration_history', '');`,

  migrate_v2: `-- migrate_v2: Add columns for merchant review flow
ALTER TABLE merchants
  ADD COLUMN IF NOT EXISTS reviewed_by       INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS reviewed_at       DATETIME     NULL,
  ADD COLUMN IF NOT EXISTS review_note       TEXT         NULL,
  ADD COLUMN IF NOT EXISTS portal_email      VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS portal_password   VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS portal_enabled    TINYINT(1)   NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS name_kana         VARCHAR(200) NULL,
  ADD COLUMN IF NOT EXISTS representative    VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS website           VARCHAR(400) NULL,
  ADD COLUMN IF NOT EXISTS business_category VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS contract_start    DATE         NULL,
  ADD COLUMN IF NOT EXISTS contract_end      DATE         NULL,
  ADD COLUMN IF NOT EXISTS memo              TEXT         NULL;

ALTER TABLE devices
  ADD COLUMN IF NOT EXISTS supported_currencies VARCHAR(100) NULL DEFAULT 'BTC,ETH,XRP';`,

  add_column: `-- Column addition template
ALTER TABLE table_name
  ADD COLUMN IF NOT EXISTS new_column VARCHAR(255) NULL COMMENT 'description';`,

  add_index: `-- Index addition template
ALTER TABLE table_name
  ADD INDEX IF NOT EXISTS idx_column_name (column_name);`,

  show_tables: `SHOW TABLES;`,
  show_columns: `SHOW COLUMNS FROM payments;`,
};

// Update progress steps UI
function setStep(n) {
  for (let i = 1; i <= 4; i++) {
    const el = document.getElementById('step' + i);
    if (!el) continue;
    el.classList.remove('done', 'active');
    const num = el.querySelector('.migrate-step-num');
    if (i < n) {
      el.classList.add('done');
      num.textContent = '✓';
    } else if (i === n) {
      el.classList.add('active');
      num.textContent = String(i);
    } else {
      num.textContent = String(i);
    }
  }
}

function onSqlInput() {
  const hasContent = document.getElementById('sqlEditor').value.trim().length > 0;
  document.getElementById('runBtn').disabled = !hasContent;
  if (hasContent) setStep(2);
  else setStep(1);
}

function loadPreset(key) {
  document.getElementById('sqlEditor').value = SQL_PRESETS[key] ?? '';
  onSqlInput();
}

function clearSql() {
  document.getElementById('sqlEditor').value = '';
  document.getElementById('migrateLog').style.display = 'none';
  document.getElementById('runStatus').textContent = '';
  document.getElementById('runBtn').disabled = true;
  setStep(1);
}

async function runMigration() {
  const sql = document.getElementById('sqlEditor').value.trim();
  if (!sql) { showToast('SQLが空です。', 'error'); return; }

  if (!confirm('以下のSQLを実行します。よろしいですか？\n\n' + sql.substring(0, 200) + (sql.length > 200 ? '…' : ''))) return;

  const btn    = document.getElementById('runBtn');
  const status = document.getElementById('runStatus');
  const log    = document.getElementById('migrateLog');
  btn.disabled = true;
  log.style.display = 'block';
  log.innerHTML = '';
  setStep(3);

  // Split into individual statements
  const stmts = sql.split(';')
    .map(s => s.trim())
    .filter(s => s && !s.startsWith('--') && s.replace(/--[^\n]*/g, '').trim());
  let successCount = 0;

  for (const stmt of stmts) {
    status.textContent = `実行中 ${successCount + 1}/${stmts.length}...`;
    try {
      const res  = await fetch('index.php?page=db-migrate-run', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ sql: stmt + ';', _csrf: CSRF }),
      });
      const json = await res.json();
      if (json.success) {
        successCount++;
        (json.log ?? []).forEach(l => {
          log.innerHTML += `<div class="log-ok">${escHtml(l)}</div>`;
        });
      } else {
        log.innerHTML += `<div class="log-err">ERROR: ${escHtml(json.message)}</div>`;
        status.textContent = '✗ エラー';
        status.style.color = 'var(--red)';
        btn.disabled = false;
        setStep(2);
        showToast(json.message, 'error');
        return;
      }
    } catch (e) {
      log.innerHTML += `<div class="log-err">ネットワークエラー: ${escHtml(e.message)}</div>`;
      btn.disabled = false;
      setStep(2);
      return;
    }
  }

  btn.disabled = false;
  status.textContent = `✓ ${successCount}件のSQL文を実行しました。`;
  status.style.color = 'var(--green)';
  log.innerHTML += `<div class="log-info">完了: ${new Date().toLocaleString('ja-JP')}</div>`;
  setStep(4);
  showToast(`${successCount}件のSQL文を実行しました。`, 'success');
}

function escHtml(s) {
  return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

// Initialize: step 1 is always "done" (SQL ready to input)
setStep(1);
</script>
