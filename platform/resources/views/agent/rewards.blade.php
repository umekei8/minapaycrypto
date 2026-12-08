@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="報酬管理">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  @include('agent-rewards._detail', ['merchantLink' => fn ($m) => null])
  <h2>最近の月</h2>
  <div class="tw"><table><thead><tr><th>対象月</th><th class="n">端末販売</th><th class="n">継続</th><th class="n">紹介</th><th class="n">月額費用</th><th class="n">差引（見込）</th></tr></thead><tbody>
    @foreach ($summary as $s)
      <tr><td><a href="{{ route('agent.rewards.index', ['period' => $s['period']]) }}">{{ MonthClose::label($s['period']) }}</a></td><td class="n">{{ PV::yen($s['terminal']['amount']) }}</td>
        <td class="n">{{ PV::yen($s['continuing']['amount']) }}</td><td class="n">{{ PV::yen($s['referral']['amount']) }}</td><td class="n">{{ $s['monthly_fee'] ? '−'.PV::yen($s['monthly_fee']) : '—' }}</td>
        <td class="n">{{ $s['net'] < 0 ? '−' : '' }}{{ PV::yen(abs($s['net'])) }}</td></tr>
    @endforeach
  </tbody></table></div>
</x-app>
