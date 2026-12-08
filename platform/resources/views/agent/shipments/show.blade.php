@php $portal = \App\Support\Portal::Agent; @endphp
<x-app :portal="$portal" :title="'出荷登録：'.$s->merchant->store_name" :crumbs="[['保有・出荷管理', route('agent.stock.index')]]">
  <div class="sec">
    @include('terminal-shipments._info')
    @if ($s->status === 'requested')
      @include('terminal-shipments._ship_form', ['action' => route('agent.shipments.ship', $s), 'shortHint' => '「端末購入（仕入れ）」から注文し、到着を確認すると選べるようになります。'])
    @endif
  </div>
</x-app>
