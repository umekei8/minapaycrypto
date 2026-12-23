@php
    use App\Models\TerminalOrder as O;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="端末の受注管理">
  @if ($blockers)
    <div class="alert w"><b>代理店は現在、端末を注文できません。</b>次を設定すると注文を受け付けます。<ul style="margin:6px 0 0;padding-left:18px">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
      <div class="row" style="margin-top:8px"><a class="btn s" href="{{ route('admin.masters.index') }}">料率・ランクマスタ</a><a class="btn s" href="{{ route('admin.fee-invoices.issuer') }}">請求書の発行元</a></div></div>
  @endif
  <div class="stat">
    <a href="{{ route('admin.terminal-orders.index') }}" @class(['on' => ! $status])><b>{{ $counts->sum() }}</b><span>すべて</span></a>
    @foreach (O::STATUS as $k => [$l])<a href="{{ route('admin.terminal-orders.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>@endforeach
    <a href="{{ route('admin.terminal-orders.index', ['status' => 'overdue']) }}" @class(['on' => $status === 'overdue'])><b>{{ $overdue }}</b><span>支払期限超過</span></a>
    <a href="{{ route('admin.terminal-orders.index', ['status' => 'refund']) }}" @class(['on' => $status === 'refund'])><b style="{{ $refunds ? 'color:var(--red)' : '' }}">{{ $refunds }}</b><span>要返金</span></a>
  </div>
  <div class="tw"><table>
    <thead><tr><th>注文日</th><th>注文番号</th><th>代理店</th><th class="n">台数</th><th class="n">金額（税込）</th><th>支払期限</th><th>配送</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($orders as $o)
      <tr><td>{{ $o->created_at->format('Y-m-d') }}</td><td><a href="{{ route('admin.terminal-orders.show', $o) }}"><code>{{ $o->number }}</code></a></td>
        <td>{{ $o->agent->code }} {{ $o->agent->company }}</td><td class="n">{{ $o->quantity }}</td><td class="n">{{ PV::yen($o->total_jpy) }}</td>
        <td>{{ $o->due_on->format('Y-m-d') }}</td><td>{{ $o->carrier ? $o->carrier.' '.($o->tracking_no ?? '') : '—' }}</td><td>{!! $o->badge() !!} {!! $o->refundBadge() !!}</td></tr>
    @empty
      <tr><td colspan="8" class="hint" style="text-align:center;padding:20px">注文はまだありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($orders->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $orders->onFirstPage())<a class="btn s" href="{{ $orders->previousPageUrl() }}">← 前へ</a>@endif
      @if ($orders->hasMorePages())<a class="btn s" href="{{ $orders->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">流れ：代理店が注文（請求書を自動発行・メール）→ 入金確認（メール）→ シリアルの割当（出荷準備中）→ 発送（追跡番号をメール）→ 代理店が到着を確認。</p>
</x-app>
