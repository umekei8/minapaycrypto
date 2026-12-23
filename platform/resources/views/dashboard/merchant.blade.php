@php
    use App\Services\Dashboard\Stats;
    use App\Support\PaymentView as PV;
    $change = Stats::change($s['count'], $s['prev_count']);
@endphp
<x-app :portal="$portal" title="ダッシュボード">
  <link rel="stylesheet" href="{{ asset('css/portal-extra.css') }}?v={{ filemtime(public_path('css/portal-extra.css')) }}">
  @if ($setup)
    <section class="card setup" aria-labelledby="setupT">
      <div class="row" style="align-items:center;margin-bottom:6px"><h3 id="setupT" style="margin:0">はじめにやること</h3><span class="sp" style="flex:1"></span>
        <form method="post" action="{{ route('merchant.setup.hide') }}" style="margin:0">@csrf<button class="btn s" type="submit">閉じる</button></form></div>
      <p class="hint" style="margin:0 0 6px">決済を受け付けるまでの準備です。①ウォレット登録@if (collect($setup)->contains(fn ($st) => $st[0] === 'terminal'))と③端末のアクティベート@endifが終わると、この欄は表示されなくなります。</p>
      <ol>
        @foreach ($setup as $i => [$key, $title, $detail, $done, $label, $url])
          <li data-setup="{{ $key }}"><span @class(['st', 'ok' => $done, 'todo' => ! $done && $key !== 'totp'])>{{ $done ? '完了' : ($key === 'totp' ? '任意' : '未完了') }}</span>
            <span class="tx"><b>{{ ['①', '②', '③', '④'][$i] ?? '' }} {{ $title }}</b><span>{{ $detail }}</span></span>
            <a @class(['btn', 's', 'p' => ! $done && $key !== 'totp']) href="{{ $url }}">{{ $label }}</a></li>
        @endforeach
      </ol>
    </section>
  @endif
  @if ($s['detected'])
    <div class="alert w" style="margin-bottom:12px">承認待ちの決済が{{ $s['detected'] }}件あります。<a href="{{ route('merchant.payments.index', ['tab' => 'detected']) }}">確認する</a></div>
  @endif
  @if ($unmatched)
    <div class="alert w" style="margin-bottom:12px">どの決済とも照合できない入金が{{ $unmatched }}件あります（運営で確認しています）。<a href="{{ route('merchant.unmatched.index') }}">確認する</a></div>
  @endif
  @include('partials.merchant-alerts', ['alerts' => $alerts])
  <div class="grid g4">
    <div class="card kpi" style="margin:0"><div class="l">本日の決済（完了）</div><div class="v">{{ number_format($s['today_count']) }}件</div><div class="d">売上 {{ PV::yen($s['today_jpy']) }}<span class="hint">（請求額の合計）</span></div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月の決済件数（完了）</div><div class="v">{{ number_format($s['count']) }}件</div><div class="d">売上 {{ PV::yen($s['month_jpy']) }}（請求額の合計）<br>@if ($change)前月同期比 {{ $change }}@else前月同期 {{ number_format($s['prev_count']) }}件@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月の受取総額（現在レート）</div><div class="v">≒ {{ PV::yen($s['total_yen']) }}</div><div class="d">受け取った暗号資産を現在のレートで円に換算</div></div>
    <div class="card kpi" style="margin:0"><div class="l">承認待ち・返金（対応中）</div><div class="v">{{ $s['detected'] }}件・{{ $pendingRefunds }}件</div><div class="d"><a href="{{ route('merchant.payments.index', ['tab' => 'detected']) }}">取引管理へ</a>　<a href="{{ route('merchant.refunds.index', ['status' => 'pending']) }}">返金管理へ</a></div></div>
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
  <p class="hint">決済件数・受取数量は完了した決済（完了・過剰入金）を、完了した日時（日本時間）で数えています。売上は完了した決済の請求額（円）の合計、受取総額は受け取った暗号資産の現在レートでの換算額（概算）です。利用料は<a href="{{ route('merchant.fee-invoices.index') }}">利用料・請求書</a>、キャッシュバックは<a href="{{ route('merchant.cashback.index') }}">キャッシュバック</a>（いずれも月ごと）でご確認いただけます。</p>
</x-app>
