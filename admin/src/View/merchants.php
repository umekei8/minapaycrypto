<?php declare(strict_types=1);
/**
 * 加盟店管理 一覧 View
 * Variables: $merchants (array), $totalCount (int), $page (int), $limit (int), $q (string), $status (string)
 */

$statusLabels = [
    'applied'   => ['label'=>'新規申込', 'class'=>'applied',   'step'=>0],
    'reviewing' => ['label'=>'審査中',   'class'=>'reviewing', 'step'=>1],
    'active'    => ['label'=>'審査通過', 'class'=>'active',    'step'=>2],
    'suspended' => ['label'=>'停止中',   'class'=>'suspended', 'step'=>3],
    'rejected'  => ['label'=>'否決',     'class'=>'rejected',  'step'=>-1],
];

$pages = (int)ceil($totalCount / $limit);

// SVG icons
$svgSearch  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
$svgDl      = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
$svgPlus    = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
$svgKey     = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>';
$svgDone    = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
$svgX       = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
$svgClock   = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
$svgPause   = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>';

// Step dot icons
$stepIcons = [
    'applied'   => $svgClock,
    'reviewing' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
    'active'    => $svgDone,
    'suspended' => $svgPause,
    'rejected'  => $svgX,
];

// Determine active stepper status
$currentStatus = $status ?: 'all';
?>

<!-- ── 審査ステッパー ───────────────────────────────────── -->
<div class="review-stepper">
  <?php
  $steps = [
    ['key'=>'applied',   'label'=>'新規申込',  'sub'=>'申請受付'],
    ['key'=>'reviewing', 'label'=>'審査中',    'sub'=>'書類確認'],
    ['key'=>'active',    'label'=>'審査通過',  'sub'=>'アクティブ'],
  ];

  // Determine which step is currently highlighted
  $highlightStep = -1;
  if (in_array($currentStatus, ['applied','reviewing','active'])) {
    foreach ($steps as $i => $s) {
      if ($s['key'] === $currentStatus) { $highlightStep = $i; break; }
    }
  }

  foreach ($steps as $i => $step):
    $isDone   = $highlightStep >= 0 && $i < $highlightStep;
    $isActive = $highlightStep === $i;
    $cls = $isDone ? 'done' : ($isActive ? 'active' : '');
  ?>
  <div class="review-step <?= $cls ?>">
    <a class="review-step-inner" href="?page=merchants&status=<?= $step['key'] ?>" style="text-decoration:none">
      <div class="review-step-dot">
        <?php if ($isDone): echo $svgDone; elseif ($isActive): echo $stepIcons[$step['key']]; else: echo $i + 1; endif; ?>
      </div>
      <div class="review-step-label"><?= $step['label'] ?></div>
      <div style="font-size:10px;color:var(--text-muted)"><?= $step['sub'] ?></div>
    </a>
  </div>
  <?php if ($i < count($steps) - 1): ?>
  <div class="review-step-line" style="<?= $isDone ? 'background:var(--green)' : '' ?>"></div>
  <?php endif; ?>
  <?php endforeach; ?>

  <!-- Suspended / Rejected buttons -->
  <div style="display:flex;flex-direction:column;gap:4px;margin-left:12px;padding-left:12px;border-left:1px solid var(--border)">
    <a href="?page=merchants&status=suspended"
       class="badge <?= $status==='suspended'?'badge-suspended':'badge-pending' ?>"
       style="text-decoration:none;cursor:pointer">
      <?= $svgPause ?> 停止中
    </a>
    <a href="?page=merchants&status=rejected"
       class="badge <?= $status==='rejected'?'badge-rejected':'' ?>"
       style="text-decoration:none;cursor:pointer;background:var(--bg);color:var(--text-muted)">
      <?= $svgX ?> 否決
    </a>
  </div>
</div>

