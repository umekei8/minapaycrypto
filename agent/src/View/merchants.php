<!-- Filter bar -->
<form method="get" action="/agent/index.php" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-bottom:20px;">
  <input type="hidden" name="page" value="merchants">
  <div>
    <label class="form-label">キーワード</label>
    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-input" placeholder="加盟店名・コード・メール" style="width:200px;">
  </div>
  <div>
    <label class="form-label">ステータス</label>
    <select name="status" class="form-input" style="width:130px;">
      <option value="">すべて</option>
      <option value="active"   <?= $status === 'active'   ? 'selected' : '' ?>>有効</option>
      <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>無効</option>
    </select>
  </div>
  <button type="submit" class="btn btn-primary">検索</button>
  <a href="/agent/index.php?page=merchants" class="btn btn-secondary">リセット</a>
</form>

<!-- Summary -->
<div style="margin-bottom:12px;font-size:14px;color:#6c757d;">
  全 <strong><?= number_format($total) ?></strong> 件
</div>

<!-- Table -->
<div class="card">
  <div class="card-body" style="padding:0;">
    <?php if (empty($merchants)): ?>
    <p style="padding:30px;text-align:center;color:#6c757d;">加盟店が見つかりません。</p>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr>
          <th>加盟店コード</th>
          <th>加盟店名</th>
          <th>メール</th>
          <th>手数料</th>
          <th>稼働端末</th>
          <th>今月の件数</th>
          <th>ステータス</th>
          <th>登録日</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($merchants as $m): ?>
        <?php
        $badgeClass  = $m['status'] === 'active' ? 'badge-success' : 'badge-secondary';
        $statusLabel = $m['status'] === 'active' ? '有効' : '無効';
        ?>
        <tr>
          <td><code><?= htmlspecialchars($m['code']) ?></code></td>
          <td>
            <div><?= htmlspecialchars($m['store_name'] ?: $m['name']) ?></div>
            <?php if ($m['store_name'] && $m['store_name'] !== $m['name']): ?>
            <div style="font-size:12px;color:#6c757d;"><?= htmlspecialchars($m['name']) ?></div>
            <?php endif; ?>
          </td>
          <td><?= htmlspecialchars($m['email']) ?></td>
          <td><?= number_format((float)$m['fee_percent'], 1) ?>%</td>
          <td><?= number_format((int)$m['device_count']) ?></td>
          <td><?= number_format((int)$m['payment_count']) ?></td>
          <td><span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
          <td><?= date('Y/m/d', strtotime($m['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px;">
  <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <?php $qs = http_build_query(['page' => 'merchants', 'p' => $i, 'q' => $search, 'status' => $status]); ?>
    <a href="/agent/index.php?<?= $qs ?>" class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
  <?php endfor; ?>
</div>
<?php endif; ?>
