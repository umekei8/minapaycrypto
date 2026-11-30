<?php
declare(strict_types=1);
// $history — string with past migration log
?>

<style>
.migrate-editor {
  width: 100%; min-height: 220px; font-family: 'Courier New', monospace;
  font-size: 13px; line-height: 1.6; padding: 14px; border: 1px solid var(--border);
  border-radius: 10px; background: var(--bg-secondary); color: var(--text-primary);
  resize: vertical; outline: none;
}
.migrate-editor:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(192,57,43,.1); }
.migrate-log {
  background: #0f172a; color: #94a3b8; border-radius: 10px;
  padding: 16px; font-family: monospace; font-size: 12px; line-height: 1.8;
  max-height: 280px; overflow-y: auto; white-space: pre-wrap;
}
.migrate-log .log-ok   { color: #4ade80; }
.migrate-log .log-err  { color: #f87171; }
.migrate-log .log-info { color: #60a5fa; }
.history-list { font-family: monospace; font-size: 12px; color: var(--text-secondary); line-height: 2; }
</style>

<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
    <span>DBマイグレーション</span>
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
        <button class="btn btn-primary btn-sm" onclick="loadPreset('migrate_v5')">
          migrate_v5 を読み込む ★
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v4')">
          migrate_v4 を読み込む
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v3')">
          migrate_v3 を読み込む
        </button>
        <button class="btn btn-secondary btn-sm" onclick="loadPreset('migrate_v2')">
          migrate_v2 を読み込む
        </button>
        <button class="btn btn-secondary btn-sm" onclick="clearSql()">クリア</button>
      </div>
    </div>
    <div class="card-body">
      <textarea id="sqlEditor" class="migrate-editor" placeholder="ALTER TABLE merchants ADD COLUMN ...;
CREATE TABLE IF NOT EXISTS ...;"></textarea>

      <div style="margin-top:12px;display:flex;align-items:center;gap:10px">
        <button class="btn btn-primary" id="runBtn" onclick="runMigration()">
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
          カラム一覧を確認 (payments)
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
  migrate_v5: `-- migrate_v5: Settlement management tables (精算管理)
-- ① Invoice table (one row per merchant per billing month)
CREATE TABLE IF NOT EXISTS \`settlement_invoices\` (
  \`id\`                 INT           NOT NULL AUTO_INCREMENT,
  \`invoice_no\`         VARCHAR(30)   NOT NULL COMMENT 'INV-YYYYMM-NNN',
  \`merchant_id\`        INT           NOT NULL,
  \`billing_period\`     CHAR(7)       NOT NULL COMMENT 'YYYY-MM',
  \`total_sales_jpy\`    BIGINT        NOT NULL DEFAULT 0 COMMENT 'Total crypto sales in JPY',
  \`fee_percent\`        DECIMAL(5,2)  NOT NULL DEFAULT 5.00 COMMENT 'Operator fee rate applied',
  \`invoice_amount_jpy\` BIGINT        NOT NULL DEFAULT 0 COMMENT 'Fee billed to merchant in JPY',
  \`tx_count\`           INT           NOT NULL DEFAULT 0 COMMENT 'Number of completed payments',
  \`tts_rate_json\`      TEXT          NULL COMMENT 'TTS rate snapshot at invoice generation (JSON)',
  \`due_date\`           DATE          NULL,
  \`status\`             ENUM('unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid',
  \`notified_at\`        DATETIME      NULL COMMENT 'Invoice email sent at',
  \`paid_at\`            DATETIME      NULL COMMENT 'Fully paid at',
  \`created_at\`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_invoice_no (\`invoice_no\`),
  UNIQUE KEY uq_merchant_period (\`merchant_id\`, \`billing_period\`),
  INDEX idx_status (\`status\`),
  INDEX idx_billing_period (\`billing_period\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ② Receipt table (payment receipts / 消し込み records)
CREATE TABLE IF NOT EXISTS \`settlement_receipts\` (
  \`id\`             INT           NOT NULL AUTO_INCREMENT,
  \`invoice_id\`     INT           NOT NULL,
  \`amount_jpy\`     BIGINT        NOT NULL COMMENT 'Amount received in JPY',
  \`payment_method\` ENUM('bank_transfer','cash','credit_card','other') NOT NULL DEFAULT 'bank_transfer',
  \`reference\`      VARCHAR(255)  NULL COMMENT 'Bank transfer reference number etc.',
  \`received_at\`    DATE          NOT NULL,
  \`note\`           TEXT          NULL,
  \`created_by\`     INT           NULL COMMENT 'Admin user id who recorded this',
  \`created_at\`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  INDEX idx_invoice (\`invoice_id\`),
  INDEX idx_received_at (\`received_at\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;`,

  migrate_v4: `-- migrate_v4: Agency & Merchant cashback system
-- ① 代理店テーブル
CREATE TABLE IF NOT EXISTS \`agents\` (
  \`id\`              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  \`code\`            VARCHAR(10)    NOT NULL UNIQUE COMMENT 'A0001形式',
  \`name\`            VARCHAR(200)   NOT NULL,
  \`email\`           VARCHAR(255)   NOT NULL,
  \`phone\`           VARCHAR(30)    NULL,
  \`company\`         VARCHAR(200)   NULL,
  \`rank\`            ENUM('L1','L2','L3','L4','L5') NOT NULL DEFAULT 'L1',
  \`parent_agent_id\` INT UNSIGNED   NULL COMMENT '紹介元代理店',
  \`status\`          ENUM('active','suspended') NOT NULL DEFAULT 'active',
  \`memo\`            TEXT           NULL,
  \`created_at\`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  \`updated_at\`      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  INDEX idx_rank (\`rank\`),
  INDEX idx_status (\`status\`),
  INDEX idx_parent (\`parent_agent_id\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ② merchantsテーブルに代理店IDを追加
ALTER TABLE \`merchants\`
  ADD COLUMN IF NOT EXISTS \`agent_id\` INT UNSIGNED NULL COMMENT '紹介代理店ID' AFTER \`memo\`;

-- ③ 端末販売報酬テーブル（端末1台登録ごとに1回）
CREATE TABLE IF NOT EXISTS \`agent_terminal_rewards\` (
  \`id\`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`    INT UNSIGNED NOT NULL,
  \`device_id\`   INT UNSIGNED NOT NULL,
  \`merchant_id\` INT UNSIGNED NOT NULL,
  \`amount\`      INT          NOT NULL COMMENT '報酬額(円)',
  \`status\`      ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`     DATETIME NULL,
  \`created_at\`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_device_agent (\`device_id\`,\`agent_id\`),
  INDEX idx_agent (\`agent_id\`),
  INDEX idx_status (\`status\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ④ 継続報酬テーブル（月次・加盟店別）
CREATE TABLE IF NOT EXISTS \`agent_monthly_commissions\` (
  \`id\`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`    INT UNSIGNED NOT NULL,
  \`merchant_id\` INT UNSIGNED NOT NULL,
  \`year_month\`  CHAR(7)      NOT NULL COMMENT 'YYYY-MM',
  \`base_jpy\`    BIGINT       NOT NULL COMMENT '対象月の決済総額(円)',
  \`rate\`        DECIMAL(5,2) NOT NULL COMMENT '継続報酬率(%)',
  \`amount\`      INT          NOT NULL COMMENT '報酬額(円)',
  \`status\`      ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`     DATETIME NULL,
  \`created_at\`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_agent_merchant_month (\`agent_id\`,\`merchant_id\`,\`year_month\`),
  INDEX idx_agent (\`agent_id\`),
  INDEX idx_ym (\`year_month\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ⑤ 代理店紹介報酬テーブル（新規代理店入会時1回）
CREATE TABLE IF NOT EXISTS \`agent_referral_rewards\` (
  \`id\`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`agent_id\`       INT UNSIGNED NOT NULL COMMENT '報酬受取代理店',
  \`child_agent_id\` INT UNSIGNED NOT NULL COMMENT '入会した代理店',
  \`child_rank\`     ENUM('L1','L2','L3','L4','L5') NOT NULL,
  \`admission_fee\`  INT          NOT NULL COMMENT '入会金(円)',
  \`rate\`           DECIMAL(5,2) NOT NULL COMMENT '紹介報酬率(%)',
  \`amount\`         INT          NOT NULL COMMENT '報酬額(円)',
  \`status\`         ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  \`paid_at\`        DATETIME NULL,
  \`created_at\`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (\`id\`),
  UNIQUE KEY uq_child (\`child_agent_id\`),
  INDEX idx_agent (\`agent_id\`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ⑥ 加盟店キャッシュバックテーブル（月次）
CREATE TABLE IF NOT EXISTS \`merchant_cashback\` (
  \`id\`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  \`merchant_id\`    INT UNSIGNED NOT NULL,
  \`year_month\`     CHAR(7)      NOT NULL COMMENT 'YYYY-MM',
  \`tx_count\`       INT          NOT NULL COMMENT '月内決済件数',
  \`rate\`           DECIMAL(5,2) NOT NULL COMMENT 'キャッシュバック率(%)',
  \`base_jpy\`       BIGINT       NOT NULL COMMENT '対象月の決済総額(円)',
  \`amount\`         INT          NOT NULL COMMENT 'キャッシュバック額(円)',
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
  ADD COLUMN IF NOT EXISTS reviewed_by       INT UNSIGNED NULL COMMENT 'Reviewer admin id',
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

function loadPreset(key) {
  document.getElementById('sqlEditor').value = SQL_PRESETS[key] ?? '';
}

function clearSql() {
  document.getElementById('sqlEditor').value = '';
  document.getElementById('migrateLog').style.display = 'none';
}

async function runMigration() {
  const sql = document.getElementById('sqlEditor').value.trim();
  if (!sql) { showToast('SQLが空です。', 'error'); return; }

  if (!confirm('以下のSQLを実行します。よろしいですか？\n\n' + sql.substring(0,200) + (sql.length>200?'…':''))) return;

  const btn    = document.getElementById('runBtn');
  const status = document.getElementById('runStatus');
  const log    = document.getElementById('migrateLog');
  btn.disabled = true;
  log.style.display = 'block';
  log.innerHTML = '';

  // Split into individual statements and execute one by one
  const stmts = sql.split(';').map(s => s.trim()).filter(s => s && !s.startsWith('--') && s.replace(/--[^\n]*/g,'').trim());
  let successCount = 0;

  for (const stmt of stmts) {
    status.textContent = `実行中 ${successCount + 1}/${stmts.length}...`;
    try {
      const res  = await fetch('index.php?page=db-migrate-run', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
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
        status.style.color = 'var(--danger)';
        btn.disabled = false;
        showToast(json.message, 'error');
        return;
      }
    } catch (e) {
      log.innerHTML += `<div class="log-err">ネットワークエラー: ${escHtml(e.message)}</div>`;
      btn.disabled = false;
      return;
    }
  }

  const json = { success: true, message: `${successCount}件のSQL文を実行しました。` };
  btn.disabled = false;

  if (json.success) {
    status.textContent = '✓ ' + json.message;
    status.style.color = 'var(--success)';
    log.innerHTML += `<div class="log-info">完了: ${new Date().toLocaleString('ja-JP')}</div>`;
    showToast(json.message, 'success');
  } else {
    status.textContent = '✗ エラー';
    status.style.color = 'var(--danger)';
    log.innerHTML = (json.log ?? []).map(l => `<div class="log-ok">${escHtml(l)}</div>`).join('');
    log.innerHTML += `<div class="log-err">ERROR: ${escHtml(json.message)}</div>`;
    showToast(json.message, 'error');
  }
}

function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

// Auto-load migrate_v3 on page open if editor is empty
document.addEventListener('DOMContentLoaded', function() {
  const editor = document.getElementById('sqlEditor');
  if (!editor.value.trim()) {
    loadPreset('migrate_v3');
  }
});
</script>
