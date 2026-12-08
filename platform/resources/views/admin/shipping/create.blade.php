@php $portal = \App\Support\Portal::Admin; @endphp
<x-app :portal="$portal" title="出荷指示を作成" :crumbs="[['出荷指示', route('admin.shipping.index')]]">
  <form class="card form" method="post" action="{{ route('admin.shipping.store') }}" style="max-width:640px">@csrf
    <p class="hint" style="margin-top:0">追加の端末や、代理登録した加盟店の端末を出荷するときに使います。出荷元は加盟店の紹介代理店です（紹介代理店がなければ運営の在庫）。</p>
    <x-field name="merchant_code" label="加盟店コード" :value="$merchant?->code" :required="true" placeholder="M-0001" />
    @if ($merchant)<p class="hint" style="margin-top:-6px">{{ $merchant->store_name }}（出荷元：{{ $merchant->agent ? $merchant->agent->code.' '.$merchant->agent->company : '運営' }}）</p>@endif
    <div class="sec"><x-field name="quantity" label="台数" type="number" :value="1" :required="true" min="1" max="50" />
      <x-field name="due_on" label="出荷期限" type="date" :value="today()->addDays(\App\Models\TerminalShipment::DUE_DAYS)->toDateString()" :required="true" /></div>
    <div class="row"><a class="btn" href="{{ route('admin.shipping.index') }}">戻る</a><button class="btn p" type="submit">作成する（代理店へメール）</button></div>
  </form>
</x-app>
