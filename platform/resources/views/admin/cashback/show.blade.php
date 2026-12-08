@php
    use App\Models\MonthClose;
    use App\Support\PaymentView as PV;
@endphp
<x-app :portal="$portal" :title="'キャッシュバック明細：'.$c->number" :crumbs="[['キャッシュバック', route('admin.cashback.index', ['period' => $c->period])]]">
  <div class="card"><dl class="kv">
    <dt>加盟店</dt><dd><a href="{{ route('admin.merchants.show', $c->merchant) }}"><code>{{ $c->merchant->code }}</code> {{ $c->merchant->store_name }}</a></dd>
    <dt>対象月</dt><dd>{{ MonthClose::label($c->period) }}</dd>
    <dt>状態</dt><dd>{!! $c->badge() !!}@if ($c->paid_on) {{ $c->paid_on->format('Y-m-d') }} 振込@endif @if ($c->payment_note)（{{ $c->payment_note }}）@endif</dd>
    <dt>決済回数</dt><dd>{{ $c->payment_count }}件（対象決済額 {{ PV::yen($c->base_jpy) }}）</dd>
    <dt>キャッシュバック</dt><dd>{{ PV::yen($c->amount_jpy) }}@if ($c->carried_in_jpy) ＋ 繰越 {{ PV::yen($c->carried_in_jpy) }}@endif ＝ <b>{{ PV::yen($c->total_jpy) }}</b></dd>
    <dt>支払日</dt><dd>{{ in_array($c->status, ['unpaid', 'paid'], true) ? $c->due_on->format('Y-m-d') : '翌月以降へ繰越' }}</dd>
    @if ($c->bank)<dt>確定時の振込先</dt><dd>{{ \App\Support\BankAccount::text($c->bank) }}</dd>@endif
    <dt>通知メール</dt><dd>{{ $c->notified_at?->format('Y-m-d H:i') ?? '—' }}</dd>
  </dl>
  @if (in_array($c->status, ['unpaid', 'paid'], true))
    <form method="post" action="{{ route('admin.cashback.resend', $c) }}">@csrf<button class="btn s" type="submit">加盟店にメールを再送</button></form>
  @endif
  </div>
  @include('cashback.rows', ['rows' => $c->details])
</x-app>
