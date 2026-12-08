@php
    use App\Models\MonthClose;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" :title="'報酬明細：'.$a->company.'（'.MonthClose::label($period).'）'" :crumbs="[['代理店精算', route('admin.agent-rewards.index', ['period' => $period])]]">
  <form class="filters" method="get"><select name="period" aria-label="対象月" onchange="this.form.submit()">
    @foreach ($periods as $p)<option value="{{ $p }}" @selected($p === $period)>{{ MonthClose::label($p) }}</option>@endforeach</select>
    <a class="btn" href="{{ route('admin.agents.show', $a) }}">代理店を開く</a></form>
  @include('agent-rewards._detail', ['merchantLink' => fn ($m) => route('admin.merchants.show', $m->id)])
</x-app>
