<?php declare(strict_types=1);
/**
 * 加盟店詳細 View
 * Variables: $merchant, $wallets, $devices, $payments
 */

$statusLabels = [
    'applied'   => ['label'=>'新規申込','class'=>'applied'],
    'reviewing' => ['label'=>'審査中',  'class'=>'reviewing'],
    'active'    => ['label'=>'審査通過(Active)','class'=>'active'],
    'suspended' => ['label'=>'停止中',  'class'=>'suspended'],
    'rejected'  => ['label'=>'否決',    'class'=>'rejected'],
];
// Japan-compliant currencies only (USDT removed per Japanese regulations)
$currencies = ['BTC','ETH','XRP'];

$si = $statusLabels[$merchant['status']] ?? ['label'=>$merchant['status'],'class'=>'pending'];
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
  <a href="?page=merchants" class="btn btn-outline btn-sm">← 一覧に戻る</a>
  <span class="badge badge-<?= $si['class'] ?>" style="font-size:13px;padding:4px 12px"><?= $si['label'] ?></span>
  <span style="color:var(--text-muted);font-size:12px"><code><?= htmlspecialchars($merchant['code']) ?></code></span>
  <div style="margin-left:auto" class="btn-group">
    <?php if ($merchant['status'] !== 'active'): ?>
    <button class="btn btn-success btn-sm" onclick="changeStatus('active')">✓ 審査通過</button>
    <?php endif; ?>
    <?php if ($merchant['status'] === 'active'): ?>
    <button class="btn btn-warning btn-sm" onclick="changeStatus('suspended')">停止</button>
    <?php else: ?>
    <button class="btn btn-info btn-sm" onclick="changeStatus('reviewing')">審査中に変更</button>
    <?php endif; ?>
    <button class="btn btn-danger btn-sm" onclick="changeStatus('rejected')">否決</button>
  </div>
</div>

<!-- Tabs -->
<div class="tabs">
  <button class="tab-btn active" data-tab-group="detail" data-tab="info" onclick="switchTab('detail','info')">加盟店情報</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="contract" onclick="switchTab('detail','contract')">契約条件</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="wallet" onclick="switchTab('detail','wallet')">ウォレット設定</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="device" onclick="switchTab('detail','device')">端末設定</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="payments" onclick="switchTab('detail','payments')">決済履歴</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="online" onclick="switchTab('detail','online');loadPaymentLinks()">オンライン決済</button>
  <button class="tab-btn" data-tab-group="detail" data-tab="change-requests" onclick="switchTab('detail','change-requests');loadChangeRequests()">変更申請履歴</button>
</div>

<!-- ── 加盟店情報 ─────────────────────────────────── -->
<div class="tab-pane active" data-tabpane-group="detail" data-pane="info">
  <div class="card">
    <div class="card-header">
      <h3>基本情報</h3>
      <button class="btn btn-sm btn-outline" onclick="openEditModal(<?= htmlspecialchars(json_encode($merchant)) ?>)">✏️ 編集</button>
    </div>
    <div class="card-body">
      <div class="detail-grid">
        <div class="detail-label">加盟店名</div>
        <div class="detail-value"><strong><?= htmlspecialchars($merchant['name']) ?></strong></div>

        <div class="detail-label">フリガナ</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['name_kana'] ?? '—') ?></div>

        <div class="detail-label">事業者区分</div>
        <div class="detail-value"><?= $merchant['business_type'] === 'corporation' ? '法人' : '個人事業主' ?></div>

        <div class="detail-label">代表者名</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['representative'] ?? '—') ?></div>

        <div class="detail-label">メール</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['email']) ?></div>

        <div class="detail-label">電話番号</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['phone'] ?? '—') ?></div>

        <div class="detail-label">郵便番号</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['postal_code'] ?? '—') ?></div>

        <div class="detail-label">住所</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['address'] ?? '—') ?></div>

        <div class="detail-label">Webサイト</div>
        <div class="detail-value">
          <?php if ($merchant['website']): ?>
          <a href="<?= htmlspecialchars($merchant['website']) ?>" target="_blank"><?= htmlspecialchars($merchant['website']) ?></a>
          <?php else: ?>—<?php endif; ?>
        </div>

        <div class="detail-label">業種</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['business_category'] ?? '—') ?></div>

        <div class="detail-label">APIトークン</div>
        <div class="detail-value"><code style="font-size:11px"><?= htmlspecialchars($merchant['api_token']) ?></code></div>

        <div class="detail-label">登録日</div>
        <div class="detail-value"><?= date('Y/m/d H:i', strtotime($merchant['created_at'])) ?></div>
      </div>

      <?php if ($merchant['memo']): ?>
      <div style="margin-top:16px">
        <div class="section-title">メモ</div>
        <div style="background:#f9fafb;padding:12px;border-radius:6px;font-size:13px;white-space:pre-wrap"><?= htmlspecialchars($merchant['memo']) ?></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- 審査情報 -->
  <div class="card">
    <div class="card-header"><h3>審査情報</h3></div>
    <div class="card-body">
      <div class="detail-grid">
        <div class="detail-label">ステータス</div>
        <div class="detail-value"><span class="badge badge-<?= $si['class'] ?>"><?= $si['label'] ?></span></div>

        <div class="detail-label">審査者</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['reviewer_name'] ?? '—') ?></div>

        <div class="detail-label">審査日時</div>
        <div class="detail-value"><?= $merchant['reviewed_at'] ? date('Y/m/d H:i', strtotime($merchant['reviewed_at'])) : '—' ?></div>

        <div class="detail-label">審査メモ</div>
        <div class="detail-value"><?= htmlspecialchars($merchant['review_note'] ?? '—') ?></div>
      </div>
    </div>
  </div>

  <!-- ポータルアカウント -->
  <div class="card">
    <div class="card-header"><h3>加盟店ポータルアカウント</h3></div>
    <div class="card-body">
      <?php if ($merchant['portal_enabled']): ?>
      <div class="alert alert-success">ポータルアカウント発行済み</div>
      <div class="detail-grid">
        <div class="detail-label">ログインメール</div>
        <div class="detail-value"><code><?= htmlspecialchars($merchant['portal_email']) ?></code></div>
        <div class="detail-label">ステータス</div>
        <div class="detail-value"><span class="badge badge-active">有効</span></div>
      </div>
      <?php else: ?>
      <div class="alert alert-warning">ポータルアカウント未発行。審査通過時に自動発行されます。</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── 契約条件 ─────────────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="contract">
  <div class="card">
    <div class="card-header">
      <h3>契約条件</h3>
      <button class="btn btn-sm btn-outline" onclick="openEditModal(<?= htmlspecialchars(json_encode($merchant)) ?>, 'contract')">✏️ 編集</button>
    </div>
    <div class="card-body">
      <div class="detail-grid">
        <div class="detail-label">加盟店手数料率</div>
        <div class="detail-value"><strong><?= number_format((float)$merchant['fee_percent'], 2) ?>%</strong></div>

        <div class="detail-label">契約開始日</div>
        <div class="detail-value"><?= $merchant['contract_start'] ? date('Y/m/d', strtotime($merchant['contract_start'])) : '—' ?></div>

        <div class="detail-label">契約終了日</div>
        <div class="detail-value"><?= $merchant['contract_end'] ? date('Y/m/d', strtotime($merchant['contract_end'])) : '無期限' ?></div>
      </div>
    </div>
  </div>
