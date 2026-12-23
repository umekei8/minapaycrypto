@php
    use App\Models\PaymentAlert as A;
    use App\Services\Dashboard\Stats;
    $change = Stats::change($s['count'], $s['prev_count']);
    $openAlerts = $alerts->sum();
@endphp
<x-app :portal="$portal" title="ダッシュボード">
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">今月の決済件数（完了）</div><div class="v">{{ number_format($s['count']) }}件</div><div class="d">@if ($change)前月同期比 {{ $change }}@else前月同期 {{ number_format($s['prev_count']) }}件@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月の受取総額（現在レート）</div><div class="v">≒ {{ \App\Support\PaymentView::yen($s['total_yen']) }}</div><div class="d">下の通貨別の合計</div></div>
    <div class="card kpi" style="margin:0"><div class="l">稼働加盟店</div><div class="v">{{ number_format($merchantCounts['active'] ?? 0) }}店</div><div class="d">停止中 {{ number_format($merchantCounts['suspended'] ?? 0) }}店・稼働端末 {{ number_format($activeTerminals) }}台</div></div>
    <div class="card kpi" style="margin:0"><div class="l">未対応アラート</div><div class="v">@if ($openAlerts)<span style="color:var(--red)">{{ $openAlerts }}件</span>@else 0件@endif</div>
      <div class="d">@if ($openAlerts){{ collect($alerts)->map(fn ($n, $t) => (A::TYPES[$t][0] ?? $t).$n)->implode('・') }}@else なし @endif</div></div>
  </div>
  <div style="height:16px"></div>
  @include('dashboard._parts', ['part' => 'coins', 'coinTitle' => '今月の受取数量（全加盟店・通貨別）'])
  @include('dashboard._parts', ['part' => 'charts'])
  <div class="sec">
    @include('dashboard._parts', ['part' => 'channels'])
    <div class="card"><h3>対応が必要なもの</h3><ul style="margin:0;padding-left:18px;line-height:2">
      <li><a href="{{ route('admin.alerts.index') }}">承認アラート（未処理） {{ $openAlerts }}件</a></li>
      <li><a href="{{ route('admin.payments.index', ['tab' => 'detected']) }}">承認待ちの決済 {{ $s['detected'] }}件</a></li>
      @foreach ($todo as [$label, $url, $n])
        <li @if (! $n) class="hint" @endif><a href="{{ $url }}">{{ $label }}</a>@if (! str_contains($label, '月末レート')) {{ $n }}件@endif</li>
      @endforeach
    </ul></div>
  </div>
  @if (auth('admin')->user()->hasRole('super', 'admin', 'accounting'))
    <h2>収益サマリー（運営・{{ \App\Models\MonthClose::label($revenue['period']) }}分）</h2>
    <div class="grid g4">
      <div class="card kpi" style="margin:0"><div class="l">売上（税込）</div><div class="v">{{ \App\Support\PaymentView::signedYen($revenue['sales_total']) }}</div><div class="d">利用料・端末・加盟金{{ $revenue['confirmed']['fee'] ? '' : '（利用料は未確定）' }}</div></div>
      <div class="card kpi" style="margin:0"><div class="l">支払・原価</div><div class="v">{{ \App\Support\PaymentView::signedYen($revenue['costs_total']) }}</div><div class="d">代理店報酬・キャッシュバック</div></div>
      <div class="card kpi" style="margin:0"><div class="l">差引（粗利）</div><div class="v">{{ \App\Support\PaymentView::signedYen($revenue['gross']) }}</div><div class="d">&nbsp;</div></div>
      <div class="card kpi" style="margin:0"><div class="l">未回収</div><div class="v" @if ($revenue['unpaid'] > 0) style="color:var(--red)" @endif>{{ \App\Support\PaymentView::yen($revenue['unpaid']) }}</div><div class="d"><a href="{{ route('admin.revenue') }}">収益管理へ</a></div></div>
    </div>
  @endif
  <h2>最新の取引</h2>
  @include('payments._table', ['payments' => $latest])
  <p class="hint">決済件数・受取数量は完了した決済（完了・過剰入金）を、完了した日時（日本時間）で数えています。円は暗号資産からの換算額（概算）です。</p>
</x-app>
