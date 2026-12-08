@php
    $portal = \App\Support\Portal::Agent;
    $counts = $terminals->countBy(fn ($t) => $t->merchant_id ? 'placed' : 'stock');
    $open = $shipments->where('status', 'requested');
@endphp
<x-app :portal="$portal" title="保有・出荷管理">
  @if ($open->isNotEmpty())
    <div class="alert w">出荷指示が {{ $open->count() }}件あります。期限までに加盟店へ発送し、出荷登録をしてください。@if ($available < $open->sum('quantity'))出荷できる在庫が足りません（在庫 {{ $available }}台）。<a href="{{ route('agent.shop') }}">端末を注文する</a>@endif</div>
  @endif
  <div class="stat"><div><b>{{ $terminals->count() }}</b><span>保有端末</span></div><div><b>{{ $available }}</b><span>在庫（出荷できる端末）</span></div>
    <div><b>{{ $counts['placed'] ?? 0 }}</b><span>加盟店へ出荷済み</span></div><div><b>{{ $inTransit }}</b><span>入荷待ち（注文中）</span></div></div>

  <h2>出荷指示</h2>
  <div class="tw"><table><thead><tr><th>指示日</th><th>出荷先加盟店</th><th class="n">台数</th><th>出荷期限</th><th>発送</th><th>状態</th><th class="n">操作</th></tr></thead><tbody>
    @forelse ($shipments as $s)
      <tr><td>{{ $s->created_at->format('Y-m-d') }}</td><td>{{ $s->merchant->store_name }}<br><span class="hint">{{ $s->merchant->code }}</span></td><td class="n">{{ $s->quantity }}</td>
        <td>{{ $s->due_on->format('Y-m-d') }}</td><td>{{ $s->shipped_on ? $s->shipped_on->format('Y-m-d').' '.$s->carrier : '—' }}</td><td>{!! $s->badge() !!}</td>
        <td class="act"><a @class(['btn', 's', 'p' => $s->status === 'requested']) href="{{ route('agent.shipments.show', $s) }}">{{ $s->status === 'requested' ? '出荷登録' : '詳細' }}</a></td></tr>
    @empty<tr><td colspan="7" class="hint" style="text-align:center;padding:20px">出荷指示はありません。紹介した加盟店の審査が完了すると、ここに届きます。</td></tr>@endforelse
  </tbody></table></div>

  <h2>保有端末</h2>
  <div class="tw"><table><thead><tr><th>端末番号</th><th>シリアル</th><th>入荷日</th><th>注文番号</th><th>出荷先加盟店</th><th>状態</th></tr></thead><tbody>
    @forelse ($terminals as $t)
      <tr><td><code>{{ $t->device_no }}</code></td><td>{{ $t->serial }}</td><td>{{ $t->order?->delivered_at?->format('Y-m-d') }}</td>
        <td><a href="{{ route('agent.orders.show', $t->order) }}">{{ $t->order->number }}</a></td><td>{{ $t->merchant?->store_name ?? '—' }}</td><td>{!! $t->statusBadge() !!}</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:20px">保有端末はまだありません。注文した端末は、到着を確認するとここに表示されます。</td></tr>@endforelse
  </tbody></table></div>
  <p class="hint">出荷の流れ：紹介加盟店の審査完了 → 運営から出荷指示（メール＋この画面）→ 加盟店へ発送 → 出荷登録（追跡番号）→ 加盟店がアクティベート。</p>
</x-app>
