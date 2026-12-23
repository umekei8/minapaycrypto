{{-- A4 invoice for a terminal order. Uses only what was stored on the order. A canceled order's invoice is stamped void, without the bank details. --}}
@php
    use App\Support\PaymentView as PV;
    $is = $o->issuer;
    $a = $o->agent;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2), '0'), '.');
    $st = $o->ship_to;
    $void = $o->status === 'canceled';
@endphp
<div class="pdfwrap"><div class="pdfbar"><span>{{ $o->invoiceNumber() }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">印刷・PDF保存</button></span></div>
<div class="paper" @if ($void) style="position:relative" @endif>
  @if ($void)<div class="void-stamp" aria-label="取消（無効）" style="position:absolute;top:24px;right:24px;border:3px solid #d93a3a;color:#d93a3a;font-size:22px;font-weight:700;padding:4px 14px;transform:rotate(-8deg);border-radius:6px">取消（無効）</div>@endif
  <h2 class="ttl">請求書</h2>
  <div class="two"><div><div class="to">{{ $a->company }} 御中</div><p>代理店コード：{{ $a->code }}<br>下記のとおりご請求申し上げます。</p>
      <div class="amt"><span>ご請求金額（税込）</span><b>{{ PV::yen($o->total_jpy) }}</b></div><p>支払期限：<b>{{ $o->due_on->format('Y-m-d') }}</b></p></div>
    <div style="text-align:right"><p>請求番号：{{ $o->invoiceNumber() }}<br>注文番号：{{ $o->number }}<br>発行日：{{ $o->issued_on->format('Y-m-d') }}</p><img class="logo-p" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
      <p>{{ $is['company'] }}<br>〒{{ $is['postal'] }} {{ $is['address'] }}<br>登録番号：{{ $is['registration_number'] }}</p></div></div>
  <table><thead><tr><th>品目</th><th>数量</th><th>単価（税抜）</th><th>金額（税抜）</th><th>税率</th></tr></thead><tbody>
    @foreach ($o->lines as $l)
      <tr><td>{{ $l['label'] }}</td><td style="text-align:right">{{ number_format($l['qty']) }}</td><td style="text-align:right">{{ PV::yen($l['unit']) }}</td>
        <td style="text-align:right">{{ PV::yen($l['amount']) }}</td><td style="text-align:right">{{ $pct($l['tax_rate']) }}%</td></tr>
    @endforeach
  </tbody></table>
  <table class="sum" style="margin-top:12px"><tbody>
    @foreach ($o->taxes as $rate => $t)
      <tr><td>{{ $pct($rate) }}%対象（税抜）</td><td style="text-align:right">{{ PV::yen($t['base']) }}</td></tr>
      <tr><td>消費税（{{ $pct($rate) }}%）</td><td style="text-align:right">{{ PV::yen($t['tax']) }}</td></tr>
    @endforeach
    <tr><td><b>合計</b></td><td style="text-align:right"><b>{{ PV::yen($o->total_jpy) }}</b></td></tr></tbody></table>
  <h3>お届け先</h3><p>{{ $st['name'] }}<br>〒{{ $st['postal'] }} {{ $st['address'] }}<br>TEL {{ $st['phone'] }}</p>
  @if ($void)
    <h3>この請求書は無効です</h3>
    <p>ご注文がキャンセルされたため、この請求書によるお支払いは不要です（{{ $o->canceled_at?->format('Y-m-d') }} 取消）。@if ($o->refundText())ご入金済みの代金 {{ PV::yen($o->refund_amount_jpy) }}：{{ $o->refundText() }}。@endif</p>
  @else
    <h3>お振込先</h3><p style="white-space:pre-wrap">{{ $is['bank'] }}</p>
    <p>※ お振込名義の前に注文番号「{{ str_replace('-', '', $o->number) }}」を入れてください。振込手数料はご負担ください。</p>
    <p class="hint">ご入金の確認後、端末を出荷します。消費税は税率ごとに合計額から計算し、円未満を切り捨てています。</p>
  @endif
</div></div>