</div>

<!-- ── ウォレット設定 ─────────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="wallet">
  <div class="card">
    <div class="card-header">
      <h3>受取ウォレットアドレス</h3>
      <button class="btn btn-sm btn-primary" onclick="openWalletModal()">＋ 追加 / 編集</button>
    </div>
    <div class="card-body" style="padding:0">
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>通貨</th><th>ネットワーク</th><th>アドレス</th><th>ラベル</th><th>設定者</th><th>ステータス</th></tr>
          </thead>
          <tbody>
          <?php if (empty($wallets)): ?>
            <tr><td colspan="6" class="text-center text-muted" style="padding:24px">ウォレットアドレスが設定されていません</td></tr>
          <?php else: ?>
            <?php foreach ($wallets as $w): ?>
            <tr>
              <td><span class="badge badge-currency"><?= htmlspecialchars($w['currency']) ?></span></td>
              <td><?= htmlspecialchars($w['network'] ?? '—') ?></td>
              <td><code style="font-size:11px;word-break:break-all"><?= htmlspecialchars($w['address']) ?></code></td>
              <td><?= htmlspecialchars($w['label'] ?? '—') ?></td>
              <td><?= $w['set_by'] === 'merchant' ? '加盟店' : '管理者' ?></td>
              <td><span class="badge badge-<?= $w['status'] ?>"><?= $w['status'] ?></span></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="alert alert-info" style="font-size:12px">
    ⚠️ 受取アドレスのみ管理します。秘密鍵はシステムに保存されません（ノンカストディ設計）。
  </div>
</div>

