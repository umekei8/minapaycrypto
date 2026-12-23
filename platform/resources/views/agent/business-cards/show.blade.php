@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $p = $o->payee;
@endphp
<x-app :portal="$portal" :title="'名刺の注文：'.$o->number" :crumbs="[['名刺の注文履歴', route('agent.business-cards.index')]]">
  @include('business-cards._steps')
  @if ($o->status === 'unpaid')
    <div @class(['alert', 'r' => $o->isOverdue(), 'w' => ! $o->isOverdue()])>お支払い期限は {{ $o->due_on->format('Y-m-d') }} です。お振込名義の前に注文番号「{{ $o->transferRef() }}」を入れてください。</div>
  @endif
  <div class="sec">
    <div class="card"><h3>ご注文内容</h3>
      <dl class="kv" style="margin-bottom:12px"><dt>注文日時</dt><dd>{{ $o->created_at->format('Y-m-d H:i') }}</dd><dt>状態</dt><dd>{!! $o->badge() !!}</dd></dl>
      @include('business-cards._summary')
      @if (in_array($o->status, \App\Services\BusinessCards\BusinessCardOrders::CANCELABLE, true))
        <div class="row" style="margin-top:12px">
          <form method="post" action="{{ route('agent.business-cards.cancel', $o) }}" data-confirm="名刺の注文 {{ $o->number }} をキャンセルする" data-danger>@csrf<button class="btn o" type="submit">注文をキャンセル</button></form>
          <span class="hint">運営が手配を始めると（手配中）キャンセルできなくなります。@if ($o->status === 'paid')ご入金済みの代金は、運営から返金のご連絡をします。@endif</span>
        </div>
      @endif
    </div>
    <div class="card"><h3>お振込先</h3>
      @if ($o->status === 'canceled')<p class="hint">キャンセル済みのご注文です。</p>
      @elseif ($o->paid_on)<p>{{ $o->paid_on->format('Y-m-d') }} にご入金を確認しました（{{ PV::yen($o->total_jpy) }}）。ありがとうございました。</p>
      @else
        <dl class="kv">
          <dt>ご請求金額（税込）</dt><dd><b>{{ PV::yen($o->total_jpy) }}</b></dd>
          <dt>支払期限</dt><dd>{{ $o->due_on->format('Y-m-d') }}</dd>
          <dt>お振込先</dt><dd style="white-space:pre-wrap">{{ $p['bank'] }}</dd>
          <dt>お振込名義</dt><dd>注文番号「{{ $o->transferRef() }}」＋ 代理店名</dd>
          <dt>請求元</dt><dd>{{ $p['company'] }}@if ($p['address'])<br>〒{{ $p['postal'] }} {{ $p['address'] }}@endif @if ($p['registration_number'])<br>登録番号：{{ $p['registration_number'] }}@endif</dd>
        </dl>
        <p class="hint">振込手数料はご負担ください。ご入金の確認後に制作し、発送しましたらメールでお知らせします。</p>
      @endif
    </div>
  </div>
  <div class="card"><h3>名刺のイメージ</h3>@include('business-cards._card', ['card' => $o->card])</div>
  <div class="card"><h3>名刺の内容</h3>@include('business-cards._content', ['card' => $o->card])</div>
</x-app>
