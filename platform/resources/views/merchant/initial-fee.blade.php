<x-app :portal="$portal" :title="'オンライン初期費用の請求書：'.$f->number" :crumbs="[['利用料・請求書', route('merchant.fee-invoices.index')]]">
  @if ($f->status === 'unpaid')<div @class(['alert', 'r' => $f->isOverdue(), 'w' => ! $f->isOverdue()])>お支払い期限は {{ $f->due_on->format('Y-m-d') }} です。お振込名義の前に請求番号「{{ $f->transferRef() }}」を入れてください。ご入金を確認しましたら、本番の決済をご利用いただけます（メールでお知らせします）。</div>
  @else<div class="alert ok">{{ $f->paid_on->format('Y-m-d') }} にご入金を確認しました。</div>@endif
  @include('initial-fees._paper')
</x-app>
