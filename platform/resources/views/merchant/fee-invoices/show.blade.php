<x-app :portal="$portal" :title="'請求書：'.$inv->number" :crumbs="[['利用料・請求書', route('merchant.fee-invoices.index')]]">
  <div class="row" style="margin-bottom:12px">{!! $inv->badge() !!}
    <span class="hint">@if ($inv->status === 'paid'){{ $inv->paid_on->format('Y-m-d') }} 入金確認済@else支払期限 {{ $inv->due_on->format('Y-m-d') }}@endif</span>
    <span class="sp" style="flex:1"></span><a class="btn" href="{{ route('merchant.fee-invoices.csv', $inv) }}">対象取引の明細（CSV）</a></div>
  @include('fee-invoices._paper')
</x-app>
