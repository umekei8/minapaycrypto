@php
    $labels = ['unpaid' => '注文受付・入金待ち', 'paid' => '入金確認', 'producing' => '制作', 'shipped' => '発送'];
    $cur = array_search($o->status, \App\Models\BusinessCardOrder::STEPS, true);
@endphp
@if ($o->status === 'canceled')
  <div class="alert r">キャンセル済み（{{ $o->canceled_at?->format('Y-m-d H:i') }}）：{{ $o->cancel_reason }}</div>
@else
  <div class="steps">@foreach (array_values($labels) as $i => $n)<div @class(['done' => $i < $cur || $o->status === 'shipped', 'cur' => $i === $cur && $o->status !== 'shipped'])>{{ $i + 1 }}. {{ $n }}</div>@endforeach</div>
@endif
