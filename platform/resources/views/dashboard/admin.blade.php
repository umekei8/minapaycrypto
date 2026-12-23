@php
    use App\Models\PaymentAlert as A;
    use App\Services\Dashboard\Stats;
    $change = Stats::change($s['count'], $s['prev_count']);
    $openAlerts = $alerts->sum();
    // Every item as [label, url, count, show count]; the box at the top lists only those with something to do.
    $items = collect([[ '承認アラート（未処理）', route('admin.alerts.index'), $openAlerts, true], ['承認待ちの決済', route('admin.payments.index', ['tab' => 'detected']), $s['detected'], true]])
        ->concat(collect($todo)->map(fn ($t) => [$t[0], $t[1], $t[2], ! str_contains($t[0], '月末レート')]));
    $due = $items->filter(fn ($i) => $i[2] > 0);
@endphp
<x-app :portal="$portal" title="ダッシュボード">
  <section class="card" style="margin-bottom:16px" aria-labelledby="todoT" data-todo>
    <h3 id="todoT">対応が必要なもの @if ($due->isNotEmpty())<span class="b w">{{ $due->count() }}項目</span>@endif</h3>
    @if ($due->isEmpty())
      <p style="margin:0" data-todo-none>対応が必要なものはありません。</p>
    @else
      <ul style="margin:0;padding-left:18px;line-height:2">
        @foreach ($due as [$label, $url, $n, $showCount])
          <li><a href="{{ $url }}" style="font-weight:600">{{ $label }}@if ($showCount) {{ number_format($n) }}件@endif</a></li>
        @endforeach
      </ul>
    @endif
    <details style="margin-top:8px"><summary class="hint" style="cursor:pointer">すべての項目を表示（0件を含む）</summary>
      <ul style="margin:6px 0 0;padding-left:18px;line-height:2">
        @foreach ($items as [$label, $url, $n, $showCount])
          <li @if (! $n) class="hint" @endif><a href="{{ $url }}">{{ $label }}@if ($showCount) {{ number_format($n) }}件@endif</a></li>
        @endforeach
      </ul></details>
  </section>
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
    @include('dashboard._parts', ['part' => 'hours'])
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
