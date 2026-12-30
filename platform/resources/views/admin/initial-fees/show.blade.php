<x-app :portal="$portal" :title="'オンライン初期費用の請求書：'.$f->number" :crumbs="[['加盟店管理', route('admin.merchants.index')], [$f->merchant->code, route('admin.merchants.show', $f->merchant)]]">
  <div class="card"><dl class="kv">
    <dt>状態</dt><dd>{!! $f->badge() !!}@if ($f->paid_on) {{ $f->paid_on->format('Y-m-d') }} 入金@endif @if ($f->payment_note)（{{ $f->payment_note }}）@endif</dd>
    <dt>本番の決済</dt><dd>@if ($f->merchant->liveBlocked())<span class="b w">停止中（初期費用の入金待ち）</span>@else<span class="b ok">利用可</span>@endif</dd>
    <dt>メール</dt><dd>{{ $f->mailed_at?->format('Y-m-d H:i') ?? '未送信' }}</dd>
    <dt>紹介報酬</dt><dd>@if ($f->referral_amount !== null){{ $f->referralAgent?->code }} {{ $f->referralAgent?->company }}：{{ PV::yen($f->referral_amount) }}（{{ PV::yen($f->referral_base) }} × {{ rtrim(rtrim(number_format((float) $f->referral_rate * 100, 4), '0'), '.') }}%・{{ $f->paid_on->format('Y年n月') }}分）@elseif ($f->merchant->agent)入金確認後に紹介代理店 {{ $f->merchant->agent->code }} へ計上@else—（紹介代理店なし）@endif</dd>
  </dl>
  @if ($f->status === 'unpaid' && $canAct)
    <form class="row" method="post" action="{{ route('admin.initial-fees.paid', $f) }}" style="align-items:flex-end;flex-wrap:wrap;margin-top:12px" data-confirm="入金済みにしますか？加盟店の本番の決済が使えるようになります。">@csrf
      <x-field name="paid_on" type="date" label="入金日" :value="today()->toDateString()" :required="true" />
      <x-field name="payment_note" label="メモ（任意）" maxlength="255" />
      <button class="btn p" type="submit" style="margin-bottom:16px">入金済みにする</button>
    </form>
    <div class="row">
      <form method="post" action="{{ route('admin.initial-fees.resend', $f) }}">@csrf<button class="btn s" type="submit">メールを再送</button></form>
      <form method="post" action="{{ route('admin.initial-fees.void', $f) }}" data-confirm="この請求書を取り消す（本番の決済は止まったままです）" data-danger data-reason>@csrf<button class="btn s o" type="submit">取り消す</button></form>
    </div>
  @elseif ($f->status === 'paid' && $canAct)
    <form method="post" action="{{ route('admin.initial-fees.unpaid', $f) }}" style="margin-top:12px" data-confirm="未入金に戻す（加盟店の本番の決済は止まります）" data-danger data-reason>@csrf<button class="btn s o" type="submit">未入金に戻す</button></form>
  @endif
  </div>
  @include('initial-fees._paper')
</x-app>
