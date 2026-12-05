<?php declare(strict_types=1);
// Variables from AgentController::index()
// $agents, $totalCount, $totalPages, $page, $q, $rank, $status, $ranks
$rankColors = [
    'L1' => 'var(--text-secondary)',
    'L2' => 'var(--blue)',
    'L3' => 'var(--purple)',
    'L4' => 'var(--orange)',
    'L5' => 'var(--primary)',
];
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

/* ── Rank summary cards ──────────────────────────────────── */
.rank-cards {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 12px;
  margin-bottom: 24px;
}
.rank-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--r-lg);
  padding: 18px 16px;
  text-align: center;
  cursor: pointer;
  transition: transform .18s var(--ease), box-shadow .18s var(--ease), border-color .18s;
}
.rank-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--sh-lg);
  border-color: var(--primary-mid);
}
.rank-card-count {
  font-size: 26px;
  font-weight: 800;
  line-height: 1;
  margin: 10px 0 4px;
  letter-spacing: -.5px;
}
.rank-card-label {
  font-size: 11px;
  color: var(--text-muted);
}

/* ── Filter bar ──────────────────────────────────────────── */
.filter-bar {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  align-items: center;
  margin-bottom: 20px;
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--r-lg);
  padding: 14px 18px;
  box-shadow: var(--sh-xs);
}
.filter-bar .form-control {
  height: 44px;
  font-size: 14px;
  border-radius: var(--r);
  border: 1.5px solid var(--border);
  padding: 0 14px;
  background: var(--bg);
  color: var(--text);
  transition: border-color .15s, box-shadow .15s;
  outline: none;
}
.filter-bar .form-control:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px var(--primary-light);
  background: #fff;
}
.filter-bar .form-control[type="text"] { flex: 1; min-width: 200px; max-width: 320px; }
.filter-bar select { width: 160px; }

/* ── Data table ──────────────────────────────────────────── */
.agents-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13.5px;
}
.agents-table th {
  padding: 11px 14px;
  text-align: left;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: .5px;
  text-transform: uppercase;
  color: var(--text-muted);
  border-bottom: 1px solid var(--border);
  background: var(--bg);
  white-space: nowrap;
}
.agents-table td {
  padding: 14px 14px;
  border-bottom: 1px solid var(--divider);
  vertical-align: middle;
}
.agents-table tbody tr {
  transition: background .12s;
}
.agents-table tbody tr:hover { background: var(--primary-light); }
.agents-table tbody tr:last-child td { border-bottom: none; }

/* ── New large modal ─────────────────────────────────────── */
.modal-overlay {
  background: rgba(10,12,18,.55);
  backdrop-filter: blur(8px) saturate(140%);
  align-items: flex-start;
  padding: 24px 16px;
  overflow-y: auto;
}

.agent-modal-wrap {
  background: var(--bg-card);
  border-radius: 20px;
  box-shadow: 0 32px 80px rgba(0,0,0,.22), 0 2px 8px rgba(0,0,0,.08);
  width: 100%;
  max-width: 700px;
  margin: 0 auto;
  overflow: hidden;
  animation: modalIn .22s var(--ease);
}
@keyframes modalIn {
  from { opacity: 0; transform: translateY(16px) scale(.98); }
  to   { opacity: 1; transform: translateY(0)   scale(1);    }
}

.agent-modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 22px 28px 20px;
  border-bottom: 1px solid var(--border);
  background: linear-gradient(135deg, var(--bg) 0%, #fff 100%);
}
.agent-modal-header h2 {
  font-size: 17px;
  font-weight: 700;
  color: var(--text);
  display: flex;
  align-items: center;
  gap: 8px;
}
.agent-modal-header h2 .modal-icon {
  width: 32px; height: 32px;
  background: var(--primary-light);
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  color: var(--primary);
}
.modal-close-btn {
  width: 34px; height: 34px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--bg-card);
  color: var(--text-muted);
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: background .15s, color .15s, border-color .15s;
}
.modal-close-btn:hover { background: var(--red-bg); color: var(--red); border-color: var(--red-mid); }

/* Modal tabs */
.modal-tabs {
  display: flex;
  border-bottom: 1px solid var(--border);
  background: var(--bg);
  padding: 0 28px;
  gap: 0;
}
.modal-tab {
  padding: 13px 18px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
  cursor: pointer;
  border-bottom: 2.5px solid transparent;
  transition: color .15s, border-color .15s;
  white-space: nowrap;
  user-select: none;
}
.modal-tab:hover { color: var(--text); }
.modal-tab.active {
  color: var(--primary);
  border-bottom-color: var(--primary);
}
.modal-tab-badge {
  display: inline-flex; align-items: center; justify-content: center;
  width: 18px; height: 18px;
  background: var(--primary);
  color: #fff;
  border-radius: 50%;
  font-size: 10px;
  margin-left: 6px;
}

