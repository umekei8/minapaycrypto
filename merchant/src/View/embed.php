<?php
// embed.php — HTML tag payment button generator
?>
<style>
.embed-card { border:1px solid #dee2e6; border-radius:10px; padding:20px; margin-bottom:16px; }
.embed-card-header { display:flex; justify-content:space-between; align-items:center;
                     margin-bottom:12px; }
.embed-card-name { font-weight:700; font-size:15px; }
.snippet-box { background:#1e1e2e; color:#cdd6f4; border-radius:8px; padding:14px; font-size:12px;
               font-family:monospace; white-space:pre-wrap; word-break:break-all;
               position:relative; display:none; }
.snippet-copy { position:absolute; top:8px; right:8px; background:#45475a; color:#cdd6f4;
                border:none; border-radius:4px; padding:4px 10px; font-size:11px; cursor:pointer; }
.snippet-copy:hover { background:#585b70; }
.mode-pill { display:inline-block; padding:2px 10px; border-radius:20px; font-size:11px;
             font-weight:600; }
.mode-modal    { background:#e8f4fd; color:#1a6b9a; }
.mode-redirect { background:#fdf3e3; color:#a05a00; }
.form-row { display:grid; grid-template-columns:140px 1fr; gap:8px; align-items:center;
            margin-bottom:14px; }
.form-row label { font-size:13px; color:#495057; font-weight:500; }
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45);
  z-index:1000; align-items:center; justify-content:center; }
.modal-overlay.active { display:flex; }
.modal-box { background:var(--card-bg,#fff); border-radius:12px; padding:28px; width:560px;
  max-width:95vw; max-height:90vh; overflow-y:auto; }
.preview-btn { border:none; border-radius:8px; padding:12px 24px; font-size:15px;
               font-weight:600; cursor:pointer; color:#fff; }
</style>

<!-- Breadcrumb -->
<div class="breadcrumb-bar" style="margin-bottom:20px;">
  <a href="/merchant/index.php?page=dashboard">ダッシュボード</a>
  <span style="margin:0 6px;color:#adb5bd;">›</span>
  <span>HTMLタグ決済</span>
</div>

<!-- Header -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
  <h2 style="margin:0;font-size:20px;">🔧 HTMLタグ決済</h2>
  <button onclick="openCreateModal()" class="btn btn-primary" style="font-size:13px;">
    ➕ 新しい埋め込みコードを生成
  </button>
</div>

<!-- Explanation -->
<div class="card" style="margin-bottom:20px;background:#e8f4fd;border:1px solid #bee5fb;">
  <div class="card-body" style="font-size:13px;line-height:1.7;">
    <strong>🔗 HTMLタグ決済とは？</strong><br>
    自社サイトに数行のHTMLを貼り付けるだけで、MinaPay決済ボタンを設置できます。
    <strong>モーダルモード</strong>（ページを離れずポップアップ表示）と
    <strong>リダイレクトモード</strong>（決済ページへ遷移）を選択できます。
  </div>
</div>

<?php if (empty($configs)): ?>
<div class="card" style="text-align:center;padding:48px 24px;color:#adb5bd;">
  <div style="font-size:40px;margin-bottom:12px;">🔧</div>
  <div style="font-size:15px;margin-bottom:8px;">まだ埋め込みコードがありません</div>
  <div style="font-size:13px;margin-bottom:20px;">「新しい埋め込みコードを生成」ボタンから作成してください</div>
</div>
<?php else: ?>

<?php foreach ($configs as $cfg): ?>
<?php
$modeLabel = $cfg['mode'] === 'modal' ? 'モーダル' : 'リダイレクト';
$modeClass = 'mode-' . $cfg['mode'];

// Generate the embed snippet for this config
$jsUrl     = $payBaseUrl . '/embed.js';
$btnAttrs  = 'data-minapay-key="' . htmlspecialchars($cfg['embed_key']) . '"';
if ($cfg['amount_jpy']) $btnAttrs .= "\n       data-amount=\"" . (int)$cfg['amount_jpy'] . '"';
if ($cfg['currency'])   $btnAttrs .= "\n       data-currency=\"" . htmlspecialchars($cfg['currency']) . '"';
if ($cfg['success_url']) $btnAttrs .= "\n       data-success-url=\"" . htmlspecialchars($cfg['success_url']) . '"';
if ($cfg['cancel_url'])  $btnAttrs .= "\n       data-cancel-url=\""  . htmlspecialchars($cfg['cancel_url'])  . '"';
$btnStyle = 'background:' . htmlspecialchars($cfg['button_color']) . ';color:#fff;'
          . 'padding:12px 24px;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer;';

$snippet = '<script src="' . $jsUrl . '"></script>
<button ' . $btnAttrs . '
        style="' . $btnStyle . '">
  ' . htmlspecialchars($cfg['button_label']) . '
</button>';
?>
<div class="embed-card" id="cfg-<?= $cfg['id'] ?>">
  <div class="embed-card-header">
    <div>
      <span class="embed-card-name"><?= htmlspecialchars($cfg['name']) ?></span>
      <span class="mode-pill <?= $modeClass ?>" style="margin-left:8px;"><?= $modeLabel ?></span>
      <?php if (!$cfg['active']): ?>
      <span class="mode-pill" style="background:#f8d7da;color:#842029;margin-left:4px;">無効</span>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:8px;">
      <button onclick="toggleSnippet(<?= $cfg['id'] ?>)" class="btn btn-outline" style="font-size:12px;">
        📋 コードを表示
      </button>
      <button onclick="toggleConfig(<?= $cfg['id'] ?>, <?= $cfg['active'] ?>)"
              class="btn btn-outline" style="font-size:12px;<?= $cfg['active'] ? '' : 'color:#27ae60;' ?>">
        <?= $cfg['active'] ? '⏸ 無効化' : '▶ 有効化' ?>
      </button>
      <button onclick="deleteConfig(<?= $cfg['id'] ?>)" class="btn btn-outline"
              style="font-size:12px;color:#e74c3c;">🗑</button>
    </div>
  </div>

  <!-- Config summary -->
  <div style="display:flex;gap:24px;font-size:13px;color:#6c757d;margin-bottom:12px;flex-wrap:wrap;">
    <?php if ($cfg['amount_jpy']): ?>
    <span>💴 ¥<?= number_format((int)$cfg['amount_jpy']) ?></span>
    <?php else: ?>
    <span>💴 金額: 購入者が入力</span>
    <?php endif; ?>
    <span>🪙 <?= $cfg['currency'] ?: '通貨: 購入者が選択' ?></span>
    <?php if ($cfg['success_url']): ?>
    <span>✅ 成功URL設定済</span>
    <?php endif; ?>
  </div>

  <!-- Preview button -->
  <div style="margin-bottom:12px;">
    <div style="font-size:12px;color:#adb5bd;margin-bottom:6px;">プレビュー:</div>
    <button class="preview-btn"
            style="background:<?= htmlspecialchars($cfg['button_color']) ?>;">
      <?= htmlspecialchars($cfg['button_label']) ?>
    </button>
  </div>

  <!-- Snippet box -->
  <div class="snippet-box" id="snippet-<?= $cfg['id'] ?>">
    <button class="snippet-copy" onclick="copySnippet(<?= $cfg['id'] ?>)">コピー</button><?= htmlspecialchars($snippet) ?></div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<!-- ── Create Modal ──────────────────────────────────────────────────── -->
<div class="modal-overlay" id="createModal">
  <div class="modal-box">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
      <h3 style="margin:0;">🔧 埋め込みコードを生成</h3>
      <button onclick="closeCreateModal()" style="background:none;border:none;font-size:20px;cursor:pointer;">✕</button>
    </div>

    <div class="form-row">
      <label>設定名 <span style="color:#e74c3c;">*</span></label>
      <input type="text" class="form-input" id="e_name" placeholder="例: ショップ決済ボタン">
    </div>
    <div class="form-row">
      <label>モード</label>
      <select class="form-input" id="e_mode">
        <option value="modal">モーダル（ページを離れずポップアップ）</option>
        <option value="redirect">リダイレクト（決済ページへ遷移）</option>
      </select>
    </div>
    <div class="form-row">
      <label>金額(JPY)</label>
      <input type="number" class="form-input" id="e_amount_jpy"
             placeholder="空欄=購入者が入力" min="1" step="1">
    </div>
    <div class="form-row">
      <label>通貨</label>
      <select class="form-input" id="e_currency">
        <option value="">購入者が選択</option>
        <?php foreach ($currencies as $cur): ?>
        <option value="<?= $cur ?>"><?= $cur ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row">
      <label>ボタンテキスト</label>
      <input type="text" class="form-input" id="e_button_label" value="暗号資産で支払う">
    </div>
    <div class="form-row">
      <label>ボタンカラー</label>
      <div style="display:flex;gap:8px;align-items:center;">
        <input type="color" id="e_button_color" value="#c0392b" style="width:48px;height:36px;border:none;cursor:pointer;">
        <input type="text" class="form-input" id="e_button_color_text" value="#c0392b"
               style="width:100px;" maxlength="7" oninput="syncColor(this)">
        <button class="preview-btn" id="e_preview_btn" style="background:#c0392b;padding:8px 16px;font-size:13px;">
          プレビュー
        </button>
      </div>
    </div>
    <div class="form-row">
      <label>成功URL</label>
      <input type="url" class="form-input" id="e_success_url"
             placeholder="https://your-site.com/thank-you">
    </div>
    <div class="form-row">
      <label>キャンセルURL</label>
      <input type="url" class="form-input" id="e_cancel_url"
             placeholder="https://your-site.com/cart">
    </div>

    <div id="createError" style="display:none;padding:10px;background:#fdf2f2;color:#c0392b;
         border-radius:6px;font-size:13px;margin-bottom:12px;"></div>

    <div style="display:flex;gap:10px;margin-top:4px;">
      <button onclick="closeCreateModal()" class="btn btn-outline">キャンセル</button>
      <button onclick="createEmbed()" class="btn btn-primary">🔧 コードを生成</button>
    </div>
  </div>
</div>

<script>
// ── Modal ──────────────────────────────────────────────────────────────
function openCreateModal() {
  document.getElementById('createModal').classList.add('active');
  document.getElementById('e_name').focus();
}
function closeCreateModal() {
  document.getElementById('createModal').classList.remove('active');
  document.getElementById('createError').style.display = 'none';
}
document.getElementById('createModal').addEventListener('click', e => {
  if (e.target === document.getElementById('createModal')) closeCreateModal();
});

// ── Color preview sync ─────────────────────────────────────────────────
document.getElementById('e_button_color').addEventListener('input', function() {
  document.getElementById('e_button_color_text').value = this.value;
  document.getElementById('e_preview_btn').style.background = this.value;
});
function syncColor(el) {
  const v = el.value;
  if (/^#[0-9a-fA-F]{6}$/.test(v)) {
    document.getElementById('e_button_color').value = v;
    document.getElementById('e_preview_btn').style.background = v;
  }
  document.getElementById('e_button_label').addEventListener('input', function() {
    document.getElementById('e_preview_btn').textContent = this.value || 'ボタン';
  });
}

// ── Create embed config ────────────────────────────────────────────────
async function createEmbed() {
  const errEl = document.getElementById('createError');
  errEl.style.display = 'none';

  const params = new URLSearchParams({
    name:         document.getElementById('e_name').value.trim(),
    mode:         document.getElementById('e_mode').value,
    amount_jpy:   document.getElementById('e_amount_jpy').value,
    currency:     document.getElementById('e_currency').value,
    button_label: document.getElementById('e_button_label').value.trim(),
    button_color: document.getElementById('e_button_color').value,
    success_url:  document.getElementById('e_success_url').value.trim(),
    cancel_url:   document.getElementById('e_cancel_url').value.trim(),
  });

  const r = await fetch('/merchant/index.php?page=embed-create', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: params.toString(),
  });
  const d = await r.json();

  if (!d.ok) {
    errEl.textContent = d.error;
    errEl.style.display = 'block';
    return;
  }
  showToast(d.message, '');
  setTimeout(() => location.reload(), 1200);
}

// ── Toggle snippet display ─────────────────────────────────────────────
function toggleSnippet(id) {
  const el = document.getElementById('snippet-' + id);
  el.style.display = el.style.display === 'block' ? 'none' : 'block';
}

// ── Copy snippet ───────────────────────────────────────────────────────
function copySnippet(id) {
  const el = document.getElementById('snippet-' + id);
  const text = el.textContent.replace('コピー', '').trim();
  navigator.clipboard.writeText(text).then(() => {
    showToast('コードをコピーしました', '');
  }).catch(() => {
    prompt('コードをコピーしてください:', text);
  });
}

// ── Toggle active ──────────────────────────────────────────────────────
async function toggleConfig(id, currentActive) {
  const r = await fetch('/merchant/index.php?page=embed-toggle', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'config_id=' + id,
  });
  const d = await r.json();
  if (d.ok) {
    showToast(d.message, '');
    setTimeout(() => location.reload(), 1000);
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}

// ── Delete config ──────────────────────────────────────────────────────
async function deleteConfig(id) {
  if (!confirm('この埋め込みコードを削除しますか?\n削除すると既存のボタンが機能しなくなります。')) return;
  const r = await fetch('/merchant/index.php?page=embed-delete', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'config_id=' + id,
  });
  const d = await r.json();
  if (d.ok) {
    document.getElementById('cfg-' + id).remove();
    showToast(d.message, '');
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}

if (typeof showToast === 'undefined') {
  window.showToast = function(msg, type) { alert(msg); };
}
</script>
