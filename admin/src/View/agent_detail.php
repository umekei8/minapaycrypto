<?php declare(strict_types=1);
// Variables from AgentController::detail()
// $agent, $merchants, $terminalRewards, $commissions, $referralRewards, $childAgents, $ranks

$rank      = $ranks[$agent['rank']] ?? ['label' => $agent['rank'], 'commission_rate' => 0, 'terminal_reward' => 0, 'referral_rate' => 0, 'monthly_fee' => 0, 'admission_fee' => 0];
$rankClass = 'rank-' . $agent['rank'];

$totalTerminalReward  = array_sum(array_column($terminalRewards,  'amount'));
$totalCommission      = array_sum(array_column($commissions,      'amount'));
$totalReferralReward  = array_sum(array_column($referralRewards,  'amount'));
$totalMerchantSales   = array_sum(array_column($merchants,        'total_jpy'));
?>

<style>
/* ── Rank badges ─────────────────────────────────────────── */
.rank-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 4px 10px; border-radius: 20px;
  font-size: 11px; font-weight: 700; letter-spacing: .4px;
}
.rank-L1 { background: #f1f5f9; color: #64748b; }
.rank-L2 { background: var(--blue-bg,#eff6ff); color: var(--blue-text,#1d4ed8); }
.rank-L3 { background: var(--purple-bg,#f5f3ff); color: var(--purple-text,#7c3aed); }
.rank-L4 { background: var(--orange-bg,#fff7ed); color: var(--orange-text,#c2410c); }
.rank-L5 { background: var(--red-bg,#fef2f2); color: var(--red-text,#b91c1c); }

/* ── KPI summary cards ───────────────────────────────────── */
.detail-kpi-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin-bottom: 20px;
}
.detail-kpi-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--r-lg);
  padding: 18px 20px;
}
.detail-kpi-label {
  font-size: 11px;
  font-weight: 600;
  letter-spacing: .4px;
  text-transform: uppercase;
  color: var(--text-muted);
  margin-bottom: 8px;
}
.detail-kpi-value {
  font-size: 22px;
  font-weight: 800;
  letter-spacing: -.5px;
  color: var(--text);
}
.detail-kpi-sub {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 4px;
}

/* ── Info card layout ────────────────────────────────────── */
.detail-top-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
  margin-bottom: 20px;
}
.detail-info-row {
  display: flex;
  font-size: 13.5px;
  padding: 9px 0;
  border-bottom: 1px solid var(--divider);
}
.detail-info-row:last-child { border-bottom: none; }
.detail-info-label {
  width: 130px;
  flex-shrink: 0;
  color: var(--text-muted);
  font-size: 12px;
}
.detail-info-value { color: var(--text); font-weight: 500; }

/* ── Section tab nav ─────────────────────────────────────── */
.detail-tabs {
  display: flex;
  gap: 0;
  border-bottom: 2px solid var(--border);
  margin-bottom: 20px;
}
.detail-tab {
  padding: 11px 20px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
  cursor: pointer;
  border-bottom: 2.5px solid transparent;
  margin-bottom: -2px;
  transition: color .15s, border-color .15s;
  user-select: none;
  white-space: nowrap;
}
.detail-tab:hover { color: var(--text); }
.detail-tab.active { color: var(--primary); border-bottom-color: var(--primary); }
.detail-tab-badge {
  display: inline-flex; align-items: center; justify-content: center;
  width: 18px; height: 18px;
  background: var(--primary);
  color: #fff; border-radius: 50%;
  font-size: 10px; margin-left: 5px;
}
.detail-pane { display: none; }
.detail-pane.active { display: block; }

/* ── Data table (shared) ─────────────────────────────────── */
.detail-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.detail-table th {
  padding: 10px 14px;
  text-align: left;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: .5px;
  text-transform: uppercase;
  color: var(--text-muted);
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}
.detail-table td {
  padding: 12px 14px;
  border-bottom: 1px solid var(--divider);
  vertical-align: middle;
}
.detail-table tbody tr:hover { background: var(--primary-light); }
.detail-table tbody tr:last-child td { border-bottom: none; }

/* ── Rank info panel ─────────────────────────────────────── */
.rank-contract-panel {
  background: linear-gradient(135deg, var(--primary-light) 0%, #fff8f7 100%);
  border: 1px solid var(--primary-mid);
  border-radius: var(--r);
  padding: 16px 20px;
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 12px;
}
.rank-contract-item { text-align: center; }
.rank-contract-item-label {
  font-size: 11px;
  color: var(--text-muted);
  margin-bottom: 4px;
}
.rank-contract-item-value {
  font-size: 15px;
  font-weight: 700;
  color: var(--primary);
}

/* ── Empty state ─────────────────────────────────────────── */
.empty-state {
  padding: 40px 20px;
  text-align: center;
  color: var(--text-muted);
  font-size: 13px;
}

/* ── Status dot ──────────────────────────────────────────── */
.status-dot {
  width: 7px; height: 7px;
  border-radius: 50%;
  display: inline-block;
  margin-right: 5px;
  background: var(--text-muted);
}
.status-dot.active  { background: var(--green); }
.status-dot.suspended { background: var(--warning); }
</style>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <a href="index.php?page=agents" style="color:var(--text-muted);display:inline-flex;align-items:center;gap:4px;font-weight:500;font-size:13px;text-decoration:none">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
      代理店一覧
    </a>
    <span style="color:var(--border);margin:0 6px">/</span>
    <span style="font-weight:700"><?= htmlspecialchars($agent['name']) ?></span>
    <span class="rank-badge <?= $rankClass ?>" style="margin-left:8px"><?= htmlspecialchars($rank['label']) ?></span>
    <?php if ($agent['status'] === 'active'): ?>
    <span class="badge badge-active" style="margin-left:6px">アクティブ</span>
    <?php else: ?>
    <span class="badge badge-suspended" style="margin-left:6px">停止中</span>
    <?php endif; ?>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btn-secondary btn-sm" onclick="openEditModal()">
      <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
      編集
    </button>
    <?php if ($agent['status'] === 'active'): ?>
    <button class="btn btn-ghost btn-sm" onclick="toggleStatus('suspended')" style="color:var(--warning)">停止</button>
    <?php else: ?>
    <button class="btn btn-ghost btn-sm" onclick="toggleStatus('active')" style="color:var(--green)">有効化</button>
    <?php endif; ?>
  </div>
</div>

<!-- KPI cards -->
<div class="detail-kpi-grid">
  <div class="detail-kpi-card">
    <div class="detail-kpi-label">紹介加盟店</div>
    <div class="detail-kpi-value"><?= count($merchants) ?> 社</div>
    <div class="detail-kpi-sub">売上合計 ¥<?= number_format((int)$totalMerchantSales) ?></div>
  </div>
  <div class="detail-kpi-card">
    <div class="detail-kpi-label">端末販売報酬</div>
    <div class="detail-kpi-value" style="color:var(--primary)">¥<?= number_format((int)$totalTerminalReward) ?></div>
    <div class="detail-kpi-sub"><?= count($terminalRewards) ?> 件</div>
  </div>
  <div class="detail-kpi-card">
    <div class="detail-kpi-label">継続報酬（累計）</div>
    <div class="detail-kpi-value" style="color:var(--green)">¥<?= number_format((int)$totalCommission) ?></div>
    <div class="detail-kpi-sub"><?= count($commissions) ?> 件</div>
  </div>
  <div class="detail-kpi-card">
    <div class="detail-kpi-label">紹介報酬（累計）</div>
    <div class="detail-kpi-value" style="color:var(--blue,#3b82f6)">¥<?= number_format((int)$totalReferralReward) ?></div>
    <div class="detail-kpi-sub">紹介代理店 <?= count($childAgents) ?> 社</div>
  </div>
</div>

<!-- Top section: basic info + contract terms -->
<div class="detail-top-grid">

  <!-- Basic info -->
  <div class="card" style="padding:20px 24px">
    <div style="font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-muted);margin-bottom:14px">代理店情報</div>
    <div class="detail-info-row">
      <span class="detail-info-label">代理店コード</span>
      <span class="detail-info-value"><code style="font-size:12px;background:var(--bg);padding:2px 6px;border-radius:4px;border:1px solid var(--border)"><?= htmlspecialchars($agent['code']) ?></code></span>
    </div>
    <div class="detail-info-row">
      <span class="detail-info-label">法人区分</span>
      <span class="detail-info-value">
        <?php if (($agent['business_type'] ?? 'corporation') === 'individual'): ?>
          <span style="display:inline-block;font-size:11px;font-weight:600;padding:2px 8px;border-radius:10px;background:#f0f4ff;color:#3b5bdb">個人</span>
        <?php else: ?>
          <span style="display:inline-block;font-size:11px;font-weight:600;padding:2px 8px;border-radius:10px;background:#f8f4ff;color:#7048e8">法人</span>
        <?php endif; ?>
      </span>
    </div>
    <div class="detail-info-row">
      <span class="detail-info-label">代理店名</span>
      <span class="detail-info-value">
        <?= htmlspecialchars($agent['name']) ?>
        <?php if (!empty($agent['name_kana'])): ?>
          <span style="display:block;font-size:11px;color:var(--text-muted);margin-top:1px"><?= htmlspecialchars($agent['name_kana']) ?></span>
        <?php endif; ?>
      </span>
    </div>
    <?php if (!empty($agent['company'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">会社名・屋号</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['company']) ?></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['corporation_number'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">法人番号</span>
      <span class="detail-info-value"><code style="font-size:12px"><?= htmlspecialchars($agent['corporation_number']) ?></code></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['representative_name'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">代表者</span>
      <span class="detail-info-value">
        <?= htmlspecialchars($agent['representative_name']) ?>
        <?php if (!empty($agent['representative_kana'])): ?>
          <span style="display:block;font-size:11px;color:var(--text-muted);margin-top:1px"><?= htmlspecialchars($agent['representative_kana']) ?></span>
        <?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
    <div class="detail-info-row">
      <span class="detail-info-label">メール</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['email']) ?></span>
    </div>
    <?php if (!empty($agent['phone'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">電話</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['phone']) ?></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['zip_code']) || !empty($agent['address'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">所在地</span>
      <span class="detail-info-value" style="line-height:1.6">
        <?php if (!empty($agent['zip_code'])): ?><span style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($agent['zip_code']) ?></span><br><?php endif; ?>
        <?php if (!empty($agent['address'])): ?><?= htmlspecialchars($agent['address']) ?><?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['industry'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">業種</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['industry']) ?></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['website'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">ウェブサイト</span>
      <span class="detail-info-value"><a href="<?= htmlspecialchars($agent['website']) ?>" target="_blank" rel="noopener" style="color:var(--primary)"><?= htmlspecialchars($agent['website']) ?></a></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['contact_name']) || !empty($agent['contact_phone']) || !empty($agent['contact_email'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">担当者</span>
      <span class="detail-info-value" style="line-height:1.7">
        <?php if (!empty($agent['contact_name'])): ?>
          <?= htmlspecialchars($agent['contact_name']) ?>
          <?php if (!empty($agent['contact_kana'])): ?>
            <span style="font-size:11px;color:var(--text-muted)">（<?= htmlspecialchars($agent['contact_kana']) ?>）</span>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($agent['contact_phone'])): ?><span style="display:block;font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($agent['contact_phone']) ?></span><?php endif; ?>
        <?php if (!empty($agent['contact_email'])): ?><span style="display:block;font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($agent['contact_email']) ?></span><?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
    <div class="detail-info-row">
      <span class="detail-info-label">登録日</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['created_at']) ?></span>
    </div>
    <?php if (!empty($agent['line_id'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">LINE ID</span>
      <span class="detail-info-value"><?= htmlspecialchars($agent['line_id']) ?></span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['bank_name']) || !empty($agent['bank_account'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">振込先</span>
      <span class="detail-info-value" style="font-size:12.5px;line-height:1.7">
        <?php if (!empty($agent['bank_name'])): ?><?= htmlspecialchars($agent['bank_name']) ?><?php if (!empty($agent['bank_branch'])): ?> <?= htmlspecialchars($agent['bank_branch']) ?><?php endif; ?><br><?php endif; ?>
        <?php if (!empty($agent['bank_account'])): ?><?= htmlspecialchars($agent['bank_account']) ?><?php endif; ?>
        <?php if (!empty($agent['bank_holder'])): ?> (<?= htmlspecialchars($agent['bank_holder']) ?>)<?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['memo'])): ?>
    <div class="detail-info-row" style="flex-direction:column;gap:4px">
      <span class="detail-info-label">メモ</span>
      <span class="detail-info-value" style="font-size:12.5px;line-height:1.6;white-space:pre-wrap"><?= htmlspecialchars($agent['memo']) ?></span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Contract terms -->
  <div class="card" style="padding:20px 24px">
    <div style="font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-muted);margin-bottom:14px">契約条件</div>
    <div class="rank-contract-panel" style="margin-bottom:16px">
      <div class="rank-contract-item">
        <div class="rank-contract-item-label">加盟金</div>
        <div class="rank-contract-item-value">¥<?= number_format($rank['admission_fee']) ?></div>
      </div>
      <div class="rank-contract-item">
        <div class="rank-contract-item-label">月額費用</div>
        <div class="rank-contract-item-value">¥<?= number_format($rank['monthly_fee']) ?></div>
      </div>
      <div class="rank-contract-item">
        <div class="rank-contract-item-label">端末報酬</div>
        <div class="rank-contract-item-value">¥<?= number_format($rank['terminal_reward']) ?></div>
      </div>
      <div class="rank-contract-item">
        <div class="rank-contract-item-label">継続報酬</div>
        <div class="rank-contract-item-value"><?= $rank['commission_rate'] ?>%</div>
      </div>
      <div class="rank-contract-item">
        <div class="rank-contract-item-label">紹介報酬</div>
        <div class="rank-contract-item-value"><?= $rank['referral_rate'] ?>%</div>
      </div>
    </div>
    <div class="detail-info-row">
      <span class="detail-info-label">ランク</span>
      <span class="detail-info-value"><span class="rank-badge <?= $rankClass ?>"><?= htmlspecialchars($rank['label']) ?></span></span>
    </div>
    <div class="detail-info-row">
      <span class="detail-info-label">ステータス</span>
      <span class="detail-info-value">
        <span class="status-dot <?= $agent['status'] ?>"></span>
        <?= $agent['status'] === 'active' ? 'アクティブ' : '停止中' ?>
      </span>
    </div>
    <?php if (!empty($agent['parent_name'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">紹介元代理店</span>
      <span class="detail-info-value">
        <a href="index.php?page=agents&action=detail&id=<?= (int)$agent['parent_agent_id'] ?>" style="color:var(--primary)">
          <?= htmlspecialchars($agent['parent_name']) ?>
        </a>
      </span>
    </div>
    <?php endif; ?>
    <?php if (!empty($agent['contact_name']) || !empty($agent['contact_phone']) || !empty($agent['contact_email'])): ?>
    <div class="detail-info-row">
      <span class="detail-info-label">担当者</span>
      <span class="detail-info-value" style="line-height:1.7">
        <?php if (!empty($agent['contact_name'])): ?>
          <?= htmlspecialchars($agent['contact_name']) ?>
          <?php if (!empty($agent['contact_kana'])): ?>
            <span style="font-size:11px;color:var(--text-muted)">（<?= htmlspecialchars($agent['contact_kana']) ?>）</span>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($agent['contact_phone'])): ?><span style="display:block;font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($agent['contact_phone']) ?></span><?php endif; ?>
        <?php if (!empty($agent['contact_email'])): ?><span style="display:block;font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($agent['contact_email']) ?></span><?php endif; ?>
      </span>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Tab navigation -->
<div class="detail-tabs">
  <div class="detail-tab active" onclick="showPane('pane-merchants', this)">
    紹介加盟店
    <span class="detail-tab-badge"><?= count($merchants) ?></span>
  </div>
  <div class="detail-tab" onclick="showPane('pane-terminal', this)">
    端末販売報酬
    <span class="detail-tab-badge"><?= count($terminalRewards) ?></span>
  </div>
  <div class="detail-tab" onclick="showPane('pane-commission', this)">
    継続報酬
    <span class="detail-tab-badge"><?= count($commissions) ?></span>
  </div>
  <div class="detail-tab" onclick="showPane('pane-referral', this)">
    紹介報酬
    <span class="detail-tab-badge"><?= count($referralRewards) ?></span>
  </div>
  <div class="detail-tab" onclick="showPane('pane-children', this)">
    傘下代理店
    <span class="detail-tab-badge"><?= count($childAgents) ?></span>
  </div>
</div>

<!-- ── Pane 1: Merchants ───────────────────────────────────────────── -->
<div id="pane-merchants" class="detail-pane active">
  <div class="card" style="overflow:hidden">
    <?php if (empty($merchants)): ?>
    <div class="empty-state">紹介した加盟店がまだいません</div>
    <?php else: ?>
    <table class="detail-table">
      <thead>
        <tr>
          <th>コード</th>
          <th>加盟店名</th>
          <th>ステータス</th>
          <th style="text-align:right">売上累計(JPY)</th>
          <th>登録日</th>
          <th style="text-align:center">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($merchants as $m): ?>
        <tr>
          <td><code style="font-size:11px;color:var(--text-muted);background:var(--bg);padding:2px 6px;border-radius:4px;border:1px solid var(--border)"><?= htmlspecialchars($m['code']) ?></code></td>
          <td style="font-weight:600"><?= htmlspecialchars($m['name']) ?></td>
          <td>
            <?php if ($m['status'] === 'active'): ?>
            <span class="badge badge-active">有効</span>
            <?php else: ?>
            <span class="badge badge-suspended"><?= htmlspecialchars($m['status']) ?></span>
            <?php endif; ?>
          </td>
          <td style="text-align:right;font-weight:600">¥<?= number_format((int)$m['total_jpy']) ?></td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('Y/m/d', strtotime($m['created_at'])) ?></td>
          <td style="text-align:center">
            <a href="index.php?page=merchants&action=detail&id=<?= $m['id'] ?>" class="btn btn-secondary btn-sm">詳細</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- ── Pane 2: Terminal rewards ───────────────────────────────────── -->
<div id="pane-terminal" class="detail-pane">
  <div class="card" style="overflow:hidden">
    <?php if (empty($terminalRewards)): ?>
    <div class="empty-state">端末販売報酬の記録がありません</div>
    <?php else: ?>
    <table class="detail-table">
      <thead>
        <tr>
          <th>日付</th>
          <th>端末名</th>
          <th>加盟店</th>
          <th style="text-align:right">報酬額</th>
          <th>ステータス</th>
          <th style="text-align:center">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($terminalRewards as $r): ?>
        <tr>
          <td style="color:var(--text-muted);font-size:12px"><?= date('Y/m/d', strtotime($r['created_at'])) ?></td>
          <td><?= htmlspecialchars($r['device_name'] ?? '—') ?></td>
          <td><?= htmlspecialchars($r['merchant_name'] ?? '—') ?></td>
          <td style="text-align:right;font-weight:700;color:var(--primary)">¥<?= number_format((int)$r['amount']) ?></td>
          <td>
            <?php
              $sts = $r['status'] ?? 'pending';
              $stCls = ['paid'=>'badge-active','pending'=>'badge-warning','cancelled'=>'badge-secondary'][$sts] ?? '';
              $stLabel = ['paid'=>'支払済','pending'=>'保留中','cancelled'=>'キャンセル'][$sts] ?? $sts;
            ?>
            <span class="badge <?= $stCls ?>"><?= $stLabel ?></span>
          </td>
          <td style="text-align:center">
            <?php if ($sts === 'pending'): ?>
            <button class="btn btn-secondary btn-sm"
                    onclick="markPaid('terminal', <?= (int)$r['id'] ?>)"
                    title="支払済みにする">支払済にする</button>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  <div style="display:flex;justify-content:flex-end;margin-top:12px">
    <button class="btn btn-primary btn-sm" onclick="openTerminalRewardModal()">
      <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      端末販売報酬を記録
    </button>
  </div>
</div>

<!-- ── Pane 3: Monthly commissions ───────────────────────────────── -->
<div id="pane-commission" class="detail-pane">
  <div class="card" style="overflow:hidden">
    <?php if (empty($commissions)): ?>
    <div class="empty-state">継続報酬の記録がありません</div>
    <?php else: ?>
    <table class="detail-table">
      <thead>
        <tr>
          <th>対象月</th>
          <th>加盟店</th>
          <th style="text-align:right">売上(JPY)</th>
          <th style="text-align:right">報酬額</th>
          <th>料率</th>
          <th>ステータス</th>
          <th style="text-align:center">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($commissions as $c): ?>
        <tr>
          <td style="font-weight:600"><?= htmlspecialchars($c['year_month']) ?></td>
          <td><?= htmlspecialchars($c['merchant_name'] ?? '—') ?></td>
          <td style="text-align:right">¥<?= number_format((int)($c['base_jpy'] ?? 0)) ?></td>
          <td style="text-align:right;font-weight:700;color:var(--green)">¥<?= number_format((int)$c['amount']) ?></td>
          <td style="color:var(--text-muted);font-size:12px"><?= number_format((float)(($c['rate'] ?? 0) * 100), 2) ?>%</td>
          <td>
            <?php
              $cs = $c['status'] ?? 'pending';
              $csCls = ['paid'=>'badge-active','pending'=>'badge-warning','cancelled'=>'badge-secondary'][$cs] ?? '';
              $csLabel = ['paid'=>'支払済','pending'=>'保留中','cancelled'=>'キャンセル'][$cs] ?? $cs;
            ?>
            <span class="badge <?= $csCls ?>"><?= $csLabel ?></span>
          </td>
          <td style="text-align:center">
            <?php if ($cs === 'pending'): ?>
            <button class="btn btn-secondary btn-sm"
                    onclick="markPaid('commission', <?= (int)$c['id'] ?>)"
                    title="支払済みにする">支払済にする</button>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- ── Pane 4: Referral rewards ───────────────────────────────────── -->
<div id="pane-referral" class="detail-pane">
  <div class="card" style="overflow:hidden">
    <?php if (empty($referralRewards)): ?>
    <div class="empty-state">紹介報酬の記録がありません</div>
    <?php else: ?>
    <table class="detail-table">
      <thead>
        <tr>
          <th>日付</th>
          <th>紹介した代理店</th>
          <th style="text-align:right">加盟金</th>
          <th style="text-align:right">報酬額</th>
          <th>料率</th>
          <th>ステータス</th>
          <th style="text-align:center">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($referralRewards as $r): ?>
        <tr>
          <td style="color:var(--text-muted);font-size:12px"><?= date('Y/m/d', strtotime($r['created_at'])) ?></td>
          <td>
            <a href="index.php?page=agents&action=detail&id=<?= (int)$r['child_agent_id'] ?>" style="color:var(--primary)">
              <?= htmlspecialchars($r['child_name'] ?? '—') ?>
            </a>
          </td>
          <td style="text-align:right">¥<?= number_format((int)($r['admission_fee'] ?? 0)) ?></td>
          <td style="text-align:right;font-weight:700;color:var(--blue,#3b82f6)">¥<?= number_format((int)$r['amount']) ?></td>
          <td style="color:var(--text-muted);font-size:12px"><?= number_format((float)($r['rate'] ?? 0), 1) ?>%</td>
          <td>
            <?php
              $rs = $r['status'] ?? 'pending';
              $rsCls = ['paid'=>'badge-active','pending'=>'badge-warning','cancelled'=>'badge-secondary'][$rs] ?? '';
              $rsLabel = ['paid'=>'支払済','pending'=>'保留中','cancelled'=>'キャンセル'][$rs] ?? $rs;
            ?>
            <span class="badge <?= $rsCls ?>"><?= $rsLabel ?></span>
          </td>
          <td style="text-align:center">
            <?php if ($rs === 'pending'): ?>
            <button class="btn btn-secondary btn-sm"
                    onclick="markPaid('referral', <?= (int)$r['id'] ?>)"
                    title="支払済みにする">支払済にする</button>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- ── Pane 5: Child agents ────────────────────────────────────────── -->
<div id="pane-children" class="detail-pane">
  <div class="card" style="overflow:hidden">
    <?php if (empty($childAgents)): ?>
    <div class="empty-state">この代理店が紹介した傘下代理店はいません</div>
    <?php else: ?>
    <table class="detail-table">
      <thead>
        <tr>
          <th>コード</th>
          <th>代理店名</th>
          <th>ランク</th>
          <th>ステータス</th>
          <th>登録日</th>
          <th style="text-align:center">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($childAgents as $ch): ?>
        <tr>
          <td><code style="font-size:11px;color:var(--text-muted);background:var(--bg);padding:2px 6px;border-radius:4px;border:1px solid var(--border)"><?= htmlspecialchars($ch['code']) ?></code></td>
          <td style="font-weight:600"><?= htmlspecialchars($ch['name']) ?></td>
          <td><span class="rank-badge rank-<?= $ch['rank'] ?>"><?= htmlspecialchars($ranks[$ch['rank']]['label'] ?? $ch['rank']) ?></span></td>
          <td>
            <?php if ($ch['status'] === 'active'): ?>
            <span class="badge badge-active">アクティブ</span>
            <?php else: ?>
            <span class="badge badge-suspended">停止中</span>
            <?php endif; ?>
          </td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('Y/m/d', strtotime($ch['created_at'])) ?></td>
          <td style="text-align:center">
            <a href="index.php?page=agents&action=detail&id=<?= $ch['id'] ?>" class="btn btn-secondary btn-sm">詳細</a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- ===== Terminal Reward Modal ===== -->
<div id="terminalRewardModal" class="modal-overlay" onclick="if(event.target===this)this.classList.remove('is-open')">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <h3>端末販売報酬を記録</h3>
      <button class="modal-close" onclick="document.getElementById('terminalRewardModal').classList.remove('is-open')">×</button>
    </div>
    <div class="modal-body" style="padding:20px 24px">
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">端末ID <span style="color:var(--red)">*</span></label>
        <input type="number" id="trDeviceId" class="form-input" placeholder="device_id を入力" min="1">
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">加盟店ID <span style="color:var(--red)">*</span></label>
        <input type="number" id="trMerchantId" class="form-input" placeholder="merchant_id を入力" min="1">
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">報酬額（円）<span style="color:var(--red)">*</span></label>
        <input type="number" id="trAmount" class="form-input" value="<?= (int)$rank['terminal_reward'] ?>" min="1">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:4px">
        <button class="btn btn-secondary" onclick="document.getElementById('terminalRewardModal').classList.remove('is-open')">キャンセル</button>
        <button class="btn btn-primary" onclick="submitTerminalReward()">記録する</button>
      </div>
    </div>
  </div>
</div>

<script>
const AGENT_ID = <?= (int)$agent['id'] ?>;

/* ── Tab switching ──────────────────────────────────────── */
function showPane(id, el) {
  document.querySelectorAll('.detail-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.detail-tab').forEach(t => t.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  el.classList.add('active');
}

/* ── Status toggle ──────────────────────────────────────── */
async function toggleStatus(newStatus) {
  const label = newStatus === 'active' ? '有効化' : '停止';
  if (!confirm(`この代理店を${label}しますか？`)) return;
  const res = await postJson('index.php?page=agent-toggle-status', {
    id: AGENT_ID, status: newStatus, _csrf: CSRF
  });
  if (res.success) {
    showToast(res.message ?? '更新しました', 'success');
    setTimeout(() => location.reload(), 800);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

/* ── Open edit modal ────────────────────────────────────── */
function openEditModal() {
  // Navigate to the agents list with edit=<id> so openAgentModal is triggered there
  window.location.href = 'index.php?page=agents&edit=<?= (int)$agent['id'] ?>';
}

/* ── Terminal reward modal ──────────────────────────────── */
function openTerminalRewardModal() {
  document.getElementById('terminalRewardModal').classList.add('is-open');
}

/* ── Mark reward as paid ────────────────────────────────── */
async function markPaid(type, id) {
  const labels = { commission: '継続報酬', terminal: '端末報酬', referral: '紹介報酬' };
  if (!confirm(`この${labels[type]}を支払済みにしますか？`)) return;
  const res = await postJson('index.php?page=agent-mark-reward-paid', {
    type, id, _csrf: CSRF
  });
  if (res.success) {
    showToast(res.message ?? '更新しました', 'success');
    setTimeout(() => location.reload(), 800);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

async function submitTerminalReward() {
  const deviceId   = document.getElementById('trDeviceId').value;
  const merchantId = document.getElementById('trMerchantId').value;
  const amount     = document.getElementById('trAmount').value;
  if (!deviceId || !merchantId || !amount) {
    showToast('すべての項目を入力してください', 'error'); return;
  }
  const res = await postJson('index.php?page=agent-record-terminal-reward', {
    agent_id: AGENT_ID, device_id: deviceId, merchant_id: merchantId,
    amount_jpy: amount, _csrf: CSRF
  });
  if (res.success) {
    showToast(res.message ?? '記録しました', 'success');
    document.getElementById('terminalRewardModal').classList.remove('is-open');
    setTimeout(() => location.reload(), 800);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}
</script>
