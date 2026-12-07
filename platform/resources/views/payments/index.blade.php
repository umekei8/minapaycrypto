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
    @if ($admin)<input name="merchant" value="{{ $f['merchant'] }}" placeholder="加盟店コード" aria-label="加盟店コード" style="width:130px">@endif
    <select name="currency" aria-label="通貨"><option value="">通貨：すべて</option>@foreach (PV::COINS as $c)<option @selected($f['currency'] === $c)>{{ $c }}</option>@endforeach</select>
    <select name="channel" aria-label="チャネル"><option value="">チャネル：すべて</option>@foreach (PV::CHANNEL as $k => $l)<option value="{{ $k }}" @selected($f['channel'] === $k)>{{ $l }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ $f['from'] }}" aria-label="開始日"><span class="hint">〜</span><input type="date" name="to" value="{{ $f['to'] }}" aria-label="終了日">
    <button class="btn" type="submit">絞り込む</button>
    @if (array_filter(\Illuminate\Support\Arr::except($f, ['tab'])))<a class="btn" href="{{ $portal->route('payments.index') }}">クリア</a>@endif
  </form>
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>決済ID・状態</th>@if ($admin)<th>加盟店</th>@endif<th>チャネル</th><th class="n">請求額</th><th>受取数量</th><th>承認状況・モード</th></tr></thead>
    <tbody>
    @forelse ($payments as $p)
      <tr>
        <td style="white-space:nowrap">{{ $p->created_at->format('Y-m-d') }}<br><span class="hint">{{ $p->created_at->format('H:i:s') }}</span></td>
        <td><a href="{{ $portal->route('payments.show', $p) }}"><code>{{ $p->public_id }}</code></a><br>{!! PV::badge($p->status) !!}</td>
        @if ($admin)<td>@php($m = $merchants[$p->merchant_id] ?? null){{ $m?->code }} {{ $m?->store_name }}</td>@endif
        <td>{{ PV::CHANNEL[$p->channel] ?? $p->channel }}@if ($p->terminal_id)<br><span class="hint">{{ $terminals[$p->terminal_id] ?? '' }}</span>@endif</td>
        <td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else<span class="hint">未選択</span>@endif</td>
        <td>{!! PV::progress($p) !!}<span class="hint">{{ PV::MODE[$p->mode] ?? $p->mode }}</span></td>
      </tr>
    @empty
      <tr><td colspan="{{ $admin ? 7 : 6 }}" class="hint" style="text-align:center;padding:24px">該当する取引はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($payments->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $payments->onFirstPage())<a class="btn s" href="{{ $payments->previousPageUrl() }}">← 前へ</a>@endif
      @if ($payments->hasMorePages())<a class="btn s" href="{{ $payments->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">請求額は円、受取数量はお客様が送る暗号資産の数量です（識別用の端数を含みます）。日時は日本時間です。</p>
</x-app>
