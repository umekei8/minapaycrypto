{{-- 返金控え: the merchant's printable record of a refund (print, or save as PDF from the browser). --}}
@php
    use App\Models\Refund as R;
    use App\Support\PaymentView as PV;
    $p = $r->payment;
    $portal = \App\Support\Portal::Merchant;
@endphp
<x-app :portal="$portal" :title="'返金控え：'.$r->public_id" :crumbs="[['返金管理', route('merchant.refunds.index')], [$r->public_id, route('merchant.refunds.show', $r)]]">
  @if ($r->status === 'pending')<div class="alert w">この返金は「対応中」です。返金が終わったら記録を「返金済」に更新してから控えを出してください。</div>@endif
  <div class="pdfwrap"><div class="pdfbar"><span>No. {{ $r->public_id }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">印刷・PDF保存</button></span></div>
  <div class="paper"><h2 class="ttl">返金控え</h2>
    <div class="two"><div>
        <div class="amt"><span>返金額</span><b>{{ PV::yen($r->amount_jpy) }}</b></div>
        <p>上記の金額を、下記の決済の返金として{{ $r->status === 'done' ? 'お返ししました' : 'お返しします' }}。</p></div>
      <div style="text-align:right"><p>No. {{ $r->public_id }}<br>{{ ($r->refunded_at ?? $r->created_at)->format('Y-m-d') }}</p>
        <p style="position:relative">@if ($seal = $m->sealDataUri())<img src="{{ $seal }}" alt="店印" style="position:absolute;right:-12px;top:-8px;max-width:72px;max-height:72px;opacity:.85">@endif
          <b>{{ $m->store_name }}</b><br>{{ $m->company }}@if ($m->address)<br>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}@endif</p></div></div>
    <table><tbody>
      <tr><td>元の決済</td><td>{{ $p->public_id }}（{{ $p->confirmed_at?->format('Y-m-d') ?? $p->created_at->format('Y-m-d') }}・{{ PV::yen($p->total_jpy) }}）</td></tr>
      <tr><td>返金の範囲</td><td>{{ $r->scope === 'full' ? '全額' : '一部' }}</td></tr>
      <tr><td>理由</td><td>{{ R::REASONS[$r->reason] ?? $r->reason }}</td></tr>
      <tr><td>返金方法</td><td>{{ R::METHODS[$r->method] ?? $r->method }}</td></tr>
      @if ($r->isCrypto())
        <tr><td>返金した数量</td><td>{{ $r->crypto_amount !== null ? PV::amount($r->crypto_amount, $r->currency).' '.$r->currency : '—' }}</td></tr>
        <tr><td>返金先アドレス</td><td><code style="word-break:break-all">{{ $r->to_address ?? '—' }}</code></td></tr>
        <tr><td>トランザクションID</td><td><code style="word-break:break-all">{{ $r->tx_hash ?? '—' }}</code></td></tr>
      @endif
      <tr><td>返金日</td><td>{{ $r->refunded_at?->format('Y-m-d') ?? '—' }}</td></tr>
    </tbody></table>
    <p class="hint">暗号資産の決済は取り消せないため、返金は {{ $m->store_name }} からお客様へ個別に行っています。この控えは {{ $m->store_name }} が発行するものです。</p>
  </div></div>
</x-app>
