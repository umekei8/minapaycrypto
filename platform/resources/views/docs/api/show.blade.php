@php
    use Illuminate\Support\HtmlString;
    // Small builders shared by the pages (rows are plain text; values are escaped here).
    $ep = fn (string $m, string $path, string $desc) => new HtmlString('<div class="ep"><span class="mth '.strtolower($m).'">'.e($m).'</span><code>'.e($path).'</code><span class="hint">'.e($desc).'</span></div>');
    $table = function (array $head, array $rows, int $codeCols = 1) {
        $h = '<div class="tw"><table><thead><tr>'.collect($head)->map(fn ($x) => '<th>'.e($x).'</th>')->implode('').'</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>'.collect($r)->values()->map(fn ($x, $i) => '<td>'.($i < $codeCols ? '<code>'.e($x).'</code>' : e($x)).'</td>')->implode('').'</tr>';
        }

        return new HtmlString($h.'</tbody></table></div>');
    };
    $fields = fn (array $rows) => $table(['フィールド', '型', '説明'], $rows);
    $params = fn (array $rows) => $table(['パラメータ', '型', '必須', '説明'], array_map(fn ($r) => [$r[0], $r[1], $r[2] ? '必須' : '任意', $r[3]], $rows));
    $pre = fn (string $s) => new HtmlString('<pre style="white-space:pre-wrap;word-break:break-all">'.e($s).'</pre>');
@endphp
<x-layouts.base :portal="\App\Support\Portal::Merchant" :title="$pages[$page].'｜APIリファレンス'" :public="true">
<div class="shell app">
  <nav class="side" aria-label="APIリファレンス">
    <h4>API リファレンス（v1）</h4>
    @foreach ($pages as $slug => $label)
      <a href="{{ route('docs.api', $slug) }}" @class(['on' => $slug === $page]) @if ($slug === $page) aria-current="page" @endif><span>{{ $label }}</span></a>
    @endforeach
  </nav>
  <main class="apidoc">
    <h1>{{ $pages[$page] }}</h1>
    @include('docs.api.pages.'.$page)
  </main>
</div>
</x-layouts.base>
