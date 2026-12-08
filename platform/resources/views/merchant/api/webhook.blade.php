@php
    use App\Models\WebhookDelivery;
    $portal = \App\Support\Portal::Merchant;
    [$bc, $bl] = $endpoint->badge();
@endphp
<x-app :portal="$portal" title="Webhook 送信先" :crumbs="[['API・開発者', route('merchant.api')]]">
  @if ($secret)
    <div class="alert ok" role="status"><b>Webhook の署名鍵です。この画面でしか全体を表示できません。</b>受け取る側のサーバーに保存し、届いた通知の署名を必ず検証してください。
      <div class="row" style="margin-top:8px;flex-wrap:wrap"><code style="word-break:break-all;font-size:14px">{{ $secret['secret'] }}</code> <button type="button" class="btn s" data-copy="{{ $secret['secret'] }}">コピー</button></div>
      @if ($secret['rotated'])<p class="hint" style="margin:8px 0 0">以前の署名鍵でも、24時間は署名を付けて送ります（<code>v1=</code> が2つ付きます）。その間に受け取る側を新しい署名鍵へ切り替えてください。</p>@endif
    </div>
  @endif
  @if ($endpoint->disabled_reason === 'failing')
    <div class="alert err" role="alert">失敗が5日間続いたため、この送信先への通知を停止しています。受け取る側を確認し、「有効にする」で再開してください。停止中の通知は、下の送信ログから再送できます。</div>
  @elseif ($endpoint->failing_since)
    <div class="alert w" role="alert">{{ $endpoint->failing_since->format('m-d H:i') }} から送信に失敗しています。{{ $endpoint->failing_since->copy()->addDays(\App\Services\Webhooks\Deliverer::DISABLE_AFTER_DAYS)->format('m-d H:i') }} まで失敗が続くと、自動で停止します。</div>
  @endif

  <div class="sec">
    <div class="card"><h3>送信先</h3>
      <dl class="kv" style="grid-template-columns:110px minmax(0,1fr)">
        <dt>URL</dt><dd style="word-break:break-all">{{ $endpoint->url }}</dd>
        <dt>モード</dt><dd>@if ($endpoint->livemode)本番@else<span class="b w">テスト</span>@endif</dd>
        <dt>状態</dt><dd><span class="b {{ $bc }}">{{ $bl }}</span></dd>
        <dt>イベント</dt><dd>@if ($endpoint->enabled_events === null)すべて@else @foreach ($endpoint->enabled_events as $t)<code>{{ $t }}</code>@if (! $loop->last)、@endif @endforeach @endif</dd>
        <dt>ID</dt><dd><code>{{ $endpoint->public_id }}</code></dd>
        @if ($endpoint->old_secret_expires_at?->isFuture())<dt>旧署名鍵</dt><dd>{{ $endpoint->old_secret_expires_at->format('m-d H:i') }} まで併用</dd>@endif
      </dl>
      @if ($isOwner)
        <div class="row" style="flex-wrap:wrap;gap:6px;margin-top:12px">
          <form method="post" action="{{ route('merchant.webhooks.ping', $endpoint) }}">@csrf<button class="btn p" type="submit">テスト送信</button></form>
          <form method="post" action="{{ route('merchant.webhooks.toggle', $endpoint) }}">@csrf<button class="btn" type="submit">{{ $endpoint->disabled_at ? '有効にする' : '無効にする' }}</button></form>
          <form method="post" action="{{ route('merchant.webhooks.rotate', $endpoint) }}" data-confirm="署名鍵を再発行しますか？今の署名鍵は24時間後に使われなくなります。">@csrf<button class="btn" type="submit">署名鍵を再発行</button></form>
          <form method="post" action="{{ route('merchant.webhooks.destroy', $endpoint) }}" data-confirm="この送信先を削除しますか？送信ログも消えます。" data-danger>@csrf @method('DELETE')<button class="btn o" type="submit">削除</button></form>
        </div>
        <p class="hint" style="margin-bottom:0">「テスト送信」は <code>type: "ping"</code> のイベントを1回だけ送ります（再送はしません）。</p>
      @endif
    </div>
    @if ($isOwner)
      <div class="card"><h3>変更</h3>
        <form class="form" method="post" action="{{ route('merchant.webhooks.update', $endpoint) }}">@csrf @method('PUT')
          @include('merchant.api._webhook_fields', ['endpoint' => $endpoint])
          <button class="btn p" type="submit">保存</button>
        </form>
      </div>
    @endif
  </div>

  <h2>送信ログ（最新50件）</h2>
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>イベント</th><th>結果</th><th>応答</th><th>回数</th><th>次の再送</th><th class="n"></th></tr></thead>
    <tbody>
    @forelse ($deliveries as $d)
      @php [$dc, $dl] = $d->badge(); @endphp
      <tr><td>{{ $d->created_at->format('m-d H:i:s') }}</td>
        <td><code>{{ $d->event->type }}</code><br><span class="hint">{{ $d->event->public_id }}</span>
          <details><summary class="hint" style="cursor:pointer">送信内容</summary><pre style="white-space:pre-wrap;word-break:break-all;max-width:520px;font-size:11px">{{ json_encode($d->event->body(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details></td>
        <td><span class="b {{ $dc }}">{{ $dl }}</span></td>
        <td>@if ($d->response_status){{ $d->response_status }}@endif @if ($d->error && $d->error !== 'http_status')<span class="hint">{{ WebhookDelivery::ERRORS[$d->error] ?? $d->error }}</span>@endif @if ($d->duration_ms !== null)<span class="hint">{{ $d->duration_ms }}ms</span>@endif</td>
        <td>{{ $d->attempts }}</td>
        <td>{{ $d->status === 'pending' && $d->next_attempt_at ? $d->next_attempt_at->format('m-d H:i') : '—' }}</td>
        <td class="act">@if ($isOwner)<form method="post" action="{{ route('merchant.webhooks.redeliver', [$endpoint, $d]) }}">@csrf<button class="btn s" type="submit">再送</button></form>@endif</td></tr>
    @empty
      <tr><td colspan="7" class="hint" style="text-align:center;padding:20px">まだ送信はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
</x-app>
