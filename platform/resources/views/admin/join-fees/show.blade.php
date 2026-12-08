@php use App\Support\PaymentView as PV; @endphp
<x-app :portal="$portal" :title="'加盟金の請求書：'.$f->number" :crumbs="[['代理店管理', route('admin.agents.index')], [$f->agent->code, route('admin.agents.show', $f->agent)]]">
  <div class="card"><dl class="kv">
    <dt>状態</dt><dd>{!! $f->badge() !!}@if ($f->paid_on) {{ $f->paid_on->format('Y-m-d') }} 入金@endif @if ($f->payment_note)（{{ $f->payment_note }}）@endif</dd>
    <dt>紹介元</dt><dd>@if ($f->referrer)<a href="{{ route('admin.agents.show', $f->referrer) }}">{{ $f->referrer->code }} {{ $f->referrer->company }}</a>
      @if ($f->referral_amount !== null)・紹介報酬 {{ PV::yen($f->referral_amount) }}（料率 {{ rtrim(rtrim(number_format((float) $f->referral_rate * 100, 4), '0'), '.') }}%・{{ $f->paid_on->format('Y年n月') }}分）@else・入金確認後に紹介報酬を計上@endif @else—@endif</dd>
    <dt>メール</dt><dd>{{ $f->mailed_at?->format('Y-m-d H:i') ?? '未送信' }}</dd>
  </dl>
  @if ($f->status === 'unpaid' && $canAct)
    <form class="row" method="post" action="{{ route('admin.join-fees.paid', $f) }}" style="align-items:flex-end;flex-wrap:wrap;margin-top:12px" data-confirm="入金済みにしますか？紹介報酬がこの入金日の月に計上されます。">@csrf
      <x-field name="paid_on" type="date" label="入金日" :value="today()->toDateString()" :required="true" />
      <x-field name="payment_note" label="メモ（任意）" maxlength="255" />
      <button class="btn p" type="submit" style="margin-bottom:16px">入金済みにする</button>
    </form>
    <div class="row">
      <form method="post" action="{{ route('admin.join-fees.resend', $f) }}">@csrf<button class="btn s" type="submit">メールを再送</button></form>
      <form method="post" action="{{ route('admin.join-fees.void', $f) }}" data-confirm="この請求書を取り消す" data-danger data-reason>@csrf<button class="btn s o" type="submit">取り消す</button></form>
    </div>
  @endif
  </div>
  @include('join-fees._paper')
</x-app>