/* Modal body / tab panes */
.modal-body-scroll {
  padding: 24px 28px;
  overflow-y: auto;
  max-height: calc(100vh - 260px);
}
.modal-tab-pane { display: none; }
.modal-tab-pane.active { display: block; }

/* Section dividers within modal */
.form-section-label {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .6px;
  text-transform: uppercase;
  color: var(--text-muted);
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 14px;
  margin-top: 20px;
}
.form-section-label::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--border);
}
.form-section-label:first-child { margin-top: 0; }

/* Large form controls */
.form-group-lg { margin-bottom: 16px; }
.form-label-lg {
  display: block;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--text);
  margin-bottom: 6px;
}
.form-label-lg .req {
  color: var(--primary);
  margin-left: 2px;
}
.form-label-lg .opt {
  color: var(--text-muted);
  font-weight: 400;
  font-size: 11px;
  margin-left: 4px;
}
.form-control-lg {
  width: 100%;
  height: 46px;
  padding: 0 14px;
  font-size: 14px;
  border: 1.5px solid var(--border);
  border-radius: var(--r);
  background: var(--bg);
  color: var(--text);
  transition: border-color .15s, box-shadow .15s, background .15s;
  outline: none;
  appearance: none;
  -webkit-appearance: none;
}
.form-control-lg:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px var(--primary-light);
  background: #fff;
}
.form-control-lg::placeholder { color: var(--text-muted); font-size: 13px; }
textarea.form-control-lg { height: auto; padding: 12px 14px; resize: vertical; }
select.form-control-lg {
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%239ba3b2' stroke-width='2.5' stroke-linecap='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 12px center;
  padding-right: 36px;
}

/* Radio group */
.radio-group {
  display: flex;
  gap: 10px;
}
.radio-opt {
  flex: 1;
  position: relative;
}
.radio-opt input[type="radio"] {
  position: absolute;
  opacity: 0;
  width: 0;
}
.radio-opt label {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  height: 46px;
  border: 1.5px solid var(--border);
  border-radius: var(--r);
  background: var(--bg);
  font-size: 13.5px;
  font-weight: 500;
  cursor: pointer;
  transition: border-color .15s, background .15s, color .15s;
}
.radio-opt input:checked + label {
  border-color: var(--primary);
  background: var(--primary-light);
  color: var(--primary);
  font-weight: 600;
}

/* Grid helpers */
.form-grid-2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.form-grid-3-1 {
  display: grid;
  grid-template-columns: 3fr 1fr;
  gap: 14px;
}

/* Rank info panel */
.rank-info-panel {
  background: linear-gradient(135deg, var(--primary-light) 0%, #fff8f7 100%);
  border: 1px solid var(--primary-mid);
  border-radius: var(--r);
  padding: 14px 16px;
  font-size: 12px;
  color: var(--text);
  line-height: 2;
}
.rank-info-panel strong { color: var(--primary); font-weight: 700; }

/* Modal footer */
.modal-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16px 28px;
  border-top: 1px solid var(--border);
  background: var(--bg);
}
.modal-footer-right { display: flex; gap: 10px; }

