@php
    use App\Models\TerminalShipment as S;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="出荷指示（加盟店向け）">
  <div class="row" style="margin-bottom:10px"><span class="hint">加盟店の審査が完了すると（端末を使う加盟店のみ）、紹介代理店への出荷指示が自動で作られ、代理店にメールで届きます。紹介代理店がない加盟店は、運営の在庫から出荷します。</span>
    <span class="sp" style="flex:1"></span>@if ($canEdit)<a class="btn p" href="{{ route('admin.shipping.create') }}">＋ 出荷指示を作成</a>@endif</div>
  <div class="stat">
    <a href="{{ route('admin.shipping.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (S::STATUS as $k => [$l])<a href="{{ route('admin.shipping.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>@endforeach
    <a href="{{ route('admin.shipping.index', ['status' => 'overdue']) }}" @class(['on' => $status === 'overdue'])><b>{{ $overdue }}</b><span>期限超過</span></a>
  </div>
  <div class="tw"><table>
    <thead><tr><th>指示日</th><th>指示番号</th><th>加盟店</th><th>出荷元</th><th class="n">台数</th><th>出荷期限</th><th>出荷登録</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($list as $s)
      <tr><td>{{ $s->created_at->format('Y-m-d') }}</td><td><a href="{{ route('admin.shipping.show', $s) }}"><code>{{ $s->number }}</code></a></td>
        <td>{{ $s->merchant->store_name }}<br><span class="hint">{{ $s->merchant->code }}</span></td><td>{{ $s->agent ? $s->agent->code.' '.$s->agent->company : '運営（直販）' }}</td>
        <td class="n">{{ $s->quantity }}</td><td>{{ $s->due_on->format('Y-m-d') }}</td>
        <td>{{ $s->shipped_on ? $s->shipped_on->format('Y-m-d').' '.$s->carrier.' '.($s->tracking_no ?? '') : '未登録' }}</td><td>{!! $s->badge() !!}</td></tr>
    @empty
      <tr><td colspan="8" class="hint" style="text-align:center;padding:20px">出荷指示はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($list->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $list->onFirstPage())<a class="btn s" href="{{ $list->previousPageUrl() }}">← 前へ</a>@endif
      @if ($list->hasMorePages())<a class="btn s" href="{{ $list->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