<!-- ── Action Bar ──────────────────────────────────────── -->
<div class="action-bar">
  <form method="get" action="index.php" class="filter-bar" style="flex:1;margin-bottom:0">
    <input type="hidden" name="page" value="merchants">
    <div class="filter-bar-search">
      <?= $svgSearch ?>
      <input type="text" name="q"
             placeholder="加盟店名 / コード / メール / 電話 / 代表者…"
             value="<?= htmlspecialchars($q) ?>">
    </div>
    <select name="status" class="filter-select">
      <option value="">すべてのステータス</option>
      <?php foreach ($statusLabels as $val => $info): ?>
      <option value="<?= $val ?>" <?= $status===$val ? 'selected' : '' ?>><?= $info['label'] ?></option>
      <?php endforeach; ?>
    </select>
    <input type="text" name="business_category" class="filter-select"
           placeholder="業種フィルター" value="<?= htmlspecialchars($businessCategory ?? '') ?>"
           style="width:130px">
    <?php if (!empty($agents)): ?>
    <select name="agent_id" class="filter-select" style="width:150px">
      <option value="">代理店: 全件</option>
      <?php foreach ($agents as $ag): ?>
      <option value="<?= $ag['id'] ?>" <?= (int)($agentId ?? 0)===$ag['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($ag['name']) ?>
      </option>
      <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>" style="width:140px">
    <span style="color:var(--text-muted)">〜</span>
    <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>" style="width:140px">
    <button type="submit" class="btn btn-primary btn-sm"><?= $svgSearch ?> 絞込</button>
    <a href="?page=merchants" class="btn btn-outline btn-sm">クリア</a>
  </form>
  <div class="action-bar-right">
    <?php
    $csvQ = http_build_query([
        'q' => $q, 'status' => $status,
        'business_category' => $businessCategory ?? '',
        'agent_id' => $agentId ?? '',
        'date_from' => $dateFrom ?? '', 'date_to' => $dateTo ?? '',
        'csv' => 1,
    ]);
    ?>
    <a href="?page=merchants&<?= $csvQ ?>" class="btn btn-outline btn-sm"><?= $svgDl ?> CSV</a>
    <button class="btn btn-primary btn-sm" onclick="openCreateModal()"><?= $svgPlus ?> 新規登録</button>
  </div>
</div>

<!-- Status tabs -->
<div class="tabs" style="margin-bottom:0">
  <a href="?page=merchants" class="tab-btn <?= $status==='' ? 'active' : '' ?>">
    全件 <span class="tab-count"><?= $totalCount ?></span>
  </a>
  <?php foreach ($statusLabels as $val => $info): ?>
  <a href="?page=merchants&status=<?= $val ?>" class="tab-btn <?= $status===$val ? 'active' : '' ?>">
    <?= $info['label'] ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- Table -->
<div class="card" style="margin-top:0;border-radius:0 var(--radius) var(--radius) var(--radius)">
  <div class="card-body" style="padding:0">
    <div class="table-wrap">
      <table class="table table-hover">
        <thead>
          <tr>
            <th>コード</th>
            <th>加盟店名</th>
            <th>メール</th>
            <th>ステータス</th>
            <th>手数料</th>
            <th>ウォレット</th>
            <th>端末</th>
            <th>登録日</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($merchants)): ?>
          <tr>
            <td colspan="9" class="text-center text-muted" style="padding:48px">
              <div style="margin-bottom:8px;font-size:32px;opacity:.3">🏪</div>
              該当する加盟店はありません
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($merchants as $m): ?>
          <tr>
            <td><code><?= htmlspecialchars($m['code']) ?></code></td>
            <td>
              <strong><?= htmlspecialchars($m['name']) ?></strong>
              <?php if (!empty($m['name_kana'])): ?>
              <br><small class="text-muted"><?= htmlspecialchars($m['name_kana']) ?></small>
              <?php endif; ?>
            </td>
            <td style="color:var(--text-secondary)"><?= htmlspecialchars($m['email']) ?></td>
            <td>
              <?php $si = $statusLabels[$m['status']] ?? ['label'=>$m['status'],'class'=>'pending']; ?>
              <span class="badge badge-<?= $si['class'] ?>"><?= $si['label'] ?></span>
              <?php if (!empty($m['portal_enabled'])): ?>
              <span class="badge" style="background:var(--purple-bg);color:var(--purple-text);margin-left:4px" title="ポータル有効">
                <?= $svgKey ?>
              </span>
              <?php endif; ?>
            </td>
            <td><?= number_format((float)$m['fee_percent'], 2) ?>%</td>
            <td>
              <?= (int)$m['wallet_count'] ?>
              <?php if ((int)$m['wallet_count'] === 0): ?>
              <span class="badge badge-pending" style="margin-left:4px">未設定</span>
              <?php endif; ?>
            </td>
            <td><?= (int)$m['device_count'] ?></td>
            <td style="white-space:nowrap;color:var(--text-muted)"><?= date('Y/m/d', strtotime($m['created_at'])) ?></td>
            <td>
              <div class="btn-group">
                <a href="?page=merchants&action=detail&id=<?= $m['id'] ?>" class="btn btn-sm btn-outline">詳細</a>
                <button class="btn btn-sm btn-primary"
                        onclick="openEditModal(<?= htmlspecialchars(json_encode($m)) ?>)">編集</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
