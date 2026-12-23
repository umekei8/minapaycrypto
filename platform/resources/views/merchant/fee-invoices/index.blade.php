@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 4), '0'), '.');
    $feeRate = \App\Models\FeeRate::inForceOn(today())->first()?->rate;
    $unpaid = $invoices->where('status', 'unpaid');
    $closeDay = now()->endOfMonth()->format('Y-m-d');
@endphp
<x-app :portal="$portal" title="プラットフォーム利用料・請求書">
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">今月の利用料（見込・税込）</div><div class="v">≒ {{ PV::yen($est['total']) }}</div><div class="d">現在レートでの目安</div></div>
    <div class="card kpi" style="margin:0"><div class="l">次回の締め・レート確定</div><div class="v">{{ $closeDay }}</div><div class="d">確定後に請求書を発行</div></div>
    <div class="card kpi" style="margin:0"><div class="l">未払いの請求</div><div class="v">{{ $unpaid->count() }}件</div><div class="d">@if ($unpaid->isNotEmpty())合計 {{ PV::yen($unpaid->sum('total_jpy')) }}@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">利用料の負担</div><div class="v">{{ \App\Models\Merchant::FEE_PAYERS[$merchant->fee_payer] ?? $merchant->fee_payer }}</div><div class="d">@if ($feeRate)料率 {{ $pct($feeRate) }}%（税抜）@endif</div></div>
  </div>
  <div style="height:16px"></div>
  <div class="card"><h3>今月の利用料（確定前）</h3>
    <div class="tw"><table><thead><tr><th>通貨</th><th class="n">件数</th><th>受取数量（完了分）</th><th>利用料（税込・暗号資産建て）</th><th class="n">現在レートでの目安（税込）</th></tr></thead><tbody>
      @forelse ($est['lines'] as $c => $l)
        @php($feeIncl = \Brick\Math\BigDecimal::of($l['fee'])->multipliedBy(\Brick\Math\BigDecimal::one()->plus($est['tax_rate'])))
        <tr><td>{!! PV::coinIcon($c) !!}{{ $c }}</td><td class="n">{{ $l['count'] }}</td><td>{{ PV::amount($l['qty'], $c) }} {{ $c }}</td><td>{{ PV::amount((string) $feeIncl, $c) }} {{ $c }}</td>
          <td class="n">@if ($l['yen'] !== null)≒ {{ PV::yen(\App\Support\Tax::inclusive($l['yen'], $est['tax_rate'])) }}@else<span class="hint">レート取得待ち</span>@endif</td></tr>
      @empty
        @if (($est['online_monthly'] ?? 0) === 0)
          <tr><td colspan="5" class="hint" style="text-align:center;padding:16px">今月の完了した決済はまだありません。</td></tr>
        @endif
      @endforelse
      @if (($est['online_monthly'] ?? 0) > 0)
        <tr><td colspan="4">オンライン月額費用（オンラインのみプラン・定額）</td><td class="n">{{ PV::yen(\App\Support\Tax::inclusive($est['online_monthly'], $est['tax_rate'])) }}</td></tr>
      @endif
    </tbody></table></div>
    <p class="hint" style="margin:8px 0 0">利用料は、完了した決済の受取数量 × 料率（税抜）に消費税を加えた額です。返金した決済も対象です。月末に運営がレートを確定し、その時点の円額で請求額が決まります（目安と確定額は、レートの変動と端数処理で変わります）。</p>
  </div>
  @if ($initialFees->isNotEmpty())
    <h2>オンライン初期費用</h2>
    <div class="tw"><table>
      <thead><tr><th>請求番号・状態</th><th>発行日</th><th class="n">請求額（税込）</th><th>支払期限</th><th class="n">操作</th></tr></thead>
      <tbody>
      @foreach ($initialFees as $f)
        <tr><td><a href="{{ route('merchant.initial-fees.show', $f) }}">{{ $f->number }}</a><br>{!! $f->badge() !!}</td><td>{{ $f->issued_on->format('Y-m-d') }}</td>
          <td class="n">{{ PV::yen($f->amount_jpy) }}</td><td>{{ $f->due_on->format('Y-m-d') }}</td>
          <td class="act"><a class="btn s" href="{{ route('merchant.initial-fees.show', $f) }}">請求書を見る</a></td></tr>
      @endforeach
      </tbody>
    </table></div>
  @endif
  <h2>請求書</h2>
  <div class="tw"><table>
    <thead><tr><th>請求番号・状態</th><th>対象月</th><th>確定レート日</th><th class="n">請求額（税込）</th><th>支払期限</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
      <tr><td><a href="{{ route('merchant.fee-invoices.show', $i) }}">{{ $i->number }}</a><br>{!! $i->badge() !!}</td><td>{{ MonthClose::label($i->period) }}</td>
        <td>{{ MonthClose::range($i->period)[1]->subDay()->format('m/d') }}</td><td class="n">{{ PV::yen($i->total_jpy) }}</td><td>{{ $i->due_on->format('Y-m-d') }}</td>
        <td class="act"><a class="btn s" href="{{ route('merchant.fee-invoices.show', $i) }}">請求書を見る</a></td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">請求書はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
</x-app>
