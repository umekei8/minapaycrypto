{{-- One month of an agent's rewards ($r from Rewards::statement: the settlement's figures once confirmed, else the live estimate).
     $merchantLink(merchant id) gives a URL or null. --}}
@php
    use App\Models\MonthClose;
    use App\Services\Agents\Rewards;
    use App\Support\PaymentView as PV;
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v * 100, 3), '0'), '.').'%';
    $note = function ($row) {
        return ($row['carried'] ?? false) ? '<br><span class="hint">'.e(Rewards::CARRIED_NOTE).'</span>'
            : (($row['later'] ?? false) ? '<br><span class="hint">確定後に登録（翌月以降の精算に含めます）</span>' : '');
    };
@endphp
@if ($r['settlement'])
  <div class="alert ok">{{ MonthClose::label($r['period']) }}分は確定済みです（{{ $r['settlement']->number }}）。下の金額は確定時の内容です。</div>
@endif
@if ($r['later'])
  <div class="alert w">確定後に変動あり：差額 {{ PV::signedYen($r['later']) }}（翌月以降の精算に含めます）</div>
@endif
<div class="grid g4" style="margin-bottom:16px">
  <div class="card kpi" style="margin:0"><div class="l">端末販売報酬（税込）</div><div class="v">{{ PV::yen($r['terminal']['amount']) }}</div><div class="d">{{ $r['terminal']['units'] }}台</div></div>
  <div class="card kpi" style="margin:0"><div class="l">継続報酬（税込）</div><div class="v">{{ PV::yen($r['continuing']['amount']) }}</div><div class="d">{{ $r['continuing']['rows']->pluck('merchant_code')->unique()->count() }}店・{{ number_format($r['continuing']['count']) }}件</div></div>
  <div class="card kpi" style="margin:0"><div class="l">月額費用（税込）</div><div class="v">{{ PV::signedYen(-$r['monthly_fee']) }}</div><div class="d">{{ $r['rank']?->code }} {{ $r['rank']?->name }}</div></div>
  @if ($r['net'] < 0)
    <div class="card kpi" style="margin:0"><div class="l">月額費用のご請求（報酬で差し引けない分）</div><div class="v">{{ PV::yen(abs($r['net'])) }}</div><div class="d">報酬合計 {{ PV::yen($r['total']) }}・お支払いはありません</div></div>
  @else
    <div class="card kpi" style="margin:0"><div class="l">差引（お支払い額）</div><div class="v">{{ PV::yen($r['net']) }}</div><div class="d">報酬合計 {{ PV::yen($r['total']) }}</div></div>
  @endif
</div>
<h2>端末販売報酬</h2>
<div class="tw"><table><thead><tr><th>出荷日</th><th>出荷先加盟店</th><th>指示番号</th><th class="n">台数</th><th class="n">1台あたり</th><th class="n">報酬</th></tr></thead><tbody>
  @forelse ($r['terminal']['rows'] as $row)
    <tr><td>{{ $row['date']->format('Y-m-d') }}{!! $note($row) !!}</td><td>{{ $row['merchant_name'] }}</td><td>{{ $row['number'] }}</td>
      <td class="n">{{ $row['units'] }}</td><td class="n">{{ PV::yen($row['unit']) }}</td><td class="n">{{ PV::yen($row['amount']) }}</td></tr>
  @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:14px">この月に出荷登録した端末はありません。</td></tr>@endforelse
</tbody></table></div>
<h2>継続報酬</h2>
<div class="tw"><table><thead><tr><th>加盟店</th><th class="n">完了件数</th><th class="n">受取（決済時の円換算）</th><th class="n">料率</th><th class="n">報酬</th></tr></thead><tbody>
  @forelse ($r['continuing']['rows'] as $row)
    @php($url = $row['merchant_id'] ? $merchantLink($row['merchant_id']) : null)
    <tr><td>@if ($url)<a href="{{ $url }}">{{ $row['merchant_name'] }}</a>@else{{ $row['merchant_name'] }}@endif <span class="hint">{{ $row['merchant_code'] }}</span></td>
      <td class="n">{{ number_format($row['count']) }}</td><td class="n">{{ PV::yen($row['yen']) }}</td><td class="n">{{ $pct($row['rate']) }}</td><td class="n">{{ PV::yen($row['amount']) }}</td></tr>
  @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:14px">この月に完了した紹介加盟店の決済はありません。</td></tr>@endforelse
