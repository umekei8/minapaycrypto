@php
    use App\Support\PaymentView as PV;
    $state = $invoice->status();
    $open = $invoice->acceptsPayments();
@endphp
<x-pay.layout :merchant="$merchant" :title="'請求書 '.$invoice->number" :wide="true">
  <div style="max-width:440px;margin:0 auto">
    @unless ($invoice->livemode)
      <div class="alert w" role="note" style="margin-top:10px"><b>テストモード</b>　この請求書はテスト用です。実際の送金はできません。</div>
    @endunless
    @if ($quote['fee_jpy'] > 0)
      <dl class="kv" style="grid-template-columns:1fr auto;font-size:14px;margin:12px 0 8px">
        <dt>ご請求金額（税込）</dt><dd style="text-align:right">{{ PV::yen($invoice->total_jpy) }}</dd>
        <dt>プラットフォーム利用料（税込）</dt><dd style="text-align:right">{{ PV::yen($quote['fee_jpy']) }}</dd>
        <dt><b>お支払い合計</b></dt><dd style="text-align:right"><b>{{ PV::yen($quote['total_jpy']) }}</b></dd>
      </dl>
    @else
      <p style="text-align:center;margin:14px 0 4px"><span class="hint">ご請求金額（税込）</span><br><b style="font-size:32px">{{ PV::yen($quote['total_jpy']) }}</b><br>
        <span class="hint">お支払期限 {{ $invoice->due_on->format('Y-m-d') }}</span></p>
    @endif

    @if (! $open)
      <div class="alert {{ $state === 'paid' ? 'ok' : 'w' }}" style="margin-top:12px">
        @switch($state)
          @case('paid') この請求書のお支払いは完了しています。ありがとうございました。 @break
          @case('paying') 送金を受け付け、確認を進めています。確定したらメールでお知らせします。 @break
          @case('void') この請求書は取り消されました。{{ $merchant->store_name }} にお問い合わせください。 @break
          @default 現在この請求書ではお支払いいただけません。{{ $merchant->store_name }} にお問い合わせください。
        @endswitch
      </div>
    @elseif ($waiting)
      <div class="alert i" style="margin-top:12px">{{ $waiting->currency }} でのお支払い手続きが進行中です。<br>
        <a class="btn p w" style="margin-top:8px" href="{{ route('pay.show', $waiting) }}">お支払い画面に戻る</a></div>
    @elseif (! $coins)
      <div class="alert w" style="margin-top:12px">現在お支払いを受け付けられません。{{ $merchant->store_name }} にお問い合わせください。</div>
    @else
      @if ($state === 'overdue')<div class="alert w" style="margin-top:12px">お支払期限を過ぎていますが、このままお支払いいただけます。</div>@endif
      <h3 style="margin-top:14px">支払う暗号資産を選択</h3>
      <form method="post" action="{{ route('pay.invoice.start', $invoice->token) }}">@csrf
        <div class="coins">
          @foreach ($coins as $c)
            <button class="coin" type="submit" name="currency" value="{{ $c }}"><img src="{{ asset('img/coins/'.strtolower($c).'.png') }}" alt=""><b>{{ $c }}</b></button>
          @endforeach
        </div>
      </form>
      <p class="hint" style="margin-top:10px">通貨を選ぶと、その時点のレートで送金数量を計算し、15分間固定します。</p>
      <p class="hint" style="text-align:center;margin:6px 0 0;font-size:11px">通貨を選んでお支払いを進めると、<a href="{{ route('terms.user') }}" target="_blank" rel="noopener">決済サービス利用規約</a>に同意したものとみなします。暗号資産の送金は取り消せません。請求の内容についてのお問い合わせは {{ $merchant->store_name }} へお願いします。</p>
    @endif
  </div>
  <div style="margin-top:20px">@include('invoices._paper', ['invoice' => $invoice, 'qr' => $qr])</div>
</x-pay.layout>
