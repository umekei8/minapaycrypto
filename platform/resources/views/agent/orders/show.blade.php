@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" :title="'注文詳細：'.$o->number" :crumbs="[['注文・請求管理', route('agent.orders.index')]]">
  @include('terminal-orders._steps')
  @if ($o->status === 'canceled' && ! $o->refundText())<div class="alert">このご注文はキャンセルされました（{{ $o->canceled_at?->format('Y-m-d') }}）。お支払いは不要です。</div>@endif
  @if ($o->refundText())<div @class(['alert', 'w' => $o->refund_status === 'pending', 'ok' => $o->refund_status === 'refunded'])>このご注文はキャンセルされました。ご入金済みの代金 {{ PV::yen($o->refund_amount_jpy) }}：{{ $o->refundText() }}</div>@endif
  @if ($o->status === 'unpaid')
    <div @class(['alert', 'r' => $o->isOverdue(), 'w' => ! $o->isOverdue()])>お支払い期限は {{ $o->due_on->format('Y-m-d') }} です。お振込名義の前に注文番号「{{ str_replace('-', '', $o->number) }}」を入れてください。</div>
  @endif
  <div class="sec">
    <div class="card"><h3>注文内容</h3><dl class="kv">
      <dt>注文日時</dt><dd>{{ $o->created_at->format('Y-m-d H:i') }}</dd>
      <dt>商品</dt><dd>MinaPay 決済端末 × {{ $o->quantity }}台</dd>
      <dt>金額（税込）</dt><dd>{{ PV::yen($o->total_jpy) }}</dd>
      <dt>状態</dt><dd>{!! $o->badge() !!}</dd>
      @if ($o->paid_on)<dt>入金確認</dt><dd>{{ $o->paid_on->format('Y-m-d') }}</dd>@endif
      @if ($o->refundText())<dt>返金</dt><dd><b>{{ $o->refundText() }}</b>（{{ PV::yen($o->refund_amount_jpy) }}）@if ($o->refund_status === 'pending')<br><span class="hint">ご入金済みの代金は、運営からお振込みで返金します。</span>@endif</dd>@endif
      @if ($o->carrier)<dt>配送</dt><dd>@include('partials.tracking', ['carrier' => $o->carrier, 'number' => $o->tracking_no])（{{ $o->shipped_at?->format('Y-m-d') }} 発送）</dd>@endif
    </dl>
      <div class="row" style="margin-top:12px">
        @if ($o->status === 'unpaid')
          <form method="post" action="{{ route('agent.orders.cancel', $o) }}" data-confirm="注文 {{ $o->number }} をキャンセルする" data-danger>@csrf<button class="btn o" type="submit">注文をキャンセル</button></form>
        @endif
        @if ($o->status === 'shipped')
          <form method="post" action="{{ route('agent.orders.delivered', $o) }}" data-confirm="端末 {{ $o->quantity }}台の到着を確認した">@csrf<button class="btn p" type="submit">到着を確認した</button></form>
        @endif
      </div></div>
    <div class="card"><h3>端末番号</h3>
      @if ($terminals->isEmpty())<p class="hint">{{ $o->status === 'canceled' ? 'キャンセル済みのご注文のため、端末は出荷しません。' : 'ご入金の確認後、出荷する端末の番号をお知らせします。' }}</p>
      @else<ul style="margin:0;padding-left:18px">@foreach ($terminals as $t)<li><code>{{ $t->device_no }}</code> {{ $t->serial }}</li>@endforeach</ul>@endif</div>
  </div>
  @include('terminal-orders._paper')
</x-app>
