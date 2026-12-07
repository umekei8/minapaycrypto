@php
    use App\Models\PaymentAlert as A;
    $portal = \App\Support\Portal::Admin;
    $link = fn (array $q) => route('admin.alerts.index', array_filter($q + ['type' => $type]));
@endphp
<x-app :portal="$portal" title="承認アラート">
  <div class="stat">
    <a href="{{ $link(['tab' => 'open']) }}" @class(['on' => $tab === 'open'])><b>{{ $counts['open'] ?? 0 }}</b><span>未処理</span></a>
    <a href="{{ $link(['tab' => 'resolved']) }}" @class(['on' => $tab === 'resolved'])><b>{{ $counts['resolved'] ?? 0 }}</b><span>対応済</span></a>
    <a href="{{ $link(['tab' => 'all']) }}" @class(['on' => $tab === 'all'])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
  </div>
  <form class="filters" method="get"><input type="hidden" name="tab" value="{{ $tab }}">
    <select name="type" aria-label="種類" onchange="this.form.submit()"><option value="">種類：すべて</option>@foreach (A::TYPES as $k => [$l])<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach</select>
    <noscript><button class="btn" type="submit">絞り込む</button></noscript></form>
  <div class="tw"><table>
    <thead><tr><th>発生日時</th><th>種類・状態</th><th>決済ID・加盟店</th><th>内容</th><th class="n">操作</th></tr></thead>
    <tbody>
    @forelse ($alerts as $a)
      <tr><td>{{ $a->raised_at->format('Y-m-d') }}<br><span class="hint">{{ $a->raised_at->format('H:i') }}</span></td>
        <td>{!! $a->badge() !!}<br>@if ($a->status === 'open')<span class="b r">未処理</span>@else<span class="b ok">対応済</span>@endif</td>
        <td>@if ($a->payment)<a href="{{ route('admin.payments.show', $a->payment) }}"><code>{{ $a->payment->public_id }}</code></a><br><span class="hint">{{ $a->merchant?->code }} {{ $a->merchant?->store_name }}</span>@else<span class="hint">全体（{!! \App\Support\PaymentView::coinIcon($a->currency) !!}{{ $a->currency }}）</span>@endif</td>
        <td style="white-space:normal;min-width:260px">{{ $a->message }}@if ($a->status === 'resolved')<br><span class="hint">対応：{{ $a->resolution }}（{{ $a->resolved_at?->format('m-d H:i') }}）</span>@endif</td>
        <td class="act">@if ($canResolve && $a->status === 'open')<form method="post" action="{{ route('admin.alerts.resolve', $a) }}" data-confirm="このアラートを対応済にする" data-reason>@csrf<button class="btn s" type="submit">対応済にする</button></form>@endif</td></tr>
    @empty
      <tr><td colspan="5" class="hint" style="text-align:center;padding:20px">{{ $tab === 'open' ? '未処理のアラートはありません。' : 'アラートはありません。' }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($alerts->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $alerts->onFirstPage())<a class="btn s" href="{{ $alerts->previousPageUrl() }}">← 前へ</a>@endif
      @if ($alerts->hasMorePages())<a class="btn s" href="{{ $alerts->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">承認遅延・不足入金・過剰入金・期限後入金は加盟店の画面にも表示し、加盟店にメールで知らせます。監視エラーは Admin だけに表示し、接続が戻ると自動で対応済になります。決済が完了すると、承認遅延と不足入金のアラートは自動で対応済になります。</p>
</x-app>
