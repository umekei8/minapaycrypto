@php
    use App\Models\AgentSettlement as S;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" :title="S::KIND[$s->kind].'：'.$s->number" :crumbs="[['報酬管理', route('agent.rewards.index', ['period' => $s->period])]]">
  <p>状態：{!! $s->badge() !!} @if ($s->paid_on)<span class="hint">（{{ $s->paid_on->format('Y-m-d') }}）</span>@endif</p>
  @include('agent-settlements._paper')
</x-app>
