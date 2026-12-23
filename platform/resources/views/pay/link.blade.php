@php
    use App\Support\PaymentView as PV;
    $state = $link->status();
    $open = $link->acceptsPayments();
@endphp
<x-pay.layout :merchant="$merchant" :title="$link->title">
  @unless ($link->livemode)
    <div class="alert w" role="note" style="margin-bottom:10px"><b>{{ __('テストモード') }}</b>　{{ __('このリンクはテスト用です。実際の送金はできません。') }}</div>
  @endunless
  <p class="hint" style="margin:2px 0 10px">{{ $link->title }}</p>
  @if ($link->message)
    <div class="alert i" style="white-space:pre-line">{{ $link->message }}</div>
  @endif

  @if ($quote['fee_jpy'] > 0)
    <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:8px 0">
      <dt>{{ __('商品代金') }}</dt><dd style="text-align:right">{{ PV::yen($link->amount_jpy) }}</dd>
      <dt>{{ __('プラットフォーム利用料（税込）') }}</dt><dd style="text-align:right">{{ PV::yen($quote['fee_jpy']) }}</dd>
      <dt><b>{{ __('お支払い合計') }}</b></dt><dd style="text-align:right"><b>{{ PV::yen($quote['total_jpy']) }}</b></dd>
    </dl>
  @else
    <p style="text-align:center;margin:14px 0 4px"><span class="hint">{{ __('お支払い金額') }}</span><br><b style="font-size:32px">{{ PV::yen($quote['total_jpy']) }}</b></p>
  @endif

  @if (! $open)
    <div class="alert {{ $state === 'completed' ? 'ok' : 'w' }}" style="margin-top:12px">
      @switch($state)
        @case('completed') {{ __('このお支払いは完了しています。ありがとうございました。') }} @break
        @case('paying') {{ __('送金を受け付け、確認を進めています。確定したらお知らせします。') }} @break
        @case('expired') {{ __('このリンクは有効期限が切れています。お手数ですが :store にお問い合わせください。', ['store' => $merchant->store_name]) }} @break
        @default {{ __('このリンクではお支払いいただけません。:store にお問い合わせください。', ['store' => $merchant->store_name]) }}
      @endswitch
    </div>
  @elseif ($waiting)
    <div class="alert i" style="margin-top:12px">{{ __(':currency でのお支払い手続きが進行中です。', ['currency' => $waiting->currency]) }}<br>
      <a class="btn p w" style="margin-top:8px" href="{{ route('pay.show', $waiting) }}">{{ __('お支払い画面に戻る') }}</a></div>
  @elseif (! $coins)
    <div class="alert w" style="margin-top:12px">{{ __('現在お支払いを受け付けられません。:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
  @else
    <h3 style="margin-top:14px">{{ __('支払う暗号資産を選択') }}</h3>
    <form method="post" action="{{ route('pay.start', $link->token) }}">@csrf
      <div class="coins">
        @foreach ($coins as $c)
          <button class="coin" type="submit" name="currency" value="{{ $c }}"><img src="{{ asset('img/coins/'.strtolower($c).'.png') }}" alt=""><b>{{ $c }}</b></button>
        @endforeach
      </div>
    </form>
    <p class="hint" style="margin-top:10px">{{ __('通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。有効期限：:date', ['date' => $link->expires_at->copy()->setTimezone('Asia/Tokyo')->format('Y-m-d H:i').(app()->getLocale() === 'en' ? ' (JST)' : '')]) }}</p>
  @endif
  <p class="hint" style="text-align:center;margin:10px 0 0;font-size:11px">@include('pay._terms', ['about' => 'goods'])</p>
</x-pay.layout>
