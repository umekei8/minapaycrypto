@php
    use App\Services\BusinessCards\BusinessCardOrders as BCO;
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $q = BCO::quote((int) old('quantity', 1) ?: 1);
@endphp
<x-app :portal="$portal" title="名刺発注">
  <div class="steps"><div class="cur">1. 名刺の内容・発注数・配送先</div><div>2. ご注文内容の確認</div><div>3. 注文完了（お振込み）</div></div>
  @if ($blocked)
    <div class="alert i">ただいま名刺のご注文を受け付けていません（お振込先の準備中）。準備ができしだい、この画面から注文できるようになります。</div>
  @else
    <form class="sec" method="post" action="{{ route('agent.business-cards.confirm') }}" data-bc-form data-prefectures="{{ implode(',', $prefectures) }}" data-unit="{{ $unit }}" data-shipping="{{ $shipping }}" data-per="{{ $per }}">@csrf
      <div>
        <div class="card form" style="max-width:none"><h3>名刺の内容</h3>
          <p class="hint" style="margin:0">入力した内容は「名刺のイメージ」にすぐ反映されます。英語の項目は半角英数字で入力してください。</p>
          <x-field name="card_name_ja" label="名前（日本語）" :value="$card['name_ja']" :required="true" maxlength="40" data-bc-input="name_ja" placeholder="山田 太郎" />
          <x-field name="card_name_en" label="名前（英語）" :value="$card['name_en']" :required="true" maxlength="60" data-bc-input="name_en" placeholder="Taro Yamada" />
          <x-field name="card_email" label="メール" type="email" :value="$card['email']" :required="true" maxlength="100" data-bc-input="email" placeholder="taro.yamada@example.com" />
          <x-field name="card_company_ja" label="会社名（日本語）" :value="$card['company_ja']" :required="true" maxlength="60" data-bc-input="company_ja" placeholder="株式会社サンプル商事" />
          <x-field name="card_company_en" label="会社名（英語）" :value="$card['company_en']" :required="true" maxlength="100" data-bc-input="company_en" placeholder="Sample Trading Co., Ltd." />
          <x-field name="card_postal" label="郵便番号（〒）" :value="$card['postal']" :required="true" data-bc-input="postal" placeholder="100-0001" />
          <x-field name="card_address_ja" label="住所（日本語）" :value="$card['address_ja']" :required="true" maxlength="120" data-bc-input="address_ja" placeholder="東京都千代田区○○1-2-3 サンプルビル4階" />
          <x-field name="card_address_en" label="住所（英語）" :value="$card['address_en']" :required="true" maxlength="160" data-bc-input="address_en" placeholder="Sample Building 4F, 1-2-3, Chiyoda-ku, Tokyo, Japan" />
        </div>
        <div class="card form" style="max-width:none"><h3>発注数・配送先</h3>
          <x-field name="quantity" label="発注数（個）" type="number" :value="1" :required="true" min="1" max="{{ BCO::MAX_QUANTITY }}" hint="1〜{{ BCO::MAX_QUANTITY }}個" />
          <div class="f"><label>配送先 <span class="req">*</span></label>
            <label style="font-weight:400"><input type="radio" name="ship" value="registered" @checked(old('ship', $defaultShip) === 'registered')> 登録住所（{{ $a->company }}　〒{{ $a->postal_code }} {{ $a->address }}）</label>
            @if ($defaultShip === 'card')<div class="hint" style="color:var(--red)">登録住所に都道府県がないため、このままでは選べません。名刺の住所か別の住所をご指定ください。</div>@endif
            <label style="font-weight:400"><input type="radio" name="ship" value="card" @checked(old('ship', $defaultShip) === 'card')> 名刺に記載の住所に送る</label>
            <div class="hint" data-ship-when="card" @if (old('ship', $defaultShip) !== 'card') hidden @endif style="margin:-4px 0 6px 1.6em">送り先：<span data-bc-shipto></span></div>
            <div class="hint" data-bc-shipto-warn hidden style="color:var(--red)">名刺の住所（日本語）を都道府県名から入力してください。直すと、ここにすぐ反映されます。</div>
            <label style="font-weight:400"><input type="radio" name="ship" value="other" @checked(old('ship') === 'other')> 別の住所を指定</label>
            @error('ship')<div class="err">{{ $message }}</div>@enderror</div>
          <fieldset data-ship-when="other" @if (old('ship', $defaultShip ?? 'registered') !== 'other') hidden @endif style="border:1px solid var(--line);border-radius:12px;padding:12px"><legend class="hint">別の住所</legend>
            <x-field name="ship_name" label="宛名" /><x-field name="ship_postal" label="郵便番号" placeholder="100-0001" /><x-field name="ship_address" label="住所" /><x-field name="ship_phone" label="電話番号" /></fieldset>
          <div class="row"><button class="btn p" type="submit">ご注文内容の確認へ</button></div>
        </div>
      </div>
      <div>
        <div class="card" style="position:sticky;top:16px"><h3>名刺のイメージ</h3>
          @include('business-cards._card', ['card' => collect($card)->map(fn ($v, $k) => old('card_'.$k, $v))->all()])
          <p class="hint">イメージは確認用です。実際の名刺は、ご入力の内容をもとに運営が制作します（サイズ 91×55mm）。</p>
          <dl class="kv" style="margin-top:12px">
            <dt>価格</dt><dd>{{ PV::yen($unit) }}／個（税込）</dd>
            <dt>送料</dt><dd>{{ PV::yen($shipping) }}（税込）／{{ $per }}個ごと</dd>
            <dt>小計</dt><dd data-bc-amount="subtotal">{{ PV::yen($q['subtotal']) }}</dd>
            <dt>送料</dt><dd data-bc-amount="shipping">{{ PV::yen($q['shipping']) }}</dd>
            <dt><b>合計（税込）</b></dt><dd><b data-bc-amount="total">{{ PV::yen($q['total']) }}</b>（うち消費税 <span data-bc-amount="tax">{{ PV::yen($q['tax']) }}</span>）</dd>
          </dl>
          <p class="hint">お支払いは銀行振込です（注文後にお振込先を表示します）。ご入金の確認後に手配し、発送します。お届けは日本国内のみです。</p>
        </div>
      </div>
    </form>
    <script src="{{ asset('js/ship-choice.js') }}?v={{ filemtime(public_path('js/ship-choice.js')) }}" defer></script>
    <script src="{{ asset('js/business-card.js') }}?v={{ filemtime(public_path('js/business-card.js')) }}" defer></script>
  @endif
</x-app>
