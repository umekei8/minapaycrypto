@php($n = 0)
<x-app :portal="$portal" :title="$m['title']">
  <p>{{ $m['intro'] }}</p>
  <div class="f" style="max-width:360px"><input type="search" placeholder="マニュアルを検索" aria-label="マニュアルを検索" data-msearch></div>
  <nav class="card" id="man-toc" style="margin:12px 0" aria-label="目次"><h3>目次</h3>
    @foreach ($m['secs'] as [$sec, $items])
      <p style="margin:6px 0"><b>{{ $sec }}</b>：@foreach ($items as [$t])<a href="#man-{{ ++$n }}">{{ $t }}</a>@if (! $loop->last)・@endif @endforeach</p>
    @endforeach
  </nav>
  @php($n = 0)
  @foreach ($m['secs'] as [$sec, $items])
    <h2>{{ $sec }}</h2>
    @foreach ($items as $item)
      @php([$t, $route, $steps] = $item)
      @php($img = isset($item[3]) ? 'img/manual/'.$portal->value.'/'.$item[3].'.webp' : null)
      <section class="card msec" id="man-{{ ++$n }}" style="margin-bottom:12px"><div class="row"><h3 style="margin:0">{{ $t }}</h3><span class="sp" style="flex:1"></span>
        @if ($route && Route::has($route))<a class="btn s" href="{{ route($route) }}">この画面を開く</a>@endif</div>
        @if ($img)
          <a href="{{ asset($img) }}" target="_blank" rel="noopener" title="クリックで拡大（新しいタブで開きます）" style="display:block;margin:12px 0 4px;max-width:880px">
            <img src="{{ asset($img) }}" alt="{{ $t }}の画面" width="1280" height="800" loading="lazy" decoding="async" style="display:block;width:100%;height:auto;border:1px solid var(--line);border-radius:8px">
          </a>
          <p class="hint" style="margin:0 0 8px">画面はデモデータでの表示例です。画像をクリックすると拡大して表示します。</p>
        @endif
        <ol style="margin-bottom:0">@foreach ($steps as $s)<li>{{ $s }}</li>@endforeach</ol>
        <p style="margin:8px 0 0;text-align:right"><a class="hint" href="#man-toc">目次へ戻る</a></p></section>
    @endforeach
  @endforeach
  <div class="card"><h3>困ったときは</h3><p style="margin:0">サポート窓口：{{ config('operator.support_email') }}</p></div>
</x-app>
