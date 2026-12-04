<?php
declare(strict_types=1);
/**
 * System Management page — ZIP deploy + DB migration (unified)
 * Variables from AdminController::systemManage():
 *   $history  — newline-separated migration history string
 */
$history = $history ?? '（実行履歴なし）';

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
        'desc'    => 'Settings, devices テーブル作成',
        'danger'  => false,
        'sql'     => <<<'SQL'
CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(100) PRIMARY KEY,
  `value` TEXT,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS devices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  merchant_id INT NOT NULL,
  device_token VARCHAR(64) UNIQUE NOT NULL,
  label VARCHAR(100),
  status ENUM('active','inactive') DEFAULT 'active',
  last_seen_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_merchant (merchant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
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
  email VARCHAR(255) UNIQUE NOT NULL,
  commission_rate DECIMAL(6,4) NOT NULL DEFAULT 10.0,
  status ENUM('active','inactive') DEFAULT 'active',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_merchants (
  agent_id INT NOT NULL,
  merchant_id INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (agent_id, merchant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_commissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  agent_id INT NOT NULL,
  period VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
  total_payment_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  commission_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('pending','paid') DEFAULT 'pending',
  paid_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agent_period (agent_id, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL,
    ],
    'migrate_v5' => [
        'label'   => 'migrate_v5',
        'desc'    => 'Settlement invoices テーブル作成',
        'danger'  => false,
        'sql'     => <<<'SQL'
CREATE TABLE IF NOT EXISTS settlement_invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  merchant_id INT NOT NULL,
  period VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
  total_payment_count INT NOT NULL DEFAULT 0,
  total_fiat_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  merchant_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  operator_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  tts_rate DECIMAL(14,6),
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
];

$csrf = Auth::csrfToken();
?>

<style>
/* ── System Manage page styles ───────────────────────────── */
.sm-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 24px;
  margin-bottom: 28px;
}
@media (max-width: 900px) { .sm-grid { grid-template-columns: 1fr; } }

.sm-section {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 28px;
  box-shadow: var(--shadow-sm);
}

.sm-section-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 6px;
  display: flex;
  align-items: center;
  gap: 8px;
}

.sm-section-title svg {
  width: 16px; height: 16px;
  stroke-width: 2;
  color: var(--primary);
}

.sm-section-desc {
  font-size: 12px;
  color: var(--text-muted);
  margin-bottom: 20px;
}

/* Drop zone */
.drop-zone {
  border: 2px dashed var(--border);
  border-radius: var(--radius);
  padding: 36px 20px;
  text-align: center;
  cursor: pointer;
  transition: border-color .15s, background .15s;
  position: relative;
}
.drop-zone:hover, .drop-zone.drag-over {
  border-color: var(--primary);
  background: var(--primary-light);
}
.drop-zone input[type="file"] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%; height: 100%;
}
.drop-zone-icon {
  font-size: 32px;
  margin-bottom: 10px;
}
.drop-zone-label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
  margin-bottom: 4px;
}
.drop-zone-hint {
  font-size: 11px;
  color: var(--text-muted);
}
.drop-zone-filename {
  margin-top: 10px;
  font-size: 12px;
  color: var(--primary);
  font-weight: 600;
}

/* Preset buttons */
.preset-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.preset-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--bg-secondary);
  transition: border-color .15s, background .15s;
}
.preset-item:hover {
  border-color: var(--primary);
  background: var(--primary-light);
}
.preset-item-info {
  flex: 1;
  min-width: 0;
}
.preset-item-label {
  font-size: 12px;
  font-weight: 700;
  color: var(--text);
  font-family: 'Courier New', monospace;
}
.preset-item-desc {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 2px;
}
.preset-run-btn {
  flex-shrink: 0;
  padding: 6px 14px;
  font-size: 12px;
  font-weight: 600;
  background: var(--primary);
  color: #fff;
  border: none;
  border-radius: var(--radius-sm);
  cursor: pointer;
  transition: background .15s;
}
.preset-run-btn:hover { background: var(--primary-dark); }

/* Custom SQL textarea */
.custom-sql-wrap {
  margin-top: 20px;
}
.custom-sql-wrap textarea {
  width: 100%;
  height: 110px;
  padding: 10px 12px;
  border: 1.5px solid var(--border);
  border-radius: var(--radius-sm);
  font-family: 'Courier New', monospace;
  font-size: 12px;
  color: var(--text);
  background: var(--bg-secondary);
  resize: vertical;
  outline: none;
  transition: border-color .15s;
}
.custom-sql-wrap textarea:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(192,57,43,.10);
}

/* Result log */
.sm-log {
  margin-top: 16px;
  display: none;
  background: #0f172a;
  color: #e2e8f0;
  border-radius: var(--radius-sm);
  padding: 14px 16px;
  font-family: 'Courier New', monospace;
  font-size: 12px;
  line-height: 1.6;
  max-height: 200px;
  overflow-y: auto;
  white-space: pre-wrap;
  word-break: break-all;
}