<!-- ── 端末設定 ─────────────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="device">
  <div class="card">
    <div class="card-header">
      <h3>POS端末</h3>
      <button class="btn btn-sm btn-primary" onclick="openDeviceModal()">＋ 追加</button>
    </div>
    <div class="card-body" style="padding:0">
      <div class="table-wrap">
        <table class="table table-hover">
          <thead>
            <tr><th>端末コード</th><th>端末名</th><th>モデル</th><th>設置場所</th><th>ステータス</th><th>最終接続</th><th></th></tr>
          </thead>
          <tbody>
          <?php if (empty($devices)): ?>
            <tr><td colspan="7" class="text-center text-muted" style="padding:24px">端末が登録されていません</td></tr>
          <?php else: ?>
            <?php foreach ($devices as $d): ?>
            <tr>
              <td><code><?= htmlspecialchars($d['device_code']) ?></code></td>
              <td><?= htmlspecialchars($d['name']) ?></td>
              <td><?= htmlspecialchars($d['model'] ?? 'ZCS Z108') ?></td>
              <td><?= htmlspecialchars($d['location'] ?? '—') ?></td>
              <td><span class="badge badge-<?= $d['status'] === 'active' ? 'active' : ($d['status'] === 'offline' ? 'pending' : 'expired') ?>"><?= htmlspecialchars($d['status']) ?></span></td>
              <td><?= $d['last_seen_at'] ? date('m/d H:i', strtotime($d['last_seen_at'])) : '—' ?></td>
              <td>
                <button class="btn btn-sm btn-outline" onclick="openDeviceModal(<?= htmlspecialchars(json_encode($d)) ?>)">編集</button>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ── 決済履歴 ─────────────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="payments">
  <div class="card">
    <div class="card-header"><h3>直近20件</h3></div>
    <div class="card-body" style="padding:0">
      <div class="table-wrap">
        <table class="table table-hover">
          <thead>
            <tr><th>決済コード</th><th>通貨</th><th>暗号通貨額</th><th>JPY換算</th><th>ステータス</th><th>日時</th></tr>
          </thead>
          <tbody>
          <?php if (empty($payments)): ?>
            <tr><td colspan="6" class="text-center text-muted" style="padding:24px">決済データなし</td></tr>
          <?php else: ?>
            <?php foreach ($payments as $p): ?>
            <tr>
              <td><code><?= htmlspecialchars($p['payment_code']) ?></code></td>
              <td><span class="badge badge-currency"><?= htmlspecialchars($p['currency']) ?></span></td>
              <td><?= number_format((float)$p['amount_crypto'], 6) ?></td>
              <td>¥<?= number_format((int)$p['amount_jpy']) ?></td>
              <td><span class="badge badge-<?= $p['status'] ?>"><?= htmlspecialchars($p['status']) ?></span></td>
              <td><?= date('Y/m/d H:i', strtotime($p['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ── オンライン決済タブ ───────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="online">
  <div class="card" style="margin-bottom:16px">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between">
      <h3>決済リンク一覧</h3>
      <button class="btn btn-primary btn-sm" onclick="document.getElementById('create-link-modal').hidden=false">
        ＋ 新規リンク作成
      </button>
    </div>
    <div class="card-body" style="padding:0">
      <div id="payment-links-table" style="padding:24px;text-align:center;color:var(--text-secondary)">
        読み込み中...
      </div>
    </div>
  </div>
</div>

<!-- ── 変更申請履歴タブ ───────────────────────────── -->
<div class="tab-pane" data-tabpane-group="detail" data-pane="change-requests">
  <div id="cr-panel" style="padding:4px 0;">
    <div style="text-align:center;padding:40px;color:#adb5bd;">読み込み中...</div>
  </div>
</div>

<!-- ── 決済リンク作成モーダル ───────────────────────── -->
<div id="create-link-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('create-link-modal').hidden=true"></div>
  <div class="modal-box" style="max-width:520px">
    <div class="modal-header">
      <h3>決済リンク作成</h3>
      <button class="modal-close" onclick="document.getElementById('create-link-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body">
      <form id="create-link-form">
        <input type="hidden" name="merchant_id" value="<?= $merchant['id'] ?>">
        <div class="form-group">
          <label>タイトル <span class="req">*</span></label>
          <input type="text" name="title" required placeholder="月額会費 / 商品購入">
        </div>
        <div class="form-group">
          <label>説明 (任意)</label>
          <textarea name="description" rows="2" placeholder="顧客に表示されます"></textarea>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="form-group">
            <label>通貨 <span class="req">*</span></label>
            <select name="currency">
              <option>XRP</option>
              <option>BTC</option>
              <option>ETH</option>
            </select>
          </div>
          <div class="form-group">
            <label>タイプ</label>
            <select name="type">
              <option value="one_time">1回限り</option>
              <option value="reusable">複数回</option>
              <option value="recurring">定期</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label>受取ウォレットアドレス <span class="req">*</span></label>
          <select name="receiving_address" id="link-wallet-select">
            <option value="">-- ウォレットを選択 --</option>
            <?php foreach ($wallets as $w): ?>
            <option value="<?= htmlspecialchars($w['address']) ?>" data-currency="<?= htmlspecialchars($w['currency']) ?>">
              [<?= htmlspecialchars($w['currency']) ?>] <?= htmlspecialchars(substr($w['address'],0,20)) ?>...
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="form-group">
            <label>請求金額 (JPY、0=自由入力)</label>
            <input type="number" name="amount_jpy" value="0" min="0">
          </div>
          <div class="form-group">
            <label>最大利用回数 (空=無制限)</label>
            <input type="number" name="max_uses" placeholder="例: 1">
          </div>
        </div>
        <div class="form-group">
          <label>有効期限 (任意)</label>
          <input type="datetime-local" name="expires_at">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('create-link-modal').hidden=true">キャンセル</button>
          <button type="submit" class="btn btn-primary">作成</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── メール送信モーダル ───────────────────────────── -->
<div id="email-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('email-modal').hidden=true"></div>
  <div class="modal-box" style="max-width:480px">
    <div class="modal-header">
      <h3>請求メール送信</h3>
      <button class="modal-close" onclick="document.getElementById('email-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body" id="email-modal-body">読み込み中...</div>
  </div>
</div>

<!-- ── リンク詳細（QR・埋め込み）モーダル ─────────── -->
<div id="link-detail-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('link-detail-modal').hidden=true"></div>
  <div class="modal-box" style="max-width:520px">
    <div class="modal-header">
      <h3 id="link-detail-title">リンク詳細</h3>
      <button class="modal-close" onclick="document.getElementById('link-detail-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body" id="link-detail-body"></div>
  </div>
</div>

<!-- ── 審査モーダル ─────────────────────────────── -->
<div id="review-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="closeReviewModal()"></div>
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="review-modal-title">ステータス変更</h3>
      <button class="modal-close" onclick="closeReviewModal()">✕</button>
    </div>
    <div class="modal-body">
      <form id="review-form">
        <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">
        <input type="hidden" name="id" value="<?= $merchant['id'] ?>">
        <input type="hidden" name="status" id="review-status" value="">
        <div class="form-group">
          <label>審査メモ</label>
          <textarea name="review_note" rows="4" placeholder="審査結果のメモを入力（任意）"><?= htmlspecialchars($merchant['review_note'] ?? '') ?></textarea>
        </div>
        <div id="portal-notice" class="alert alert-info" style="display:none">
          ✅ 審査通過にすると加盟店ポータルアカウントを自動発行します。
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="closeReviewModal()">キャンセル</button>
          <button type="submit" class="btn btn-primary" id="review-submit-btn">変更する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── ウォレットモーダル ─────────────────────────── -->
<div id="wallet-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('wallet-modal').hidden=true"></div>
  <div class="modal-box">
    <div class="modal-header">
      <h3>ウォレットアドレス設定</h3>
      <button class="modal-close" onclick="document.getElementById('wallet-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body">
      <form id="wallet-form">
        <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">
        <input type="hidden" name="merchant_id" value="<?= $merchant['id'] ?>">
        <div class="form-group">
          <label>通貨 <span class="req">*</span></label>
          <select name="currency" required>
            <?php foreach ($currencies as $c): ?>
            <option value="<?= $c ?>"><?= $c ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>ネットワーク</label>
          <input type="text" name="network" placeholder="mainnet / ERC20 / TRC20 等">
        </div>
        <div class="form-group">
          <label>受取アドレス <span class="req">*</span></label>
          <input type="text" name="address" required placeholder="0x... / bc1... / r...">
          <div class="form-hint">受取専用アドレスのみ入力してください。秘密鍵は入力しないでください。</div>
        </div>
        <div class="form-group">
          <label>ラベル</label>
          <input type="text" name="label" placeholder="ホットウォレット など">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('wallet-modal').hidden=true">キャンセル</button>
          <button type="submit" class="btn btn-primary">保存する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── 加盟店情報編集モーダル ──────────────────────── -->
<div id="edit-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('edit-modal').hidden=true"></div>
  <div class="modal-box" style="max-width:640px">
    <div class="modal-header">
      <h3 id="edit-modal-title">加盟店情報を編集</h3>
      <button class="modal-close" onclick="document.getElementById('edit-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body">
      <form id="edit-form">
        <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">
        <input type="hidden" name="id" value="<?= $merchant['id'] ?>">
        <input type="hidden" name="edit_tab" id="edit-tab-input" value="info">

        <!-- 基本情報 -->
        <div id="edit-section-info">
          <div class="form-row">
            <div class="form-group">
              <label>加盟店名 <span class="req">*</span></label>
              <input type="text" name="name" id="ed-name" required value="<?= htmlspecialchars($merchant['name']) ?>">
            </div>
            <div class="form-group">
              <label>フリガナ</label>
              <input type="text" name="name_kana" id="ed-name-kana" value="<?= htmlspecialchars($merchant['name_kana'] ?? '') ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>事業者区分</label>
              <select name="business_type" id="ed-business-type">
                <option value="individual" <?= ($merchant['business_type'] ?? '') === 'individual' ? 'selected' : '' ?>>個人事業主</option>
                <option value="corporation" <?= ($merchant['business_type'] ?? '') === 'corporation' ? 'selected' : '' ?>>法人</option>
              </select>
            </div>
            <div class="form-group">
              <label>代表者名</label>
              <input type="text" name="representative" id="ed-rep" value="<?= htmlspecialchars($merchant['representative'] ?? '') ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>メールアドレス <span class="req">*</span></label>
              <input type="email" name="email" id="ed-email" required value="<?= htmlspecialchars($merchant['email']) ?>">
            </div>
            <div class="form-group">
              <label>電話番号</label>
              <input type="tel" name="phone" id="ed-phone" value="<?= htmlspecialchars($merchant['phone'] ?? '') ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group" style="flex:0 0 140px">
              <label>郵便番号</label>
              <input type="text" name="postal_code" id="ed-postal" value="<?= htmlspecialchars($merchant['postal_code'] ?? '') ?>" placeholder="123-4567">
            </div>
            <div class="form-group">
              <label>住所</label>
              <input type="text" name="address" id="ed-address" value="<?= htmlspecialchars($merchant['address'] ?? '') ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Webサイト</label>
              <input type="url" name="website" id="ed-website" value="<?= htmlspecialchars($merchant['website'] ?? '') ?>" placeholder="https://">
            </div>
            <div class="form-group">
              <label>業種</label>
              <input type="text" name="business_category" id="ed-category" value="<?= htmlspecialchars($merchant['business_category'] ?? '') ?>">
            </div>
          </div>
          <div class="form-group">
            <label>メモ</label>
            <textarea name="memo" id="ed-memo" rows="3"><?= htmlspecialchars($merchant['memo'] ?? '') ?></textarea>
          </div>
        </div>

        <!-- 契約条件（契約タブから開いた場合） -->
        <div id="edit-section-contract" style="display:none">
          <div class="form-row">
            <div class="form-group">
              <label>手数料率 (%)</label>
              <input type="number" name="fee_percent" id="ed-fee" step="0.01" min="0" max="100" value="<?= number_format((float)$merchant['fee_percent'], 2) ?>">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>契約開始日</label>
              <input type="date" name="contract_start" id="ed-contract-start" value="<?= htmlspecialchars($merchant['contract_start'] ?? '') ?>">
            </div>
            <div class="form-group">
              <label>契約終了日</label>
              <input type="date" name="contract_end" id="ed-contract-end" value="<?= htmlspecialchars($merchant['contract_end'] ?? '') ?>">
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-danger btn-sm" onclick="deleteMerchant(<?= $merchant['id'] ?>)" style="margin-right:auto">🗑 削除</button>
          <button type="button" class="btn btn-outline" onclick="document.getElementById('edit-modal').hidden=true">キャンセル</button>
          <button type="submit" class="btn btn-primary">保存する</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── 端末モーダル ───────────────────────────────── -->
<div id="device-modal" class="modal" hidden>
  <div class="modal-backdrop" onclick="document.getElementById('device-modal').hidden=true"></div>
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="device-modal-title">端末 追加</h3>
      <button class="modal-close" onclick="document.getElementById('device-modal').hidden=true">✕</button>
    </div>
    <div class="modal-body">
      <form id="device-form">
        <input type="hidden" name="_csrf" value="<?= Auth::csrfToken() ?>">
        <input type="hidden" name="merchant_id" value="<?= $merchant['id'] ?>">
        <input type="hidden" name="device_id" id="dv-id" value="0">
        <div class="form-group">
          <label>端末名 <span class="req">*</span></label>
          <input type="text" name="name" id="dv-name" required placeholder="レジ1 / フロント端末">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>モデル</label>
            <input type="text" name="model" id="dv-model" value="ZCS Z108">
          </div>
          <div class="form-group">
            <label>シリアル番号</label>
            <input type="text" name="serial_number" id="dv-serial" placeholder="S/N">
          </div>
        </div>
        <div class="form-group">
          <label>設置場所</label>
          <input type="text" name="location" id="dv-location" placeholder="1F レジカウンター">
        </div>
        <div id="dv-token-box" class="alert alert-success" style="display:none">
          <strong>APIトークン（初回表示のみ）：</strong><br>
          <code id="dv-token-value" style="word-break:break-all"></code>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('device-modal').hidden=true">キャンセル</button>
          <button type="submit" class="btn btn-primary">保存する</button>
        </div>
      </form>
    </div>
  </div>
</div>


<script>
const CSRF_TOKEN = document.querySelector('meta[name=csrf]')?.content ?? '';

// ── Review status change ───────────────────────────────────────────────────
function changeStatus(status) {
  const titles = {
    reviewing: '審査中に変更',
    active:    '審査通過（Active）にする',
    suspended: '停止する',
    rejected:  '否決する',
  };
  document.getElementById('review-modal-title').textContent = titles[status] || status;
  document.getElementById('review-status').value = status;
  document.getElementById('portal-notice').style.display = status === 'active' ? '' : 'none';
  document.getElementById('review-modal').hidden = false;
}
function closeReviewModal() { document.getElementById('review-modal').hidden = true; }

document.getElementById('review-form').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true;
  const data = new URLSearchParams(new FormData(e.target));
  try {
    const res  = await fetch('index.php?page=merchant-review', {method:'POST', body:data});
    const json = await res.json();
    if (json.success) {
      if (json.portal_issued) {
        alert(`加盟店ポータルアカウントを発行しました。\n\nメール: ${json.portal_email}\n仮パスワード: ${json.portal_password}\n\n※ 加盟店にお知らせください。`);
      } else {
        showToast(json.message, 'success');
      }
      setTimeout(() => location.reload(), 1000);
    } else {
      showToast(json.message || 'エラー', 'error');
    }
  } finally {
    btn.disabled = false;
  }
});

// ── Wallet ─────────────────────────────────────────────────────────────────
function openWalletModal() { document.getElementById('wallet-modal').hidden = false; }

document.getElementById('wallet-form').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true;
  const data = new URLSearchParams(new FormData(e.target));
  try {
    const res  = await fetch('index.php?page=wallet-save', {method:'POST', body:data});
    const json = await res.json();
    showToast(json.message, json.success ? 'success' : 'error');
    if (json.success) setTimeout(() => location.reload(), 1200);
  } finally { btn.disabled = false; }
});