<div class="pagination">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
  <a href="?<?= http_build_query(['page'=>'merchants','q'=>$q,'status'=>$status,'p'=>$i]) ?>"
     class="<?= $i===$page ? 'current' : '' ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>


<!-- ── 新規登録 / 編集 Modal ──────────────────────── -->
<div id="merchant-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="closeMerchantModal()"></div>
  <div class="modal-box modal-box-lg">
    <div class="modal-header">
      <h3 id="modal-title">加盟店 新規登録</h3>
      <button class="modal-close" onclick="closeMerchantModal()"><?= $svgX ?></button>
    </div>
    <div class="modal-body">
      <form id="merchant-form">
        <input type="hidden" name="_csrf" id="fm-csrf" value="">
        <input type="hidden" name="id" id="fm-id" value="0">

        <div class="tabs" id="form-tabs">
          <button type="button" class="tab-btn active"
                  data-tab-group="form" data-tab="basic"
                  onclick="switchTab('form','basic')">加盟店情報</button>
          <button type="button" class="tab-btn"
                  data-tab-group="form" data-tab="contract"
                  onclick="switchTab('form','contract')">契約条件</button>
          <button type="button" class="tab-btn"
                  data-tab-group="form" data-tab="memo"
                  onclick="switchTab('form','memo')">メモ</button>
          <button type="button" class="tab-btn"
                  data-tab-group="form" data-tab="portal"
                  onclick="switchTab('form','portal')">ポータルPW</button>
        </div>

        <!-- 加盟店情報 -->
        <div class="tab-pane active" data-tabpane-group="form" data-pane="basic">
          <div class="form-row">
            <div class="form-group">
              <label>加盟店名 <span class="req">*</span></label>
              <input type="text" name="name" id="fm-name" required placeholder="株式会社○○">
            </div>
            <div class="form-group">
              <label>フリガナ</label>
              <input type="text" name="name_kana" id="fm-name-kana" placeholder="カブシキガイシャ○○">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>事業者区分</label>
              <select name="business_type" id="fm-business-type">
                <option value="individual">個人事業主</option>
                <option value="corporation">法人</option>
              </select>
            </div>
            <div class="form-group">
              <label>代表者名</label>
              <input type="text" name="representative" id="fm-representative" placeholder="山田 太郎">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>メールアドレス <span class="req">*</span></label>
              <input type="email" name="email" id="fm-email" required placeholder="contact@example.com">
            </div>
            <div class="form-group">
              <label>電話番号</label>
              <input type="tel" name="phone" id="fm-phone" placeholder="03-1234-5678">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>郵便番号</label>
              <input type="text" name="postal_code" id="fm-postal" placeholder="000-0000">
            </div>
            <div class="form-group">
              <label>業種</label>
              <input type="text" name="business_category" id="fm-category" placeholder="飲食業 / EC / IT など">
            </div>
          </div>
          <div class="form-group" style="margin-bottom:16px">
            <label>住所</label>
            <input type="text" name="address" id="fm-address" placeholder="東京都渋谷区○○1-2-3">
          </div>
          <div class="form-group">
            <label>Webサイト</label>
            <input type="text" name="website" id="fm-website" placeholder="https://example.com">
          </div>
        </div>

        <!-- 契約条件 -->
        <div class="tab-pane" data-tabpane-group="form" data-pane="contract">
          <div class="form-row">
            <div class="form-group">
              <label>加盟店手数料率 (%)</label>
              <input type="number" name="fee_percent" id="fm-fee" step="0.01" min="0" max="100" value="6.50">
              <div class="form-hint">加盟店に請求する手数料率</div>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>契約開始日</label>
              <input type="date" name="contract_start" id="fm-contract-start">
            </div>
            <div class="form-group">
              <label>契約終了日</label>
              <input type="date" name="contract_end" id="fm-contract-end">
              <div class="form-hint">空欄は無期限</div>
            </div>
          </div>
        </div>

        <!-- メモ -->
        <div class="tab-pane" data-tabpane-group="form" data-pane="memo">
          <div class="form-group">
            <label>メモ（内部用）</label>
            <textarea name="memo" id="fm-memo" rows="6" placeholder="審査メモや特記事項を入力…"></textarea>
          </div>
        </div>

        <!-- Portal password -->
        <div class="tab-pane" data-tabpane-group="form" data-pane="portal">
          <p style="font-size:13px;color:#6c757d;margin-bottom:16px;">
            加盟店ポータルのログインパスワードを設定します。空欄のままにすると変更されません。
          </p>
          <div class="form-row">
            <div class="form-group">
              <label>新しいパスワード</label>
              <input type="password" name="portal_password" id="fm-portal-pw" placeholder="8文字以上">
              <div class="form-hint">入力した場合のみ更新されます</div>
            </div>
            <div class="form-group">
              <label>確認用パスワード</label>
              <input type="password" id="fm-portal-pw-confirm" placeholder="再入力">
            </div>
          </div>
          <div id="portal-pw-warning" style="display:none;padding:10px 14px;background:#fff3cd;color:#856404;border-radius:6px;font-size:13px;margin-top:4px;">
            パスワードが一致しません。
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="closeMerchantModal()">キャンセル</button>
          <button type="submit" class="btn btn-primary">保存する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const CSRF_TOKEN = document.querySelector('meta[name=csrf]')?.content ?? '';

