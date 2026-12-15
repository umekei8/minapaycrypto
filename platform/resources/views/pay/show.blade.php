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
  @if (! $p->livemode)
    <div class="alert w" role="note" style="margin-bottom:10px"><b>テストモード</b>　このお支払いはテスト用です。実際の送金はできません。</div>
  @endif
  <div @if ($polling) data-poll="{{ route('pay.status', $p) }}" data-status="{{ $p->status }}" @endif>
    @if ($c)
      <div class="big">{!! PV::coinIcon($c, 40) !!}<div><b>{{ $plain }}</b> <small>{{ $c }}</small></div></div>
      <p class="yen" style="text-align:center;margin:0">{{ PV::yen($p->total_jpy) }}　<span class="hint">1 {{ $c }} = {{ PV::yen($p->rate_jpy) }}</span></p>
    @endif

    @switch($p->status)
      @case('requires_currency')
        @if ($p->expires_at->isPast())
          <h3 style="text-align:center">お支払いの有効期限が切れました</h3>
          <p>お手数ですが、{{ $merchant->store_name }} のサイトからもう一度お手続きください。</p>
        @else
          @if ($p->fee_jpy > 0)
            <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:8px 0">
              <dt>商品代金</dt><dd style="text-align:right">{{ PV::yen($p->amount_jpy) }}</dd>
              <dt>プラットフォーム利用料（税込）</dt><dd style="text-align:right">{{ PV::yen($p->fee_jpy) }}</dd>
              <dt><b>お支払い合計</b></dt><dd style="text-align:right"><b>{{ PV::yen($p->total_jpy) }}</b></dd>
            </dl>
          @else
            <p style="text-align:center;margin:14px 0 4px"><span class="hint">お支払い金額</span><br><b style="font-size:32px">{{ PV::yen($p->total_jpy) }}</b></p>
          @endif
          @if ($coins)
            <h3 style="margin-top:14px">支払う暗号資産を選択</h3>
            <form method="post" action="{{ route('pay.currency', $p) }}">
              <div class="coins">
                @foreach ($coins as $code)
                  <button class="coin" type="submit" name="currency" value="{{ $code }}"><img src="{{ asset('img/coins/'.strtolower($code).'.png') }}" alt=""><b>{{ $code }}</b></button>
                @endforeach
              </div>
            </form>
            <p class="hint" style="margin-top:10px">通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。</p>
            <p class="hint" style="text-align:center;margin:6px 0 0;font-size:11px">通貨を選んでお支払いを進めると、<a href="{{ route('terms.user') }}" target="_blank" rel="noopener">決済サービス利用規約</a>に同意したものとみなします。暗号資産の送金は取り消せません。商品・返金についてのお問い合わせは {{ $merchant->store_name }} へお願いします。</p>
          @else
            <div class="alert w" style="margin-top:12px">現在お支払いを受け付けられません。{{ $merchant->store_name }} にお問い合わせください。</div>
          @endif
          @if ($p->cancel_url)
            <form method="post" action="{{ route('pay.cancel', $p) }}" style="margin-top:12px">
              <button class="btn w" type="submit">お支払いをやめて {{ $merchant->store_name }} に戻る</button></form>
          @endif
        @endif
        @break
      @case('awaiting_payment')
        @if (! $p->livemode)
          <p style="text-align:center">送金数量 <b>{{ $plain }} {{ $c }}</b>（残り <span data-until="{{ $p->expires_at->toIso8601String() }}">{{ max(0, (int) now()->diffInMinutes($p->expires_at)) }}分</span>）</p>
          @include('pay._test')
          @break
        @endif
        <div class="qrbox">{!! $qr !!}{!! PV::coinIcon($c, 44) !!}</div>
        <dl class="kv" style="grid-template-columns:96px minmax(0,1fr);font-size:13px">
          <dt>ネットワーク</dt><dd>{{ PV::NETWORK[$p->network] ?? $p->network }}</dd>
          <dt>送金先</dt><dd><code style="word-break:break-all">{{ $p->pay_to_address }}</code> <button type="button" class="btn s" data-copy="{{ $p->pay_to_address }}">コピー</button></dd>
          <dt>送金数量</dt><dd><b>{{ $plain }} {{ $c }}</b> <button type="button" class="btn s" data-copy="{{ $plain }}">コピー</button></dd>
          @if ($p->destination_tag !== null)<dt>メモ（宛先タグ）</dt><dd><b>{{ $p->destination_tag }}</b>（ウォレットの「メモ」「宛先タグ」欄に入力してください。入力できない場合は、送金数量を端数まで正確に送れば確認できます） <button type="button" class="btn s" data-copy="{{ $p->destination_tag }}">コピー</button></dd>@endif
          <dt>残り時間</dt><dd><span data-until="{{ $p->expires_at->toIso8601String() }}">{{ max(0, (int) now()->diffInMinutes($p->expires_at)) }}分</span></dd>
        </dl>
        <p class="hint">数量は1桁でも違うと自動で確認できません。表示どおりの数量を送ってください。取引所から送る場合は、手数料が差し引かれない設定かご確認ください。</p>
        @if ($p->channel === 'api')
          {{-- An API payment is one order of the merchant's site: canceling ends it (the site makes a new one). --}}
          <form method="post" action="{{ route('pay.cancel', $p) }}" data-confirm="このお支払いを取り消しますか？すでに送金した場合は押さないでください。" data-danger>
            <button class="btn w" type="submit">このお支払いを取り消す</button></form>
        @else
          <form method="post" action="{{ route('pay.cancel', $p) }}" data-confirm="通貨を選び直しますか？すでに送金した場合は押さないでください。">@csrf
            <button class="btn w" type="submit">通貨を変える</button></form>
        @endif
        @break
      @case('detected')
        <h3 style="text-align:center">送金を受け付けました</h3>
        <p style="text-align:center">ブロックチェーンでの承認を待っています。このページを閉じても大丈夫です。@if ($p->customer_email)確定したらメールでお知らせします。@endif</p>
        {!! PV::progress($p) !!}
        @unless ($p->livemode) @include('pay._test') @endunless
        @break
      @case('underpaid')
        <h3 style="text-align:center;color:var(--red-d)">送金数量が不足しています</h3>
        <p>受け取った数量：{{ PV::amount($p->received_amount, $c) }} {{ $c }}（必要な数量：{{ $plain }} {{ $c }}）。不足分を同じ送金先へ有効期限内にお送りいただくか、{{ $merchant->store_name }} にお問い合わせください。</p>
        @unless ($p->livemode) @include('pay._test') @endunless
        @break
      @case('confirmed')
      @case('overpaid')
        <h3 style="color:var(--ok);text-align:center">お支払いが完了しました</h3>
        <dl class="kv" style="grid-template-columns:96px minmax(0,1fr)">
          <dt>決済ID</dt><dd><code>{{ $p->public_id }}</code></dd>
          <dt>完了日時</dt><dd>{{ $p->confirmed_at?->format('Y-m-d H:i') }}</dd>
          @if ($p->status === 'overpaid')<dt>受取数量</dt><dd>{{ PV::amount($p->received_amount, $c) }} {{ $c }}（多く送られた分は {{ $merchant->store_name }} にご相談ください）</dd>@endif
        </dl>
        <a class="btn w" style="margin-top:12px" href="{{ route('pay.receipt.show', $p) }}" target="_blank" rel="noopener">領収書を表示</a>
        @if ($p->receipt_sent_at)
          <p class="hint" style="margin-top:10px">お支払い完了のメールを送信しました。</p>
        @else
          <form class="form" method="post" action="{{ route('pay.receipt', $p) }}" style="margin-top:12px">@csrf
            <x-field name="email" type="email" label="お支払い完了メールの送付先（任意）" autocomplete="email" />
            <button class="btn" type="submit">メールを送る</button>
          </form>
        @endif
        <span data-paid="{{ $p->public_id }}" @if ($returnUrl) data-return="{{ $returnUrl }}" @endif hidden></span>
        @if ($returnUrl)
          <a class="btn p w" style="margin-top:12px" href="{{ $returnUrl }}" target="_top" rel="noopener" data-autoreturn="3">{{ $merchant->store_name }} に戻る</a>
          <p class="hint" style="text-align:center;margin-top:6px"><span data-autoreturn-count>3</span>秒後に自動で戻ります。</p>
        @endif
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
