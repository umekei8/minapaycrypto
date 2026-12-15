@php
    use App\Support\PaymentView as PV;
    $open = $button->acceptsPayments();
@endphp
<x-pay.layout :merchant="$merchant" :title="$button->title">
  <p class="hint" style="margin:2px 0 10px">{{ $button->title }}</p>
  @if ($error)<div class="alert err" role="alert">{{ $error }}</div>@endif
  @if ($quote['fee_jpy'] > 0)
    <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:8px 0">
      <dt>{{ __('商品代金') }}</dt><dd style="text-align:right">{{ PV::yen($button->amount_jpy) }}</dd>
      <dt>{{ __('プラットフォーム利用料（税込）') }}</dt><dd style="text-align:right">{{ PV::yen($quote['fee_jpy']) }}</dd>
      <dt><b>{{ __('お支払い合計') }}</b></dt><dd style="text-align:right"><b>{{ PV::yen($quote['total_jpy']) }}</b></dd>
    </dl>
  @else
    <p style="text-align:center;margin:14px 0 4px"><span class="hint">{{ __('お支払い金額') }}</span><br><b style="font-size:32px">{{ PV::yen($quote['total_jpy']) }}</b></p>
  @endif
  @if (! $open)
    <div class="alert w" style="margin-top:12px">{{ __('現在このボタンではお支払いいただけません。:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
  @elseif (! $coins)
    <div class="alert w" style="margin-top:12px">{{ __('現在お支払いを受け付けられません。:store にお問い合わせください。', ['store' => $merchant->store_name]) }}</div>
  @else
    <h3 style="margin-top:14px">{{ __('支払う暗号資産を選択') }}</h3>
    <form method="post" action="{{ route('pay.button.start', $button) }}">
      <div class="coins">
        @foreach ($coins as $c)
          <button class="coin" type="submit" name="currency" value="{{ $c }}"><img src="{{ asset('img/coins/'.strtolower($c).'.png') }}" alt=""><b>{{ $c }}</b></button>
        @endforeach
      </div>
    </form>
    <p class="hint" style="margin-top:10px">{{ __('通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。') }}</p>
    <p class="hint" style="text-align:center;margin:6px 0 0;font-size:11px">@include('pay._terms', ['about' => 'goods'])</p>
  @endif
</x-pay.layout>