// ── Device ─────────────────────────────────────────────────────────────────
function openDeviceModal(d) {
  const modal = document.getElementById('device-modal');
  document.getElementById('device-modal-title').textContent = d ? '端末編集' : '端末 追加';
  document.getElementById('dv-id').value       = d?.id ?? '0';
  document.getElementById('dv-name').value     = d?.name ?? '';
  document.getElementById('dv-model').value    = d?.model ?? 'ZCS Z108';
  document.getElementById('dv-serial').value   = d?.serial_number ?? '';
  document.getElementById('dv-location').value = d?.location ?? '';
  document.getElementById('dv-token-box').style.display = 'none';
  modal.hidden = false;
}

document.getElementById('device-form').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true;
  const data = new URLSearchParams(new FormData(e.target));
  try {
    const res  = await fetch('index.php?page=device-save', {method:'POST', body:data});
    const json = await res.json();
    if (json.success) {
      if (json.api_token) {
        document.getElementById('dv-token-value').textContent = json.api_token;
        document.getElementById('dv-token-box').style.display = '';
      }
      showToast(json.message, 'success');
      if (!json.api_token) setTimeout(() => location.reload(), 1200);
    } else {
      showToast(json.message || 'エラー', 'error');
    }
  } finally { btn.disabled = false; }
});

