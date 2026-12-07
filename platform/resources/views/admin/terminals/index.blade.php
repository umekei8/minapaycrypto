@php $portal = \App\Support\Portal::Admin; $all = $counts->sum(); @endphp
<x-app :portal="$portal" title="端末管理">
  <div class="stat">
    <a href="{{ route('admin.terminals.index', array_filter(['q' => $q])) }}" @class(['on' => ! $status])><b>{{ $all }}</b><span>すべて</span></a>
    @foreach (\App\Models\Terminal::STATUS as $k => [$label])
      <a href="{{ route('admin.terminals.index', array_filter(['status' => $k, 'q' => $q])) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $label }}</span></a>
    @endforeach
  </div>
  <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <input type="search" name="q" value="{{ $q }}" placeholder="端末番号・シリアル・加盟店コード" aria-label="検索"><button class="btn" type="submit">検索</button></form>
  <div class="tw"><table>
    <thead><tr><th>端末番号</th><th>シリアル</th><th>設置加盟店</th><th>設置場所</th><th>アクティベート日</th><th>最終通信</th><th>アプリ版</th><th>状態</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($terminals as $t)
      <tr><td><a href="{{ route('admin.terminals.show', $t) }}">{{ $t->device_no }}</a></td><td><code>{{ $t->serial }}</code></td>
        <td>{{ $t->merchant?->code }} {{ $t->merchant?->store_name ?? '—' }}</td><td>{{ $t->location ?: '—' }}</td>
        <td>{{ $t->activated_at?->format('Y-m-d') ?? '—' }}</td><td>{{ $t->last_heartbeat_at?->diffForHumans() ?? '—' }}</td><td>{{ $t->app_version ?? '—' }}</td>
        <td>{!! $t->statusBadge() !!}</td><td class="act"><a class="btn s" href="{{ route('admin.terminals.show', $t) }}">詳細</a></td></tr>
    @empty
      <tr><td colspan="9" class="hint" style="text-align:center;padding:20px">端末はまだありません（加盟店が端末をアクティベートすると表示されます）。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($terminals->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $terminals->onFirstPage())<a class="btn s" href="{{ $terminals->previousPageUrl() }}">← 前へ</a>@endif
      @if ($terminals->hasMorePages())<a class="btn s" href="{{ $terminals->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
