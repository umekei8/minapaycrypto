@php
    use App\Models\TerminalOrder;
    $portal = \App\Support\Portal::Admin;
    $ACT = ['business_card_order.placed' => '代理店が注文', 'business_card_order.paid' => '入金確認', 'business_card_order.producing' => '手配中にする',
        'business_card_order.shipped' => '発送', 'business_card_order.canceled' => 'キャンセル', 'business_card_order.refunded' => '返金済にする', 'business_card_order.unpaid' => '未入金に戻す（照合の取り消し）',
        'business_card_order.reminded' => 'お支払いのお知らせメール'];
@endphp
<x-app :portal="$portal" :title="'名刺の受注：'.$o->number" :crumbs="[['名刺の受注', route('admin.business-card-orders.index')]]">
  @if ($errors->has('reason'))<div class="alert err">{{ $errors->first('reason') }}</div>@endif
  <div class="row" style="margin-bottom:12px;align-items:center;flex-wrap:wrap">{!! $o->badge() !!} {!! $o->refundBadge() !!}
    <span class="hint">{{ $o->created_at->format('Y-m-d H:i') }} 注文 ／ 支払期限 {{ $o->due_on->format('Y-m-d') }}@if ($o->paid_on) ／ {{ $o->paid_on->format('Y-m-d') }} 入金@if ($o->payment_note)（{{ $o->payment_note }}）@endif @endif</span>
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.agents.show', $o->agent) }}">代理店を開く</a>
    @if ($canManage && in_array($o->status, \App\Services\BusinessCards\BusinessCardOrders::CANCELABLE, true))
      <form method="post" action="{{ route('admin.business-card-orders.cancel', $o) }}" data-confirm="名刺の注文 {{ $o->number }} をキャンセルする" data-danger data-reason>@csrf<button class="btn o" type="submit">キャンセル</button></form>
    @endif
  </div>
  @include('business-cards._steps')

  <div class="sec">
    <div class="card"><h3>注文内容</h3>
      <dl class="kv" style="margin-bottom:12px"><dt>代理店</dt><dd><a href="{{ route('admin.agents.show', $o->agent) }}">{{ $o->agent->code }} {{ $o->agent->company }}</a></dd>
        <dt>振込名義の目印</dt><dd><code>{{ $o->transferRef() }}</code></dd></dl>
      @include('business-cards._summary')</div>
    <div class="card"><h3>名刺の内容</h3>@include('business-cards._content', ['card' => $o->card])</div>
  </div>
  <div class="card"><h3>名刺のイメージ</h3>@include('business-cards._card', ['card' => $o->card])
    <p class="hint">イメージは確認用の近似です。印刷データは名刺の内容をもとに制作してください。</p></div>

  @include('admin.terminal-orders._refund', ['action' => route('admin.business-card-orders.refunded', $o)])
  @if ($canPay && $o->status === 'unpaid')
    <form class="card form" method="post" action="{{ route('admin.business-card-orders.paid', $o) }}" style="margin-bottom:16px">@csrf<h3>入金の記録</h3>
      <div class="sec"><x-field name="paid_on" label="入金日" type="date" :value="today()->toDateString()" :required="true" /><x-field name="note" label="メモ（振込名義など）" /></div>
      <div class="row"><button class="btn p" type="submit">入金確認済にする（代理店へメール）</button></div></form>
  @endif
  @if ($canManage && $o->status === 'paid')
    <form method="post" action="{{ route('admin.business-card-orders.produce', $o) }}" data-confirm="名刺の注文 {{ $o->number }} を手配中にする（以後キャンセル不可）" style="margin-bottom:16px">@csrf
      <button class="btn p" type="submit">手配中にする</button> <span class="hint">手配を始めたら押します。手配中にすると、代理店も運営もキャンセルできなくなります（代理店にはメールしません）。</span></form>
  @endif
  @if ($canManage && $o->status === 'producing')
    <form class="card form" method="post" action="{{ route('admin.business-card-orders.ship', $o) }}" style="margin-bottom:16px">@csrf<h3>発送</h3>
      <div class="sec"><x-select name="carrier" label="配送業者" :options="array_combine(TerminalOrder::CARRIERS, TerminalOrder::CARRIERS)" :required="true" /><x-field name="tracking_no" label="追跡番号" /></div>
      <div class="row"><button class="btn p" type="submit">発送済にする（代理店へメール）</button></div></form>
  @endif

  @if ($logs->isNotEmpty())
    <div class="card"><h3>履歴</h3><ul class="tl">@foreach ($logs as $l)<li><time>{{ $l->created_at->format('Y-m-d H:i') }}</time>
      {{ $l->actor_type === 'admin' ? ($admins[$l->actor_id] ?? '運営') : ($l->actor_type === 'system' ? '自動' : '代理店') }}：{{ $ACT[$l->action] ?? $l->action }}@if ($l->reason) <span class="hint">（{{ $l->reason }}）</span>@endif</li>@endforeach</ul></div>
  @endif
</x-app>
