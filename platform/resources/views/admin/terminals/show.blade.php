@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $ACT = ['terminal.registered' => '運営の在庫に登録', 'terminal.updated' => '情報を変更', 'terminal.activated' => 'アクティベート', 'terminal.stopped' => '停止', 'terminal.retired' => '廃棄'];
    $who = fn ($l) => match ($l->actor_type) { 'admin' => $admins[$l->actor_id] ?? '運営', 'merchant' => '加盟店', 'agent' => '代理店', default => 'システム' };
@endphp
<x-app :portal="$portal" :title="'端末詳細：'.$t->device_no" :crumbs="[['端末管理', route('admin.terminals.index')]]">
  @if ($errors->has('reason'))<div class="alert err">{{ $errors->first('reason') }}</div>@endif
  <div class="row" style="margin-bottom:14px;align-items:center;flex-wrap:wrap">{!! $t->statusBadge() !!}
    <span class="hint">{{ $t->serial }} ／ アプリ {{ $t->app_version ?? '—' }} ／ 最終通信 {{ $t->last_heartbeat_at?->diffForHumans() ?? '—' }}</span>
    <span class="sp" style="flex:1"></span>
    @if ($canEdit && $t->status === 'active')
      <form method="post" action="{{ route('admin.terminals.stop', $t) }}" data-confirm="端末 {{ $t->device_no }} を停止する" data-danger data-reason>@csrf<button class="btn o" type="submit">遠隔停止</button></form>
    @endif
    @if ($canEdit && $t->status !== 'retired')
      <form method="post" action="{{ route('admin.terminals.retire', $t) }}" data-confirm="端末 {{ $t->device_no }} を廃棄にする（元に戻せません。この端末はアクティベートできなくなります）" data-danger data-reason>@csrf<button class="btn o" type="submit">廃棄にする</button></form>
    @endif
  </div>
  @if ($t->status === 'stopped' && $t->stop_reason)<div class="alert r">停止中：{{ $t->stop_reason }}</div>@endif
  @if ($t->status === 'retired')<div class="alert">廃棄済み@if ($t->stop_reason)：{{ $t->stop_reason }}@endif</div>@endif
  <div class="sec">
    <div class="card"><h3>端末情報</h3><dl class="kv">
      <dt>端末番号</dt><dd>{{ $t->device_no }}</dd><dt>シリアル</dt><dd>{{ $t->serial }}</dd>
      <dt>所有</dt><dd>@if ($t->owner)<a href="{{ route('admin.agents.show', $t->owner) }}">{{ $t->owner->code }} {{ $t->owner->company }}</a>@else運営@endif</dd>
      <dt>設置加盟店</dt><dd>@if ($t->merchant)<a href="{{ route('admin.merchants.show', $t->merchant) }}">{{ $t->merchant->code }} {{ $t->merchant->store_name }}</a>@else—@endif</dd>
      <dt>設置場所</dt><dd>{{ $t->location ?: '—' }}</dd>
      <dt>レシートの店舗名</dt><dd>{{ $t->receipt_name ?: ($t->merchant?->store_name ? $t->merchant->store_name.'（加盟店の店舗名）' : '—') }}</dd>
      <dt>受注</dt><dd>@if ($t->order)<a href="{{ route('admin.terminal-orders.show', $t->order) }}">{{ $t->order->number }}</a>@else—@endif</dd>
      <dt>出荷指示</dt><dd>@if ($t->shipment)<a href="{{ route('admin.shipping.show', $t->shipment) }}">{{ $t->shipment->number }}</a>（{{ $t->shipment->shipped_on?->format('Y-m-d') }} 発送）@else—@endif</dd>
      <dt>アクティベート日</dt><dd>{{ $t->activated_at?->format('Y-m-d H:i') ?? '—' }}</dd>
    </dl></div>
    <div>
      @if ($canEdit)
        <form class="card form" method="post" action="{{ route('admin.terminals.update', $t) }}">@csrf @method('put')<h3>編集</h3>
          <x-field name="serial" label="シリアル" :value="$t->serial" required maxlength="64"
            hint="本体のシリアルと違う登録を直すときだけ変えます（例：SDKが使えずに「ANDROID-…」で登録された端末）。端末の接続はそのまま続きます。" />
          <div class="f"><label for="f-owner">所有代理店</label><select id="f-owner" name="owner_agent_id"><option value="">運営</option>
            @foreach ($agents as $a)<option value="{{ $a->id }}" @selected((string) old('owner_agent_id', $t->owner_agent_id) === (string) $a->id)>{{ $a->code }} {{ $a->company }}</option>@endforeach</select>
            <div class="hint">所有代理店を変えると、今後の報酬の対象代理店も変わります。</div></div>
          <x-field name="location" label="設置場所" :value="$t->location" maxlength="64" />
          <x-field name="receipt_name" label="レシートに印字する店舗名" :value="$t->receipt_name" :placeholder="$t->merchant?->store_name" maxlength="64" hint="空欄のときは加盟店の店舗名を印字します。" />
          <x-field name="memo" label="メモ（運営用）" :value="$t->memo" />
          <div class="row"><button class="btn p" type="submit">保存</button></div></form>
      @endif
      <div class="card"><h3>今月の受取（完了分）</h3>
        @forelse ($month as $cur => $ps)
          <p style="margin:4px 0">{!! PV::coinIcon($cur) !!}{{ PV::amount($ps->reduce(fn ($s, $p) => \Brick\Math\BigDecimal::of($s)->plus($p->received_amount), '0'), $cur) }} {{ $cur }} <span class="hint">（{{ $ps->count() }}件・{{ PV::yen($ps->sum('total_jpy')) }}）</span></p>
        @empty<p class="hint" style="margin:0">今月の完了した決済はありません。</p>@endforelse</div>
    </div>
  </div>
  <h2>最近の取引</h2>
  <div class="tw"><table><thead><tr><th>日時</th><th>決済ID</th><th class="n">請求額</th><th>受取数量</th><th>状態</th></tr></thead><tbody>
    @forelse ($recent as $p)
      <tr><td>{{ $p->created_at->format('m-d H:i') }}</td><td><a href="{{ route('admin.payments.show', $p) }}"><code>{{ $p->public_id }}</code></a></td><td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else—@endif</td><td>{!! PV::badge($p->status) !!}</td></tr>
    @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:16px">まだ取引はありません。</td></tr>@endforelse
  </tbody></table></div>
  <div class="card"><h3>履歴</h3><ul class="tl">
    @forelse ($logs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>{{ $who($l) }}：{{ $ACT[$l->action] ?? $l->action }}@if ($l->reason) <span class="hint">（{{ $l->reason }}）</span>@endif</li>
    @empty<li class="todo">履歴はありません。</li>@endforelse</ul></div>
</x-app>
