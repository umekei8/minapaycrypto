@php
    $labels = ['unpaid' => '注文受付・入金待ち', 'paid' => '入金確認', 'preparing' => '出荷準備（端末番号の割当）', 'shipped' => '発送', 'delivered' => '到着確認'];
    $cur = array_search($o->status, \App\Models\TerminalOrder::STEPS, true);
@endphp
@if ($o->status === 'canceled')
  <div class="alert r">キャンセル済み（{{ $o->canceled_at?->format('Y-m-d H:i') }}）：{{ $o->cancel_reason }}</div>
@else
  <div class="steps">@foreach (array_values($labels) as $i => $n)<div @class(['done' => $i < $cur || $o->status === 'delivered', 'cur' => $i === $cur && $o->status !== 'delivered'])>{{ $i + 1 }}. {{ $n }}</div>@endforeach</div>
@endif
