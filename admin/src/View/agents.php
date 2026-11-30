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
.rank-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 10px; border-radius: 20px;
  font-size: 11px; font-weight: 700; letter-spacing: .4px;
}
.rank-L1 { background: #f1f5f9; color: #64748b; }
.rank-L2 { background: var(--blue-bg); color: var(--blue-text); }
.rank-L3 { background: var(--purple-bg); color: var(--purple-text); }
.rank-L4 { background: var(--orange-bg); color: var(--orange-text); }
.rank-L5 { background: var(--red-bg); color: var(--red-text); }
</style>

<!-- Action bar -->
<div class="action-bar">
  <div class="action-bar-title">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    代理店管理
    <span class="badge" style="background:var(--bg);color:var(--text-secondary);font-size:12px;border:1px solid var(--border)"><?= number_format($totalCount) ?> 社</span>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn btn-primary btn-sm" onclick="openAgentModal()">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      新規代理店登録
    </button>
  </div>
</div>

<!-- Filters -->
<form method="get" action="index.php" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;align-items:center">
  <input type="hidden" name="page" value="agents">
  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="代理店名・メール・コードで検索" class="form-input" style="flex:1;min-width:200px;max-width:360px">
  <select name="rank" class="form-input" style="width:160px">
    <option value="">全ランク</option>
    <?php foreach ($ranks as $key => $r): ?>
    <option value="<?= $key ?>" <?= $rank===$key?'selected':'' ?>><?= htmlspecialchars($r['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" class="form-input" style="width:130px">
    <option value="">全ステータス</option>
    <option value="active"    <?= $status==='active'   ?'selected':'' ?>>アクティブ</option>
    <option value="suspended" <?= $status==='suspended'?'selected':'' ?>>停止中</option>
  </select>
  <button type="submit" class="btn btn-secondary btn-sm">絞り込み</button>
  <?php if ($q || $rank || $status): ?>
  <a href="index.php?page=agents" class="btn btn-ghost btn-sm">クリア</a>
  <?php endif; ?>
</form>

<!-- Rank summary cards -->
<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:20px">
  <?php foreach ($ranks as $key => $r): ?>
  <?php
    $rankCount = array_reduce($agents, fn($c,$a) => $c + ($a['rank']===$key?1:0), 0);
  ?>
  <div class="card" style="padding:14px;text-align:center;cursor:pointer" onclick="filterByRank('<?= $key ?>')">
    <div class="rank-badge rank-<?= $key ?>" style="margin:0 auto 6px"><?= htmlspecialchars($r['label']) ?></div>
    <div style="font-size:11px;color:var(--text-muted)">継続報酬 <?= $r['commission_rate'] ?>%</div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Table -->
<div class="card">
  <?php if (empty($agents)): ?>
  <div style="padding:40px;text-align:center;color:var(--text-muted)">
    <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 12px;display:block"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <p>代理店が見つかりません</p>
  </div>
  <?php else: ?>
  <table class="data-table">
    <thead>
      <tr>
        <th>コード</th>
        <th>代理店名</th>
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
        <td><code style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($a['code']) ?></code></td>
        <td>
          <a href="index.php?page=agents&action=detail&id=<?= $a['id'] ?>" style="font-weight:600">
            <?= htmlspecialchars($a['name']) ?>
          </a>
          <?php if ($a['company']): ?><div style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($a['company']) ?></div><?php endif; ?>
        </td>
        <td><span class="rank-badge rank-<?= $a['rank'] ?>"><?= htmlspecialchars($ranks[$a['rank']]['label'] ?? $a['rank']) ?></span></td>
        <td><?= $a['parent_name'] ? htmlspecialchars($a['parent_name']) : '<span style="color:var(--text-muted)">—</span>' ?></td>
        <td style="text-align:center"><?= (int)$a['merchant_count'] ?></td>
        <td style="text-align:center"><?= (int)$a['device_count'] ?></td>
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
  <div class="pagination" style="padding:16px">
    <?php for ($i=1; $i<=$totalPages; $i++): ?>
    <a href="index.php?page=agents&p=<?= $i ?>&q=<?= urlencode($q) ?>&rank=<?= $rank ?>&status=<?= $status ?>"
       class="page-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<!-- Agent Modal -->
<div id="agentModal" class="modal-overlay" style="display:none">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <h3 id="agentModalTitle">代理店登録</h3>
      <button class="modal-close" onclick="closeAgentModal()">×</button>
    </div>
    <div class="modal-body">
      <form id="agentForm" onsubmit="submitAgent(event)">
        <input type="hidden" name="_csrf" value="">
        <input type="hidden" name="id" id="agentId" value="">

        <div class="form-row" style="grid-template-columns:1fr 1fr">
          <div class="form-group">
            <label class="form-label">代理店名 <span style="color:var(--red)">*</span></label>
            <input type="text" name="name" id="agentName" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">会社名・屋号</label>
            <input type="text" name="company" id="agentCompany" class="form-input">
          </div>
        </div>

        <div class="form-row" style="grid-template-columns:1fr 1fr">
          <div class="form-group">
            <label class="form-label">メールアドレス <span style="color:var(--red)">*</span></label>
            <input type="email" name="email" id="agentEmail" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">電話番号</label>
            <input type="text" name="phone" id="agentPhone" class="form-input">
          </div>
        </div>

        <div class="form-row" style="grid-template-columns:1fr 1fr">
          <div class="form-group">
            <label class="form-label">ランク</label>
            <select name="rank" id="agentRank" class="form-input" onchange="updateRankInfo()">
              <?php foreach ($ranks as $key => $r): ?>
              <option value="<?= $key ?>"><?= htmlspecialchars($r['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">紹介元代理店</label>
            <input type="number" name="parent_agent_id" id="agentParentId" class="form-input" placeholder="代理店ID（任意）" min="0">
          </div>
        </div>

        <!-- Rank info panel -->
        <div id="rankInfoPanel" style="background:var(--bg-secondary);border-radius:var(--radius-sm);padding:12px;font-size:12px;color:var(--text-secondary);margin-bottom:14px">
          <div id="rankInfoContent"></div>
        </div>

        <div class="form-group">
          <label class="form-label">メモ</label>
          <textarea name="memo" id="agentMemo" class="form-input" rows="2"></textarea>
        </div>

        <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:4px">
          <button type="button" class="btn btn-secondary" onclick="closeAgentModal()">キャンセル</button>
          <button type="submit" class="btn btn-primary">保存する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const RANKS_INFO = <?= json_encode($ranks, JSON_UNESCAPED_UNICODE) ?>;

function filterByRank(rank) {
  location.href = 'index.php?page=agents&rank=' + rank;
}

function openAgentModal(agent = null) {
  document.getElementById('agentModalTitle').textContent = agent ? '代理店編集' : '代理店登録';
  document.getElementById('agentId').value       = agent?.id ?? '';
  document.getElementById('agentName').value     = agent?.name ?? '';
  document.getElementById('agentCompany').value  = agent?.company ?? '';
  document.getElementById('agentEmail').value    = agent?.email ?? '';
  document.getElementById('agentPhone').value    = agent?.phone ?? '';
  document.getElementById('agentRank').value     = agent?.rank ?? 'L1';
  document.getElementById('agentParentId').value = agent?.parent_agent_id ?? '';
  document.getElementById('agentMemo').value     = agent?.memo ?? '';
  document.querySelector('#agentForm [name="_csrf"]').value = CSRF;
  updateRankInfo();
  document.getElementById('agentModal').style.display = 'flex';
}

function closeAgentModal() {
  document.getElementById('agentModal').style.display = 'none';
}

function updateRankInfo() {
  const rank = document.getElementById('agentRank').value;
  const r = RANKS_INFO[rank];
  if (!r) return;
  document.getElementById('rankInfoContent').innerHTML =
    `加盟金: <strong>¥${r.admission_fee.toLocaleString()}</strong> ／ ` +
    `月額費用: <strong>¥${r.monthly_fee.toLocaleString()}</strong> ／ ` +
    `端末販売報酬: <strong>¥${r.terminal_reward.toLocaleString()}</strong> ／ ` +
    `継続報酬: <strong>${r.commission_rate}%</strong> ／ ` +
    `紹介報酬: <strong>${r.referral_rate}%</strong>`;
}

async function submitAgent(e) {
  e.preventDefault();
  const form = e.target;
  const data = Object.fromEntries(new FormData(form));
  const res  = await postJson('index.php?page=agent-save', data);
  if (res.success) {
    showToast(res.message, 'success');
    closeAgentModal();
    setTimeout(() => location.reload(), 800);
  } else {
    showToast(res.message ?? 'エラーが発生しました。', 'error');
  }
}

// Close modal on overlay click
document.getElementById('agentModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeAgentModal();
});

// Initialize rank info
updateRankInfo();
</script>
