@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $sum = fn ($k) => $rows->sum(fn ($r) => data_get($r, $k));
@endphp
<x-app :portal="$portal" title="代理店精算">
  <div class="alert i">月末締め・翌月末払いです。当月の月額費用（税込）を当月の報酬から差し引き、引き切れない分は請求書を発行します（源泉徴収なし）。月が終わったら「確定」で精算書を発行し、代理店にメールで通知します。</div>
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript></form>
  <div class="card" style="margin-bottom:16px">
    <h3>{{ MonthClose::label($period) }}分の確定</h3>
    <p class="hint" style="margin-top:0">確定済み {{ $settled->count() }}件 ／ 未確定の代理店 {{ $pending }}件　支払日・請求の支払期限：{{ $dueOn }}</p>
    @if ($blockers)
      <ul class="hint" style="margin:0">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
    @elseif ($pending && $canConfirm)
      <form method="post" action="{{ route('admin.agent-settlements.confirm') }}" data-confirm="{{ MonthClose::label($period) }}分の報酬を確定し、精算書（支払通知書・請求書）を発行して代理店にメールしますか？確定した金額は変わりません。">@csrf
        <input type="hidden" name="period" value="{{ $period }}"><button class="btn p" type="submit">{{ MonthClose::label($period) }}分を確定する</button></form>
      <p class="hint">報酬・月額費用がともに0円の代理店には発行しません。</p>
    @elseif (! $pending)
      <p style="margin:0">{{ $settled->isEmpty() ? '精算の対象（報酬または月額費用のある代理店）はありません。' : 'すべての代理店を確定済みです。' }}</p>
    @endif
  </div>
  <div class="tw"><table>
    <thead><tr><th>代理店</th><th>ランク</th><th class="n">出荷台数</th><th class="n">端末販売報酬</th><th class="n">継続報酬</th><th class="n">紹介報酬</th><th class="n">月額費用</th><th class="n">差引</th><th>精算</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td><a href="{{ route('admin.agent-rewards.show', [$r['agent'], 'period' => $period]) }}"><code>{{ $r['agent']->code }}</code></a> {{ $r['agent']->company }}@if ($r['agent']->status !== 'active') {!! $r['agent']->badge() !!}@endif</td>
        <td>{{ $r['rank']->code }}</td><td class="n">{{ $r['terminal']['units'] }}</td><td class="n">{{ PV::yen($r['terminal']['amount']) }}</td>
        <td class="n">{{ PV::yen($r['continuing']['amount']) }}</td><td class="n">{{ PV::yen($r['referral']['amount']) }}</td><td class="n">{{ $r['monthly_fee'] ? '−'.PV::yen($r['monthly_fee']) : '—' }}</td>
        <td class="n"><b>{{ $r['net'] < 0 ? '−' : '' }}{{ PV::yen(abs($r['net'])) }}</b></td>
        <td>@if ($st = $settled[$r['agent']->id] ?? null)<a href="{{ route('admin.agent-settlements.show', $st) }}">{{ $st->number }}</a><br>{!! $st->badge() !!}@if ($st->net !== $r['net']) <span class="hint">確定額 {{ $st->netText() }}</span>@endif @else<span class="hint">見込み</span>@endif</td></tr>
    @empty
      <tr><td colspan="9" class="hint" style="text-align:center;padding:20px">代理店はまだありません。</td></tr>
    @endforelse
    @if ($rows->isNotEmpty())
      <tr><td colspan="2"><b>合計</b></td><td class="n">{{ $sum('terminal.units') }}</td><td class="n">{{ PV::yen($sum('terminal.amount')) }}</td><td class="n">{{ PV::yen($sum('continuing.amount')) }}</td>
        <td class="n">{{ PV::yen($sum('referral.amount')) }}</td><td class="n">{{ $sum('monthly_fee') ? '−'.PV::yen($sum('monthly_fee')) : '—' }}</td><td class="n"><b>{{ $sum('net') < 0 ? '−' : '' }}{{ PV::yen(abs($sum('net'))) }}</b></td><td></td></tr>
    @endif
    </tbody>
  </table></div>
</x-app>
