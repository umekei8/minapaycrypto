{{-- Refund of a paid, then canceled order (terminal or business card): $o, $canPay, $action (the 返金済 route). --}}
@php($pv = \App\Support\PaymentView::class)
@if ($o->refund_status === 'pending')
  <div class="alert r"><b>要返金：</b>入金済み（{{ $o->paid_on?->format('Y-m-d') }}）の注文がキャンセルされました。代理店へ {{ $pv::yen($o->refund_amount_jpy) }} を返金してください。</div>
  @if ($canPay)
    <form class="card form" method="post" action="{{ $action }}" data-confirm="{{ $pv::yen($o->refund_amount_jpy) }} の返金を記録する" style="margin-bottom:16px">@csrf<h3>返金の記録</h3>
      <div class="sec"><x-field name="refunded_on" label="返金日（振込日）" type="date" :value="today()->toDateString()" :required="true" /><x-field name="note" label="メモ（振込先・手数料など）" /></div>
      <div class="row"><button class="btn p" type="submit">返金済にする</button>
        <span class="hint">代理店の口座へ振り込んだあとに押します。返金日は仕訳CSVの返金（売掛金／普通預金）の日付になります。</span></div></form>
  @endif
@elseif ($o->refund_status === 'refunded')
  <div class="alert ok">返金済：{{ $o->refunded_on?->format('Y-m-d') }} に {{ $pv::yen($o->refund_amount_jpy) }} を返金しました。@if ($o->refund_note)（{{ $o->refund_note }}）@endif</div>
@endif
