{{-- A4 invoice for the online initial fee. Uses only what was stored on the invoice. --}}
@php
    use App\Support\PaymentView as PV;
    $is = $f->issuer;
    $m = $f->merchant;
    $pct = rtrim(rtrim(number_format((float) $f->tax_rate * 100, 2), '0'), '.');
@endphp
<div class="pdfwrap"><div class="pdfbar"><span>{{ $f->number }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">印刷・PDF保存</button></span></div>
<div class="paper"><h2 class="ttl">請求書</h2>
  <div class="two"><div><div class="to">{{ $m->company }} 御中</div><p>加盟店コード：{{ $m->code }}（{{ $m->store_name }}）<br>下記のとおりご請求申し上げます。</p>
      <div class="amt"><span>ご請求金額（税込）</span><b>{{ PV::yen($f->amount_jpy) }}</b></div><p>支払期限：<b>{{ $f->due_on->format('Y-m-d') }}</b></p></div>
    <div style="text-align:right"><p>請求番号：{{ $f->number }}<br>発行日：{{ $f->issued_on->format('Y-m-d') }}</p><img class="logo-p" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
      <p>{{ $is['company'] }}<br>〒{{ $is['postal'] }} {{ $is['address'] }}<br>登録番号：{{ $is['registration_number'] }}</p></div></div>
  <table><thead><tr><th>品目</th><th>金額（税込）</th><th>税率</th></tr></thead><tbody>
    <tr><td>オンライン初期費用（オンラインのみプラン・API利用を含む）</td><td style="text-align:right">{{ PV::yen($f->amount_jpy) }}</td><td style="text-align:right">{{ $pct }}%</td></tr>
  </tbody></table>
  <table class="sum" style="margin-top:12px"><tbody>
    <tr><td>{{ $pct }}%対象（税込）</td><td style="text-align:right">{{ PV::yen($f->amount_jpy) }}</td></tr>
    <tr><td>内消費税（{{ $pct }}%）</td><td style="text-align:right">{{ PV::yen($f->tax_jpy) }}</td></tr>
    <tr><td><b>合計</b></td><td style="text-align:right"><b>{{ PV::yen($f->amount_jpy) }}</b></td></tr></tbody></table>
  <h3>お振込先</h3><p style="white-space:pre-wrap">{{ $is['bank'] }}</p>
  <p>※ お振込名義の前に請求番号「{{ $f->transferRef() }}」を入れてください。振込手数料はご負担ください。</p>
  <p class="hint">ご入金の確認後に、本番の決済（決済リンク・請求書・HTMLタグ決済・API）をご利用いただけます。</p>
</div></div>
