@php
    use App\Models\UnmatchedTransfer as U;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Merchant;
@endphp
<x-app :portal="$portal" title="未照合の入金">
  <p class="hint" style="margin-top:0">受取アドレスに届いたのに、どの決済とも照合できなかった入金です（数量の違い、メモ（宛先タグ）の入れ忘れなど）。運営が確認し、該当する決済に反映します。お心当たりがあれば、決済IDを添えてサポートまでご連絡ください。</p>
  <div class="tw"><table>
    <thead><tr><th>入金日時</th><th>数量</th><th>TxID</th><th>状態</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td>{{ $r->occurred_at->setTimezone('Asia/Tokyo')->format('Y-m-d H:i') }}</td>
        <td style="white-space:nowrap">{!! PV::coinIcon($r->currency) !!}<b>{{ PV::amount($r->amount, $r->currency) }}</b> {{ $r->currency }}</td>
        <td><code style="word-break:break-all;font-size:12px">{{ $r->tx_hash }}</code></td>
        <td>{!! $r->badge() !!}@if ($r->payment)<br><a href="{{ route('merchant.payments.show', $r->payment) }}"><code>{{ $r->payment->public_id }}</code></a>@endif</td></tr>
    @empty
      <tr><td colspan="4" class="hint" style="text-align:center;padding:20px">照合できなかった入金はありません。</td></tr>
    @endforelse
    </tbody>
  </table></div>
</x-app>
