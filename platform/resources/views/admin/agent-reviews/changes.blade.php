@php
    use App\Models\AgentChangeRequest as C;
@endphp
<x-app :portal="$portal" title="代理店審査">
  @include('admin.agent-reviews._tabs', ['tab' => 'changes'])
  <div class="stat">
    <a href="{{ route('admin.agent-changes.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (C::STATUS as $k => [$l])
      <a href="{{ route('admin.agent-changes.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>申請日時</th><th>代理店</th><th>項目</th><th>状態</th><th>処理者</th></tr></thead>
    <tbody>
    @forelse ($changes as $c)
      <tr><td><a href="{{ route('admin.agent-changes.show', $c) }}">{{ $c->created_at->format('Y-m-d H:i') }}</a></td>
        <td>{{ $c->agent->code }}<br><span class="hint">{{ $c->agent->company }}</span></td>
        <td style="white-space:normal">{{ $c->summary() }}</td><td>{!! $c->badge() !!}</td><td>{{ $admins[$c->decided_by] ?? '—' }}</td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:20px">変更申請はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($changes->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $changes->onFirstPage())<a class="btn s" href="{{ $changes->previousPageUrl() }}">← 前へ</a>@endif
      @if ($changes->hasMorePages())<a class="btn s" href="{{ $changes->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">代理店が代理店情報から申請した変更です。承認すると代理店情報にすぐ反映し、代理店にメールで知らせます。振込口座の変更は、反映後に確定する精算から使います。</p>
</x-app>
