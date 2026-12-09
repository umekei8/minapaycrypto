@php
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
    $url = fn (array $over) => $portal->route('payments.index', array_filter(array_merge(request()->only(['currency', 'channel', 'from', 'to', 'q', 'merchant', 'tab']), $over, ['page' => null])));
@endphp
<x-app :portal="$portal" title="取引管理">
  @if ($portal === \App\Support\Portal::Merchant && ($openAlerts = \App\Models\PaymentAlert::open()->forMerchants()->where('merchant_id', auth('merchant')->user()->merchant_id)->with('payment')->latest('id')->limit(5)->get())->isNotEmpty())
    <div class="alert w" style="margin-bottom:12px"><b>確認が必要な取引があります</b>
      @foreach ($openAlerts as $a)<br>{!! $a->badge() !!} <a href="{{ route('merchant.payments.show', $a->payment) }}"><code>{{ $a->payment->public_id }}</code></a> {{ $a->message }}@endforeach
    </div>
  @endif
  <div class="stat">
    @foreach ($tabs as $key => [$label, $n])
      <a href="{{ $url(['tab' => $key === 'all' ? null : $key]) }}" @class(['on' => $f['tab'] === $key])><b>{{ number_format($n) }}</b><span>{{ $label }}</span></a>
    @endforeach
  </div>
  <form class="filters" method="get" action="{{ $portal->route('payments.index') }}">
    @if ($f['tab'] !== 'all')<input type="hidden" name="tab" value="{{ $f['tab'] }}">@endif
    <input type="search" name="q" value="{{ $f['q'] }}" placeholder="決済ID・注文番号" aria-label="決済ID・注文番号">
    @if ($admin)<input name="merchant" value="{{ $f['merchant'] }}" placeholder="加盟店コード" aria-label="加盟店コード" style="width:130px">
      <input name="agent" value="{{ $f['agent'] }}" placeholder="代理店コード" aria-label="代理店コード" style="width:130px">@endif
    <select name="currency" aria-label="通貨"><option value="">通貨：すべて</option>@foreach (PV::COINS as $c)<option @selected($f['currency'] === $c)>{{ $c }}</option>@endforeach</select>
    <select name="channel" aria-label="チャネル"><option value="">チャネル：すべて</option>@foreach (PV::CHANNEL as $k => $l)<option value="{{ $k }}" @selected($f['channel'] === $k)>{{ $l }}</option>@endforeach</select>
 <select name="mode" aria-label="モード"><option value="">モード：すべて</option>@foreach (PV::MODE as $k => $l)<option value="{{ $k }}" @selected($f['mode'] === $k)>{{ $l }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ $f['from'] }}" aria-label="開始日"><span class="hint">〜</span><input type="date" name="to" value="{{ $f['to'] }}" aria-label="終了日">
    <button class="btn" type="submit">絞り込む</button>
    @if (array_filter(\Illuminate\Support\Arr::except($f, ['tab'])))<a class="btn" href="{{ $portal->route('payments.index') }}">クリア</a>@endif
    <span class="sp" style="flex:1"></span><a class="btn" href="{{ $portal->route('payments.csv', array_filter($f, fn ($v, $k) => $v && ! ($k === 'tab' && $v === 'all'), ARRAY_FILTER_USE_BOTH)) }}">CSVダウンロード</a>
  </form>
  @include('payments._table')
  @if ($payments->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $payments->onFirstPage())<a class="btn s" href="{{ $payments->previousPageUrl() }}">← 前へ</a>@endif
      @if ($payments->hasMorePages())<a class="btn s" href="{{ $payments->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">請求額は円、受取数量はお客様が送る暗号資産の数量です（識別用の端数を含みます）。日時は日本時間です。</p>
</x-app>