/* History */
.sm-history {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 24px 28px;
  box-shadow: var(--shadow-sm);
}
.sm-history-title {
  font-size: 14px;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 14px;
}
.sm-history-body {
  background: var(--bg-secondary);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  padding: 12px 14px;
  font-family: 'Courier New', monospace;
  font-size: 11px;
  color: var(--text-secondary);
  line-height: 1.7;
  max-height: 160px;
  overflow-y: auto;
  white-space: pre-wrap;
}
</style>

<!-- Page heading -->
<div class="page-header" style="margin-bottom:24px">
  <h1 class="page-title">システム管理</h1>
  <p style="font-size:13px;color:var(--text-muted);margin-top:4px">
    ZIPデプロイおよびDBマイグレーションを実行できます。操作は取り消せません。
  </p>
</div>

<div class="sm-grid">

  <!-- ZIP Deploy -->
  <div class="sm-section">
    <div class="sm-section-title">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg>
      ZIPファイルデプロイ
    </div>
    <div class="sm-section-desc">ZIPファイルをアップロードしてサーバーに展開します</div>

    <form id="deployForm">
      <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
      <div class="drop-zone" id="dropZone">
        <input type="file" name="zipfile" id="zipInput" accept=".zip">
        <div class="drop-zone-icon">📦</div>
        <div class="drop-zone-label">クリックまたはドラッグ＆ドロップ</div>
        <div class="drop-zone-hint">ZIPファイルのみ（最大50MB）</div>
        <div class="drop-zone-filename" id="zipFilename"></div>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;margin-top:14px;height:42px;font-size:14px">
        デプロイ実行
      </button>
    </form>
    <div class="sm-log" id="deployLog"></div>
  </div>

  <!-- DB Migration -->
  <div class="sm-section">
    <div class="sm-section-title">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
      DBマイグレーション
    </div>
    <div class="sm-section-desc">プリセットSQLをワンクリックで実行、またはカスタムSQLを手動入力</div>

    <div class="preset-list">
      <?php foreach ($SQL_PRESETS as $key => $preset): ?>
      <div class="preset-item">
        <div class="preset-item-info">
          <div class="preset-item-label"><?= htmlspecialchars($preset['label']) ?></div>
          <div class="preset-item-desc"><?= htmlspecialchars($preset['desc']) ?></div>
        </div>
        <button class="preset-run-btn"
                data-sql="<?= htmlspecialchars($preset['sql']) ?>"
                data-label="<?= htmlspecialchars($preset['label']) ?>">
          実行
        </button>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="custom-sql-wrap">
      <label style="font-size:12px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:6px">カスタムSQL</label>
      <textarea id="customSql" placeholder="ALTER TABLE ... / CREATE TABLE ... など複数ステートメントはセミコロン区切り"></textarea>
      <button class="btn btn-primary" id="runCustomSql"
              style="width:100%;height:38px;font-size:13px;margin-top:8px">
        カスタムSQL実行
      </button>
    </div>
    <div class="sm-log" id="migrateLog"></div>
  </div>

</div>

<!-- History -->
<div class="sm-history">
  <div class="sm-history-title">マイグレーション実行履歴</div>
  <div class="sm-history-body"><?= htmlspecialchars($history) ?></div>
</div>

<script>
(function () {
  const csrf = <?= json_encode($csrf) ?>;

  // ── ZIP drop zone ────────────────────────────────────────────
  const dropZone  = document.getElementById('dropZone');
  const zipInput  = document.getElementById('zipInput');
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
    const log = document.getElementById('deployLog');
    log.textContent = '展開中…';
    log.style.display = 'block';
    try {
      const r = await fetch('index.php?page=deploy-zip', { method: 'POST', body: fd });
      const j = await r.json();
      log.textContent = j.message + (j.log ? '\n' + j.log.join('\n') : '');
      showToast(j.message, j.success ? 'success' : 'error');
    } catch (err) {
      log.textContent = 'エラー: ' + err.message;
      showToast('通信エラー', 'error');
    }
  });

  // ── SQL runner (preset + custom) ────────────────────────────
  async function runSql(sql, label) {
    const log = document.getElementById('migrateLog');
    log.textContent = `[${label}] 実行中…`;
    log.style.display = 'block';
    const fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('sql', sql);
    try {
      const r = await fetch('index.php?page=db-migrate-run', { method: 'POST', body: fd });
      const j = await r.json();
      log.textContent = `[${label}]\n${j.message}\n${(j.log || []).join('\n')}`;
      showToast(j.message, j.success ? 'success' : 'error');
      if (j.success) setTimeout(() => location.reload(), 1200);
    } catch (err) {
      log.textContent = 'エラー: ' + err.message;
      showToast('通信エラー', 'error');
    }
  }

  document.querySelectorAll('.preset-run-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const lbl = btn.dataset.label;
      if (!confirm(`「${lbl}」を実行しますか？この操作は取り消せません。`)) return;
      runSql(btn.dataset.sql, lbl);
    });
  });

  document.getElementById('runCustomSql').addEventListener('click', () => {
    const sql = document.getElementById('customSql').value.trim();
    if (!sql) { showToast('SQLを入力してください', 'error'); return; }
    if (!confirm('カスタムSQLを実行しますか？この操作は取り消せません。')) return;
    runSql(sql, 'custom');
  });
})();
</script>
