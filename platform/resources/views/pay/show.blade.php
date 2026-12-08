@php
    use App\Support\PaymentView as PV;
    $c = $p->currency;
    $amount = $data['crypto_amount'];
    $plain = $amount !== null ? PV::amount($amount, $c) : null;
    $done = in_array($p->status, ['confirmed', 'overpaid'], true);
    $polling = in_array($p->status, ['awaiting_payment', 'detected', 'underpaid'], true);
@endphp
<x-pay.layout :merchant="$merchant" :title="$p->description ?: 'お支払い'">
  @if ($p->description)<p class="hint" style="margin:2px 0 10px">{{ $p->description }}</p>@endif
  <div @if ($polling) data-poll="{{ route('pay.status', $p) }}" data-status="{{ $p->status }}" @endif>
    @if ($c)
      <div class="big">{!! PV::coinIcon($c, 40) !!}<div><b>{{ $plain }}</b> <small>{{ $c }}</small></div></div>
      <p class="yen" style="text-align:center;margin:0">{{ PV::yen($p->total_jpy) }}　<span class="hint">1 {{ $c }} = {{ PV::yen($p->rate_jpy) }}</span></p>
    @endif

    @switch($p->status)
      @case('awaiting_payment')
        <div class="qrbox">{!! $qr !!}{!! PV::coinIcon($c, 44) !!}</div>
        <dl class="kv" style="grid-template-columns:96px minmax(0,1fr);font-size:13px">
          <dt>ネットワーク</dt><dd>{{ PV::NETWORK[$p->network] ?? $p->network }}</dd>
          <dt>送金先</dt><dd><code style="word-break:break-all">{{ $p->pay_to_address }}</code> <button type="button" class="btn s" data-copy="{{ $p->pay_to_address }}">コピー</button></dd>
          <dt>送金数量</dt><dd><b>{{ $plain }} {{ $c }}</b> <button type="button" class="btn s" data-copy="{{ $plain }}">コピー</button></dd>
          @if ($p->destination_tag !== null)<dt>宛先タグ</dt><dd><b>{{ $p->destination_tag }}</b>（必ず入力） <button type="button" class="btn s" data-copy="{{ $p->destination_tag }}">コピー</button></dd>@endif
          <dt>残り時間</dt><dd><span data-until="{{ $p->expires_at->toIso8601String() }}">{{ max(0, (int) now()->diffInMinutes($p->expires_at)) }}分</span></dd>
        </dl>
        <p class="hint">数量は1桁でも違うと自動で確認できません。表示どおりの数量を送ってください。取引所から送る場合は、手数料が差し引かれない設定かご確認ください。</p>
        <form method="post" action="{{ route('pay.cancel', $p) }}" data-confirm="通貨を選び直しますか？すでに送金した場合は押さないでください。">@csrf
          <button class="btn w" type="submit">通貨を変える</button></form>
        @break
      @case('detected')
        <h3 style="text-align:center">送金を受け付けました</h3>
        <p style="text-align:center">ブロックチェーンでの承認を待っています。このページを閉じても大丈夫です。@if ($p->customer_email)確定したらメールでお知らせします。@endif</p>
        {!! PV::progress($p) !!}
        @break
      @case('underpaid')
        <h3 style="text-align:center;color:var(--red-d)">送金数量が不足しています</h3>
        <p>受け取った数量：{{ PV::amount($p->received_amount, $c) }} {{ $c }}（必要な数量：{{ $plain }} {{ $c }}）。不足分を同じ送金先へ有効期限内にお送りいただくか、{{ $merchant->store_name }} にお問い合わせください。</p>
        @break
      @case('confirmed')
      @case('overpaid')
        <h3 style="color:var(--ok);text-align:center">お支払いが完了しました</h3>
        <dl class="kv" style="grid-template-columns:96px minmax(0,1fr)">
          <dt>決済ID</dt><dd><code>{{ $p->public_id }}</code></dd>
          <dt>完了日時</dt><dd>{{ $p->confirmed_at?->format('Y-m-d H:i') }}</dd>
          @if ($p->status === 'overpaid')<dt>受取数量</dt><dd>{{ PV::amount($p->received_amount, $c) }} {{ $c }}（多く送られた分は {{ $merchant->store_name }} にご相談ください）</dd>@endif
        </dl>
        @if ($p->receipt_sent_at)
          <p class="hint" style="margin-top:10px">お支払い完了のメールを送信しました。</p>
        @else
          <form class="form" method="post" action="{{ route('pay.receipt', $p) }}" style="margin-top:12px">@csrf
            <x-field name="email" type="email" label="お支払い完了メールの送付先（任意）" autocomplete="email" />
            <button class="btn" type="submit">メールを送る</button>
          </form>
        @endif
        <span data-paid="{{ $p->public_id }}" hidden></span>
        @if ($p->button?->return_url)<a class="btn p w" style="margin-top:12px" href="{{ $p->button->return_url }}" target="_top" rel="noopener">{{ $merchant->store_name }} に戻る</a>@endif
        @break
      @case('expired')
        <h3 style="text-align:center">お支払いの有効期限が切れました</h3>
        <p>この数量での送金は受け付けを終了しました。@if ($again)もう一度通貨を選んでお支払いください。@endif すでに送金された場合は、{{ $merchant->store_name }} にお問い合わせください。</p>
        @break
      @default
        <h3 style="text-align:center">このお支払いは取り消されました</h3>
    @endswitch

    @if ($again && ! $done && in_array($p->status, ['expired', 'canceled'], true))
      <a class="btn p w" style="margin-top:12px" href="{{ $again }}">通貨を選んでお支払い</a>
    @endif
  </div>
</x-pay.layout>
