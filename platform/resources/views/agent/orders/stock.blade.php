@php
    $portal = \App\Support\Portal::Agent;
    $counts = $terminals->countBy(fn ($t) => $t->merchant_id ? 'placed' : 'stock');
@endphp
<x-app :portal="$portal" title="保有・出荷管理">
  <div class="stat"><div><b>{{ $terminals->count() }}</b><span>保有端末</span></div><div><b>{{ $counts['stock'] ?? 0 }}</b><span>在庫（未設置）</span></div>
    <div><b>{{ $counts['placed'] ?? 0 }}</b><span>加盟店に設置済み</span></div><div><b>{{ $inTransit }}</b><span>入荷待ち（注文中）</span></div></div>
  <div class="tw"><table><thead><tr><th>端末番号</th><th>シリアル</th><th>入荷日</th><th>注文番号</th><th>設置加盟店</th><th>状態</th></tr></thead><tbody>
    @forelse ($terminals as $t)
      <tr><td><code>{{ $t->device_no }}</code></td><td>{{ $t->serial }}</td><td>{{ $t->order?->delivered_at?->format('Y-m-d') }}</td>
        <td><a href="{{ route('agent.orders.show', $t->order) }}">{{ $t->order->number }}</a></td><td>{{ $t->merchant?->store_name ?? '—' }}</td><td>{!! $t->statusBadge() !!}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:20px">保有端末はまだありません。注文した端末は、到着を確認するとここに表示されます。</td></tr>@endforelse
  </tbody></table></div>
  <p class="hint">加盟店への出荷指示と出荷登録の機能は準備中です。</p>
</x-app>
