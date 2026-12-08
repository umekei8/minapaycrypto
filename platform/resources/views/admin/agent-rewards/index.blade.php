@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $sum = fn ($k) => $rows->sum(fn ($r) => data_get($r, $k));
@endphp
<x-app :portal="$portal" title="代理店精算">
  <div class="alert i">報酬の見込み額です（仕様の計算式による）。確定・支払通知書・振込データの機能は、支払日・源泉徴収・月額費用の扱いが決まってから追加します。</div>
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  <div class="tw"><table>
    <thead><tr><th>代理店</th><th>ランク</th><th class="n">出荷台数</th><th class="n">端末販売報酬</th><th class="n">継続報酬</th><th class="n">紹介報酬</th><th class="n">月額費用</th><th class="n">差引（見込）</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td><a href="{{ route('admin.agent-rewards.show', [$r['agent'], 'period' => $period]) }}"><code>{{ $r['agent']->code }}</code></a> {{ $r['agent']->company }}@if ($r['agent']->status !== 'active') {!! $r['agent']->badge() !!}@endif</td>
        <td>{{ $r['rank']->code }}</td><td class="n">{{ $r['terminal']['units'] }}</td><td class="n">{{ PV::yen($r['terminal']['amount']) }}</td>
        <td class="n">{{ PV::yen($r['continuing']['amount']) }}</td><td class="n">{{ PV::yen($r['referral']['amount']) }}</td><td class="n">{{ $r['monthly_fee'] ? '−'.PV::yen($r['monthly_fee']) : '—' }}</td>
        <td class="n"><b>{{ $r['net'] < 0 ? '−' : '' }}{{ PV::yen(abs($r['net'])) }}</b></td></tr>
    @empty
      <tr><td colspan="8" class="hint" style="text-align:center;padding:20px">代理店はまだありません。</td></tr>
    @endforelse
    @if ($rows->isNotEmpty())
      <tr><td colspan="2"><b>合計</b></td><td class="n">{{ $sum('terminal.units') }}</td><td class="n">{{ PV::yen($sum('terminal.amount')) }}</td><td class="n">{{ PV::yen($sum('continuing.amount')) }}</td>
        <td class="n">{{ PV::yen($sum('referral.amount')) }}</td><td class="n">−{{ PV::yen($sum('monthly_fee')) }}</td><td class="n"><b>{{ $sum('net') < 0 ? '−' : '' }}{{ PV::yen(abs($sum('net'))) }}</b></td></tr>
    @endif
    </tbody>
  </table></div>
</x-app>
