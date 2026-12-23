@php
    use App\Models\Terminal as T;
    $portal = \App\Support\Portal::Admin;
    $ago = fn ($t) => $t ? $t->diffForHumans() : '—';
@endphp
<x-app :portal="$portal" title="端末管理">
  <div class="stat">
    <a href="{{ route('admin.terminals.index', array_filter(['owner' => $owner])) }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (T::STATUS as $k => [$l])<a href="{{ route('admin.terminals.index', array_filter(['status' => $k, 'owner' => $owner])) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>@endforeach
  </div>
  <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <select name="owner" aria-label="所有" onchange="this.form.submit()"><option value="">所有：すべて</option><option value="operator" @selected($owner === 'operator')>運営</option>
      @foreach ($agents as $code => $name)<option value="{{ $code }}" @selected($owner === $code)>{{ $code }} {{ $name }}</option>@endforeach</select>
    <input name="q" value="{{ $q }}" type="search" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="端末番号・シリアル・加盟店コード" aria-label="検索"><button class="btn" type="submit">検索</button></form>
  <div class="tw"><table>
    <thead><tr><th>端末番号</th><th>シリアル</th><th>所有</th><th>設置加盟店</th><th>設置場所</th><th>アクティベート日</th><th>最終通信</th><th>アプリ版</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($terminals as $t)
      <tr><td><a href="{{ route('admin.terminals.show', $t) }}"><code>{{ $t->device_no }}</code></a></td><td>{{ $t->serial }}</td><td>{{ $t->owner?->code ?? '運営' }}</td>
        <td>@if ($t->merchant)<a href="{{ route('admin.merchants.show', $t->merchant) }}">{{ $t->merchant->store_name }}</a>@else — @endif</td><td>{{ $t->location ?: '—' }}</td>
        <td>{{ $t->activated_at?->format('Y-m-d') ?? '—' }}</td><td>{{ $ago($t->last_heartbeat_at) }}</td><td>{{ $t->app_version ?? '—' }}</td><td>{!! $t->statusBadge() !!}</td></tr>
    @empty
      <tr><td colspan="9" class="hint" style="text-align:center;padding:20px">端末はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($terminals->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $terminals->onFirstPage())<a class="btn s" href="{{ $terminals->previousPageUrl() }}">← 前へ</a>@endif
      @if ($terminals->hasMorePages())<a class="btn s" href="{{ $terminals->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  @if ($canEdit)
    <form class="card form" method="post" action="{{ route('admin.terminals.store') }}" style="margin-top:16px;max-width:640px">@csrf<h3>運営の在庫として登録（現在 {{ $operatorStock }}台）</h3>
      <p class="hint" style="margin-top:0">紹介代理店がない加盟店へ運営から出荷する端末です。代理店が注文した端末は、受注管理のシリアル割当で登録されます。</p>
      <div class="f"><label for="f-serials">シリアル（1行に1台）<span class="req">*</span></label>
        <textarea id="f-serials" name="serials" autocapitalize="none" autocorrect="off" spellcheck="false" rows="4" style="font-family:ui-monospace,monospace">{{ old('serials') }}</textarea>
        @error('serial_list')<div class="err">{{ $message }}</div>@enderror
        @php($se = collect($errors->getMessages())->first(fn ($m, $k) => str_starts_with($k, 'serial_list.')))
        @if ($se)<div class="err">{{ $se[0] }}</div>@endif</div>
      <div class="row"><button class="btn" type="submit">登録する</button></div></form>
  @endif
</x-app>
