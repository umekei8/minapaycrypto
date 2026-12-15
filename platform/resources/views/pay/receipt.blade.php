{{-- Receipt for a completed public payment. The issuer is the merchant; the customer types the addressee. --}}
@php
    use App\Support\PaymentView as PV;
    $m = $merchant;
    $c = $p->currency;
    $paid = (float) $p->received_amount > 0 ? $p->received_amount : $p->crypto_amount;
@endphp
<x-pay.layout :merchant="$merchant" :title="__('領収書')" :wide="true">
  <form class="form row" method="get" action="{{ route('pay.receipt.show', $p) }}" style="margin:12px 0;flex-wrap:wrap;align-items:flex-end">
    <div class="f" style="flex:1;min-width:200px;margin:0"><label for="to">{{ __('宛名（任意）') }}</label><input id="to" name="to" value="{{ $to }}" maxlength="60" autocomplete="organization"></div>
    <button class="btn" type="submit">{{ __('宛名を反映') }}</button>
  </form>
  <div class="pdfwrap"><div class="pdfbar"><span>No. {{ $p->public_id }}</span><span class="row"><button class="btn s" type="button" onclick="window.print()">{{ __('印刷・PDF保存') }}</button></span></div>
  <div class="paper"><h2 class="ttl">{{ __('領収書') }}</h2>
    <div class="two"><div><div class="to">{{ __(':name 様', ['name' => $to !== '' ? $to : '　　　　　　　　']) }}</div>
        <div class="amt"><span>{{ __('金額') }}</span><b>{{ PV::yen($p->total_jpy) }}</b></div>
        <p>{!! __('但し　:forとして<br>上記正に領収いたしました。', ['for' => e($p->description ?: __('お買い上げ代金'))]) !!}</p></div>
      <div style="text-align:right"><p>No. {{ $p->public_id }}<br>{{ $p->confirmed_at?->format('Y-m-d') }}</p>
        <p style="position:relative">@if ($seal = $m->sealDataUri())<img src="{{ $seal }}" alt="{{ __('店印') }}" style="position:absolute;right:-12px;top:-8px;max-width:72px;max-height:72px;opacity:.85">@endif
          <b>{{ $m->store_name }}</b><br>{{ $m->company }}@if ($m->address)<br>@if ($m->postal_code)〒{{ $m->postal_code }} @endif{{ $m->address }}@endif</p></div></div>
    <table><tbody>
      <tr><td>{{ __('お支払い方法') }}</td><td>{{ __('暗号資産（みなペイ Crypto）') }}</td></tr>
      @if ($c && $paid !== null)<tr><td>{{ __('お支払い数量') }}</td><td>{{ PV::amount($paid, $c) }} {{ $c }}</td></tr>@endif
      @if ($c && $p->rate_jpy)<tr><td>{{ __('適用レート') }}</td><td>1 {{ $c }} = {{ \App\Services\Billing\FeeBilling::rateText((string) $p->rate_jpy) }}</td></tr>@endif
      @if ($p->fee_payer === 'customer' && (int) $p->fee_jpy > 0)<tr><td>{{ __('うち決済手数料') }}</td><td>{{ PV::yen($p->fee_jpy) }}</td></tr>@endif
      @if ($tx)<tr><td>TxID</td><td><code style="word-break:break-all">{{ $tx->tx_hash }}</code></td></tr>@endif
    </tbody></table>
    <p class="hint">{{ __('この領収書は :store が発行するものです。商品・サービスの内容や消費税についてのお問い合わせは :store へお願いします。', ['store' => $m->store_name]) }}</p>
  </div></div>
  <a class="btn w" href="{{ route('pay.show', $p) }}">{{ __('お支払いページに戻る') }}</a>
</x-pay.layout>