function openCreateModal() {
  document.getElementById('modal-title').textContent = '加盟店 新規登録';
  document.getElementById('merchant-form').reset();
  document.getElementById('fm-id').value = '0';
  document.getElementById('fm-csrf').value = CSRF_TOKEN;
  document.getElementById('fm-fee').value = '6.50';
  document.getElementById('merchant-modal').hidden = false;
}

function openEditModal(m) {
  document.getElementById('modal-title').textContent = '加盟店編集: ' + m.name;
  document.getElementById('fm-id').value           = m.id;
  document.getElementById('fm-csrf').value         = CSRF_TOKEN;
  document.getElementById('fm-name').value         = m.name ?? '';
  document.getElementById('fm-name-kana').value    = m.name_kana ?? '';
  document.getElementById('fm-business-type').value= m.business_type ?? 'individual';
  document.getElementById('fm-representative').value = m.representative ?? '';
  document.getElementById('fm-email').value        = m.email ?? '';
  document.getElementById('fm-phone').value        = m.phone ?? '';
  document.getElementById('fm-postal').value       = m.postal_code ?? '';
  document.getElementById('fm-address').value      = m.address ?? '';
  document.getElementById('fm-website').value      = m.website ?? '';
  document.getElementById('fm-category').value     = m.business_category ?? '';
  document.getElementById('fm-fee').value          = m.fee_percent ?? '6.50';
  document.getElementById('fm-contract-start').value = m.contract_start ?? '';
  document.getElementById('fm-contract-end').value   = m.contract_end ?? '';
  document.getElementById('fm-memo').value         = m.memo ?? '';
  document.getElementById('fm-portal-pw').value        = '';
  document.getElementById('fm-portal-pw-confirm').value = '';
  document.getElementById('portal-pw-warning').style.display = 'none';
  document.getElementById('merchant-modal').hidden = false;
}

function closeMerchantModal() {
  document.getElementById('merchant-modal').hidden = true;
}

// Portal password match check
document.getElementById('fm-portal-pw-confirm').addEventListener('input', function() {
  const pw  = document.getElementById('fm-portal-pw').value;
  const warn = document.getElementById('portal-pw-warning');
  warn.style.display = (this.value && pw !== this.value) ? 'block' : 'none';
});

document.getElementById('merchant-form').addEventListener('submit', async e => {
  e.preventDefault();
  const pw      = document.getElementById('fm-portal-pw').value;
  const pwConf  = document.getElementById('fm-portal-pw-confirm').value;
  if (pw && pw !== pwConf) {
    showToast('ポータルパスワードが一致しません', 'error');
    return;
  }
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true; btn.textContent = '保存中…';
  const formData = new FormData(e.target);
  if (pwConf) formData.set('portal_password_confirm', pwConf);
  const data = new URLSearchParams(formData);
  try {
    const res = await fetch('index.php?page=merchant-save', {method:'POST', body:data});
    const json = await res.json();
    if (json.success) {
      showToast(json.message, 'success');
      setTimeout(() => location.reload(), 1200);
    } else {
      showToast(json.message || 'エラーが発生しました', 'error');
    }
  } catch(err) {
    showToast('通信エラーが発生しました', 'error');
  } finally {
    btn.disabled = false; btn.textContent = '保存する';
  }
});
</script>
