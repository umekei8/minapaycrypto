@php
    use App\Models\Refund as R;
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
    $keep = array_filter(\Illuminate\Support\Arr::except($f, ['status']));
    $link = fn (array $q) => $portal->route('refunds.index', array_filter($q + $keep));
@endphp
<x-app :portal="$portal" :title="$admin ? '返金記録（全加盟店）' : '返金管理'">
  @unless ($admin)
    <div class="alert i">暗号資産の決済は取り消せないため、返金はお店からお客様へ個別に行い、その内容を記録します。記録するには、取引管理で取引を開き「返金を記録」を押してください。</div>
  @else
    <div class="alert i">返金は加盟店とお客様の間で行われるため、Admin は閲覧のみです。</div>
  @endunless
  <div class="grid g4" style="margin-top:12px">
    <div class="card kpi" style="margin:0"><div class="l">今月の返金記録</div><div class="v">{{ $kpis['count'] }}件</div><div class="d">対応中 {{ $kpis['pending'] }}件</div></div>
    <div class="card kpi" style="margin:0"><div class="l">今月の返金額（記録・取消を除く）</div><div class="v">{{ PV::yen($kpis['amount']) }}</div><div class="d">@if ($kpis['share'] !== null)完了した決済額の {{ $kpis['share'] }}%@else今月の完了決済なし@endif</div></div>
    <div class="card kpi" style="margin:0"><div class="l">暗号資産での返金</div><div class="v">{{ $kpis['crypto'] }}件</div><div class="d">チェーン照合 一致 {{ $kpis['matched'] }}件</div></div>
    @if ($admin)
      <div class="card kpi" style="margin:0"><div class="l">返金の多い加盟店（今月）</div><div class="v" style="font-size:18px">{{ $kpis['top'] ? $kpis['top'][0]?->store_name : '—' }}</div><div class="d">@if ($kpis['top']){{ $kpis['top'][0]?->code }}・{{ $kpis['top'][1] }}件@endif</div></div>
    @else
      <div class="card kpi" style="margin:0"><div class="l">記録の方法</div><div class="v" style="font-size:16px;white-space:normal">取引管理で取引を開き「返金を記録」</div><div class="d"><a href="{{ $portal->route('payments.index') }}">取引管理へ</a></div></div>
    @endif
  </div>
  <div class="stat" style="margin-top:12px">
    <a href="{{ $link([]) }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (R::STATUS as $k => [$label])<a href="{{ $link(['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $label }}</span></a>@endforeach
  </div>
  <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    @if ($admin)<input name="merchant" autocapitalize="characters" autocorrect="off" spellcheck="false" value="{{ $f['merchant'] }}" placeholder="加盟店コード" aria-label="加盟店コード" style="width:140px">@endif
    <select name="method" aria-label="返金方法"><option value="">返金方法：すべて</option>@foreach (R::METHODS as $k => $l)<option value="{{ $k }}" @selected($f['method'] === $k)>{{ $l }}</option>@endforeach</select>
    <select name="currency" aria-label="通貨"><option value="">通貨：すべて</option>@foreach (PV::coins() as $c)<option @selected($f['currency'] === $c)>{{ $c }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ $f['from'] }}" aria-label="記録日（から）"><span class="hint">〜</span><input type="date" name="to" value="{{ $f['to'] }}" aria-label="記録日（まで）">
    <button class="btn" type="submit">絞り込む</button>
    @if (array_filter($keep))<a class="btn s" href="{{ $portal->route('refunds.index', array_filter(['status' => $status])) }}">条件をクリア</a>@endif
    <span class="sp" style="flex:1"></span>
    <a class="btn" href="{{ $portal->route('refunds.csv', request()->query()) }}">CSV</a>
  </form>
  <div class="tw"><table>
    <thead><tr><th>記録日時</th><th>返金ID・状態</th><th>決済ID</th>@if ($admin)<th>加盟店</th>@endif<th>返金方法</th><th class="n">返金額</th><th>返金数量</th></tr></thead>
    <tbody>
    @forelse ($refunds as $r)
      <tr><td>{{ $r->created_at->format('Y-m-d') }}<br><span class="hint">{{ $r->created_at->format('H:i') }}</span></td><td><a href="{{ $portal->route('refunds.show', $r) }}">{{ $r->public_id }}</a><br>{!! $r->badge() !!}@if (in_array($r->chain_status, ['mismatch', 'not_found'], true)) <span class="b err" title="TxHash のチェーン照合">{{ $r->chain_status === 'mismatch' ? '照合不一致' : 'TxHash 未検出' }}</span>@endif</td>
        <td><a href="{{ $portal->route('payments.show', $r->payment) }}"><code>{{ $r->payment->public_id }}</code></a></td>
        @if ($admin)<td>{{ $r->merchant->code }} {{ $r->merchant->store_name }}</td>@endif
        <td>{{ R::METHODS[$r->method] ?? $r->method }}</td><td class="n">{{ PV::yen($r->amount_jpy) }}</td>
        <td>@if ($r->currency){!! PV::coinIcon($r->currency) !!}{{ PV::amount($r->crypto_amount, $r->currency) }} {{ $r->currency }}@else—@endif</td>
</tr>
    @empty
      <tr><td colspan="{{ $admin ? 7 : 6 }}" class="hint" style="text-align:center;padding:20px">返金の記録はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($refunds->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $refunds->onFirstPage())<a class="btn s" href="{{ $refunds->previousPageUrl() }}">← 前へ</a>@endif
      @if ($refunds->hasMorePages())<a class="btn s" href="{{ $refunds->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
