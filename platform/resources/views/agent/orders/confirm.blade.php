@php
    use App\Support\PaymentView as PV;
    $portal = \App\Support\Portal::Agent;
    $pct = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2), '0'), '.');
@endphp
<x-app :portal="$portal" title="注文内容の確認" :crumbs="[['端末購入（仕入れ）', route('agent.shop')]]">
  <div class="steps"><div class="done">1. 台数とお届け先</div><div class="cur">2. 注文内容の確認</div><div>3. 注文完了（請求書発行）</div></div>
  <div class="card" style="margin-bottom:16px"><h3>ご注文内容</h3>
      <div class="tw"><table><thead><tr><th>品目</th><th class="n">数量</th><th class="n">単価（税抜）</th><th class="n">金額（税抜）</th></tr></thead><tbody>
        @foreach ($q['lines'] as $l)<tr><td>{{ $l['label'] }}</td><td class="n">{{ $l['qty'] }}</td><td class="n">{{ PV::yen($l['unit']) }}</td><td class="n">{{ PV::yen($l['amount']) }}</td></tr>@endforeach
        @foreach ($q['taxes'] as $rate => $t)<tr><td colspan="3">消費税（{{ $pct($rate) }}%）</td><td class="n">{{ PV::yen($t['tax']) }}</td></tr>@endforeach
        <tr><td colspan="3"><b>合計（税込）</b></td><td class="n"><b>{{ PV::yen($q['total']) }}</b></td></tr>
      </tbody></table></div></div>
  <div class="card"><h3>お支払い・お届け</h3><dl class="kv">
      <dt>お支払い方法</dt><dd>銀行振込（注文後に請求書を発行）</dd>
      <dt>支払期限</dt><dd>{{ today()->addDays($dueDays)->format('Y-m-d') }}（注文日から{{ $dueDays }}日）</dd>
      <dt>お届け先</dt><dd>{{ $shipTo['name'] }}<br>〒{{ $shipTo['postal'] }} {{ $shipTo['address'] }}<br>TEL {{ $shipTo['phone'] }}</dd></dl>
      <form method="post" action="{{ route('agent.orders.store') }}" class="row" style="margin-top:14px">@csrf
        @foreach ($data as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <a class="btn" href="{{ route('agent.shop') }}">戻って修正</a><button class="btn p" type="submit">注文を確定する</button></form>
      <p class="hint">注文を確定すると請求書を発行し、メールでお知らせします。入金前であれば注文詳細からキャンセルできます。</p></div>
</x-app>
