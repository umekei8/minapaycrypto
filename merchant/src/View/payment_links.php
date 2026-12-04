<?php
// ── Helpers ──────────────────────────────────────────────────────────────
function linkStatusBadge(string $s): string
{
    return match ($s) {
        'active'   => '<span class="badge badge-confirmed">有効</span>',
        'inactive' => '<span class="badge badge-expired">無効</span>',
        default    => "<span class=\"badge\">{$s}</span>",
    };
}
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
  <h2 style="margin:0;font-size:20px;font-weight:700;">決済リンク一覧</h2>
  <button class="btn btn-primary" onclick="openCreate()">＋ 新規作成</button>
</div>

<?php if (empty($links)): ?>
<div class="card" style="text-align:center;padding:48px;">
  <div style="font-size:40px;margin-bottom:16px;">🔗</div>
  <h3 style="margin:0 0 8px;">決済リンクがまだありません</h3>
  <p style="color:var(--text-muted);margin-bottom:20px;">お客様に共有できる決済URLを作成してください。</p>
  <button class="btn btn-primary" onclick="openCreate()">最初のリンクを作成する</button>
</div>
<?php else: ?>
<div class="card" style="overflow:hidden;">
  <div class="table-wrap">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>タイトル</th>
          <th>金額</th>
          <th>通貨</th>
          <th>利用回数</th>
          <th>売上合計</th>
          <th>状態</th>
          <th>作成日</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($links as $link): ?>
        <?php if ($link['status'] === 'deleted') continue; ?>
        <tr>
          <td>
            <strong><?= htmlspecialchars($link['title']) ?></strong>
            <?php if ($link['description']): ?>
              <div style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars(mb_substr($link['description'], 0, 40)) ?><?= mb_strlen($link['description']) > 40 ? '…' : '' ?></div>
            <?php endif; ?>
          </td>
          <td>¥<?= number_format((int)$link['amount_jpy']) ?></td>
          <td><?= htmlspecialchars($link['currency']) ?></td>
          <td>
            <?= (int)$link['payment_count'] ?>件
            <?php if ($link['max_uses']): ?>
              / <?= (int)$link['max_uses'] ?>回
            <?php endif; ?>
          </td>
          <td>¥<?= number_format((float)$link['total_jpy']) ?></td>
          <td><?= linkStatusBadge($link['status']) ?></td>
          <td style="white-space:nowrap;font-size:12px;"><?= date('Y/m/d', strtotime($link['created_at'])) ?></td>
          <td style="white-space:nowrap;">
            <button class="btn btn-sm btn-outline" onclick="copyUrl(<?= $link['id'] ?>, '<?= htmlspecialchars($link['public_url'], ENT_JS) ?>')">URLコピー</button>
            <button class="btn btn-sm btn-outline" onclick="toggleLink(<?= $link['id'] ?>, this)" data-status="<?= $link['status'] ?>">
              <?= $link['status'] === 'active' ? '無効化' : '有効化' ?>
            </button>
            <button class="btn btn-sm btn-outline" style="color:var(--danger);" onclick="deleteLink(<?= $link['id'] ?>)">削除</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Create modal -->
<div id="modalCreate" class="modal-overlay" style="display:none;">
  <div class="modal-box" style="max-width:520px;">
    <div class="modal-header">
      <h3>決済リンクを作成</h3>
      <button class="modal-close" onclick="closeCreate()">✕</button>
    </div>
    <div class="modal-body">
      <form id="frmCreate" onsubmit="submitCreate(event)">
        <div class="form-group mb-3">
          <label class="form-label">タイトル <span style="color:var(--danger)">*</span></label>
          <input type="text" name="title" class="form-control" required placeholder="月額会費 / 商品購入" maxlength="200">
        </div>
        <div class="form-group mb-3">
          <label class="form-label">説明（任意）</label>
          <textarea name="description" class="form-control" rows="2" placeholder="顧客に表示されます"></textarea>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;" class="mb-3">
          <div class="form-group">
            <label class="form-label">金額 (JPY) <span style="color:var(--danger)">*</span></label>
            <input type="number" name="amount_jpy" class="form-control" required min="100" step="1" placeholder="10000">
          </div>
          <div class="form-group">
            <label class="form-label">受取通貨</label>
            <select name="currency" class="form-control">
              <option value="BTC">BTC</option>
              <option value="ETH">ETH</option>
              <option value="XRP">XRP</option>
            </select>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;" class="mb-3">
          <div class="form-group">
            <label class="form-label">最大利用回数（空欄=無制限）</label>
            <input type="number" name="max_uses" class="form-control" min="1" placeholder="例: 1">
          </div>
          <div class="form-group">
            <label class="form-label">有効期限（空欄=無期限）</label>
            <input type="datetime-local" name="expires_at" class="form-control">
          </div>
        </div>
        <div id="createErr" class="alert alert-danger" style="display:none;"></div>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
          <button type="button" class="btn btn-outline" onclick="closeCreate()">キャンセル</button>
          <button type="submit" class="btn btn-primary" id="btnCreate">作成する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- URL copy toast -->
