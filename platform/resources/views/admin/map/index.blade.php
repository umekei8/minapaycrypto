@php
    use App\Models\Merchant;
    use App\Services\Marketing\LiveMap;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
    $pmax = max(1, collect($s['points'])->max('count') ?? 1);
    $label = ['hour' => '直近60分', 'today' => '今日', 'month' => '今月'][$period];
    $hbars = function (array $rows) use ($s) {
        $mx = max(1, max($rows ?: [0]));
        $out = '';
        foreach ($rows as $k => $n) {
            $out .= '<div class="hbar"><span>'.e($k).'</span><div class="bar"><i style="width:'.round($n / $mx * 100, 1).'%"></i></div><span style="text-align:right">'
                .number_format($n).'件（'.round($n / max(1, $s['count']) * 100).'%）</span></div>';
        }

        return $out;
    };
    $regions = collect($s['regions']);
    $top = $regions->take(5)->all() + ($regions->count() > 5 ? ['その他' => $regions->slice(5)->sum()] : []);
    $hv = array_slice($s['hours'], 6, 18);
    $hmax = max(1, max($hv));
@endphp
<x-app :portal="$portal" title="マーケティング（Live MAP）">
  <form class="filters" method="get">
    <select name="period" aria-label="期間" onchange="this.form.submit()">@foreach (LiveMap::PERIODS as $k => $v)<option value="{{ $k }}" @selected($k === $period)>{{ $v }}</option>@endforeach</select>
    <select name="currency" aria-label="通貨" onchange="this.form.submit()"><option value="">全通貨</option>@foreach (PV::coins() as $c)<option @selected($c === $currency)>{{ $c }}</option>@endforeach</select>
    <select name="industry" aria-label="業種" onchange="this.form.submit()"><option value="">全業種</option>@foreach (Merchant::INDUSTRIES as $k => $v)<option value="{{ $k }}" @selected($k === $industry)>{{ $v }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">表示</button></noscript><span class="sp"></span>
    <a class="btn s" href="{{ route('admin.map.csv', array_filter(['period' => $period, 'currency' => $currency, 'industry' => $industry])) }}">CSVダウンロード</a>
  </form>
  <div class="sec" style="grid-template-columns:minmax(0,1.6fr) minmax(0,1fr)" @if ($period === 'hour') data-reload-every="60" @endif>
    <div class="card">
      <div class="map"><svg viewBox="0 0 {{ $geo['w'] }} {{ $geo['h'] }}" role="img" aria-label="都道府県別の決済件数（{{ $label }}）">
        @foreach ($geo['prefectures'] as $p)<path class="land" d="{{ $p['d'] }}"><title>{{ $p['name'] }}：{{ $s['regions'][$p['name']] ?? 0 }}件</title></path>@endforeach
        @foreach ($s['points'] as $pt)
          @php($r = round(4 + 14 * sqrt($pt['count'] / $pmax), 1))
          @if ($pt['recent'])<circle class="ring" cx="{{ $pt['at'][0] }}" cy="{{ $pt['at'][1] }}" r="{{ $r }}"></circle>@endif
          <circle class="pt" cx="{{ $pt['at'][0] }}" cy="{{ $pt['at'][1] }}" r="{{ $r }}"><title>{{ $pt['name'] }}：{{ $pt['count'] }}件</title></circle>
        @endforeach
      </svg></div>
      <p class="hint" style="margin:8px 0 0">赤い点：加盟店の登録住所（都道府県）で完了した決済（{{ $label }}・{{ number_format($s['count']) }}件）。点の大きさ＝件数、波紋＝直近10分に決済あり。お客様の位置ではありません。@if ($period === 'hour')60秒ごとに自動更新します。@endif</p>
      <p class="hint" style="margin:4px 0 0;font-size:11px">地図：{{ $geo['source'] }}</p>
    </div>
    <div>
      <div class="card"><h3>地域別（{{ $label }}・件数）</h3>@if ($s['count']){!! $hbars($top) !!}@else<p class="hint" style="margin:0">この期間の完了した決済はありません。</p>@endif
        @if (isset($s['regions']['不明']))<p class="hint" style="margin:6px 0 0">「不明」は住所から都道府県を読み取れない加盟店です（住所を都道府県名から登録すると地図に出ます）。</p>@endif</div>
      <div class="card"><h3>通貨別（{{ $label }}）</h3>
        @forelse ($s['coins'] as $c => $v)<div class="hbar"><span>{!! PV::coinIcon($c) !!}{{ $c }}</span><div class="bar"><i style="width:{{ round($v['count'] / max(1, collect($s['coins'])->max('count')) * 100, 1) }}%"></i></div><span style="text-align:right">{{ number_format($v['count']) }}件・{{ PV::yen($v['yen']) }}</span></div>
        @empty<p class="hint" style="margin:0">—</p>@endforelse</div>
    </div>
  </div>
  <div class="grid g3" style="margin-top:16px">
    <div class="card" style="margin:0"><h3>業種別（{{ $label }}・件数）</h3>@if ($s['count']){!! $hbars($s['industries']) !!}@else<p class="hint" style="margin:0">—</p>@endif</div>
    <div class="card" style="margin:0"><h3>時間帯別（{{ $label }}・件数）</h3>
      <div class="chart" role="img" aria-label="時間帯別の決済件数">@foreach ($hv as $i => $n)<div style="height:{{ round($n / $hmax * 100, 1) }}%" title="{{ $i + 6 }}時台：{{ $n }}件"></div>@endforeach</div>
      <div class="axis">@foreach ($hv as $i => $n)<span>{{ ($i + 6) % 3 === 0 ? $i + 6 : '' }}</span>@endforeach</div>
      @if (($early = array_sum(array_slice($s['hours'], 0, 6))) > 0)<p class="hint" style="margin:6px 0 0">0〜5時台の {{ $early }} 件はグラフに含みません。</p>@endif</div>
    <div class="card" style="margin:0"><h3>分析指標（{{ $label }}）</h3><dl class="kv">
      <dt>平均決済額</dt><dd>{{ $s['average'] !== null ? PV::yen($s['average']) : '—' }}</dd>
      <dt>リピート率（同一ウォレット）</dt><dd>{{ $s['repeat_rate'] !== null ? round($s['repeat_rate'] * 100).'%' : '—' }}<span class="hint">（{{ number_format($s['wallets']) }}ウォレット中）</span></dd>
      <dt>新規ウォレット数</dt><dd>{{ number_format($s['new_wallets']) }}</dd>
      <dt>新規加盟店（今月）</dt><dd>{{ number_format($s['new_merchants']) }}店</dd>
    </dl><p class="hint" style="margin:6px 0 0">ウォレットは入金トランザクションの送金元アドレスで数えます（取引所からの送金は同じアドレスになることがあります）。新規＝この期間より前に送金の記録がないアドレス。</p></div>
  </div>
</x-app>
