@php($st = $s->ship_to)
<div class="card"><h3>出荷指示の内容</h3><dl class="kv">
  <dt>指示番号</dt><dd>{{ $s->number }}</dd>
  <dt>指示日</dt><dd>{{ $s->created_at->format('Y-m-d') }}</dd>
  <dt>出荷先</dt><dd>{{ $st['name'] }}（{{ $s->merchant->code }}）<br>
    @if (trim($st['address']) !== '')@if ($st['postal'] !== '')〒{{ $st['postal'] }} @endif{{ $st['address'] }}@else<span class="b w">住所未登録</span> <span class="hint">運営にお問い合わせください</span>@endif
    <br>TEL {{ $st['phone'] }}</dd>
  <dt>台数</dt><dd>{{ $s->quantity }}台</dd>
  <dt>出荷期限</dt><dd>{{ $s->due_on->format('Y-m-d') }} {!! $s->badge() !!}</dd>
  @if ($s->status === 'shipped')
    <dt>発送</dt><dd>{{ $s->shipped_on->format('Y-m-d') }} @include('partials.tracking', ['carrier' => $s->carrier, 'number' => $s->tracking_no])</dd>
    <dt>端末</dt><dd>@foreach ($shipped as $t)<code>{{ $t->device_no }}</code> {{ $t->serial }}<br>@endforeach</dd>
  @endif
  @if ($s->status === 'canceled')<dt>取消</dt><dd>{{ $s->canceled_at->format('Y-m-d') }}：{{ $s->cancel_reason }}</dd>@endif
</dl></div>
