@php
    use App\Models\MerchantChangeRequest as C;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="加盟店審査・変更申請">
  @include('admin.reviews._tabs', ['tab' => 'changes'])
  <div class="stat">
    <a href="{{ route('admin.reviews.changes.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (C::STATUS as $k => [$l])
      <a href="{{ route('admin.reviews.changes.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>申請日時</th><th>加盟店</th><th>項目</th><th>状態</th><th>処理者</th></tr></thead>
    <tbody>
    @forelse ($changes as $c)
      <tr><td><a href="{{ route('admin.reviews.changes.show', $c) }}">{{ $c->created_at->format('Y-m-d H:i') }}</a></td>
        <td>{{ $c->merchant->code }}<br><span class="hint">{{ $c->merchant->store_name }}</span></td>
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
  <p class="hint">加盟店が加盟店情報から申請した変更です。承認すると加盟店情報にすぐ反映し、加盟店にメールで知らせます。申請中も加盟店は決済を使えます。</p>
</x-app>