/* ── Confirm modal ───────────────────────────────────────── */
.confirm-modal-overlay {
  display: none;
  position: fixed; inset: 0;
  background: rgba(0,0,0,.5);
  backdrop-filter: blur(4px);
  z-index: 1100;
  align-items: center;
  justify-content: center;
}
.confirm-modal-overlay.open { display: flex; }
.confirm-modal {
  background: var(--bg-card);
  border-radius: 18px;
  box-shadow: 0 24px 60px rgba(0,0,0,.2);
  padding: 32px 32px 28px;
  max-width: 400px;
  width: 90%;
  text-align: center;
}
.confirm-modal-icon {
  width: 56px; height: 56px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 16px;
}
.confirm-modal-icon.danger  { background: #fef2f2; color: #dc2626; }
.confirm-modal-icon.warning { background: #fff7ed; color: #c2410c; }
.confirm-modal h3 { font-size: 17px; font-weight: 700; margin-bottom: 8px; }
.confirm-modal p  { font-size: 13px; color: var(--text-muted); margin-bottom: 24px; line-height: 1.6; }
.confirm-modal-actions { display: flex; gap: 10px; justify-content: center; }

/* ── Button size overrides ───────────────────────────────── */
.btn-lg {
  height: 46px;
  padding: 0 24px;
  font-size: 14px;
  border-radius: var(--r);
  font-weight: 600;
}
</style>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    代理店管理
    <span class="badge" style="background:var(--bg);color:var(--text-secondary);font-size:12px;border:1px solid var(--border)"><?= number_format($totalCount) ?> 社</span>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btn-secondary btn-sm" onclick="openCalcModal()">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
      月次継続報酬を計算
    </button>
    <button class="btn btn-primary btn-sm" onclick="openAgentModal()">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      新規代理店登録
    </button>
  </div>
</div>

<!-- Rank summary cards -->
<div class="rank-cards">
  <?php foreach ($ranks as $key => $r): ?>
  <?php $rankCount = array_reduce($agents, fn($c,$a) => $c + ($a['rank']===$key?1:0), 0); ?>
  <div class="rank-card" onclick="filterByRank('<?= $key ?>')">
    <div class="rank-badge rank-<?= $key ?>" style="margin:0 auto"><?= htmlspecialchars($r['label']) ?></div>
    <div class="rank-card-count"><?= $rankCount ?></div>
    <div class="rank-card-label">継続報酬 <?= $r['commission_rate'] ?>%</div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filter bar + CSV export -->
<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:4px">
<form method="get" action="index.php" class="filter-bar" style="flex:1;margin-bottom:0">
  <input type="hidden" name="page" value="agents">
  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--text-muted);flex-shrink:0"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="代理店名・会社名・メール・電話…" class="form-control">
  <select name="rank" class="form-control" style="width:160px">
    <option value="">全ランク</option>
    <?php foreach ($ranks as $key => $r): ?>
    <option value="<?= $key ?>" <?= $rank===$key?'selected':'' ?>><?= htmlspecialchars($r['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" class="form-control" style="width:140px">
    <option value="">全ステータス</option>
    <option value="active"    <?= $status==='active'   ?'selected':'' ?>>アクティブ</option>
    <option value="suspended" <?= $status==='suspended'?'selected':'' ?>>停止中</option>
  </select>
  <?php if (!empty($parentAgents)): ?>
  <select name="parent_agent_id" class="form-control" style="width:160px">
    <option value="">上位代理店: 全件</option>
    <?php foreach ($parentAgents as $pa): ?>
    <option value="<?= $pa['id'] ?>" <?= (int)($parentId ?? 0)===$pa['id'] ? 'selected' : '' ?>>
      <?= htmlspecialchars($pa['name']) ?>
    </option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>" class="form-control" style="width:145px">
  <span style="color:var(--text-muted)">〜</span>
  <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>" class="form-control" style="width:145px">
  <button type="submit" class="btn btn-primary btn-sm">絞り込み</button>
  <?php if ($q || $rank || $status || ($parentId ?? 0) || ($dateFrom ?? '') || ($dateTo ?? '')): ?>
  <a href="index.php?page=agents" class="btn btn-ghost btn-sm">
    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    クリア
  </a>
  <?php endif; ?>
</form>
<?php
$csvAgentsQ = http_build_query([
    'page' => 'agents', 'q' => $q, 'rank' => $rank, 'status' => $status,
    'parent_agent_id' => $parentId ?? '',
    'date_from' => $dateFrom ?? '', 'date_to' => $dateTo ?? '',
    'csv' => 1,
]);
?>
<a href="index.php?<?= $csvAgentsQ ?>" class="btn btn-outline btn-sm" style="white-space:nowrap">
  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
  CSV出力
</a>
</div>

<!-- Table -->
<div class="card" style="overflow:hidden">
  <?php if (empty($agents)): ?>
  <div style="padding:72px 40px;text-align:center;color:var(--text-muted)">
    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" style="margin:0 auto 16px;display:block;opacity:.35"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    <p style="font-size:16px;font-weight:600;margin-bottom:6px;color:var(--text)">代理店が見つかりません</p>
    <p style="font-size:13px">「新規代理店登録」から追加してください</p>
  </div>
  <?php else: ?>
  <table class="agents-table">
    <thead>
      <tr>
        <th>コード</th>
        <th>代理店名</th>
        <th>事業者区分</th>
        <th>ランク</th>
        <th>紹介元</th>
        <th style="text-align:center">紹介加盟店</th>
        <th style="text-align:center">端末数</th>
        <th style="text-align:center">ステータス</th>
        <th style="text-align:center">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($agents as $a): ?>
      <tr>
        <td><code style="font-size:11.5px;color:var(--text-muted);background:var(--bg);padding:3px 7px;border-radius:5px;border:1px solid var(--border)"><?= htmlspecialchars($a['code']) ?></code></td>
        <td>
          <a href="index.php?page=agents&action=detail&id=<?= $a['id'] ?>" style="font-weight:600;color:var(--text)">
            <?= htmlspecialchars($a['name']) ?>
          </a>
          <?php if (!empty($a['company'])): ?>
          <div style="font-size:11px;color:var(--text-muted);margin-top:2px"><?= htmlspecialchars($a['company']) ?></div>
          <?php endif; ?>
        </td>
        <td>
          <span style="font-size:12px;color:var(--text-muted)">
            <?php
              $btype = $a['business_type'] ?? '';
              echo $btype === 'individual' ? '個人事業主' : ($btype === 'corporation' ? '法人' : '—');
            ?>
          </span>
        </td>
        <td><span class="rank-badge rank-<?= $a['rank'] ?>"><?= htmlspecialchars($ranks[$a['rank']]['label'] ?? $a['rank']) ?></span></td>
        <td><?= !empty($a['parent_name']) ? htmlspecialchars($a['parent_name']) : '<span style="color:var(--text-muted)">—</span>' ?></td>
        <td style="text-align:center;font-weight:600"><?= (int)$a['merchant_count'] ?></td>
        <td style="text-align:center;font-weight:600"><?= (int)$a['device_count'] ?></td>
        <td style="text-align:center">
          <?php if ($a['status'] === 'active'): ?>
          <span class="badge badge-active">アクティブ</span>
          <?php else: ?>
          <span class="badge badge-suspended">停止中</span>
          <?php endif; ?>
        </td>
        <td style="text-align:center">
          <div style="display:flex;gap:6px;justify-content:center">
            <a href="index.php?page=agents&action=detail&id=<?= $a['id'] ?>" class="btn btn-secondary btn-sm">詳細</a>
            <button class="btn btn-ghost btn-sm" onclick="openAgentModal(<?= htmlspecialchars(json_encode($a)) ?>)">編集</button>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="pagination" style="padding:16px 18px">
    <?php for ($i=1; $i<=$totalPages; $i++): ?>
    <a href="index.php?page=agents&p=<?= $i ?>&q=<?= urlencode($q) ?>&rank=<?= $rank ?>&status=<?= $status ?>"
       class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- ===== Agent Registration / Edit Modal ===== -->
<div id="agentModal" class="modal-overlay" onclick="if(event.target===this)closeAgentModal()">
  <div class="agent-modal-wrap">

    <!-- Header -->
    <div class="agent-modal-header">
      <h2>
        <span class="modal-icon">
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </span>
        <span id="agentModalTitle">代理店登録</span>
      </h2>
      <button type="button" class="modal-close-btn" onclick="closeAgentModal()">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <!-- Tabs -->
    <div class="modal-tabs">
      <div class="modal-tab active" onclick="switchTab('tab-info', this)">
        代理店情報
        <span class="modal-tab-badge" id="tab-info-badge" style="display:none">!</span>
      </div>
      <div class="modal-tab" onclick="switchTab('tab-contract', this)">契約条件</div>
      <div class="modal-tab" onclick="switchTab('tab-contact', this)">担当者</div>
      <div class="modal-tab" onclick="switchTab('tab-bank', this)">振込先・LINE</div>
      <div class="modal-tab" onclick="switchTab('tab-memo', this)">メモ</div>
    </div>

    <!-- Form -->
    <form id="agentForm" onsubmit="submitAgent(event)">
      <input type="hidden" name="_csrf" value="">
      <input type="hidden" name="id" id="agentId" value="">

      <div class="modal-body-scroll">

        <!-- ── Tab 1: 代理店情報 ── -->
        <div class="modal-tab-pane active" id="tab-info">

          <!-- 事業者区分 -->
          <div class="form-group-lg">
            <label class="form-label-lg">事業者の種類 <span class="req">必須</span></label>
            <div class="radio-group">
              <div class="radio-opt">
                <input type="radio" name="business_type" id="bt-corp" value="corporation" checked>
                <label for="bt-corp">
                  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
                  法人
                </label>
              </div>
              <div class="radio-opt">
                <input type="radio" name="business_type" id="bt-indiv" value="individual">
                <label for="bt-indiv">
                  <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                  個人事業主
                </label>
              </div>
            </div>
          </div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentName">代理店名（屋号・会社名） <span class="req">*</span></label>
              <input type="text" name="name" id="agentName" class="form-control-lg" placeholder="株式会社〇〇" required>
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentNameKana">フリガナ <span class="opt">(任意)</span></label>
              <input type="text" name="name_kana" id="agentNameKana" class="form-control-lg" placeholder="カブシキガイシャ〇〇">
            </div>
          </div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentCompany">会社名・屋号（別表記）<span class="opt">(任意)</span></label>
              <input type="text" name="company" id="agentCompany" class="form-control-lg" placeholder="略称・別表記など">
            </div>
            <div class="form-group-lg" id="corpNumGroup">
              <label class="form-label-lg" for="agentCorpNum">法人番号 <span class="opt">法人のみ 13桁</span></label>
              <input type="text" name="corporation_number" id="agentCorpNum" class="form-control-lg" placeholder="1234567890123" maxlength="13" pattern="[0-9]{13}">
            </div>
          </div>

          <div class="form-section-label">代表者情報</div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentRepName">代表者名 <span class="req">*</span></label>
              <input type="text" name="representative_name" id="agentRepName" class="form-control-lg" placeholder="山田 太郎" required>
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentRepKana">代表者名フリガナ <span class="opt">(任意)</span></label>
              <input type="text" name="representative_kana" id="agentRepKana" class="form-control-lg" placeholder="ヤマダ タロウ">
            </div>
          </div>

          <div class="form-section-label">連絡先</div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentEmail">メールアドレス <span class="req">*</span></label>
              <input type="email" name="email" id="agentEmail" class="form-control-lg" placeholder="contact@example.com" required>
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentPhone">電話番号</label>
              <input type="text" name="phone" id="agentPhone" class="form-control-lg" placeholder="03-1234-5678">
            </div>
          </div>

          <div class="form-section-label">住所</div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentZip">郵便番号</label>
              <input type="text" name="zip_code" id="agentZip" class="form-control-lg" placeholder="000-0000" maxlength="8">
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentIndustry">業種</label>
              <input type="text" name="industry" id="agentIndustry" class="form-control-lg" placeholder="飲食業 / EC / IT など">
            </div>
          </div>

          <div class="form-group-lg">
            <label class="form-label-lg" for="agentAddress">所在地</label>
            <input type="text" name="address" id="agentAddress" class="form-control-lg" placeholder="東京都渋谷区〇〇1-2-3">
          </div>

          <div class="form-group-lg">
            <label class="form-label-lg" for="agentWebsite">WebサイトURL</label>
            <input type="url" name="website" id="agentWebsite" class="form-control-lg" placeholder="https://example.com">
          </div>

        </div><!-- /tab-info -->

        <!-- ── Tab 2: 契約条件 ── -->
        <div class="modal-tab-pane" id="tab-contract">

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg">ランク</label>
              <select name="rank" id="agentRank" class="form-control-lg" onchange="updateRankInfo()">
                <?php foreach ($ranks as $key => $r): ?>
                <option value="<?= $key ?>"><?= htmlspecialchars($r['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg">紹介元代理店ID <span class="opt">(任意)</span></label>
              <input type="number" name="parent_agent_id" id="agentParentId" class="form-control-lg" placeholder="なし" min="0">
            </div>
          </div>

          <!-- Rank info -->
          <div class="rank-info-panel" id="rankInfoPanel" style="margin-bottom:16px">
            <div id="rankInfoContent" style="color:var(--text-muted)">ランクを選択すると条件が表示されます</div>
          </div>

          <div class="form-section-label">ステータス</div>

          <div class="form-group-lg">
            <label class="form-label-lg">契約ステータス</label>
            <select name="status" id="agentStatus" class="form-control-lg">
              <option value="active">アクティブ</option>
              <option value="suspended">停止中</option>
            </select>
          </div>

        </div><!-- /tab-contract -->

        <!-- ── Tab 3: 担当者 ── -->
        <div class="modal-tab-pane" id="tab-contact">

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentContactName">担当者氏名</label>
              <input type="text" name="contact_name" id="agentContactName" class="form-control-lg" placeholder="田中 花子">
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentContactKana">担当者フリガナ</label>
              <input type="text" name="contact_kana" id="agentContactKana" class="form-control-lg" placeholder="タナカ ハナコ">
            </div>
          </div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentContactPhone">担当者電話番号</label>
              <input type="text" name="contact_phone" id="agentContactPhone" class="form-control-lg" placeholder="090-0000-0000">
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentContactEmail">担当者メールアドレス</label>
              <input type="email" name="contact_email" id="agentContactEmail" class="form-control-lg" placeholder="tanaka@example.com">
            </div>
          </div>

        </div><!-- /tab-contact -->

        <!-- ── Tab 4: 振込先・LINE ── -->
        <div class="modal-tab-pane" id="tab-bank">

          <div class="form-section-label">LINE連絡先</div>

          <div class="form-group-lg">
            <label class="form-label-lg" for="agentLineId">LINE ID <span class="opt">(任意)</span></label>
            <input type="text" name="line_id" id="agentLineId" class="form-control-lg" placeholder="@example">
          </div>

          <div class="form-section-label">振込先銀行口座</div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentBankName">銀行名 <span class="opt">(任意)</span></label>
              <input type="text" name="bank_name" id="agentBankName" class="form-control-lg" placeholder="〇〇銀行">
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentBankBranch">支店名 <span class="opt">(任意)</span></label>
              <input type="text" name="bank_branch" id="agentBankBranch" class="form-control-lg" placeholder="〇〇支店">
            </div>
          </div>

          <div class="form-grid-2">
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentBankAccount">口座番号 <span class="opt">(任意)</span></label>
              <input type="text" name="bank_account" id="agentBankAccount" class="form-control-lg" placeholder="1234567">
            </div>
            <div class="form-group-lg">
              <label class="form-label-lg" for="agentBankHolder">口座名義 <span class="opt">(任意)</span></label>
              <input type="text" name="bank_holder" id="agentBankHolder" class="form-control-lg" placeholder="ヤマダ タロウ">
            </div>
          </div>

        </div><!-- /tab-bank -->

        <!-- ── Tab 5: メモ ── -->
        <div class="modal-tab-pane" id="tab-memo">
          <div class="form-group-lg">
            <label class="form-label-lg" for="agentMemo">備考・メモ</label>
            <textarea name="memo" id="agentMemo" class="form-control-lg" rows="8"
              placeholder="契約の経緯、特記事項、フォローアップ内容など自由に記載できます"></textarea>
          </div>
        </div><!-- /tab-memo -->

      </div><!-- /modal-body-scroll -->

      <!-- Footer -->
      <div class="modal-footer">
        <span style="font-size:12px;color:var(--text-muted)">
          <span style="color:var(--primary)">*</span> は必須項目
        </span>
        <div class="modal-footer-right">
          <button type="button" class="btn btn-secondary btn-lg" onclick="closeAgentModal()">キャンセル</button>
          <button type="submit" class="btn btn-primary btn-lg" id="agentSubmitBtn">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            保存する
          </button>
        </div>
      </div>

    </form>
  </div><!-- /agent-modal-wrap -->
</div><!-- /agentModal -->

<!-- ===== Calc Commissions Modal ===== -->
<div id="calcModal" class="modal-overlay" onclick="if(event.target===this)closeCalcModal()">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <h3>月次継続報酬を計算</h3>
      <button class="modal-close" onclick="closeCalcModal()">×</button>
    </div>
    <div class="modal-body" style="padding:20px 24px">
      <p style="font-size:13px;color:var(--text-muted);margin-bottom:16px;line-height:1.6">
        指定した年月の確定済み決済を集計し、各代理店の継続報酬（<code>agent_monthly_commissions</code>）を計算・保存します。<br>
        すでに同月のレコードが存在する場合は上書きされます。
      </p>
      <div class="form-grid-2" style="margin-bottom:4px">
        <div class="form-group">
          <label class="form-label">年 <span style="color:var(--red)">*</span></label>
          <input type="number" id="calcYear" class="form-input" value="<?= date('Y') ?>" min="2020" max="2099">
        </div>
        <div class="form-group">
          <label class="form-label">月 <span style="color:var(--red)">*</span></label>
          <input type="number" id="calcMonth" class="form-input" value="<?= date('n') ?>" min="1" max="12">
        </div>
      </div>
      <div id="calcResult" style="display:none;margin-top:12px;padding:10px 14px;border-radius:6px;font-size:13px"></div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px">
        <button class="btn btn-secondary" onclick="closeCalcModal()">閉じる</button>
        <button class="btn btn-primary" id="calcSubmitBtn" onclick="calcCommissions()">計算を実行する</button>
      </div>
    </div>
  </div>
</div>

<!-- ===== Confirm Modal ===== -->
<div id="confirmModal" class="confirm-modal-overlay">
  <div class="confirm-modal">
    <div class="confirm-modal-icon" id="confirmIcon">
      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </div>
    <h3 id="confirmTitle">確認</h3>
    <p id="confirmMessage">この操作を実行しますか？</p>
    <div class="confirm-modal-actions">
      <button class="btn btn-secondary" onclick="closeConfirmModal()">キャンセル</button>
      <button class="btn btn-primary" id="confirmOkBtn" onclick="confirmOk()">実行する</button>
    </div>
  </div>
</div>

<script>
const RANKS_INFO = <?= json_encode($ranks, JSON_UNESCAPED_UNICODE) ?>;
let _confirmCallback = null;
let _activeTab = 'tab-info';

/* ── Tab switching ──────────────────────────────────────── */
function switchTab(tabId, el) {
  document.querySelectorAll('.modal-tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.modal-tab').forEach(t => t.classList.remove('active'));
  document.getElementById(tabId).classList.add('active');
  el.classList.add('active');
  _activeTab = tabId;
}

/* ── Filter by rank ─────────────────────────────────────── */
function filterByRank(rank) {
  location.href = 'index.php?page=agents&rank=' + rank;
}

/* ── Open modal ─────────────────────────────────────────── */
function openAgentModal(agent = null) {
  const modal = document.getElementById('agentModal');
  document.getElementById('agentModalTitle').textContent = agent ? '代理店編集' : '代理店登録';

  // Reset to first tab
  switchTab('tab-info', document.querySelectorAll('.modal-tab')[0]);

  // Basic info
  document.getElementById('agentId').value          = agent?.id ?? '';
  document.getElementById('agentName').value        = agent?.name ?? '';
  document.getElementById('agentNameKana').value    = agent?.name_kana ?? '';
  document.getElementById('agentCompany').value     = agent?.company ?? '';
  document.getElementById('agentCorpNum').value     = agent?.corporation_number ?? '';
  document.getElementById('agentRepName').value     = agent?.representative_name ?? '';
  document.getElementById('agentRepKana').value     = agent?.representative_kana ?? '';
  document.getElementById('agentEmail').value       = agent?.email ?? '';
  document.getElementById('agentPhone').value       = agent?.phone ?? '';
  document.getElementById('agentZip').value         = agent?.zip_code ?? '';
  document.getElementById('agentAddress').value     = agent?.address ?? '';
  document.getElementById('agentIndustry').value    = agent?.industry ?? '';
  document.getElementById('agentWebsite').value     = agent?.website ?? '';

  // Business type
  const bt = agent?.business_type ?? 'corporation';
  document.querySelectorAll('[name="business_type"]').forEach(r => { r.checked = (r.value === bt); });
  updateCorpNumVisibility();

  // Contract
  document.getElementById('agentRank').value        = agent?.rank ?? 'L1';
  document.getElementById('agentParentId').value    = agent?.parent_agent_id ?? '';
  document.getElementById('agentStatus').value      = agent?.status ?? 'active';

  // Contact person
  document.getElementById('agentContactName').value  = agent?.contact_name ?? '';
  document.getElementById('agentContactKana').value  = agent?.contact_kana ?? '';
  document.getElementById('agentContactPhone').value = agent?.contact_phone ?? '';
  document.getElementById('agentContactEmail').value = agent?.contact_email ?? '';

  // Bank / LINE
  document.getElementById('agentLineId').value      = agent?.line_id      ?? '';
  document.getElementById('agentBankName').value    = agent?.bank_name    ?? '';
  document.getElementById('agentBankBranch').value  = agent?.bank_branch  ?? '';
  document.getElementById('agentBankAccount').value = agent?.bank_account ?? '';
  document.getElementById('agentBankHolder').value  = agent?.bank_holder  ?? '';

  // Memo
  document.getElementById('agentMemo').value        = agent?.memo ?? '';

  const csrfEl = document.querySelector('#agentForm [name="_csrf"]');
  if (csrfEl) csrfEl.value = (typeof CSRF !== 'undefined') ? CSRF : '';

  updateRankInfo();
  modal.classList.add('is-open');
  setTimeout(() => document.getElementById('agentName').focus(), 100);
}

function closeAgentModal() {
  document.getElementById('agentModal').classList.remove('is-open');
}

/* ── Business type toggle ───────────────────────────────── */
function updateCorpNumVisibility() {
  const bt = document.querySelector('[name="business_type"]:checked')?.value;
  const grp = document.getElementById('corpNumGroup');
  if (grp) grp.style.display = (bt === 'individual') ? 'none' : '';
}
document.querySelectorAll('[name="business_type"]').forEach(r => {
  r.addEventListener('change', updateCorpNumVisibility);
});

/* ── Rank info panel ────────────────────────────────────── */
function updateRankInfo() {
  const rank = document.getElementById('agentRank').value;
  const r = RANKS_INFO[rank];
  if (!r) return;
  document.getElementById('rankInfoContent').innerHTML =
    `加盟金: <strong>¥${Number(r.admission_fee).toLocaleString()}</strong>　` +
    `月額費用: <strong>¥${Number(r.monthly_fee).toLocaleString()}</strong>　` +
    `端末販売報酬: <strong>¥${Number(r.terminal_reward).toLocaleString()}</strong><br>` +
    `継続報酬: <strong>${r.commission_rate}%</strong>　` +
    `紹介報酬: <strong>${r.referral_rate}%</strong>`;
}

/* ── Submit ──────────────────────────────────────────────── */
async function submitAgent(e) {
  e.preventDefault();
  const btn = document.getElementById('agentSubmitBtn');
  btn.disabled = true;
  btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="animation:spin .7s linear infinite"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> 保存中…`;

  try {
    const data = Object.fromEntries(new FormData(e.target));
    const res  = await postJson('index.php?page=agent-save', data);
    if (res.success) {
      showToast(res.message ?? '保存しました', 'success');
      closeAgentModal();
      setTimeout(() => location.reload(), 800);
    } else {
      showToast(res.message ?? 'エラーが発生しました。', 'error');
    }
  } catch(err) {
    showToast('通信エラーが発生しました', 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> 保存する`;
  }
}

/* ── Calc commissions modal ─────────────────────────────── */
function openCalcModal() {
  document.getElementById('calcResult').style.display = 'none';
  document.getElementById('calcModal').classList.add('is-open');
}
function closeCalcModal() {
  document.getElementById('calcModal').classList.remove('is-open');
}
async function calcCommissions() {
  const year  = parseInt(document.getElementById('calcYear').value);
  const month = parseInt(document.getElementById('calcMonth').value);
  if (!year || !month || month < 1 || month > 12) {
    showToast('年月を正しく入力してください', 'error'); return;
  }
  const btn = document.getElementById('calcSubmitBtn');
  btn.disabled = true;
  btn.textContent = '計算中…';
  const resultEl = document.getElementById('calcResult');
  resultEl.style.display = 'none';

  try {
    const res = await postJson('index.php?page=agent-calc-commissions', {
      year, month, _csrf: CSRF
    });
    resultEl.style.display = 'block';
    if (res.success) {
      resultEl.style.background = 'var(--green-bg,#f0fdf4)';
      resultEl.style.color      = 'var(--green,#16a34a)';
      resultEl.style.border     = '1px solid var(--green-mid,#bbf7d0)';
      resultEl.textContent = res.message ?? '計算が完了しました';
      showToast(res.message ?? '計算が完了しました', 'success');
    } else {
      resultEl.style.background = 'var(--red-bg,#fef2f2)';
      resultEl.style.color      = 'var(--red,#dc2626)';
      resultEl.style.border     = '1px solid var(--red-mid,#fecaca)';
      resultEl.textContent = res.message ?? 'エラーが発生しました';
    }
  } catch(err) {
    showToast('通信エラーが発生しました', 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = '計算を実行する';
  }
}

/* ── Confirm modal ───────────────────────────────────────── */
function showConfirm({ title, message, okLabel = '実行する', okClass = 'btn-danger', type = 'warning', onOk }) {
  document.getElementById('confirmTitle').textContent   = title;
  document.getElementById('confirmMessage').textContent = message;
  const btn = document.getElementById('confirmOkBtn');
  btn.textContent = okLabel;
  btn.className = `btn ${okClass}`;
  document.getElementById('confirmIcon').className = `confirm-modal-icon ${type}`;
  _confirmCallback = onOk;
  document.getElementById('confirmModal').classList.add('open');
}
function closeConfirmModal() {
  document.getElementById('confirmModal').classList.remove('open');
  _confirmCallback = null;
}
function confirmOk() {
  closeConfirmModal();
  if (typeof _confirmCallback === 'function') _confirmCallback();
}
document.getElementById('confirmModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeConfirmModal();
});

/* ── Init ────────────────────────────────────────────────── */
updateRankInfo();
updateCorpNumVisibility();

<?php if ($editAgent): ?>
// Auto-open edit modal when redirected from detail page with ?edit=<id>
(function() {
  const ag = <?= json_encode($editAgent, JSON_UNESCAPED_UNICODE) ?>;
  openAgentModal(ag);
})();
<?php endif; ?>

/* spin keyframe (for loading button) */
const _ss = document.createElement('style');
_ss.textContent = '@keyframes spin{to{transform:rotate(360deg)}}';
document.head.appendChild(_ss);
</script>
