@php use App\Models\Merchant as M; $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="加盟店管理">
  @php $keep = array_filter(\Illuminate\Support\Arr::except($f, 'status')); @endphp
  <div class="stat">
    <a href="{{ route('admin.merchants.index', $keep) }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    <a href="{{ route('admin.merchants.index', ['status' => 'active'] + $keep) }}" @class(['on' => $status === 'active'])><b>{{ $counts['active'] ?? 0 }}</b><span>稼働中</span></a>
    <a href="{{ route('admin.merchants.index', ['status' => 'suspended'] + $keep) }}" @class(['on' => $status === 'suspended'])><b>{{ $counts['suspended'] ?? 0 }}</b><span>停止中</span></a>
    <a href="{{ route('admin.merchants.index', ['status' => 'terminated'] + $keep) }}" @class(['on' => $status === 'terminated'])><b>{{ $counts['terminated'] ?? 0 }}</b><span>解約</span></a>
  </div>
  <div class="row" style="margin-bottom:10px;align-items:center">
    <form class="filters" method="get" style="margin:0">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif @if ($f['live'])<input type="hidden" name="live" value="blocked">@endif
      <input type="search" name="q" value="{{ $q }}" placeholder="加盟店コード・店舗名・会社名" aria-label="検索">
      <select name="industry" aria-label="業種"><option value="">業種：すべて</option>@foreach (M::INDUSTRIES as $k => $l)<option value="{{ $k }}" @selected($f['industry'] === $k)>{{ $l }}</option>@endforeach</select>
      <select name="usage" aria-label="ご利用方法"><option value="">ご利用方法：すべて</option>@foreach (M::USAGES as $k => $l)<option value="{{ $k }}" @selected($f['usage'] === $k)>{{ $l }}</option>@endforeach</select>
      <select name="business_type" aria-label="法人／個人"><option value="">法人／個人：すべて</option>@foreach (M::BUSINESS_TYPES as $k => $l)<option value="{{ $k }}" @selected($f['business_type'] === $k)>{{ $l }}</option>@endforeach</select>
      <input name="agent" autocapitalize="characters" autocorrect="off" spellcheck="false" value="{{ $f['agent'] }}" placeholder="代理店コード（なし＝NONE）" aria-label="紹介代理店" style="width:180px">
      <button class="btn" type="submit">絞り込む</button>
      @if ($keep)<a class="btn s" href="{{ route('admin.merchants.index', array_filter(['status' => $status])) }}">クリア</a>@endif</form>
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ route('admin.merchants.csv', array_filter($f)) }}">CSVダウンロード</a>
    @if ($canEdit)<a class="btn p" href="{{ route('admin.merchants.create') }}">＋ 加盟店を代理登録</a>@endif
  </div>
  <div class="tw"><table>
    <thead><tr><th>加盟店コード</th><th>店舗名</th><th>業種</th><th>ご利用方法</th><th>紹介代理店</th><th>決済モード</th><th>利用料負担</th><th class="n">今月の完了件数</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($merchants as $m)
      <tr><td><a href="{{ route('admin.merchants.show', $m) }}">{{ $m->code }}</a></td><td>{{ $m->store_name }}<br><span class="hint">{{ $m->company }}</span></td>
        <td>{{ M::INDUSTRIES[$m->industry] ?? $m->industry }}</td><td>{{ M::USAGES[$m->usage] ?? $m->usage }}@if ($m->liveBlocked())<br><span class="b w">初期費用の入金待ち</span>@endif</td><td>{{ $m->agent?->code ?? '—' }}</td>
        <td>{{ M::PAYMENT_MODES[$m->payment_mode] ?? $m->payment_mode }}</td><td>{{ M::FEE_PAYERS[$m->fee_payer] ?? $m->fee_payer }}</td>
        <td class="n">{{ number_format($monthCounts[$m->id] ?? 0) }}</td>
        <td>{!! $m->statusBadge() !!}</td></tr>
    @empty
      <tr><td colspan="9" class="hint" style="text-align:center;padding:20px">加盟店はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($merchants->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $merchants->onFirstPage())<a class="btn s" href="{{ $merchants->previousPageUrl() }}">← 前へ</a>@endif
      @if ($merchants->hasMorePages())<a class="btn s" href="{{ $merchants->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
