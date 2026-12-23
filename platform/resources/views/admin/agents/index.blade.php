@php
    use App\Models\Agent as A;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="代理店管理">
  <div class="row" style="margin-bottom:10px"><span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.agents.csv', array_filter(['status' => $status, 'rank' => $rank])) }}">CSVダウンロード</a>
    @if ($canEdit)<a class="btn p" href="{{ route('admin.agents.create') }}">＋ 代理店を代理登録</a>@endif</div>
  <div class="stat">
    <a href="{{ route('admin.agents.index', array_filter(['rank' => $rank])) }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (A::STATUS as $k => [$l])<a href="{{ route('admin.agents.index', array_filter(['status' => $k, 'rank' => $rank])) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>@endforeach
  </div>
  <p class="hint" style="margin:0 0 8px">今月の新規登録 <b>{{ $joinedMonth }}</b> 件。状態：<b>稼働中</b>＝利用中、<b>加盟金入金待ち</b>＝承認済みで加盟金の入金確認前（機能は使えません）、<b>停止中</b>＝運営が一時停止（代理店詳細から再開できます）。</p>
  <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <select name="rank" aria-label="ランク" onchange="this.form.submit()"><option value="">ランク：すべて</option>@foreach ($ranks as $r)<option value="{{ $r->id }}" @selected($rank === $r->id)>{{ $r->code }} {{ $r->name }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">絞り込む</button></noscript></form>
  <div class="tw"><table>
    <thead><tr><th>代理店コード</th><th>代理店名</th><th>ランク</th><th class="n">紹介加盟店</th><th>登録日</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($agents as $a)
      <tr><td><a href="{{ route('admin.agents.show', $a) }}"><code>{{ $a->code }}</code></a></td><td>{{ $a->company }}</td><td>{{ $a->rank?->code }} {{ $a->rank?->name }}</td>
        <td class="n">{{ $a->merchants_count }}</td><td>{{ $a->created_at->format('Y-m-d') }}</td><td>{!! $a->badge() !!}</td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">代理店はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($agents->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $agents->onFirstPage())<a class="btn s" href="{{ $agents->previousPageUrl() }}">← 前へ</a>@endif
      @if ($agents->hasMorePages())<a class="btn s" href="{{ $agents->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