// ── Edit modal (info tab / contract tab) ───────────────────────────────────
function openEditModal(m, tab) {
  const modal  = document.getElementById('edit-modal');
  const isInfo = !tab || tab === 'info';

  document.getElementById('edit-modal-title').textContent =
    isInfo ? '加盟店情報を編集' : '契約条件を編集';
  document.getElementById('edit-tab-input').value = tab || 'info';

  // Toggle between info and contract sections
  document.getElementById('edit-section-info').style.display     = isInfo ? '' : 'none';
  document.getElementById('edit-section-contract').style.display = isInfo ? 'none' : '';

  if (isInfo && m) {
    document.getElementById('ed-name').value         = m.name         ?? '';
    document.getElementById('ed-name-kana').value    = m.name_kana    ?? '';
    document.getElementById('ed-business-type').value= m.business_type ?? 'individual';
    document.getElementById('ed-rep').value          = m.representative ?? '';
    document.getElementById('ed-email').value        = m.email        ?? '';
    document.getElementById('ed-phone').value        = m.phone        ?? '';
    document.getElementById('ed-postal').value       = m.postal_code  ?? '';
    document.getElementById('ed-address').value      = m.address      ?? '';
    document.getElementById('ed-website').value      = m.website      ?? '';
    document.getElementById('ed-category').value     = m.business_category ?? '';
    document.getElementById('ed-memo').value         = m.memo         ?? '';
  }
  if (!isInfo && m) {
    document.getElementById('ed-fee').value            = parseFloat(m.fee_percent   || '0').toFixed(2);
    document.getElementById('ed-contract-start').value = m.contract_start ?? '';
    document.getElementById('ed-contract-end').value   = m.contract_end   ?? '';
  }

  modal.hidden = false;
}

document.getElementById('edit-form').addEventListener('submit', async e => {
  e.preventDefault();
  const btn = e.target.querySelector('[type=submit]');
  btn.disabled = true;
  const data = new URLSearchParams(new FormData(e.target));
  try {
    const res  = await fetch('index.php?page=merchant-save', {method:'POST', body:data});
    const json = await res.json();
    showToast(json.message, json.success ? 'success' : 'error');
    if (json.success) {
      document.getElementById('edit-modal').hidden = true;
      setTimeout(() => location.reload(), 1000);
    }
  } catch(err) {
    showToast('保存に失敗しました', 'error');
  } finally { btn.disabled = false; }
});

// ── Delete merchant ────────────────────────────────────────────────────────
async function deleteMerchant(id) {
  if (!confirm('この加盟店を削除しますか？\n\n※ 関連する決済履歴も含めて削除されます。この操作は取り消せません。')) return;
  const data = new URLSearchParams({_csrf: CSRF_TOKEN, id});
  try {
    const res  = await fetch('index.php?page=merchant-delete', {method:'POST', body:data});
    const json = await res.json();
    if (json.success) {
      showToast('削除しました', 'success');
      setTimeout(() => window.location.href = 'index.php?page=merchants', 1200);
    } else {
      showToast(json.message || '削除に失敗しました', 'error');
    }
  } catch(err) {
    showToast('削除に失敗しました', 'error');
  }
}

