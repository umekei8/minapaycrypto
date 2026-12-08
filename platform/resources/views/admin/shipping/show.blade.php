@php
    $portal = \App\Support\Portal::Admin;
    $ACT = ['shipment.requested' => '出荷指示を作成', 'shipment.notified' => '代理店に再通知', 'shipment.shipped' => '出荷登録', 'shipment.canceled' => '取消'];
@endphp
<x-app :portal="$portal" :title="'出荷指示：'.$s->number" :crumbs="[['出荷指示', route('admin.shipping.index')]]">
  @if ($errors->has('reason'))<div class="alert err">{{ $errors->first('reason') }}</div>@endif
  <div class="row" style="margin-bottom:12px;align-items:center;flex-wrap:wrap">{!! $s->badge() !!}
    <span class="hint">出荷元：{{ $s->agent ? $s->agent->code.' '.$s->agent->company : '運営（直販）' }}@if ($s->agent) ／ 代理店への通知 {{ $s->notified_at?->format('Y-m-d H:i') ?? '未送信' }}@endif</span>
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.merchants.show', $s->merchant) }}">加盟店を開く</a>
    @if ($s->agent)<a class="btn" href="{{ route('admin.agents.show', $s->agent) }}">代理店を開く</a>@endif
    @if ($canEdit && $s->status === 'requested')
      @if ($s->agent)<form method="post" action="{{ route('admin.shipping.resend', $s) }}" data-confirm="{{ $s->agent->company }} に出荷指示のメールを再送する">@csrf<button class="btn" type="submit">代理店に再通知</button></form>@endif
      <form method="post" action="{{ route('admin.shipping.cancel', $s) }}" data-confirm="出荷指示 {{ $s->number }} を取り消す" data-danger data-reason>@csrf<button class="btn o" type="submit">取消</button></form>
    @endif
  </div>
  <div class="sec">
    @include('terminal-shipments._info')
    @if ($canEdit && $s->status === 'requested')
      <div>
        @if ($s->agent)<p class="hint" style="margin-top:0">通常は代理店が代理店管理画面で出荷登録します。代理店から連絡を受けた場合などに、代わりに登録できます。</p>@endif
        @include('terminal-shipments._ship_form', ['action' => route('admin.shipping.ship', $s), 'shortHint' => $s->agent ? '代理店に端末の注文を促してください。' : '「端末管理」で運営の在庫を登録してください。'])
      </div>
    @endif
  </div>
  @if ($logs->isNotEmpty())
    <div class="card"><h3>履歴</h3><ul class="tl">@foreach ($logs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>
      {{ $l->actor_type === 'admin' ? ($admins[$l->actor_id] ?? '運営') : ($l->actor_type === 'agent' ? '代理店' : 'システム') }}：{{ $ACT[$l->action] ?? $l->action }}@if ($l->reason) <span class="hint">（{{ $l->reason }}）</span>@endif</li>@endforeach</ul></div>
  @endif
</x-app>
