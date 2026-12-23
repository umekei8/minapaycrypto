{{-- One month of an agent's rewards ($r from Rewards::forMonth). $merchantLink(m) gives a URL or null. --}}
@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v * 100, 3), '0'), '.').'%';
@endphp
<div class="grid g4" style="margin-bottom:16px">
  <div class="card kpi" style="margin:0"><div class="l">端末販売報酬（税込）</div><div class="v">{{ PV::yen($r['terminal']['amount']) }}</div><div class="d">{{ $r['terminal']['units'] }}台</div></div>
  <div class="card kpi" style="margin:0"><div class="l">継続報酬（税込）</div><div class="v">{{ PV::yen($r['continuing']['amount']) }}</div><div class="d">{{ $r['continuing']['rows']->pluck('merchant.id')->unique()->count() }}店・{{ number_format($r['continuing']['count']) }}件</div></div>
  <div class="card kpi" style="margin:0"><div class="l">月額費用（税込）</div><div class="v">−{{ PV::yen($r['monthly_fee']) }}</div><div class="d">{{ $r['rank']->code }} {{ $r['rank']->name }}</div></div>
  @if ($r['net'] < 0)
    <div class="card kpi" style="margin:0"><div class="l">月額費用のご請求（報酬で差し引けない分）</div><div class="v">{{ PV::yen(abs($r['net'])) }}</div><div class="d">報酬合計 {{ PV::yen($r['total']) }}・お支払いはありません</div></div>
  @else
    <div class="card kpi" style="margin:0"><div class="l">差引（お支払い額）</div><div class="v">{{ PV::yen($r['net']) }}</div><div class="d">報酬合計 {{ PV::yen($r['total']) }}</div></div>
  @endif
</div>
<h2>端末販売報酬</h2>
<div class="tw"><table><thead><tr><th>出荷日</th><th>出荷先加盟店</th><th>指示番号</th><th class="n">台数</th><th class="n">1台あたり</th><th class="n">報酬</th></tr></thead><tbody>
  @forelse ($r['terminal']['rows'] as $row)
    <tr><td>{{ $row['shipment']->shipped_on->format('Y-m-d') }}</td><td>{{ $row['shipment']->merchant->store_name }}</td><td>{{ $row['shipment']->number }}</td>
      <td class="n">{{ $row['units'] }}</td><td class="n">{{ PV::yen($row['unit']) }}</td><td class="n">{{ PV::yen($row['amount']) }}</td></tr>
  @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:14px">この月に出荷登録した端末はありません。</td></tr>@endforelse
</tbody></table></div>
<h2>継続報酬</h2>
<div class="tw"><table><thead><tr><th>加盟店</th><th class="n">完了件数</th><th class="n">受取（決済時の円換算）</th><th class="n">料率</th><th class="n">報酬</th></tr></thead><tbody>
  @forelse ($r['continuing']['rows'] as $row)
    @php($url = $merchantLink($row['merchant']))
    <tr><td>@if ($url)<a href="{{ $url }}">{{ $row['merchant']->store_name }}</a>@else{{ $row['merchant']->store_name }}@endif <span class="hint">{{ $row['merchant']->code }}</span></td>
      <td class="n">{{ number_format($row['count']) }}</td><td class="n">{{ PV::yen($row['yen']) }}</td><td class="n">{{ $pct($row['rate']) }}</td><td class="n">{{ PV::yen($row['amount']) }}</td></tr>
  @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:14px">この月に完了した紹介加盟店の決済はありません。</td></tr>@endforelse
</tbody></table></div>
<h2>紹介報酬・月額費用</h2>
<div class="tw"><table><tbody>
  @forelse ($r['referral']['rows'] as $f)
    <tr><td>代理店紹介報酬</td><td>{{ $f['fee']->agent->company }} <span class="hint">{{ $f['fee']->agent->code }}・加盟金 {{ PV::yen($f['fee']->amount_jpy) }} × {{ $pct($f['fee']->referral_rate) }}（{{ $f['fee']->paid_on->format('m/d') }} 入金）</span></td><td class="n">{{ PV::yen($f['amount']) }}</td></tr>
  @empty
    <tr><td>代理店紹介報酬</td><td class="hint">紹介した代理店の加盟金の入金確認後、その月に計上します。</td><td class="n">{{ PV::yen(0) }}</td></tr>
  @endforelse
  <tr><td>月額費用（{{ MonthClose::label($r['period']) }}分・税込）</td><td class="hint">{{ $r['rank']->code }} {{ $r['rank']->name }}</td><td class="n">−{{ PV::yen($r['monthly_fee']) }}</td></tr>
</tbody></table></div>
<h2>運営からのご請求（端末・名刺・加盟金）</h2>
<div class="tw"><table><thead><tr><th>日付</th><th>種類</th><th>番号</th><th>内容</th><th class="n">金額（税込）</th></tr></thead><tbody>
  @forelse ($r['billing']['rows'] as $b)
    <tr><td>{{ $b['date']->format('Y-m-d') }}</td><td>{{ $b['kind'] }}</td><td><code>{{ $b['number'] }}</code></td><td>{{ $b['label'] }}</td>
      <td class="n" @if ($b['amount'] < 0) style="color:var(--red)" @endif>{{ $b['amount'] < 0 ? '−' : '' }}{{ PV::yen(abs($b['amount'])) }}</td></tr>
  @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:14px">この月のご請求はありません。</td></tr>@endforelse
  @if ($r['billing']['rows'])
    <tr><td colspan="4"><b>ご請求の差引</b> <span class="hint">請求 {{ PV::yen($r['billing']['billed']) }}・取消 −{{ PV::yen(abs($r['billing']['canceled'])) }}</span></td><td class="n"><b>{{ PV::yen($r['billing']['net']) }}</b></td></tr>
  @endif
</tbody></table></div>
<p class="hint">端末・名刺・加盟金のご請求は、それぞれの請求書のとおり銀行振込でお支払いいただくもので、上の報酬とは相殺しません。キャンセルしても元の請求は消さず、キャンセルした日に同じ金額のマイナスを並べます（同じ日のキャンセルなら、その日のうちに差引0円になります）。</p>
<p class="hint">金額はすべて税込です。月末締め・翌月末払いです。確定するまでの金額は見込みです。端末販売報酬は出荷登録した月に、継続報酬は加盟店の決済が完了した月に計上します（返金した決済も対象）。継続報酬の円換算は各決済の決済時レートです。料率は各日に適用されていたランク条件によります。当月の月額費用（税込）を当月の報酬から差し引き、引き切れない場合は差額を請求します。源泉徴収はしていません。</p>
