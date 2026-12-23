{{--
  Business card preview (front and back, 91 × 55 mm), from $card (BusinessCardOrder::CARD_FIELDS keys).
  An approximation for confirming the content; the printed card is produced by the operator from the order data.
  Text elements carry data-bc="<field>" so public/js/business-card.js can update them while the agent types.
--}}
@php
    // Sample wording shown faded while a field is still empty (the order form only).
    $ph = ['name_ja' => '山田 太郎', 'name_en' => 'Taro Yamada', 'email' => 'taro.yamada@example.com', 'company_ja' => '株式会社サンプル商事',
        'company_en' => 'Sample Trading Co., Ltd.', 'postal' => '000-0000', 'address_ja' => '東京都○○区○○ 1-2-3', 'address_en' => '1-2-3, Sample Ward, Tokyo, Japan'];
    $c = fn ($k) => trim((string) ($card[$k] ?? '')) !== '' ? e($card[$k]) : '<span class="bc-ph">'.e($ph[$k]).'</span>';
@endphp
@once<link rel="stylesheet" href="{{ asset('css/business-card.css') }}?v={{ filemtime(public_path('css/business-card.css')) }}">@endonce
<div class="bcards" aria-label="名刺のイメージ">
  <figure class="bc-wrap"><div class="bc bc-front">
    <img class="bc-logo" src="{{ asset('img/business-card/ganecci-front.webp') }}" alt="GANECCI">
    <img class="bc-jpx" src="{{ asset('img/business-card/jpx.webp') }}" alt="東証上場 JPX">
    <img class="bc-pill" src="{{ asset('img/business-card/group-pill.webp') }}" alt="売れるネット広告社グループ">
    <div class="bc-ja"><small>代理店</small><b data-bc="name_ja" data-ph="{{ $ph['name_ja'] }}">{!! $c('name_ja') !!}</b></div>
    <div class="bc-rule"></div>
    <div class="bc-en"><small>Agency</small><b data-bc="name_en" data-ph="{{ $ph['name_en'] }}">{!! $c('name_en') !!}</b></div>
    <div class="bc-addr"><div class="bc-co" data-bc="company_ja" data-ph="{{ $ph['company_ja'] }}">{!! $c('company_ja') !!}</div><div>〒<span data-bc="postal" data-ph="{{ $ph['postal'] }}">{!! $c('postal') !!}</span></div><div data-bc="address_ja" data-ph="{{ $ph['address_ja'] }}">{!! $c('address_ja') !!}</div></div>
    <div class="bc-mail">メール：<span data-bc="email" data-ph="{{ $ph['email'] }}">{!! $c('email') !!}</span></div>
  </div><figcaption>表面</figcaption></figure>
  <figure class="bc-wrap"><div class="bc bc-back">
    <img class="bc-pill" src="{{ asset('img/business-card/group-pill-dark.webp') }}" alt="売れるネット広告社グループ">
    <img class="bc-jpx" src="{{ asset('img/business-card/jpx.webp') }}" alt="東証上場 JPX">
    <div class="bc-en"><b data-bc="name_en" data-ph="{{ $ph['name_en'] }}">{!! $c('name_en') !!}</b><small>Agency</small></div>
    <img class="bc-logo" src="{{ asset('img/business-card/ganecci-back.webp') }}" alt="GANECCI">
    <div class="bc-addr"><div class="bc-co" data-bc="company_en" data-ph="{{ $ph['company_en'] }}">{!! $c('company_en') !!}</div><div data-bc="address_en" data-ph="{{ $ph['address_en'] }}">{!! $c('address_en') !!}</div><div>Mail : <span data-bc="email" data-ph="{{ $ph['email'] }}">{!! $c('email') !!}</span></div></div>
  </div><figcaption>裏面</figcaption></figure>
</div>
