@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
@endphp
<x-app :portal="$portal" title="ご注文内容の確認" :crumbs="[['名刺発注', route('agent.business-cards.shop')]]">
  <div class="steps"><div class="done">1. 名刺の内容・発注数・配送先</div><div class="cur">2. ご注文内容の確認</div><div>3. 注文完了（お振込み）</div></div>
  <div class="card"><h3>名刺のイメージ</h3>@include('business-cards._card', ['card' => $card])
    <p class="hint">イメージは確認用です。実際の名刺は、ご入力の内容をもとに運営が制作します（サイズ 91×55mm）。</p></div>
  <div class="sec">
    <div class="card"><h3>名刺の内容</h3>@include('business-cards._content', ['card' => $card])</div>
    <div class="card"><h3>ご注文内容</h3>
      <div class="tw"><table><tbody>
        <tr><td>名刺（{{ PV::yen($q['unit']) }}／個・税込）× {{ $q['quantity'] }}個</td><td class="n">{{ PV::yen($q['subtotal']) }}</td></tr>
        <tr><td>送料（税込）</td><td class="n">{{ PV::yen($q['shipping']) }}</td></tr>
        <tr><td><b>合計（税込）</b></td><td class="n"><b>{{ PV::yen($q['total']) }}</b></td></tr>
        <tr><td class="hint">うち消費税（10%）</td><td class="n hint">{{ PV::yen($q['tax']) }}</td></tr>
      </tbody></table></div>
      <dl class="kv" style="margin-top:12px">
        <dt>発注数</dt><dd>{{ $q['quantity'] }}個</dd>
        <dt>配送先</dt><dd>{{ $shipTo['name'] }}<br>〒{{ $shipTo['postal'] }} {{ $shipTo['address'] }}<br>TEL {{ $shipTo['phone'] }}</dd>
        <dt>お支払い方法</dt><dd>銀行振込（注文後にお振込先を表示します）</dd>
        <dt>支払期限</dt><dd>{{ today()->addDays($dueDays)->format('Y-m-d') }}（注文日から{{ $dueDays }}日）</dd>
      </dl></div>
  </div>
  <div class="card">
    <p style="margin:0 0 12px;font-size:16px"><b>こちらで購入で間違い無いですか？</b>（合計 {{ PV::yen($q['total']) }}・税込）</p>
    <form method="post" action="{{ route('agent.business-cards.store') }}" class="row">@csrf
      @foreach ($data as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <button class="btn" type="submit" formaction="{{ route('agent.business-cards.back') }}" formnovalidate>修正する</button>
      <button class="btn p" type="submit">購入を確定する</button></form>
    <p class="hint">購入を確定するとご注文を受け付け、メールでお知らせします。運営が手配を始める（手配中）までは、注文詳細からキャンセルできます（ご入金後のキャンセルは、運営からお振込みで返金します）。</p></div>
</x-app>
