{{-- The note under the currency choice. $about: 'goods' (store's goods / refunds) or 'invoice' (the invoice's content). --}}
{!! __($about === 'invoice'
    ? '通貨を選んでお支払いを進めると、:termsに同意したものとみなします。暗号資産の送金は取り消せません。請求の内容についてのお問い合わせは :store へお願いします。'
    : '通貨を選んでお支払いを進めると、:termsに同意したものとみなします。暗号資産の送金は取り消せません。商品・返金についてのお問い合わせは :store へお願いします。', [
    'terms' => '<a href="'.e(route('terms.user')).'" target="_blank" rel="noopener">'.e(__('決済サービス利用規約')).'</a>',
    'store' => e($merchant->store_name),
]) !!}
