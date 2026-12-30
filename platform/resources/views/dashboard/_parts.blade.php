{{-- Shared dashboard blocks. Needs $s (Stats::for) and $portal; $coinTitle optional. --}}
@php
    use App\Support\PaymentView as PV;
    $NAME = ['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'SOL' => 'Solana', 'XRP' => 'XRP Ledger', 'JPYC' => 'JPYC', 'USDC' => 'USD Coin', 'USDT' => 'Tether (TRC-20)'];
    $bars = function (array $vals) { $mx = max(1, max($vals)); return array_map(fn ($v) => round($v / $mx * 100, 1), $vals); };
    $daily = $s['daily'];
    $dh = $bars(array_values($daily));
    $dk = array_keys($daily);
    $cc = array_map(fn ($c) => $c['count'], $s['coins']);
    $cmax = max(1, max($cc ?: [0]));
    $chMax = max(1, max($s['channels'] ?: [0]));
    $chTotal = max(1, array_sum($s['channels']));
@endphp
@if ($part === 'coins')
  <h2>{{ $coinTitle ?? '今月の受取数量（通貨別）' }}</h2>
  <div class="grid g5">
    @foreach ($s['coins'] as $c => $v)
      <div class="ccard"><div class="hd"><img src="{{ asset('img/coins/'.strtolower($c).'.png') }}" alt=""><span><b>{{ $c }}</b>@if ($NAME[$c] !== $c) <small>{{ $NAME[$c] }}</small>@endif</span></div>
        <div class="q">{{ PV::amount($v['qty'], $c) }}</div><div class="c">{{ number_format($v['count']) }} 件</div>
        <div class="y">@if ($v['rate'])≒ {{ PV::yen($v['yen']) }}<span class="hint rt">現在レート<br>1 {{ $c }} ≒ {{ PV::yen($v['rate']) }}</span>@else<span class="hint">レート取得待ち</span>@endif</div></div>
    @endforeach
  </div>
  <div class="total"><span>合計（現在レートでの円換算）</span><b>≒ {{ PV::yen($s['total_yen']) }}</b>
    <span class="hint">@if ($s['rate_at']){{ $s['rate_at']->format('Y-m-d H:i') }} 時点の平均レート。@endif暗号資産の価格変動により変わります。@if ($s['missing_rates'])（{{ implode('・', $s['missing_rates']) }} はレートが取れず合計に含みません）@endif</span></div>
@elseif ($part === 'charts')
  <div class="sec">
    <div class="card"><h3>日別の決済件数（直近{{ count($daily) }}日）</h3>
      <div class="chart" role="img" aria-label="日別の決済件数">@foreach ($dh as $i => $h)<div @class(['hl' => $i === count($dh) - 1]) style="height:{{ $h }}%" title="{{ $dk[$i] }}：{{ $daily[$dk[$i]] }}件"></div>@endforeach</div>
      <div class="axis">@foreach ($dk as $i => $d)<span>{{ $i === 0 || $i === count($dk) - 1 || $i % 7 === 0 ? \Illuminate\Support\Carbon::parse($d)->format('n/j') : '' }}</span>@endforeach</div></div>
    <div class="card"><h3>通貨別（今月・件数）</h3>
      @foreach ($s['coins'] as $c => $v)<div class="hbar"><span>{!! PV::coinIcon($c) !!}{{ $c }}</span><div class="bar"><i style="width:{{ round($v['count'] / $cmax * 100, 1) }}%"></i></div><span style="text-align:right">{{ number_format($v['count']) }}件</span></div>@endforeach</div>
  </div>
@elseif ($part === 'channels')
  <div class="card"><h3>チャネル別（今月・件数）</h3>
    @forelse ($s['channels'] as $ch => $n)<div class="hbar"><span>{{ PV::CHANNEL[$ch] ?? $ch }}</span><div class="bar"><i style="width:{{ round($n / $chMax * 100, 1) }}%"></i></div><span style="text-align:right">{{ $n }}件（{{ round($n / $chTotal * 100) }}%）</span></div>
    @empty<p class="hint" style="margin:0">今月の完了した決済はまだありません。</p>@endforelse</div>
@elseif ($part === 'hours')
  @php($hv = array_slice($s['hours'], 6, 18)) {{-- 6:00–23:59 --}}
  <div class="card"><h3>時間帯別（今月・件数）</h3>
    <div class="chart" role="img" aria-label="時間帯別の決済件数">@foreach ($bars($hv) as $i => $h)<div style="height:{{ $h }}%" title="{{ $i + 6 }}時台：{{ $hv[$i] }}件"></div>@endforeach</div>
    <div class="axis">@foreach ($hv as $i => $n)<span>{{ ($i + 6) % 3 === 0 ? $i + 6 : '' }}</span>@endforeach</div>
    @if (($early = array_sum(array_slice($s['hours'], 0, 6))) > 0)<p class="hint" style="margin:6px 0 0">0〜5時台の {{ $early }} 件はグラフに含みません。</p>@endif</div>
@endif
