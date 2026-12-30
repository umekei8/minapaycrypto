@php
    use App\Support\PaymentView as PV;
    $open = $button->acceptsPayments();
@endphp
<x-pay.layout :merchant="$merchant" :title="$button->title">
  <p class="hint" style="margin:2px 0 10px">{{ $button->title }}</p>
  @if ($error)<div class="alert err" role="alert">{{ $error }}</div>@endif
  {{-- One amount only: the fee is shown in the merchant and admin portals, never to the customer. --}}
  <p style="text-align:center;margin:14px 0 4px"><span class="hint">{{ __('お支払い金額') }}</span><br><b style="font-size:32px">{{ PV::yen($quote['total_jpy']) }}</b></p>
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
