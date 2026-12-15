{{-- A4 invoice from a merchant to its customer. $qr: SVG of the payment URL (issued invoices only). --}}
@php
    use App\Models\MerchantInvoice as I;
    use App\Services\Payments\PaymentService;
    use App\Support\PaymentView as PV;
    $m = $invoice->merchant;
    $incl = $invoice->price_mode === 'incl';
    $reduced = collect($invoice->lines)->contains(fn ($l) => (string) $l['tax_rate'] === '8');
    $fee = PaymentService::quote($invoice->total_jpy, $m->fee_payer)['fee_jpy'];
@endphp
<div class="pdfwrap"><div class="pdfbar"><span>{{ $invoice->label() }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">{{ __('印刷・PDF保存') }}</button></span></div>
<div class="paper"><h2 class="ttl">{{ __('請求書') }}</h2>
  <div class="two"><div><div class="to">{{ $invoice->addressee() }}</div>
      @if ($invoice->customer_address || $invoice->customer_contact)
        <p>{{ $invoice->customer_address }}@if ($invoice->customer_address && $invoice->customer_contact)<br>@endif
          @if ($invoice->customer_contact){{ __('ご担当：:name 様', ['name' => $invoice->customer_contact]) }}@endif</p>
      @endif
      <p>{{ __('下記のとおりご請求申し上げます。') }}</p>
      <div class="amt"><span>{{ __('ご請求金額（税込）') }}</span><b>{{ PV::yen($invoice->total_jpy) }}</b></div>
      <dl class="kv" style="grid-template-columns:90px minmax(0,1fr)"><dt>{{ __('件名') }}</dt><dd>{{ $invoice->title }}</dd><dt>{{ __('支払期限') }}</dt><dd>{{ $invoice->due_on->format('Y-m-d') }}</dd></dl></div>
    <div style="text-align:right">
      <p>{{ __('請求番号：:number', ['number' => $invoice->number ?? __('（発行時に採番）')]) }}<br>{{ __('発行日：:date', ['date' => ($invoice->issued_on ?? today())->format('Y-m-d')]) }}</p>
      <p style="position:relative">@if ($seal = $m->sealDataUri())<img src="{{ $seal }}" alt="{{ __('店印') }}" style="position:absolute;right:-12px;top:-8px;max-width:72px;max-height:72px;opacity:.85">@endif
        <b>{{ $m->store_name }}</b>@if ($m->company !== $m->store_name)<br>{{ $m->company }}@endif
        @if ($m->address)<br>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}@endif
        <br>TEL {{ $m->phone }}
        @if ($invoice->registration_number)<br>{{ __('登録番号：:number', ['number' => $invoice->registration_number]) }}@endif</p></div></div>
  <table style="margin-top:8px"><thead><tr><th style="width:46%">{{ __('品目') }}</th><th style="text-align:right">{{ __('数量') }}</th><th style="text-align:right">{{ __('単価（:mode）', ['mode' => __(I::PRICE_MODES[$invoice->price_mode])]) }}</th><th style="text-align:center">{{ __('税率') }}</th><th style="text-align:right">{{ __('金額') }}</th></tr></thead><tbody>
    @foreach ($invoice->lines as $l)
      <tr><td>{{ $l['description'] }}@if ((string) $l['tax_rate'] === '8') ※@endif</td><td style="text-align:right">{{ number_format($l['quantity']) }}</td>
        <td style="text-align:right">{{ PV::yen($l['unit_price']) }}</td><td style="text-align:center">{{ $l['tax_rate'] === '0' ? __('対象外') : $l['tax_rate'].'%' }}</td>
        <td style="text-align:right">{{ PV::yen($l['quantity'] * $l['unit_price']) }}</td></tr>
    @endforeach
  </tbody></table>
  <table class="sum" style="margin-top:12px;width:min(100%,380px)"><tbody>
    <tr><td>{{ __('小計（税抜）') }}</td><td style="text-align:right">{{ PV::yen($invoice->subtotal_jpy) }}</td></tr>
    @foreach ($invoice->tax as $rate => $t)
      @if ((string) $rate === '0')
        <tr><td>{{ __('対象外 :amount', ['amount' => PV::yen($t['base'])]) }}</td><td style="text-align:right">—</td></tr>
      @else
        <tr><td>{{ __($incl ? ':rate%対象（税込）:amount 内消費税' : ':rate%対象（税抜）:amount 消費税', ['rate' => $rate, 'amount' => PV::yen($incl ? $t['base'] + $t['tax'] : $t['base'])]) }}</td><td style="text-align:right">{{ PV::yen($t['tax']) }}</td></tr>
      @endif
    @endforeach
    <tr><td><b>{{ __('合計（税込）') }}</b></td><td style="text-align:right"><b>{{ PV::yen($invoice->total_jpy) }}</b></td></tr></tbody></table>
  @if ($reduced)<p class="hint" style="text-align:right;margin:4px 0 0">{{ __('※は軽減税率（8%）対象です。') }}</p>@endif
  <h3>{{ __('お支払い方法：暗号資産（みなペイ Crypto）') }}</h3>
  <div style="display:flex;gap:16px;align-items:center">
    @if ($qr ?? null)<div style="width:110px;flex:none">{!! $qr !!}</div>@endif
    <p style="margin:0">{{ ($qr ?? null) ? __('QRコード、または下記URLからお支払いください。') : __('お支払い用のURLは、発行時にメールでお送りします。') }}
      {{ __(':currencies がご利用いただけます。お支払い時点のレートで数量が決まります。', ['currencies' => PV::list($m->enabled_currencies ?? [])]) }}
      @if ($fee > 0){{ __('お支払い時に、プラットフォーム利用料（税込）:fee が加算されます。', ['fee' => PV::yen($fee)]) }}@endif
      @if ($invoice->url())<br><code style="word-break:break-all">{{ $invoice->url() }}</code>@endif</p>
  </div>
  @if ($invoice->notes)<h3>{{ __('備考') }}</h3><p style="white-space:pre-line">{{ $invoice->notes }}</p>@endif
</div></div>
