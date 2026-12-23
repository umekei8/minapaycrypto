@php
    use App\Services\Dashboard\Stats;
    use App\Support\PaymentView as PV;
    $change = Stats::change($s['count'], $s['prev_count']);
@endphp
<x-app :portal="$portal" title="ダッシュボード">
  @foreach ($pendingShipments as $sh)
    <div @class(['alert', 'r' => $sh->isOverdue(), 'w' => ! $sh->isOverdue()])>出荷指示があります：{{ $sh->merchant->store_name }} へ 端末{{ $sh->quantity }}台@if ($sh->isOverdue())の出荷期限（{{ $sh->due_on->format('Y-m-d') }}）を過ぎています。至急出荷してください。@else を {{ $sh->due_on->format('Y-m-d') }} までに出荷してください。@endif<a href="{{ route('agent.shipments.show', $sh) }}">出荷登録へ</a></div>
  @endforeach
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">紹介加盟店</div><div class="v">{{ $merchantCounts->sum() }}店</div><div class="d">稼働 {{ $merchantCounts['active'] ?? 0 }}・審査中の申込 {{ $reviewing }}</div></div>
    <div class="card kpi" style="margin:0"><div class="l">紹介加盟店の今月の決済件数</div><div class="v">{{ number_format($s['count']) }}件</div><div class="d">@if ($change)前月同期比 {{ $change }}@else前月同期 {{ number_format($s['prev_count']) }}件@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">紹介加盟店の今月の受取（現在レート）</div><div class="v">≒ {{ PV::yen($s['total_yen']) }}</div><div class="d">完了した決済のみ</div></div>
    <div class="card kpi" style="margin:0"><div class="l">紹介者コード</div><div class="v">{{ $agent->code }}</div><div class="d"><a href="{{ route('agent.urls') }}">紹介URLを見る</a></div></div>
  </div>
  <div style="height:16px"></div>
  @include('dashboard._parts', ['part' => 'coins'])
  @include('dashboard._parts', ['part' => 'charts'])
  <p class="hint">紹介加盟店の完了した決済（完了・過剰入金）を、完了した日時（日本時間）で数えています。円は暗号資産からの換算額（概算）です。報酬の見込みと確定額は「報酬管理」で確認できます。</p>
</x-app>
