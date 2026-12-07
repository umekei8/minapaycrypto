@php
    use App\Support\PaymentView as PV;
    $admin = $portal === \App\Support\Portal::Admin;
@endphp
  <div class="tw"><table>
    <thead><tr><th>日時</th><th>決済ID・状態</th>@if ($admin)<th>加盟店</th>@endif<th>チャネル</th><th class="n">請求額</th><th>受取数量</th><th>承認状況・モード</th></tr></thead>
    <tbody>
    @forelse ($payments as $p)
      <tr>
        <td style="white-space:nowrap">{{ $p->created_at->format('Y-m-d') }}<br><span class="hint">{{ $p->created_at->format('H:i:s') }}</span></td>
        <td><a href="{{ $portal->route('payments.show', $p) }}"><code>{{ $p->public_id }}</code></a><br>{!! PV::badge($p->status) !!}</td>
        @if ($admin)<td>@php($m = $merchants[$p->merchant_id] ?? null){{ $m?->code }} {{ $m?->store_name }}</td>@endif
        <td>{{ PV::CHANNEL[$p->channel] ?? $p->channel }}@if ($p->terminal_id)<br><span class="hint">{{ ($terminals ?? [])[$p->terminal_id] ?? '' }}</span>@endif</td>
        <td class="n">{{ PV::yen($p->total_jpy) }}</td>
        <td>@if ($p->currency){!! PV::coinIcon($p->currency) !!}{{ PV::amount($p->crypto_amount, $p->currency) }} {{ $p->currency }}@else<span class="hint">未選択</span>@endif</td>
        <td>{!! PV::progress($p) !!}<span class="hint">{{ PV::MODE[$p->mode] ?? $p->mode }}</span></td>
      </tr>
    @empty
      <tr><td colspan="{{ $admin ? 7 : 6 }}" class="hint" style="text-align:center;padding:24px">該当する取引はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
