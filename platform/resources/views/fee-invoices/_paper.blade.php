{{-- A4 invoice. Uses only what was stored on the invoice (issuer, lines, rates). --}}
@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    [$from, $to] = MonthClose::range($inv->period);
    $last = $to->copy()->subDay();
    $is = $inv->issuer;
    $taxPct = rtrim(rtrim(number_format((float) $inv->tax_rate * 100, 2), '0'), '.');
    $m = $inv->merchant;
    $CHAIN = ['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'SOL' => 'Solana', 'XRP' => 'XRP Ledger', 'JPYC' => 'Ethereum', 'USDC' => 'Ethereum', 'USDT' => 'TRON'];
@endphp
<div class="pdfwrap"><div class="pdfbar"><span>{{ $inv->number }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">印刷・PDF保存</button></span></div>
<div class="paper"><h2 class="ttl">請求書</h2>
  <div class="two"><div><div class="to">{{ $m->company }} 御中</div><p>加盟店コード：{{ $m->code }}（{{ $m->store_name }}）<br>下記のとおりご請求申し上げます。</p>
      <div class="amt"><span>ご請求金額（税込）</span><b>{{ PV::yen($inv->total_jpy) }}</b></div><p>支払期限：<b>{{ $inv->due_on->format('Y-m-d') }}</b></p></div>
    <div style="text-align:right"><p>請求番号：{{ $inv->number }}@if ($inv->reissued_from_id)<br>（{{ $inv->reissuedFrom?->number }} の再発行）@endif<br>発行日：{{ $inv->issued_on->format('Y-m-d') }}</p><img class="logo-p" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
      <p>{{ $is['company'] }}<br>〒{{ $is['postal'] }} {{ $is['address'] }}<br>登録番号：{{ $is['registration_number'] }}</p></div></div>
  <h3>対象期間：{{ $from->format('Y年n月j日') }}〜{{ $last->format('n月j日') }}（プラットフォーム利用料）</h3>
  <table><thead><tr><th>通貨</th><th>件数</th><th>受取数量（完了分）</th><th>利用料（暗号資産建て・税抜）</th><th>{{ $last->format('n/j') }} 確定レート</th><th>金額</th></tr></thead><tbody>
    @foreach ($inv->lines as $c => $l)
      <tr><td>{{ $c }}（{{ $CHAIN[$c] ?? $c }}）</td><td style="text-align:right">{{ number_format($l['count']) }}</td><td style="text-align:right">{{ PV::amount($l['qty'], $c) }} {{ $c }}</td>
        <td style="text-align:right">{{ \App\Services\Billing\FeeBilling::cryptoText($l['fee']) }} {{ $c }}</td>
        <td style="text-align:right">{{ \App\Services\Billing\FeeBilling::rateText($l['rate']) }}</td><td style="text-align:right">{{ PV::yen($l['yen']) }}</td></tr>
    @endforeach
    @if ($inv->online_monthly_jpy > 0)
      <tr><td colspan="5">オンライン月額費用（オンラインのみプラン・{{ \App\Models\MonthClose::label($inv->period) }}分・税抜）</td><td style="text-align:right">{{ PV::yen($inv->online_monthly_jpy) }}</td></tr>
    @endif
  </tbody></table>
  <table class="sum" style="margin-top:12px"><tbody>
    <tr><td>小計（{{ $taxPct }}%対象）</td><td style="text-align:right">{{ PV::yen($inv->subtotal_jpy) }}</td></tr>
    <tr><td>消費税（{{ $taxPct }}%）</td><td style="text-align:right">{{ PV::yen($inv->tax_jpy) }}</td></tr>
    <tr><td><b>合計</b></td><td style="text-align:right"><b>{{ PV::yen($inv->total_jpy) }}</b></td></tr></tbody></table>
  <h3>お振込先</h3><p style="white-space:pre-wrap">{{ $is['bank'] }}</p>
  <p>※ お振込名義の前に加盟店コード「{{ str_replace('-', '', $m->code) }}」を入れてください。振込手数料はご負担ください。</p>
  <p class="hint">@if ($inv->online_monthly_jpy > 0)オンライン月額費用は、オンラインのみプランの契約がある月に定額でかかります（利用開始月・利用停止中の月も含みます）。@endif金額は、通貨ごとの利用料（暗号資産建て）× 確定レートの円未満を切り捨てた額です。確定レートは {{ $last->format('Y-m-d') }} の月末時点の取得元の平均（銭未満を四捨五入）です。取引ごとの明細は加盟店管理画面の「利用料・請求書」から CSV でダウンロードできます。</p>
</div></div>
