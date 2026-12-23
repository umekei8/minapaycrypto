@php
    use App\Models\UnmatchedTransfer as U;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Admin;
@endphp
<x-app :portal="$portal" title="未照合の入金">
  <p class="hint" style="margin-top:0">加盟店の受取アドレスに届いたのに、どの決済とも照合できなかった入金です（数量の違い、宛先タグ・参照キーの入れ忘れ、二重送金など）。決済が作られたアドレスを5分ごとに確認し、入金から{{ \App\Services\Payments\UnmatchedScanner::GRACE_MINUTES }}分たっても照合されないものを載せます。</p>
  <div class="stat">
    @foreach (U::STATUS as $k => [$l])
      <a href="{{ route('admin.unmatched.index', ['status' => $k]) }}" @class(['on' => $status === $k])><b>{{ $counts[$k] ?? 0 }}</b><span>{{ $l }}</span></a>
    @endforeach
  </div>
  <div class="tw"><table>
    <thead><tr><th>入金日時</th><th>加盟店</th><th>数量</th><th>TxID</th><th>状態</th>@if ($canAct && $status === 'open')<th>対応</th>@endif</tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td>{{ $r->occurred_at->setTimezone('Asia/Tokyo')->format('Y-m-d H:i') }}</td>
        <td><a href="{{ route('admin.merchants.show', $r->merchant) }}">{{ $r->merchant->code }}</a><br><span class="hint">{{ $r->merchant->store_name }}</span></td>
        <td style="white-space:nowrap">{!! PV::coinIcon($r->currency) !!}<b>{{ PV::amount($r->amount, $r->currency) }}</b> {{ $r->currency }}</td>
        <td><code style="word-break:break-all;font-size:12px">{{ $r->tx_hash }}</code></td>
        <td>{!! $r->badge() !!}@if ($r->payment)<br><a href="{{ route('admin.payments.show', $r->payment) }}"><code>{{ $r->payment->public_id }}</code></a>@endif @if ($r->note)<br><span class="hint">{{ $r->note }}</span>@endif</td>
        @if ($canAct && $status === 'open')
          <td style="min-width:260px">
            <form class="row" method="post" action="{{ route('admin.unmatched.assign', $r) }}" style="gap:6px;flex-wrap:wrap">@csrf
              <input name="payment" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off" placeholder="決済ID（例：pay_…）" required style="width:170px" aria-label="決済ID">
              <input name="note" placeholder="理由（例：数量違いをお客様に確認）" required style="width:220px" aria-label="割り当ての理由">
              <button class="btn s p" type="submit">決済に割り当て</button></form>
            <form method="post" action="{{ route('admin.unmatched.dismiss', $r) }}" data-confirm="この入金を決済の対象外にする" data-reason style="margin-top:6px">@csrf<button class="btn s" type="submit">対象外にする</button></form>
          </td>
        @endif</tr>
    @empty
      <tr><td colspan="6" class="hint" style="text-align:center;padding:20px">{{ $status === 'open' ? '未対応の入金はありません。' : '該当する入金はありません。' }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  @if ($rows->hasPages())
    <div class="row" style="margin-top:12px;justify-content:flex-end">
      @if (! $rows->onFirstPage())<a class="btn s" href="{{ $rows->previousPageUrl() }}">← 前へ</a>@endif
      @if ($rows->hasMorePages())<a class="btn s" href="{{ $rows->nextPageUrl() }}">次へ →</a>@endif
    </div>
  @endif
  <p class="hint">「決済に割り当て」：入金をその決済の取引として記録し、数量が足りていれば完了にします（期限切れの決済は、決済の画面で「手動で完了にする」を押してください）。「対象外にする」：決済とは関係のない送金（ご本人の資金移動など）のとき。どちらも記録が残ります。</p>
</x-app>