<div id="copyToast" style="
  position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(80px);
  background:#1a1a2e;color:#fff;padding:12px 24px;border-radius:8px;
  font-size:14px;font-weight:600;transition:transform .25s;z-index:9999;pointer-events:none;">
  URLをコピーしました ✓
</div>

<style>
.mb-3 { margin-bottom:16px; }
.modal-overlay {
  position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;
  display:flex;align-items:center;justify-content:center;padding:16px;
}
.modal-box {
  background:var(--bg-card);border-radius:12px;width:100%;
  max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);
}
.modal-header {
  display:flex;align-items:center;justify-content:space-between;
  padding:20px 24px;border-bottom:1px solid var(--border);
}
.modal-header h3 { margin:0;font-size:18px;font-weight:700; }
.modal-close {
  background:none;border:none;cursor:pointer;font-size:20px;
  color:var(--text-muted);padding:4px 8px;
}
.modal-body { padding:24px; }
.alert { padding:10px 14px;border-radius:6px;font-size:13px; }
.alert-danger { background:rgba(220,53,69,.1);color:#dc3545;border:1px solid rgba(220,53,69,.25); }
</style>

<script>
function openCreate()  { document.getElementById('modalCreate').style.display = 'flex'; }
function closeCreate() { document.getElementById('modalCreate').style.display = 'none'; }

async function submitCreate(e) {
  e.preventDefault();
  const btn = document.getElementById('btnCreate');
  const err = document.getElementById('createErr');
  err.style.display = 'none';
  btn.disabled = true;
  btn.textContent = '作成中…';

  const fd = new FormData(e.target);
  try {
    const r  = await fetch('index.php?page=payment-link-create', { method:'POST', body: fd });
    const j  = await r.json();
    if (j.ok) {
      closeCreate();
      e.target.reset();
      location.reload();
    } else {
      err.textContent = j.error || 'エラーが発生しました。';
      err.style.display = 'block';
    }
  } catch {
    err.textContent = '通信エラーが発生しました。';
    err.style.display = 'block';
  }
  btn.disabled = false;
  btn.textContent = '作成する';
}

async function toggleLink(id, btn) {
  btn.disabled = true;
  const fd = new FormData();
  fd.append('id', id);
  const r = await fetch('index.php?page=payment-link-toggle', { method:'POST', body: fd });
  const j = await r.json();
  if (j.ok) location.reload();
  else { alert(j.error || 'エラー'); btn.disabled = false; }
}

async function deleteLink(id) {
  if (!confirm('この決済リンクを削除しますか？')) return;
  const fd = new FormData();
  fd.append('id', id);
  const r = await fetch('index.php?page=payment-link-delete', { method:'POST', body: fd });
  const j = await r.json();
  if (j.ok) location.reload();
  else alert(j.error || 'エラー');
}

function copyUrl(id, url) {
  navigator.clipboard.writeText(url).then(() => showToast()).catch(() => {
    const ta = document.createElement('textarea');
    ta.value = url;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    showToast();
  });
}

function showToast() {
  const t = document.getElementById('copyToast');
  t.style.transform = 'translateX(-50%) translateY(0)';
  setTimeout(() => { t.style.transform = 'translateX(-50%) translateY(80px)'; }, 2000);
}
</script>