// ── Online payment link functions ──────────────────────────────────────────

async function loadPaymentLinks() {
  const merchantId = <?= (int)$merchant['id'] ?>;
  const container = document.getElementById('payment-links-table');
  if (!container) return;
  container.innerHTML = '<div style="padding:24px;text-align:center;color:var(--text-muted)">読み込み中...</div>';
  try {
    const res  = await fetch(`index.php?page=payment-links/list&merchant_id=${merchantId}`);
    const data = await res.json();
    if (!data.success) { container.innerHTML = '<div style="padding:24px;color:red">エラーが発生しました</div>'; return; }
    if (!data.links || data.links.length === 0) {
      container.innerHTML = '<div style="padding:24px;text-align:center;color:var(--text-muted)">決済リンクはありません。右上の「＋ 新規リンク作成」から作成してください。</div>';
      return;
    }
    const typeMap = { one_time:'1回限り', reusable:'複数回', recurring:'定期' };
    const rows = data.links.map(l => `
      <tr>
        <td style="font-weight:600">${escHtml(l.title)}</td>
        <td><span class="badge">${typeMap[l.type]||l.type}</span></td>
        <td>${escHtml(l.currency)}</td>
        <td style="font-size:12px">${l.use_count}${l.max_uses ? '/'+l.max_uses : ''} 回</td>
        <td><span class="badge badge-${l.status==='active'?'active':'suspended'}">${l.status==='active'?'有効':'無効'}</span></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button class="btn btn-outline btn-xs" onclick="showLinkDetail(${JSON.stringify(l).replace(/"/g,'&quot;')})">QR・埋込</button>
            <button class="btn btn-outline btn-xs" onclick="openEmailModal(${l.id})">📧 送信</button>
            <button class="btn btn-outline btn-xs" onclick="toggleLink(${l.id}, this)">${l.status==='active'?'無効化':'有効化'}</button>
            <button class="btn btn-danger btn-xs" onclick="deleteLink(${l.id})">削除</button>
          </div>
        </td>
      </tr>`).join('');
    container.innerHTML = `
      <table class="data-table">
        <thead><tr>
          <th>タイトル</th><th>タイプ</th><th>通貨</th><th>利用回数</th><th>状態</th><th>操作</th>
        </tr></thead>
        <tbody>${rows}</tbody>
      </table>`;
  } catch(e) {
    container.innerHTML = '<div style="padding:24px;color:red">読み込みに失敗しました</div>';
  }
}

function escHtml(str) {
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Create payment link
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('create-link-form');
  if (!form) return;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('[type=submit]');
    btn.disabled = true;
    btn.textContent = '作成中...';
    try {
      const res  = await fetch('index.php?page=payment-links/create', { method:'POST', body: new FormData(form) });
      const data = await res.json();
      if (data.success) {
        document.getElementById('create-link-modal').hidden = true;
        form.reset();
        showToast('決済リンクを作成しました', 'success');
        loadPaymentLinks();
      } else {
        showToast(data.error || '作成に失敗しました', 'error');
      }
    } catch(err) {
      showToast('作成に失敗しました', 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = '作成';
    }
  });
});

async function toggleLink(id, btn) {
  const orig = btn.textContent;
  btn.disabled = true;
  const body = new URLSearchParams({ id });
  try {
    const res  = await fetch('index.php?page=payment-links/toggle', { method:'POST', body });
    const data = await res.json();
    if (data.success) { showToast('ステータスを変更しました', 'success'); loadPaymentLinks(); }
    else showToast('変更に失敗しました', 'error');
  } catch(e) {
    showToast('変更に失敗しました', 'error');
  } finally {
    btn.disabled = false; btn.textContent = orig;
  }
}

async function deleteLink(id) {
  if (!confirm('この決済リンクを削除しますか？')) return;
  const body = new URLSearchParams({ id });
  try {
    const res  = await fetch('index.php?page=payment-links/delete', { method:'POST', body });
    const data = await res.json();
    if (data.success) { showToast('削除しました', 'success'); loadPaymentLinks(); }
    else showToast('削除に失敗しました', 'error');
  } catch(e) {
    showToast('削除に失敗しました', 'error');
  }
}

async function openEmailModal(linkId) {
  const modal = document.getElementById('email-modal');
  const body  = document.getElementById('email-modal-body');
  modal.hidden = false;
  body.innerHTML = '読み込み中...';
  try {
    const res = await fetch(`index.php?page=payment-links/email-form&id=${linkId}`);
    body.innerHTML = await res.text();
    // Wire up form submit
    const form = body.querySelector('#sendEmailForm');
    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = form.querySelector('[type=submit]');
        btn.disabled = true; btn.textContent = '送信中...';
        try {
          const res2 = await fetch('index.php?page=payment-links/send-email', { method:'POST', body: new FormData(form) });
          const data = await res2.json();
          if (data.success) {
            modal.hidden = true;
            showToast('メールを送信しました', 'success');
          } else {
            showToast(data.message || '送信に失敗しました', 'error');
          }
        } finally {
          btn.disabled = false; btn.textContent = '送信';
        }
      });
    }
  } catch(e) {
    body.innerHTML = '<div style="color:red">読み込みに失敗しました</div>';
  }
}

