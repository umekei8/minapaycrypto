@php
    use App\Models\Refund as R;
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
    $link = fn (array $q) => $portal->route('refunds.index', array_filter($q + ['merchant' => $merchant ?? null]));
@endphp
<x-app :portal="$portal" :title="$admin ? '返金記録（全加盟店）' : '返金管理'">
  @unless ($admin)
    <div class="alert i">暗号資産の決済は取り消せないため、返金はお店からお客様へ個別に行い、その内容を記録します。記録するには、取引管理で取引を開き「返金を記録」を押してください。</div>
  @else
    <div class="alert i">返金は加盟店とお客様の間で行われるため、Admin は閲覧のみです。</div>
  @endunless
  <div class="stat" style="margin-top:12px">
    <a href="{{ $link([]) }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (R::STATUS as $k => [$label])<a href="{{ $link(['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $label }}</span></a>@endforeach
  </div>
  @if ($admin)
    <form class="filters" method="get">@if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
      <input name="merchant" value="{{ $merchant }}" placeholder="加盟店コード" aria-label="加盟店コード" style="width:160px"><button class="btn" type="submit">絞り込む</button></form>
  @endif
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
