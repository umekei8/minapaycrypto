<div class="card">
  <div class="card-header">
    <span class="card-title">ウォレットアドレス設定</span>
  </div>
  <div class="card-body">
    <p style="font-size:13px;color:#6c757d;margin-bottom:20px;">
      各通貨の受取ウォレットアドレスを設定してください。設定したアドレスに暗号通貨が送金されます。
    </p>

    <?php foreach ($currencies as $cur): ?>
    <?php $w = $wallets[$cur] ?? null; ?>
    <div style="padding:18px 0;border-bottom:1px solid #e9ecef;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
        <div>
          <span style="font-weight:700;font-size:15px;"><?= htmlspecialchars($cur) ?></span>
          <?php if ($w && $w['wallet_address']): ?>
          <span class="badge badge-active" style="margin-left:8px;">設定済</span>
          <?php else: ?>
          <span class="badge badge-failed" style="margin-left:8px;">未設定</span>
          <?php endif; ?>
        </div>
        <?php if ($w && $w['updated_at']): ?>
        <span style="font-size:11px;color:#adb5bd;">最終更新: <?= date('Y/m/d', strtotime($w['updated_at'])) ?></span>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:10px;">
        <input type="text" id="addr_<?= $cur ?>"
               class="form-input" style="flex:1;font-family:monospace;font-size:13px;"
               value="<?= htmlspecialchars($w['wallet_address'] ?? '') ?>"
               placeholder="<?= $cur ?> ウォレットアドレスを入力">
        <button onclick="saveWallet('<?= $cur ?>')" class="btn btn-primary btn-sm" style="white-space:nowrap;">
          保存
        </button>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
async function saveWallet(currency) {
  const address = document.getElementById('addr_' + currency).value.trim();
  try {
    const res  = await fetch('/merchant/index.php?page=wallet-save', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'currency=' + encodeURIComponent(currency) + '&address=' + encodeURIComponent(address)
    });
    const data = await res.json();
    if (data.ok) {
      showToast(currency + ' のアドレスを保存しました', 'success');
      setTimeout(() => location.reload(), 1000);
    } else {
      showToast(data.error || 'エラーが発生しました', 'error');
    }
  } catch (e) {
    showToast('通信エラーが発生しました', 'error');
  }
}
</script>