function showLinkDetail(link) {
  const modal = document.getElementById('link-detail-modal');
  const body  = document.getElementById('link-detail-body');
  document.getElementById('link-detail-title').textContent = link.title;

  body.innerHTML = `
    <div style="margin-bottom:16px">
      <label style="font-size:12px;color:var(--text-muted);font-weight:600;text-transform:uppercase">公開URL</label>
      <div style="display:flex;align-items:center;gap:8px;margin-top:4px">
        <input type="text" readonly value="${escHtml(link.public_url)}"
          style="flex:1;border:1px solid var(--border);border-radius:6px;padding:8px 10px;font-size:13px;font-family:monospace;background:var(--surface)">
        <button class="btn btn-outline btn-sm" onclick="navigator.clipboard.writeText('${escHtml(link.public_url)}');showToast('コピーしました','success')">コピー</button>
        <a href="${escHtml(link.public_url)}" target="_blank" class="btn btn-outline btn-sm">開く</a>
      </div>
    </div>
    <div style="margin-bottom:16px;text-align:center">
      <div id="linkQrCode"></div>
    </div>
    <div>
      <label style="font-size:12px;color:var(--text-muted);font-weight:600;text-transform:uppercase">埋め込みHTMLタグ</label>
      <div style="display:flex;align-items:center;gap:8px;margin-top:4px">
        <textarea readonly rows="3"
          style="flex:1;border:1px solid var(--border);border-radius:6px;padding:8px 10px;font-size:12px;font-family:monospace;background:var(--surface);resize:vertical"
        >${escHtml(link.embed_snippet)}</textarea>
        <button class="btn btn-outline btn-sm" onclick="navigator.clipboard.writeText(${JSON.stringify(link.embed_snippet)});showToast('コピーしました','success')">コピー</button>
      </div>
    </div>`;

  modal.hidden = false;

  // Generate QR code if library available
  setTimeout(() => {
    const qrEl = document.getElementById('linkQrCode');
    if (qrEl && typeof QRCode !== 'undefined') {
      new QRCode(qrEl, { text: link.public_url, width:180, height:180 });
    } else if (qrEl) {
      qrEl.innerHTML = `<a href="${escHtml(link.public_url)}" target="_blank" style="font-size:12px">${escHtml(link.public_url)}</a>`;
    }
  }, 50);
}

// ── Change request panel for this merchant ─────────────────
let _crLoaded = false;
let _crModalMode = '';
let _crModalId   = 0;

const _crFieldLabels = {
  name:'加盟店名', email:'メールアドレス', phone:'電話番号',
  address:'住所', postal_code:'郵便番号', business_type:'業種',
  representative_name:'代表者名', bank_name:'銀行名',
  bank_branch:'支店名', bank_account_type:'口座種別',
  bank_account_number:'口座番号', bank_account_holder:'口座名義',
};
const _crStatusMap = {
  pending:  { label:'未処理', cls:'badge-warning' },
  approved: { label:'承認済', cls:'badge-success' },
  rejected: { label:'却下',   cls:'badge-danger'  },
};

async function loadChangeRequests(force) {
  if (_crLoaded && !force) return;
  _crLoaded = true;
  const panel = document.getElementById('cr-panel');
  panel.innerHTML = '<div style="text-align:center;padding:40px;color:#adb5bd;">読み込み中...</div>';

  try {
    const res  = await fetch('index.php?page=change-requests-by-merchant&merchant_id=<?= (int)$merchant['id'] ?>');
    const data = await res.json();
    if (!data.ok) { panel.innerHTML = `<div class="empty-state">エラー: ${escHtml(data.error)}</div>`; return; }

    const rows = data.requests;
    if (!rows.length) {
      panel.innerHTML = `
        <div class="card">
          <div class="empty-state" style="padding:60px 24px;text-align:center;color:#adb5bd;">
            <div style="font-size:36px;margin-bottom:10px;">📋</div>
            <div>変更申請がありません</div>
          </div>
        </div>`;
      return;
    }

    const tbody = rows.map(r => {
      const st  = _crStatusMap[r.status] || { label: r.status, cls:'badge-warning' };
      const fl  = _crFieldLabels[r.field_name] || r.field_name;
      const reqAt = r.requested_at ? r.requested_at.slice(0,16).replace('T',' ') : '—';
      const revAt = r.reviewed_at  ? r.reviewed_at.slice(0,16).replace('T',' ')  : '';
      const actionBtns = r.status === 'pending'
        ? `<button class="action-btn btn-approve"
               onclick="openCrModal(${r.id},'approve','${escHtml(fl)}','${escHtml(r.old_value||'')}','${escHtml(r.new_value||'')}')">✅ 承認</button>
           <button class="action-btn btn-reject" style="margin-left:4px"
               onclick="openCrModal(${r.id},'reject','${escHtml(fl)}','${escHtml(r.old_value||'')}','${escHtml(r.new_value||'')}')">❌ 却下</button>`
        : `<span style="font-size:12px;color:#adb5bd;">処理済み</span>`;
      return `
        <tr id="cr-row-${r.id}">
          <td style="color:#adb5bd;font-size:12px;">${r.id}</td>
          <td><span style="background:#e9ecef;padding:3px 8px;border-radius:6px;font-size:12px;">${escHtml(fl)}</span></td>
          <td style="max-width:220px;">
            ${r.old_value ? `<div style="color:#adb5bd;font-size:12px;text-decoration:line-through;">${escHtml(r.old_value)}</div>` : ''}
            <div style="font-weight:600;">${escHtml(r.new_value||'')}</div>
          </td>
          <td style="white-space:nowrap;font-size:12px;">${escHtml(reqAt)}</td>
          <td id="cr-st-${r.id}">
            <span class="${st.cls}">${st.label}</span>
            ${r.review_note ? `<div style="font-size:11px;color:#6c757d;margin-top:3px;" title="${escHtml(r.review_note)}">💬 ${escHtml(r.review_note.substring(0,20))}</div>` : ''}
          </td>
          <td style="font-size:12px;color:#6c757d;">
            ${r.reviewer_name ? `${escHtml(r.reviewer_name)}<br><span style="font-size:11px;">${escHtml(revAt)}</span>` : '—'}
          </td>
          <td id="cr-act-${r.id}" style="text-align:center;white-space:nowrap;">${actionBtns}</td>
        </tr>`;
    }).join('');

    panel.innerHTML = `
      <style>
        .action-btn{padding:4px 12px;border-radius:6px;border:none;font-size:12px;cursor:pointer;font-weight:500}
        .btn-approve{background:#d4edda;color:#155724}.btn-approve:hover{background:#b5dfc4}
        .btn-reject{background:#f8d7da;color:#842029}.btn-reject:hover{background:#f1c0c5}
        .badge-warning{background:#fff3cd;color:#856404;padding:3px 10px;border-radius:20px;font-size:11px}
        .badge-success{background:#d4edda;color:#155724;padding:3px 10px;border-radius:20px;font-size:11px}
        .badge-danger{background:#f8d7da;color:#842029;padding:3px 10px;border-radius:20px;font-size:11px}
      </style>
      <div class="card" style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
          <thead>
            <tr style="border-bottom:2px solid #dee2e6;background:#f8f9fa;">
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">#</th>
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">変更項目</th>
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">変更内容</th>
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">申請日時</th>
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">ステータス</th>
              <th style="padding:10px 14px;text-align:left;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">レビュー者</th>
              <th style="padding:10px 14px;text-align:center;font-size:11px;font-weight:600;color:#6c757d;text-transform:uppercase;">操作</th>
            </tr>
          </thead>
          <tbody>${tbody}</tbody>
        </table>
      </div>`;
  } catch(e) {
    panel.innerHTML = '<div style="color:red;padding:20px;">読み込みエラー</div>';
  }
}

