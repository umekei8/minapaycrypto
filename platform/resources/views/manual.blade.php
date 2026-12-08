@php($n = 0)
<x-app :portal="$portal" :title="$m['title']">
  <p>{{ $m['intro'] }}</p>
  <div class="f" style="max-width:360px"><input type="search" placeholder="マニュアルを検索" aria-label="マニュアルを検索" data-msearch></div>
  <div class="card" style="margin:12px 0"><h3>目次</h3>
    @foreach ($m['secs'] as [$sec, $items])
      <p style="margin:6px 0"><b>{{ $sec }}</b>：@foreach ($items as [$t])<a href="#man-{{ ++$n }}">{{ $t }}</a>@if (! $loop->last)・@endif @endforeach</p>
    @endforeach
  </div>
  @php($n = 0)
  @foreach ($m['secs'] as [$sec, $items])
    <h2>{{ $sec }}</h2>
    @foreach ($items as [$t, $route, $steps])
      <section class="card msec" id="man-{{ ++$n }}" style="margin-bottom:12px"><div class="row"><h3 style="margin:0">{{ $t }}</h3><span class="sp" style="flex:1"></span>
        @if ($route && Route::has($route))<a class="btn s" href="{{ route($route) }}">この画面を開く</a>@endif</div>
        <ol style="margin-bottom:0">@foreach ($steps as $s)<li>{{ $s }}</li>@endforeach</ol></section>
    @endforeach
  @endforeach
  <div class="card"><h3>困ったときは</h3><p style="margin:0">サポート窓口：{{ config('operator.support_email') }}</p></div>
</x-app>
