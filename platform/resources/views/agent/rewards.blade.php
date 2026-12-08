@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="報酬管理">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  @if ($st = $settlements[$period] ?? null)
    <div class="alert ok">{{ MonthClose::label($period) }}分は確定済みです（{{ $st->number }}）。<a href="{{ route('agent.rewards.settlement', $st) }}">{{ \App\Models\AgentSettlement::KIND[$st->kind] }}を見る</a></div>
  @endif
  @include('agent-rewards._detail', ['merchantLink' => fn ($m) => null])
  <h2>最近の月</h2>
  <div class="tw"><table><thead><tr><th>対象月</th><th class="n">端末販売</th><th class="n">継続</th><th class="n">紹介</th><th class="n">月額費用</th><th class="n">差引</th><th>精算</th></tr></thead><tbody>
    @foreach ($summary as $s)
      <tr><td><a href="{{ route('agent.rewards.index', ['period' => $s['period']]) }}">{{ MonthClose::label($s['period']) }}</a></td><td class="n">{{ PV::yen($s['terminal']['amount']) }}</td>
        <td class="n">{{ PV::yen($s['continuing']['amount']) }}</td><td class="n">{{ PV::yen($s['referral']['amount']) }}</td><td class="n">{{ $s['monthly_fee'] ? '−'.PV::yen($s['monthly_fee']) : '—' }}</td>
        @php($st = $settlements[$s['period']] ?? null)
        <td class="n">{{ $st ? $st->netText() : ($s['net'] < 0 ? '−' : '').PV::yen(abs($s['net'])) }}</td>
        <td>@if ($st)<a href="{{ route('agent.rewards.settlement', $st) }}">{{ $st->number }}</a> {!! $st->badge() !!}<br><span class="hint">{{ $st->kind === 'invoice' ? '期限' : '支払日' }} {{ $st->due_on->format('Y-m-d') }}</span>@else<span class="hint">見込み</span>@endif</td></tr>
    @endforeach
  </tbody></table></div>
</x-app>
