@php
    use App\Http\Controllers\Admin\SystemController as S;
    $json = fn ($v) => $v === null ? '' : mb_strimwidth(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 160, '…');
@endphp
<x-app :portal="$portal" title="システム管理">
  <div class="sec">
    <div class="card"><h3>バージョン</h3><dl class="kv">
      <dt>リリース</dt><dd><code>{{ $version['release'] }}</code></dd>
      <dt>Laravel</dt><dd>{{ $version['laravel'] }}</dd>
      <dt>PHP</dt><dd>{{ $version['php'] }}</dd>
      <dt>データベース</dt><dd>{{ $version['db'] }}</dd>
    </dl><p class="hint" style="margin-bottom:0">システムの更新は GitHub からの自動デプロイで行います（リリース名は「日時-コミット」）。</p></div>
    <div class="card"><h3>各種設定へのリンク</h3><ul style="margin:0;padding-left:18px;line-height:1.9">
      <li><a href="{{ route('admin.fee-invoices.issuer') }}">請求書の発行元</a>（会社名・住所・適格請求書の登録番号・振込先口座）</li>
      <li><a href="{{ route('admin.terms.index') }}">規約の管理</a>（加盟店規約・代理店規約・利用規約。改定は新しい版として登録）</li>
      <li><a href="{{ route('admin.masters.index') }}">料率・ランクマスタ</a>（利用料率・税率・端末価格・送料・送料の地域設定・代理店ランク）</li>
      <li><a href="{{ route('admin.mail-logs.index') }}">メール送信履歴</a>（送ったメールとメールサーバーの応答・テスト送信）</li>
      <li><a href="{{ route('admin.mail-templates.index') }}">メールテンプレート</a>（システムが送るメールの件名・本文の文面）</li>
      <li><a href="{{ route('admin.app-releases.index') }}">端末アプリ配信</a>（端末アプリの新しい版を登録すると、端末が自動で更新を案内）</li>
      <li><a href="{{ route('admin.exchange-addresses.index') }}">取引所アドレス一覧</a>（受取ウォレット登録時の警告に使う既知の取引所アドレス）</li>
      <li><a href="{{ route('admin.agent-settlements.source') }}">振込元口座</a>（総合振込データの依頼人情報）</li>
    </ul></div>
    <div class="card form"><h3>メンテナンス表示 @if ($state['enabled'])<span class="b r">オン</span>@else<span class="b">オフ</span>@endif</h3>
      @if ($canMaintain)
        <form method="post" action="{{ route('admin.system.maintenance') }}" data-confirm="メンテナンス表示を切り替えますか？オンにすると、Admin 以外の画面・API・決済ページが止まります。">@csrf @method('PUT')
          <x-select name="enabled" label="メンテナンス表示" :options="['0' => 'オフ', '1' => 'オン（Admin 以外はメンテナンス画面）']" :value="$state['enabled'] ? '1' : '0'" :required="true" />
          <div class="f"><label for="f-message">お知らせ文</label><textarea id="f-message" name="message" maxlength="1000" rows="3" style="height:auto">{{ old('message', $state['message']) }}</textarea>
            <div class="hint">空欄のときは「ただいまメンテナンス中です…」を表示します。</div></div>
          <button class="btn p" type="submit">保存する</button>
        </form>
      @else
        <p class="hint" style="margin:0">切り替えはスーパー管理者だけが行えます。</p>
      @endif
      <p class="hint" style="margin-bottom:0">オンの間も、ブロックチェーンの監視・自動処理（cron）は動き続けます。API と端末には 503（maintenance）を返します。</p>
    </div>
  </div>
  <h2>操作ログ</h2>
  <form class="filters" method="get">
    <select name="actor" aria-label="操作者"><option value="">すべての操作者</option>@foreach (S::ACTORS as $k => $l)<option value="{{ $k }}" @selected(($q['actor'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
    <input name="action" value="{{ $q['action'] ?? '' }}" placeholder="操作（例：merchant.）" aria-label="操作">
    <input type="date" name="from" value="{{ $q['from'] ?? '' }}" aria-label="開始日"><input type="date" name="to" value="{{ $q['to'] ?? '' }}" aria-label="終了日">
    <button class="btn" type="submit">絞り込む</button>
  </form>
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>操作者</th><th>操作</th><th>対象</th><th>内容</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($logs as $l)
      <tr><td>{{ $l->created_at->format('Y-m-d H:i:s') }}</td>
        <td>{{ S::ACTORS[$l->actor_type] ?? $l->actor_type }}@if ($l->actor_id && isset($actors[$l->actor_type]))<br><span class="hint">{{ $actors[$l->actor_type][$l->actor_id] ?? '#'.$l->actor_id }}</span>@endif</td>
        <td><code>{{ $l->action }}</code></td><td>{{ $l->subject_type ? $l->subject_type.' #'.$l->subject_id : '—' }}</td>
        <td style="white-space:normal;max-width:420px"><span class="hint">{{ $json($l->before) }}@if ($l->before && $l->after) → @endif</span>{{ $json($l->after) }}@if ($l->reason)<br>理由：{{ $l->reason }}@endif</td>
        <td><span class="hint">{{ $l->ip }}</span></td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">該当する操作ログはありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($logs->hasPages())<div style="margin-top:12px">{{ $logs->links() }}</div>@endif
</x-app>
