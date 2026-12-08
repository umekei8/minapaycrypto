@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
@endphp
<x-app :portal="$portal" :title="'キャッシュバック明細：'.MonthClose::label($period)" :crumbs="[['キャッシュバック', route('merchant.cashback.index')]]">
  <div class="card"><dl class="kv">
    <dt>状態</dt><dd>@if ($s){!! $s->badge() !!} <code>{{ $s->number }}</code>@else<span class="hint">集計中（月末締めで確定します）</span>@endif</dd>
    <dt>決済回数</dt><dd>{{ $d['count'] }}回（対象決済額 {{ PV::yen($d['base']) }}）</dd>
    <dt>キャッシュバック</dt><dd>{{ PV::yen($d['amount']) }}@if ($d['carried_in']) ＋ 前月までの繰越 {{ PV::yen($d['carried_in']) }}@endif ＝ <b>{{ PV::yen($d['total']) }}</b></dd>
    <dt>支払日</dt><dd>@if ($s && $s->status === 'paid'){{ $s->paid_on?->format('Y-m-d') }}（振込済）@elseif ($s && $s->status === 'unpaid'){{ $s->due_on->format('Y-m-d') }}（予定）@elseif ($s && $s->status === 'carried')翌月へ繰越（{{ PV::yen($min) }}未満）@elseif (! $s){{ $dueOn }}（{{ PV::yen($min) }}以上の場合）@else—@endif</dd>
  </dl></div>
  @include('cashback.rows', ['rows' => $d['rows']])
</x-app>
