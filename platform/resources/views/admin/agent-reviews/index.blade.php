@php
    use App\Models\AgentApplication as A;
@endphp
<x-app :portal="$portal" title="代理店審査">
  @include('admin.agent-reviews._tabs', ['tab' => 'new'])
  <p class="hint" style="margin:0 0 8px">新規の申込：今日 <b>{{ $newToday }}</b> 件 ／ 今月 <b>{{ $newMonth }}</b> 件 ／ 先月 <b>{{ $newLastMonth }}</b> 件</p>
  <div class="stat">
    <a href="{{ route('admin.agent-reviews.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (A::STATUS as $k => [$l])
      <a href="{{ route('admin.agent-reviews.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>申込日</th><th>申込ID・状態</th><th>代理店名</th><th>希望ランク</th><th>紹介者</th></tr></thead>
    <tbody>
    @forelse ($apps as $a)
      <tr><td>{{ $a->submitted_at->format('Y-m-d') }}<br><span class="hint">{{ $a->submitted_at->format('H:i') }}</span></td>
        <td><a href="{{ route('admin.agent-reviews.show', $a) }}"><code>{{ $a->public_id }}</code></a><br>{!! $a->badge() !!}</td>
        <td>{{ $a->company }}<br><span class="hint">{{ $a->representative }}</span></td><td>{{ $a->rank->code }} {{ $a->rank->name }}</td>
        <td>{{ $a->referrer?->code ?? '—' }}</td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:20px">申込はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($apps->hasPages())<div style="margin-top:12px">{{ $apps->links() }}</div>@endif
  <p class="hint">Web の代理店申込フォーム（{{ route('agent.apply.create') }}）からの申込と、管理画面での代理入力です。どちらも加盟店審査と同じ3ステップ（書類確認 → 審査 → 契約・アカウント発行）で進め、承認すると代理店コードを発行して代表者にパスワード設定のメールを送ります。</p>
</x-app>
