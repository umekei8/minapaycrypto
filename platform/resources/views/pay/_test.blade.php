{{-- Test mode: buttons that stand in for the chain (the same as POST /v1/test/payments/{id}/…). --}}
@php
    $actions = match ($p->status) {
        'awaiting_payment' => ['confirm' => '送金して確定', 'detect' => '送金を検知（未確定）', 'underpay' => '半額だけ送金（不足入金）', 'expire' => '期限切れにする'],
        'detected' => ['confirm' => '確定する', 'delay' => '承認の遅延を通知'],
        'underpaid' => ['detect' => '不足分を送金', 'expire' => '期限切れにする'],
        default => [],
    };
@endphp
@if ($actions)
  <div class="alert w" style="margin-top:12px"><b>テスト操作</b>　ブロックチェーンの代わりに、ボタンで状態を進めます（Webhook も送信されます）。
    <div class="row" style="flex-wrap:wrap;gap:6px;margin-top:8px">
      @foreach ($actions as $action => $label)
        <form method="post" action="{{ route('pay.test', [$p, $action]) }}"><button class="btn s {{ $loop->first ? 'p' : '' }}" type="submit">{{ $label }}</button></form>
      @endforeach
    </div>
  </div>
@endif
