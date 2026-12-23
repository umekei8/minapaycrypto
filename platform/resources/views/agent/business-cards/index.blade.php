@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="名刺の注文履歴">
  <div class="row" style="margin-bottom:10px"><span class="sp" style="flex:1"></span><a class="btn p" href="{{ route('agent.business-cards.shop') }}">＋ 名刺を注文する</a></div>
  <div class="tw"><table><thead><tr><th>注文日</th><th>注文番号</th><th>名前（名刺）</th><th class="n">数量</th><th class="n">金額（税込）</th><th>支払期限</th><th>状態</th></tr></thead><tbody>
    @forelse ($orders as $o)
      <tr><td>{{ $o->created_at->format('Y-m-d') }}</td><td><a href="{{ route('agent.business-cards.show', $o) }}"><code>{{ $o->number }}</code></a></td><td>{{ $o->card['name_ja'] ?? '' }}</td>
        <td class="n">{{ $o->quantity }}</td><td class="n">{{ PV::yen($o->total_jpy) }}</td><td>{{ $o->due_on->format('Y-m-d') }}</td><td>{!! $o->badge() !!}@if ($o->refundText())<br><span class="hint">{{ $o->refundText() }}</span>@endif</td></tr>
    @empty<tr><td colspan="7" class="hint" style="text-align:center;padding:20px">注文はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($orders->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $orders->onFirstPage())<a class="btn s" href="{{ $orders->previousPageUrl() }}">← 前へ</a>@endif
      @if ($orders->hasMorePages())<a class="btn s" href="{{ $orders->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
