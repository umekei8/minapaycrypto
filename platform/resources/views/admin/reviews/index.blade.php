@php
    use App\Models\MerchantApplication as A;
    use App\Models\Merchant as M;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="加盟店審査・変更申請">
  @include('admin.reviews._tabs', ['tab' => 'new'])
  <div class="stat">
    <a href="{{ route('admin.reviews.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (A::STATUS as $k => [$l])
      <a href="{{ route('admin.reviews.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>申込日</th><th>申込ID・状態</th><th>店舗名</th><th>種別</th><th>紹介代理店</th><th>担当</th></tr></thead>
    <tbody>
    @forelse ($apps as $a)
      <tr><td>{{ $a->submitted_at?->format('Y-m-d') }}<br><span class="hint">{{ $a->submitted_at?->format('H:i') }}</span></td>
        <td><a href="{{ route('admin.reviews.show', $a) }}"><code>{{ $a->public_id }}</code></a><br>{!! $a->badge() !!}</td>
        <td>{{ $a->store_name }}<br><span class="hint">{{ $a->company }}</span></td>
        <td>{{ M::USAGES[$a->usage] ?? $a->usage }}@if ($a->terminal_count)<br><span class="hint">端末 {{ $a->terminal_count }}台</span>@endif</td>
        <td>{{ $a->agent?->code ?? '—' }}</td>
        <td>{{ $admins[$a->assignee_id] ?? '—' }}</td></tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">申込はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($apps->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $apps->onFirstPage())<a class="btn s" href="{{ $apps->previousPageUrl() }}">← 前へ</a>@endif
      @if ($apps->hasMorePages())<a class="btn s" href="{{ $apps->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">審査は「書類確認 → 審査（反社・業種） → 契約・アカウント発行」の3ステップです。Web フォームからの申込をここで扱います（Admin からの代理登録は、審査済みとしてすぐに加盟店になります）。</p>
</x-app>
