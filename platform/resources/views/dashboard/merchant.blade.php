@php
    use App\Services\Dashboard\Stats;
    use App\Support\PaymentView as PV;
    $change = Stats::change($s['count'], $s['prev_count']);
@endphp
<x-app :portal="$portal" title="ダッシュボード">
  @if ($s['detected'])
    <div class="alert w" style="margin-bottom:12px">承認待ちの決済が{{ $s['detected'] }}件あります。<a href="{{ route('merchant.payments.index', ['tab' => 'detected']) }}">確認する</a></div>
  @endif
  @if ($unmatched)
    <div class="alert w" style="margin-bottom:12px">どの決済とも照合できない入金が{{ $unmatched }}件あります（運営で確認しています）。<a href="{{ route('merchant.unmatched.index') }}">確認する</a></div>
  @endif
  @if ($alerts->isNotEmpty())
    <div class="alert w" style="margin-bottom:12px"><b>確認が必要な取引があります</b>
      @foreach ($alerts as $a)<br>{!! $a->badge() !!} <a href="{{ route('merchant.payments.show', $a->payment) }}"><code>{{ $a->payment->public_id }}</code></a> {{ $a->message }}@endforeach
    </div>
  @endif
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">今月の決済件数（完了）</div><div class="v">{{ number_format($s['count']) }}件</div><div class="d">@if ($change)前月同期比 {{ $change }}@else前月同期 {{ number_format($s['prev_count']) }}件@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月の受取総額（現在レート）</div><div class="v">≒ {{ PV::yen($s['total_yen']) }}</div><div class="d">下の通貨別の合計</div></div>
    <div class="card kpi" style="margin:0"><div class="l">承認待ち</div><div class="v">{{ $s['detected'] }}件</div><div class="d"><a href="{{ route('merchant.payments.index', ['tab' => 'detected']) }}">取引管理へ</a></div></div>
    <div class="card kpi" style="margin:0"><div class="l">返金（対応中）</div><div class="v">{{ $pendingRefunds }}件</div><div class="d"><a href="{{ route('merchant.refunds.index', ['status' => 'pending']) }}">返金管理へ</a></div></div>
  </div>
  <div style="height:16px"></div>
  @include('dashboard._parts', ['part' => 'coins'])
  @include('dashboard._parts', ['part' => 'charts'])
  <div class="sec">
    @include('dashboard._parts', ['part' => 'channels'])
    @include('dashboard._parts', ['part' => 'hours'])
  </div>
  <h2>最新の取引</h2>
  @include('payments._table', ['payments' => $latest])
  <p class="hint">決済件数・受取数量は完了した決済（完了・過剰入金）を、完了した日時（日本時間）で数えています。円は暗号資産からの換算額（概算）です。利用料・キャッシュバックの見込みは、月次請求の機能と合わせて表示します。</p>
</x-app>
