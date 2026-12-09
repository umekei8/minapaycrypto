<x-layouts.base :portal="$portal" :title="'加盟金の請求書：'.$f->number">
<div style="padding:24px 16px">
  <div style="max-width:820px;margin:0 auto">
    <img class="lg" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto" style="height:36px;margin-bottom:16px">
    @if ($f->status === 'unpaid')<div @class(['alert', 'r' => $f->isOverdue(), 'w' => ! $f->isOverdue()])>お支払い期限は {{ $f->due_on->format('Y-m-d') }} です。お振込名義の前に請求番号「{{ str_replace('-', '', $f->number) }}」を入れてください。ご入金を確認しましたら、{{ $f->agent->merchant_id ? '加盟店管理画面から代理店の機能をご利用いただけるようになります（ご案内をメールでお送りします）' : '代理店管理画面のパスワード設定のご案内をメールでお送りします' }}。</div>
    @else<div class="alert ok">{{ $f->paid_on->format('Y-m-d') }} にご入金を確認しました。</div>@endif
    @include('join-fees._paper')
  </div>
</div>
</x-layouts.base>
