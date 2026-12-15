{{-- Test mode: buttons that stand in for the chain (the same as POST /v1/test/payments/{id}/…). --}}
@php
    $actions = match ($p->status) {
        'awaiting_payment' => ['confirm' => __('送金して確定'), 'detect' => __('送金を検知（未確定）'), 'underpay' => __('半額だけ送金（不足入金）'), 'expire' => __('期限切れにする')],
        'detected' => ['confirm' => __('確定する'), 'delay' => __('承認の遅延を通知')],
        'underpaid' => ['detect' => __('不足分を送金'), 'expire' => __('期限切れにする')],
        default => [],
    };
@endphp
@if ($actions)
  <div class="alert w" style="margin-top:12px"><b>{{ __('テスト操作') }}</b>　{{ __('ブロックチェーンの代わりに、ボタンで状態を進めます（Webhook も送信されます）。') }}
    <div class="row" style="flex-wrap:wrap;gap:6px;margin-top:8px">
      @foreach ($actions as $action => $label)
        <form method="post" action="{{ route('pay.test', [$p, $action]) }}"><button class="btn s {{ $loop->first ? 'p' : '' }}" type="submit">{{ $label }}</button></form>
      @endforeach
    </div>
  </div>
@endif
