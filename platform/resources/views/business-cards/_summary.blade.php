{{-- Amounts and ship-to of a business card order (as stored on the order). --}}
@php
    use App\Support\PaymentView as PV;
    $st = $o->ship_to;
@endphp
<div class="tw"><table><tbody>
  <tr><td>名刺（{{ PV::yen($o->unit_price_jpy) }}／個・税込）× {{ $o->quantity }}個</td><td class="n">{{ PV::yen($o->subtotal_jpy) }}</td></tr>
  <tr><td>送料（税込）</td><td class="n">{{ PV::yen($o->shipping_jpy) }}</td></tr>
  <tr><td><b>合計（税込）</b></td><td class="n"><b>{{ PV::yen($o->total_jpy) }}</b></td></tr>
  <tr><td class="hint">うち消費税（10%）</td><td class="n hint">{{ PV::yen($o->tax_jpy) }}</td></tr>
</tbody></table></div>
<dl class="kv" style="margin-top:12px">
  <dt>配送先</dt><dd>{{ $st['name'] }}<br>〒{{ $st['postal'] }} {{ $st['address'] }}<br>TEL {{ $st['phone'] }}</dd>
  @if ($o->paid_on)<dt>入金確認</dt><dd>{{ $o->paid_on->format('Y-m-d') }}</dd>@endif
  @if ($o->carrier)<dt>配送</dt><dd>@include('partials.tracking', ['carrier' => $o->carrier, 'number' => $o->tracking_no])（{{ $o->shipped_at?->format('Y-m-d') }} 発送）</dd>@endif
</dl>
