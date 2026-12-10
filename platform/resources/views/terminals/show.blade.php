@php
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" :title="'端末詳細：'.$t->device_no" :crumbs="[['端末管理', $portal->route('terminals.index')]]">
  <div class="row" style="margin-bottom:14px;align-items:center">{!! $t->statusBadge() !!}
    <span class="hint">@if ($admin){{ $t->serial }} ／ @endifアプリ {{ $t->app_version ?? '—' }} ／ 最終通信 {{ $t->last_heartbeat_at?->diffForHumans() ?? '—' }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canEdit && $t->status === 'active')
      <form method="post" action="{{ $portal->route('terminals.stop', $t) }}" data-confirm="{{ $t->device_no }} を停止する" data-danger @if ($admin) data-reason @endif>@csrf
        <button class="btn o" type="submit">{{ $admin ? '遠隔停止' : 'この端末を停止' }}</button></form>
    @endif
  </div>
  <div class="sec">
    <div class="card"><h3>端末情報</h3>
      <dl class="kv">
        <dt>端末番号</dt><dd>{{ $t->device_no }}</dd>
        @if ($admin)<dt>シリアル</dt><dd><code>{{ $t->serial }}</code></dd><dt>設置加盟店</dt><dd>{{ $t->merchant?->code }} {{ $t->merchant?->store_name ?? '—' }}</dd>@endif
        <dt>アクティベート日</dt><dd>{{ $t->activated_at?->format('Y-m-d H:i') ?? '—' }}</dd>
        <dt>最終通信</dt><dd>{{ $t->last_heartbeat_at?->format('Y-m-d H:i') ?? '—' }}</dd>
        @if ($t->status === 'stopped' && $t->stop_reason)<dt>停止理由</dt><dd>{{ $t->stop_reason }}</dd>@endif
        @if ($admin)<dt>設置場所</dt><dd>{{ $t->location ?: '（未設定）' }}</dd>@endif
        @if (! $admin && ! $canEdit)<dt>設置場所</dt><dd>{{ $t->location ?: '（未設定）' }}</dd><dt>レシートの店舗名</dt><dd>{{ $t->receipt_name ?: $t->merchant?->store_name }}</dd>@endif
      </dl>
      @if (! $admin && $canEdit)
        <form class="form" method="post" action="{{ route('merchant.terminals.update', $t) }}" style="margin-top:12px">@csrf @method('PUT')
          <x-field name="location" label="設置場所" :value="$t->location" placeholder="例：レジ1" maxlength="64" />
          <x-field name="receipt_name" label="レシートに印字する店舗名" :value="$t->receipt_name" :placeholder="$t->merchant?->store_name" maxlength="64"
            hint="空欄のときは加盟店の店舗名を印字します。お客様側画面の店舗名も同じです。次の通信（5分以内）で端末に反映されます。" />
          <button class="btn p" type="submit">保存</button>
        </form>
      @endif
      @if ($t->status === 'stopped')<p class="hint">停止中の端末は決済できません。再び使うときは、加盟店がアクティベートキーを発行して端末で入力します。</p>@endif
    </div>
    <div>
      <div class="card"><h3>この端末の今月の受取（完了分）</h3>
        @forelse ($month as $cur => $ps)
          <p style="margin:4px 0">{!! PV::coinIcon($cur) !!}{{ PV::amount($ps->reduce(fn ($s, $p) => \Brick\Math\BigDecimal::of($s)->plus($p->received_amount), '0'), $cur) }} {{ $cur }} <span class="hint">（{{ $ps->count() }}件・{{ PV::yen($ps->sum('total_jpy')) }}）</span></p>
        @empty
          <p class="hint" style="margin:0">今月の完了した決済はありません。</p>
        @endforelse
      </div>
      @if ($admin && isset($history))
        <div class="card" style="margin-top:16px"><h3>履歴</h3><ul class="tl">
          @forelse ($history as $h)<li><time>{{ $h->created_at->format('Y-m-d H:i') }}</time>{{ ['terminal.activated' => 'アクティベート', 'terminal.stopped' => '停止'][$h->action] ?? $h->action }}@if ($h->reason)（{{ $h->reason }}）@endif</li>@empty<li class="todo">まだ履歴はありません</li>@endforelse
        </ul></div>
      @endif
    </div>
  </div>
  <h2>最近の取引</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>決済ID</th><th class="n">請求額</th><th>受取数量</th><th>状態</th></tr></thead><tbody>
    @forelse ($recent as $p)
      <tr><td>{{ $p->created_at->format('m-d H:i') }}</td><td><a href="{{ $portal->route('payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td><td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else—@endif</td><td>{!! PV::badge($p->status) !!}</td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:16px">まだ取引はありません。</td></tr>
    @endforelse
  </tbody></table></div>
</x-app>