// Modal for inline approve/reject
function openCrModal(id, mode, field, oldVal, newVal) {
  _crModalId   = id;
  _crModalMode = mode;
  document.getElementById('crMdField').textContent  = field;
  document.getElementById('crMdOldVal').textContent = oldVal || '（未設定）';
  document.getElementById('crMdNewVal').textContent = newVal;
  document.getElementById('crMdOldVal').style.display = oldVal ? '' : 'none';
  document.getElementById('crMdArrow').style.display  = oldVal ? '' : 'none';
  document.getElementById('crMdNote').value = '';
  if (mode === 'approve') {
    document.getElementById('crMdTitle').textContent   = '✅ 申請を承認しますか？';
    document.getElementById('crMdNoteLabel').textContent = 'コメント（任意）';
    document.getElementById('crMdNote').placeholder   = '加盟店に伝えるメモ（任意）';
    const btn = document.getElementById('crMdSubmit');
    btn.textContent = '承認する'; btn.style.background = '#27ae60'; btn.style.color = '#fff'; btn.style.border = 'none';
  } else {
    document.getElementById('crMdTitle').textContent   = '❌ 申請を却下しますか？';
    document.getElementById('crMdNoteLabel').textContent = '却下理由（必須）';
    document.getElementById('crMdNote').placeholder   = '却下の理由を加盟店に伝えてください（必須）';
    const btn = document.getElementById('crMdSubmit');
    btn.textContent = '却下する'; btn.style.background = '#e74c3c'; btn.style.color = '#fff'; btn.style.border = 'none';
  }
  document.getElementById('crMdOverlay').classList.add('open');
}
function closeCrModal(e) {
  if (!e || e.target.id === 'crMdOverlay') {
    document.getElementById('crMdOverlay').classList.remove('open');
  }
}
async function submitCrModal() {
  const note = document.getElementById('crMdNote').value.trim();
  if (_crModalMode === 'reject' && !note) { showToast('却下理由を入力してください', 'error'); return; }
  const page = _crModalMode === 'approve' ? 'change-request-approve' : 'change-request-reject';
  const d = await postJson('index.php?page=' + page, { id: _crModalId, note });
  if (d.ok) {
    showToast(d.message, 'success');
    document.getElementById('crMdOverlay').classList.remove('open');
    // Update row in place
    const cls   = _crModalMode === 'approve' ? 'badge-success' : 'badge-danger';
    const label = _crModalMode === 'approve' ? '承認済' : '却下';
    const stCell  = document.getElementById('cr-st-' + _crModalId);
    const actCell = document.getElementById('cr-act-' + _crModalId);
    if (stCell)  stCell.innerHTML  = `<span class="${cls}">${label}</span>${note ? `<div style="font-size:11px;color:#6c757d;margin-top:3px;">💬 ${escHtml(note.substring(0,20))}</div>` : ''}`;
    if (actCell) actCell.innerHTML = '<span style="font-size:12px;color:#adb5bd;">処理済み</span>';
  } else {
    showToast(d.error || 'エラーが発生しました', 'error');
  }
}
</script>

<!-- Change request modal (inline in this page) -->
<div class="cr-modal-overlay" id="crMdOverlay" onclick="closeCrModal(event)"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:16px;padding:28px 32px;width:460px;max-width:95vw;box-shadow:0 20px 60px rgba(0,0,0,.2);">
    <h3 id="crMdTitle" style="margin:0 0 16px;font-size:16px;"></h3>
    <div style="display:flex;gap:8px;margin-bottom:10px;font-size:13px;">
      <span style="color:#6c757d;width:90px;flex-shrink:0;">変更項目</span>
      <span id="crMdField" style="font-weight:600;"></span>
    </div>
    <div style="display:flex;gap:8px;margin-bottom:14px;font-size:13px;align-items:center;">
      <span style="color:#6c757d;width:90px;flex-shrink:0;">変更内容</span>
      <span id="crMdOldVal" style="color:#6c757d;font-size:12px;text-decoration:line-through;"></span>
      <span id="crMdArrow" style="color:#adb5bd;margin:0 4px;">→</span>
      <span id="crMdNewVal" style="font-weight:600;"></span>
    </div>
    <div style="margin-top:12px;">
      <label id="crMdNoteLabel" style="font-size:13px;font-weight:500;display:block;margin-bottom:6px;"></label>
      <textarea id="crMdNote" style="width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #dee2e6;border-radius:8px;font-size:13px;resize:vertical;min-height:70px;font-family:inherit;"></textarea>
    </div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
      <button onclick="closeCrModal()" class="btn btn-outline" style="font-size:13px;">キャンセル</button>
      <button id="crMdSubmit" onclick="submitCrModal()" class="btn" style="font-size:13px;">確定</button>
    </div>
  </div>
</div>
<style>
  #crMdOverlay.open { display:flex !important; }
</style>
