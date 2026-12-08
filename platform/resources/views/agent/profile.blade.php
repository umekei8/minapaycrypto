@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2), '0'), '.').'%';
@endphp
<x-app :portal="$portal" title="代理店情報">
  <div class="alert i">登録内容の変更は、{{ config('operator.support_email') }} までご連絡ください。</div>
  <div class="sec">
    <div class="card"><h3>代理店情報</h3><dl class="kv">
      <dt>代理店コード</dt><dd>{{ $a->code }}</dd><dt>ランク</dt><dd>{{ $a->rank->code }} {{ $a->rank->name }}</dd>
      <dt>会社名・屋号</dt><dd>{{ $a->company }}</dd><dt>代表者</dt><dd>{{ $a->representative }}</dd>
      <dt>連絡先メール</dt><dd>{{ $a->email }}</dd><dt>電話番号</dt><dd>{{ $a->phone }}</dd>
      <dt>住所</dt><dd>@if ($a->postal_code)〒{{ $a->postal_code }} @endif{{ $a->address }}</dd>
      <dt>報酬の振込先</dt><dd>{{ $a->bankText() ?? '未登録（サポートまでご連絡ください）' }}</dd>
      <dt>紹介元</dt><dd>{{ $a->referrer?->code ?? 'なし' }}</dd><dt>登録日</dt><dd>{{ $a->created_at->format('Y-m-d') }}</dd>
    </dl></div>
    <div class="card"><h3>ランクの条件</h3>
      @if ($term)<dl class="kv"><dt>月額費用</dt><dd>{{ PV::yen($term->monthly_fee) }}（税込）</dd><dt>端末販売報酬</dt><dd>{{ PV::yen($term->terminal_reward) }}／台（税込）</dd><dt>継続報酬</dt><dd>紹介加盟店の決済額の {{ $pct($term->continuing_rate) }}</dd><dt>紹介報酬</dt><dd>紹介した代理店の加盟金の {{ $pct($term->referral_rate) }}</dd></dl>
      @else<p class="hint">未設定です。</p>@endif
    </div>
  </div>
</x-app>
