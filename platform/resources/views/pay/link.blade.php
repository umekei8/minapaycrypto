@php
    use App\Support\PaymentView as PV;
    $state = $link->status();
    $open = $link->acceptsPayments();
@endphp
<x-pay.layout :merchant="$merchant" :title="$link->title">
  @unless ($link->livemode)
    <div class="alert w" role="note" style="margin-bottom:10px"><b>テストモード</b>　このリンクはテスト用です。実際の送金はできません。</div>
  @endunless
  <p class="hint" style="margin:2px 0 10px">{{ $link->title }}</p>
  @if ($link->message)
    <div class="alert i" style="white-space:pre-line">{{ $link->message }}</div>
  @endif

  @if ($quote['fee_jpy'] > 0)
    <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:8px 0">
      <dt>商品代金</dt><dd style="text-align:right">{{ PV::yen($link->amount_jpy) }}</dd>
      <dt>プラットフォーム利用料（税込）</dt><dd style="text-align:right">{{ PV::yen($quote['fee_jpy']) }}</dd>
      <dt><b>お支払い合計</b></dt><dd style="text-align:right"><b>{{ PV::yen($quote['total_jpy']) }}</b></dd>
    </dl>
  @else
    <p style="text-align:center;margin:14px 0 4px"><span class="hint">お支払い金額</span><br><b style="font-size:32px">{{ PV::yen($quote['total_jpy']) }}</b></p>
  @endif

  @if (! $open)
    <div class="alert {{ $state === 'completed' ? 'ok' : 'w' }}" style="margin-top:12px">
      @switch($state)
        @case('completed') このお支払いは完了しています。ありがとうございました。 @break
        @case('paying') 送金を受け付け、確認を進めています。確定したらお知らせします。 @break
        @case('expired') このリンクは有効期限が切れています。お手数ですが {{ $merchant->store_name }} にお問い合わせください。 @break
        @default このリンクではお支払いいただけません。{{ $merchant->store_name }} にお問い合わせください。
      @endswitch
    </div>
  @elseif ($waiting)
    <div class="alert i" style="margin-top:12px">{{ $waiting->currency }} でのお支払い手続きが進行中です。<br>
      <a class="btn p w" style="margin-top:8px" href="{{ route('pay.show', $waiting) }}">お支払い画面に戻る</a></div>
  @elseif (! $coins)
    <div class="alert w" style="margin-top:12px">現在お支払いを受け付けられません。{{ $merchant->store_name }} にお問い合わせください。</div>
  @else
    <h3 style="margin-top:14px">支払う暗号資産を選択</h3>
    <form method="post" action="{{ route('pay.start', $link->token) }}">@csrf
      <div class="coins">
        @foreach ($coins as $c)
          <button class="coin" type="submit" name="currency" value="{{ $c }}"><img src="{{ asset('img/coins/'.strtolower($c).'.png') }}" alt=""><b>{{ $c }}</b></button>
        @endforeach
      </div>
    </form>
    <p class="hint" style="margin-top:10px">通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。有効期限：{{ $link->expires_at->format('Y-m-d H:i') }}</p>
  @endif
  <p class="hint" style="text-align:center;margin:10px 0 0;font-size:11px">通貨を選んでお支払いを進めると、<a href="{{ route('terms.user') }}" target="_blank" rel="noopener">決済サービス利用規約</a>に同意したものとみなします。暗号資産の送金は取り消せません。商品・返金についてのお問い合わせは {{ $merchant->store_name }} へお願いします。</p>
</x-pay.layout>