</tbody></table></div>
<h2>紹介報酬・月額費用</h2>
<div class="tw"><table><tbody>
  @forelse ($r['referral']['rows'] as $f)
    @php([$refLabel, $refBase] = match ($f['kind'] ?? 'join') { 'online_initial' => ['加盟店紹介報酬', 'オンライン初期費用'], 'online_monthly' => ['加盟店紹介報酬', 'オンライン月額費用'], default => ['代理店紹介報酬', '加盟金'] })
    <tr><td>{{ $refLabel }}</td><td>{{ $f['agent_name'] }} <span class="hint">{{ $f['agent_code'] }}・{{ $refBase }} {{ PV::yen($f['base']) }} × {{ $pct($f['rate']) }}（{{ $f['date']->format(($f['carried'] ?? false) ? 'Y-m-d' : 'm/d') }} 入金）</span>{!! $note($f) !!}</td><td class="n">{{ PV::yen($f['amount']) }}</td></tr>
  @empty
    <tr><td>紹介報酬</td><td class="hint">紹介した代理店の加盟金、紹介した加盟店のオンライン初期費用・オンライン月額費用（いずれも税込）の入金確認後、その月に計上します。</td><td class="n">{{ PV::yen(0) }}</td></tr>
  @endforelse
  <tr><td>月額費用（{{ MonthClose::label($r['period']) }}分・税込）</td><td class="hint">{{ $r['rank']?->code }} {{ $r['rank']?->name }}@if (! $r['monthly_fee'] && ! $r['settlement'])・利用開始前の月は月額費用はかかりません@endif</td><td class="n">{{ PV::signedYen(-$r['monthly_fee']) }}</td></tr>
</tbody></table></div>
<h2>運営からのご請求（端末・名刺・加盟金）</h2>
<div class="tw"><table><thead><tr><th>日付</th><th>種類</th><th>番号</th><th>内容</th><th class="n">金額（税込）</th></tr></thead><tbody>
  @forelse ($r['billing']['rows'] as $b)
    <tr><td>{{ $b['date']->format('Y-m-d') }}</td><td>{{ $b['kind'] }}</td><td><code>{{ $b['number'] }}</code></td><td>{{ $b['label'] }}</td>
      <td class="n" @if ($b['amount'] < 0) style="color:var(--red)" @endif>{{ PV::signedYen($b['amount']) }}</td></tr>
  @empty<tr><td colspan="5" class="hint" style="text-align:center;padding:14px">この月のご請求はありません。</td></tr>@endforelse
  @if ($r['billing']['rows'])
    @if ($r['billing']['only_earlier_cancellations'])
      <tr><td colspan="4"><b>前月以前のご請求の取消のみ</b> <span class="hint">この月の新しいご請求はありません</span></td><td class="n"><span class="hint">取消 {{ PV::signedYen($r['billing']['canceled']) }}</span></td></tr>
    @else
      <tr><td colspan="4"><b>ご請求の差引</b> <span class="hint">請求 {{ PV::yen($r['billing']['billed']) }}・取消 {{ PV::signedYen($r['billing']['canceled']) }}</span></td><td class="n"><b>{{ PV::signedYen($r['billing']['net']) }}</b></td></tr>
    @endif
  @endif
</tbody></table></div>
<p class="hint">端末・名刺・加盟金のご請求は、それぞれの請求書のとおり銀行振込でお支払いいただくもので、上の報酬とは相殺しません。キャンセルしても元の請求は消さず、キャンセルした日に同じ金額のマイナスを並べます（同じ日のキャンセルなら、その日のうちに差引0円になります）。前月以前のご請求を取り消した場合は、取消の行に元のご請求日を表示します。</p>
<p class="hint">金額はすべて税込です。月末締め・翌月末払いです。確定するまでの金額は見込みです。端末販売報酬は出荷登録した月に、継続報酬は加盟店の決済が完了した月に、紹介報酬は加盟金・オンライン初期費用・オンライン月額費用の入金を確認した月に計上します（継続報酬は返金した決済も対象）。確定済みの月の日付で後から登録された出荷・入金は、次に確定する月の精算に含めます。継続報酬の円換算は各決済の決済時レートです。料率は各日に適用されていたランクとその条件によります。当月の月額費用（税込）を当月の報酬から差し引き、引き切れない場合は差額を請求します。月額費用は利用開始の月から（月の途中でも1か月分）かかります。源泉徴収はしていません。</p>
