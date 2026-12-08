<x-app :portal="$portal" :title="'加盟金の請求書：'.$f->number" :crumbs="[['代理店紹介', route('agent.referrals.index')]]">
  @if ($f->status === 'unpaid')<div @class(['alert', 'r' => $f->isOverdue(), 'w' => ! $f->isOverdue()])>お支払い期限は {{ $f->due_on->format('Y-m-d') }} です。お振込名義の前に請求番号「{{ str_replace('-', '', $f->number) }}」を入れてください。</div>
  @else<div class="alert ok">{{ $f->paid_on->format('Y-m-d') }} にご入金を確認しました。</div>@endif
  @include('join-fees._paper')
</x-app>
