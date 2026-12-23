@php
    use App\Support\PaymentView as PV;
    $c = $p->currency;
    $amount = $data['crypto_amount'];
    $plain = $amount !== null ? PV::amount($amount, $c) : null;
    $done = in_array($p->status, ['confirmed', 'overpaid'], true);
    $polling = in_array($p->status, ['awaiting_payment', 'detected', 'underpaid'], true);
    $awaiting = $p->status === 'awaiting_payment';
    // Seconds left by the server's clock (the countdown counts from it, so a phone with a wrong clock still counts right).
    $left = $awaiting ? max(0, (int) now()->diffInSeconds($p->expires_at, false)) : 0;
    // Past its time but not yet closed by the monitor: shown as expired, never with where to send.
    $timeUp = $awaiting && $left === 0;
@endphp
<x-pay.layout :merchant="$merchant" :title="$p->description ?: __('お支払い')">
  @if ($p->description)<p class="hint" style="margin:2px 0 10px">{{ $p->description }}</p>@endif
  @if (! $p->livemode)
    <div class="alert w" role="note" style="margin-bottom:10px"><b>{{ __('テストモード') }}</b>　{{ __('このお支払いはテスト用です。実際の送金はできません。') }}</div>
  @endif
  <div @if ($polling) data-poll="{{ route('pay.status', $p) }}" data-status="{{ $p->status }}" @endif>
    @if ($c && ! $timeUp)
      <div @if ($awaiting) data-expire-hide @endif>
      <div class="big">{!! PV::coinIcon($c, 40) !!}<div><b>{{ $plain }}</b> <small>{{ $c }}</small></div></div>
      <p class="yen" style="text-align:center;margin:0">{{ PV::yen($p->total_jpy) }}　<span class="hint">1 {{ $c }} = {{ PV::yen($p->rate_jpy) }}</span></p>
      </div>
    @endif

    @switch($p->status)
      @case('requires_currency')
        @if ($p->expires_at->isPast())
          <h3 style="text-align:center">{{ __('お支払いの有効期限が切れました') }}</h3>
          <p>{{ __('お手数ですが、:store のサイトからもう一度お手続きください。', ['store' => $merchant->store_name]) }}</p>
        @else
          @if ($p->fee_jpy > 0)
            <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:8px 0">
              <dt>{{ __('商品代金') }}</dt><dd style="text-align:right">{{ PV::yen($p->amount_jpy) }}</dd>
              <dt>{{ __('プラットフォーム利用料（税込）') }}</dt><dd style="text-align:right">{{ PV::yen($p->fee_jpy) }}</dd>
              <dt><b>{{ __('お支払い合計') }}</b></dt><dd style="text-align:right"><b>{{ PV::yen($p->total_jpy) }}</b></dd>
            </dl>
          @else
            <p style="text-align:center;margin:14px 0 4px"><span class="hint">{{ __('お支払い金額') }}</span><br><b style="font-size:32px">{{ PV::yen($p->total_jpy) }}</b></p>
          @endif
          @if ($coins)
            <h3 style="margin-top:14px">{{ __('支払う暗号資産を選択') }}</h3>
            <form method="post" action="{{ route('pay.currency', $p) }}">
              <div class="coins">
                @foreach ($coins as $code)
                  <button class="coin" type="submit" name="currency" value="{{ $code }}"><img src="{{ asset('img/coins/'.strtolower($code).'.png') }}" alt=""><b>{{ $code }}</b></button>
                @endforeach
              </div>
            </form>
            <p class="hint" style="margin-top:10px">{{ __('通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。') }}</p>
            <p class="hint" style="text-align:center;margin:6px 0 0;font-size:11px">@include('pay._terms', ['about' => 'goods'])</p>
          @else
            <div class="alert w" style="margin-top:12px">{{ __('現在お支払いを受け付けられません。:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
          @endif
          @if ($p->cancel_url)
            <form method="post" action="{{ route('pay.cancel', $p) }}" style="margin-top:12px">
              <button class="btn w" type="submit">{{ __('お支払いをやめて :store に戻る', ['store' => $merchant->store_name]) }}</button></form>
          @endif
        @endif
        @break
      @case('awaiting_payment')
        @php
            $until = 'data-until="'.e($p->expires_at->toIso8601String()).'" data-left="'.$left.'"';
            $minutes = __(':minutes分', ['minutes' => intdiv($left, 60)]);
            // The control that lets the customer start again (another currency, or end the order).
            $restart = $p->channel === 'api'
                ? ['label' => __('このお支払いを取り消す'), 'confirm' => __('このお支払いを取り消しますか？すでに送金した場合は押さないでください。'), 'danger' => true]
                : ['label' => __('通貨を変える'), 'confirm' => __('通貨を選び直しますか？すでに送金した場合は押さないでください。'), 'danger' => false];
        @endphp
        @if ($timeUp)
          <div class="payexp" role="alert"><b>{{ __('有効期限が切れました。送金しないでください。') }}</b>{{ __('この数量での送金は受け付けを終了しました。') }} {{ __('すでに送金された場合は、:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
          <form method="post" action="{{ route('pay.cancel', $p) }}">@csrf
            <button class="btn w" type="submit">{{ $p->channel === 'api' && $p->cancel_url ? __('お支払いをやめて :store に戻る', ['store' => $merchant->store_name]) : $restart['label'] }}</button></form>
          @break
        @endif
        @if (! $p->livemode)
          <p style="text-align:center">{!! __('送金数量 :amount（残り :time）', [
            'amount' => '<b>'.e($plain.' '.$c).'</b>',
            'time' => '<span '.$until.'>'.e($minutes).'</span>',
          ]) !!}</p>
          @include('pay._test')
          @break
        @endif
        @php
            // A tag fixed by the merchant's registered wallet (an exchange account) must be entered, or the
            // exchange cannot credit the transfer. A tag assigned to this payment only helps matching.
            $fixedTag = $p->destination_tag !== null && \App\Models\MerchantWallet::where('merchant_id', $p->merchant_id)
                ->where('currency', $c)->where('address', $p->pay_to_address)->where('tag_required', true)
                ->where('destination_tag', $p->destination_tag)->exists();
            // Wallet apps open payment URIs (bitcoin:, ethereum:, solana:); the bare XRP address is not one.
            $walletUri = is_string($data['payment_uri'] ?? null) && preg_match('/^(bitcoin|ethereum|solana):/', $data['payment_uri']) ? $data['payment_uri'] : null;
        @endphp
        <div class="paytop" data-expire-hide><span class="st">{{ __('送金をお待ちしています') }}</span><span>{{ __('残り時間') }} <span class="left" {!! $until !!}>{{ $minutes }}</span></span></div>
        <div data-expire-hide>
          <div class="qrbox">{!! $qr !!}{!! PV::coinIcon($c, 44) !!}</div>
          @if ($walletUri)<a class="btn p w walletbtn" href="{{ $walletUri }}">{{ __('ウォレットアプリで開く') }}</a>@endif
          @if ($fixedTag)
            <div class="alert r" role="note" style="margin:6px 0 8px"><b>{{ __('宛先タグ（メモ）を必ず入力してください。入力しないと着金を確認できません。') }}</b>
              <div style="margin-top:6px">{{ __('メモ（宛先タグ）') }}：<b style="font-size:17px">{{ $p->destination_tag }}</b> <button type="button" class="btn s" data-copy="{{ $p->destination_tag }}">{{ __('コピー') }}</button></div></div>
          @endif
          <dl class="kv" style="grid-template-columns:96px minmax(0,1fr);font-size:13px">
            <dt>{{ __('ネットワーク') }}</dt><dd>{{ PV::NETWORK[$p->network] ?? $p->network }}</dd>
            <dt>{{ __('送金先') }}</dt><dd><code style="word-break:break-all">{{ $p->pay_to_address }}</code> <button type="button" class="btn s" data-copy="{{ $p->pay_to_address }}">{{ __('コピー') }}</button></dd>
            <dt>{{ __('送金数量') }}</dt><dd><b>{{ $plain }} {{ $c }}</b> <button type="button" class="btn s" data-copy="{{ $plain }}">{{ __('コピー') }}</button></dd>
            @if ($p->destination_tag !== null)
              <dt>{{ __('メモ（宛先タグ）') }}</dt><dd><b>{{ $p->destination_tag }}</b>@if ($fixedTag){{ __('（ウォレットの「メモ」「宛先タグ」欄に必ず入力してください）') }}@else{{ __('（ウォレットの「メモ」「宛先タグ」欄に入力してください。入力できない場合は、送金数量を端数まで正確に送れば確認できます）') }}@endif <button type="button" class="btn s" data-copy="{{ $p->destination_tag }}">{{ __('コピー') }}</button></dd>
            @endif
          </dl>
          @if (isset(\App\Support\Chains::TOKENS[$c]))<div class="alert w">{{ __(':coin は必ず Ethereum ネットワークで送ってください。ほかのネットワーク（Polygon・Solana・Base など）で送ると、届かず取り戻せないことがあります。', ['coin' => $c]) }}</div>@endif
          <p class="hint">{{ __('数量は1桁でも違うと自動で確認できません。表示どおりの数量を送ってください。取引所から送る場合は、手数料が差し引かれない設定かご確認ください。') }}</p>
        </div>
        <div class="payexp" data-expire-show role="alert" hidden><b>{{ __('有効期限が切れました。送金しないでください。') }}</b>{{ __('この数量での送金は受け付けを終了しました。') }} {{ __('すでに送金された場合は、:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
        @if ($p->channel === 'api')
          {{-- An API payment is one order of the merchant's site: canceling ends it (the site makes a new one). --}}
          <form method="post" action="{{ route('pay.cancel', $p) }}" data-confirm="{{ $restart['confirm'] }}" data-danger>
            <button class="btn w" type="submit">{{ $restart['label'] }}</button></form>
        @else
          <form method="post" action="{{ route('pay.cancel', $p) }}" data-confirm="{{ $restart['confirm'] }}">@csrf
            <button class="btn w" type="submit">{{ $restart['label'] }}</button></form>
        @endif
        @break
      @case('detected')
        <h3 style="text-align:center">{{ __('送金を受け付けました') }}</h3>
        <p style="text-align:center">{{ __('ブロックチェーンでの承認を待っています。このページを閉じても大丈夫です。') }}@if ($p->customer_email){{ __('確定したらメールでお知らせします。') }}@endif</p>
        {!! PV::progress($p) !!}
        @unless ($p->livemode) @include('pay._test') @endunless
        @break
      @case('underpaid')
        <h3 style="text-align:center;color:var(--red-d)">{{ __('送金数量が不足しています') }}</h3>
        @php($short = (string) \Brick\Math\BigDecimal::of($p->crypto_amount)->minus($p->received_amount ?? '0'))
        <p>{{ __('受け取った数量：:received（必要な数量：:required）。不足分を同じ送金先へ有効期限内にお送りいただくか、:store にお問い合わせください。', [
            'received' => PV::amount($p->received_amount, $c).' '.$c, 'required' => $plain.' '.$c, 'store' => $merchant->store_name]) }}</p>
        <dl class="kv" style="grid-template-columns:120px minmax(0,1fr)">
          <dt>{{ __('不足分') }}</dt><dd><b>{{ PV::amount($short, $c) }} {{ $c }}</b> <button type="button" class="btn s" data-copy="{{ $short }}">{{ __('コピー') }}</button></dd>
        </dl>
        <p class="hint">{{ __('不足分は、表示の数量ちょうどを送金してください。数量が違うと自動で確認できません。お支払いが完了するまで、この決済は完了になりません。') }}</p>
        @unless ($p->livemode) @include('pay._test') @endunless
        @break
      @case('confirmed')
      @case('overpaid')
        <h3 style="color:var(--ok);text-align:center">{{ __('お支払いが完了しました') }}</h3>
        <dl class="kv" style="grid-template-columns:96px minmax(0,1fr)">
          <dt>{{ __('決済ID') }}</dt><dd><code>{{ $p->public_id }}</code></dd>
          <dt>{{ __('完了日時') }}</dt><dd>{{ $p->confirmed_at?->format('Y-m-d H:i') }}</dd>
          @if ($p->status === 'overpaid')<dt>{{ __('受取数量') }}</dt><dd>{{ PV::amount($p->received_amount, $c) }} {{ $c }}{{ __('（多く送られた分は :store にご相談ください）', ['store' => $merchant->store_name]) }}</dd>@endif
        </dl>
        <a class="btn w" style="margin-top:12px" href="{{ route('pay.receipt.show', $p) }}" target="_blank" rel="noopener">{{ __('領収書を表示') }}</a>
        @if ($p->receipt_sent_at)
          <p class="hint" style="margin-top:10px">{{ __('お支払い完了のメールを送信しました。') }}</p>
        @else
          <form class="form" method="post" action="{{ route('pay.receipt', $p) }}" style="margin-top:12px">@csrf
            <x-field name="email" type="email" :label="__('お支払い完了メールの送付先')" autocomplete="email" :required="true" />
            <button class="btn" type="submit">{{ __('メールを送る') }}</button>
          </form>
        @endif
        <span data-paid="{{ $p->public_id }}" @if ($returnUrl) data-return="{{ $returnUrl }}" @endif hidden></span>
        @if ($returnUrl)
          <a class="btn p w" style="margin-top:12px" href="{{ $returnUrl }}" target="_top" rel="noopener" data-autoreturn="3">{{ __(':store に戻る', ['store' => $merchant->store_name]) }}</a>
          <p class="hint" style="text-align:center;margin-top:6px">{!! __(':seconds秒後に自動で戻ります。', ['seconds' => '<span data-autoreturn-count>3</span>']) !!}</p>
        @endif
        @break
      @case('expired')
        <h3 style="text-align:center">{{ __('お支払いの有効期限が切れました') }}</h3>
        <p>{{ __('この数量での送金は受け付けを終了しました。') }}@if ($again){{ __('もう一度通貨を選んでお支払いください。') }}@endif {{ __('すでに送金された場合は、:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</p>
        @break
      @default
        <h3 style="text-align:center">{{ __('このお支払いは取り消されました') }}</h3>
    @endswitch

    @if ($again && ! $done && in_array($p->status, ['expired', 'canceled'], true))
      <a class="btn p w" style="margin-top:12px" href="{{ $again }}">{{ __('通貨を選んでお支払い') }}</a>
    @endif
  </div>
</x-pay.layout>
