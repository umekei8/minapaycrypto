@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="端末購入（仕入れ）">
  <div class="steps"><div class="cur">1. 台数とお届け先</div><div>2. 注文内容の確認</div><div>3. 注文完了（請求書発行）</div></div>
  @if ($blocked)
    <div class="alert i">ただいま端末のご注文を受け付けていません（価格・請求書の準備中）。準備ができしだい、この画面から注文できるようになります。</div>
  @else
    <div class="sec">
      <div class="card"><h3>MinaPay 決済端末（ZCS Z108）</h3>
        @php([$body, $ship] = $unit['lines'])
        <dl class="kv"><dt>端末本体（1台あたり・税抜）</dt><dd>{{ PV::yen($body['unit']) }}（税込 {{ PV::yen($body['unit'] + \App\Support\Tax::of($body['unit'], $body['tax_rate'])) }}）</dd>
          <dt>送料（1回の配送・税抜）</dt><dd>{{ PV::yen($ship['unit']) }}（税込 {{ PV::yen($ship['unit'] + \App\Support\Tax::of($ship['unit'], $ship['tax_rate'])) }}）<span class="hint">全国一律。一部の地域は異なります（確認画面に表示）。</span></dd></dl>
        <ul class="hint" style="padding-left:18px;margin-top:12px"><li>レシートプリンター内蔵・お客様側ディスプレイ付き</li><li>みなペイ Crypto アプリ導入済みで出荷します</li><li>お支払いは銀行振込です（注文後に請求書を発行）。ご入金の確認後に出荷します</li><li>お届けは日本国内のみです。送料は台数にかかわらず1回の配送ごとです</li></ul></div>
      <form class="card form" method="post" action="{{ route('agent.shop.confirm') }}">@csrf<h3>ご注文</h3>
        <x-field name="quantity" label="台数" type="number" :value="1" :required="true" min="1" max="{{ \App\Services\Terminals\TerminalOrders::MAX_QUANTITY }}" />
        <div class="f"><label>お届け先 <span class="req">*</span></label>
          <label style="font-weight:400"><input type="radio" name="ship" value="registered" @checked(old('ship', 'registered') === 'registered')> 登録住所（{{ $a->company }}　〒{{ $a->postal_code }} {{ $a->address }}）</label>
          <label style="font-weight:400"><input type="radio" name="ship" value="other" @checked(old('ship') === 'other')> 別の住所を指定</label>
          @error('ship')<div class="err">{{ $message }}</div>@enderror</div>
        <fieldset data-ship-when="other" @if (old('ship', $defaultShip ?? 'registered') !== 'other') hidden @endif style="border:1px solid var(--line);border-radius:12px;padding:12px"><legend class="hint">別の住所</legend>
          <x-field name="ship_name" label="宛名" /><x-field name="ship_postal" label="郵便番号" placeholder="100-0001" /><x-field name="ship_address" label="住所" /><x-field name="ship_phone" label="電話番号" /></fieldset>
        <div class="row"><button class="btn p" type="submit">注文内容の確認へ</button></div></form>
    </div>
  @endif
<script src="{{ asset('js/ship-choice.js') }}?v={{ filemtime(public_path('js/ship-choice.js')) }}" defer></script>
</x-app>
