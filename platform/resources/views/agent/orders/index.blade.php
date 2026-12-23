@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="注文・請求管理">
  <div class="row" style="margin-bottom:10px"><span class="sp" style="flex:1"></span><a class="btn p" href="{{ route('agent.shop') }}">＋ 端末を注文する</a></div>
  <div class="tw"><table><thead><tr><th>注文日</th><th>注文番号</th><th class="n">台数</th><th class="n">金額（税込）</th><th>支払期限</th><th>状態</th></tr></thead><tbody>
    @forelse ($orders as $o)
      <tr><td>{{ $o->created_at->format('Y-m-d') }}</td><td><a href="{{ route('agent.orders.show', $o) }}"><code>{{ $o->number }}</code></a></td><td class="n">{{ $o->quantity }}</td>
        <td class="n">{{ PV::yen($o->total_jpy) }}</td><td>{{ $o->due_on->format('Y-m-d') }}</td><td>{!! $o->badge() !!}@if ($o->refundText())<br><span class="hint">{{ $o->refundText() }}</span>@endif</td></tr>
    @empty<tr><td colspan="6" class="hint" style="text-align:center;padding:20px">注文はまだありません。</td></tr>@endforelse
  </tbody></table></div>
  @if ($orders->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $orders->onFirstPage())<a class="btn s" href="{{ $orders->previousPageUrl() }}">← 前へ</a>@endif
      @if ($orders->hasMorePages())<a class="btn s" href="{{ $orders->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
</x-app>
