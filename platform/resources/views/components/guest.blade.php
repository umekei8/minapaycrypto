@props(['portal', 'title' => null])
<x-layouts.base :portal="$portal" :title="$title">
<div style="padding:24px 16px">
  <div class="login">
    <img class="lg" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
    @php($applying = request()->routeIs('merchant.apply.*', 'agent.apply.*') && ! auth($portal->guard())->check())
    <p class="sub">{{ $applying ? 'みなペイ Crypto お申込み' : $portal->label() }}{{ $title ? '：'.$title : '' }}</p>
    @if (session('status'))<div class="alert ok" role="status">{{ session('status') }}</div>@endif
    {{ $slot }}
  </div>
</div>
</x-layouts.base>
