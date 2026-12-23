@props(['portal', 'title', 'crumbs' => []])
@php
    $user = auth($portal->guard())->user();
    [$who, $whoSub] = $user->menuIdentity();
    $icons = config('icons');
    $icon = fn ($k) => '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="'.e($icons[$k] ?? $icons['info']).'"/></svg>';
    // Owners who are both merchant and agent: one tap to the other portal ([url, label, short label for the phone top bar]).
    $switch = null;
    if ($portal === \App\Support\Portal::Merchant && $user->role === 'owner' && \App\Support\MerchantAgent::agentFor($user)?->status === 'active') {
        $switch = [route('merchant.agent.open', ['to' => 'agent.dashboard']), '代理店管理画面に切り替える', '代理店へ切替'];
    } elseif ($portal === \App\Support\Portal::Agent && $user->role === 'owner' && $user->agent?->merchant_id) {
        $switch = [route('agent.to-merchant'), '加盟店管理画面に切り替える', '加盟店へ切替'];
    }
@endphp
<x-layouts.base :portal="$portal" :title="$title" :menu="true" :switch="$switch">
<div class="shell app">
  <div class="side-bg" data-menu-close hidden></div>
  <nav class="side" id="side" aria-label="メニュー">
    <div class="sidehead"><span class="hint">{{ $portal->label() }}</span><b>{{ $who }}</b><br><span class="hint">{{ $whoSub }}</span></div>
    @foreach (config('menus.'.$portal->value) as [$section, $items])
      <div class="grp">
        @if ($section)<h4>{{ $section }}</h4>@endif
        @foreach ($items as $item)
          @php [$label, $route, $ic] = $item; $roles = $item[3] ?? null; @endphp
          @continue($roles && ! $user->hasRole(...$roles))
          @if (Route::has($route))
            <a href="{{ route($route) }}" title="{{ $label }}" @class(['on' => request()->routeIs($route.'*')])>{!! $icon($ic) !!}<span>{{ $label }}</span></a>
          @else
            <a class="soon" aria-disabled="true" title="{{ $label }}（準備中）">{!! $icon($ic) !!}<span>{{ $label }}</span><small>準備中</small></a>
          @endif
        @endforeach
      </div>
    @endforeach
    @if ($portal === \App\Support\Portal::Merchant && ($agentMenu = \App\Support\MerchantAgent::menu($user)))
      <div class="grp"><h4>代理店</h4>
        @foreach ($agentMenu as [$label, $url, $ic, $active])
          <a href="{{ $url }}" title="{{ $label }}" @class(['on' => $active && request()->routeIs($active)])>{!! $icon($ic) !!}<span>{{ $label }}</span></a>
        @endforeach
      </div>
    @endif
    @if ($portal === \App\Support\Portal::Agent && $user->role === 'owner' && $user->agent?->merchant_id)
      <div class="grp"><h4>加盟店</h4>
        <a href="{{ route('agent.to-merchant') }}" title="加盟店管理画面へ">{!! $icon('store') !!}<span>加盟店管理画面へ</span></a>
      </div>
    @endif
    <div class="sidefoot">
      <form method="post" action="{{ $portal->route('logout') }}">@csrf<button class="btn w" type="submit">{!! $icon('logout') !!}ログアウト</button></form>
    </div>
  </nav>
  <main>
    @if ($portal !== \App\Support\Portal::Admin)
      <div class="pbar pbar-{{ $portal->value }}"><b>いまは「{{ $portal->label() }}」です</b>@if ($switch)<a class="btn s" href="{{ $switch[0] }}">{{ $switch[1] }}</a>@endif</div>
    @endif
    <div class="crumb">
      <a href="{{ $portal->route('dashboard') }}">{{ $portal->label() }}</a>
      @foreach ($crumbs as [$cl, $cu]) › <a href="{{ $cu }}">{{ $cl }}</a> @endforeach
      › <span aria-current="page">{{ $title }}</span>
    </div>
    <h1>{{ $title }}</h1>
    @if ($portal === \App\Support\Portal::Merchant && $user?->merchant?->liveBlocked())
      <div class="alert w" role="status" data-live-blocked><b>オンライン初期費用のお支払い待ちです。</b>ご入金を確認するまで、本番の決済（決済リンク・請求書・HTMLタグ決済・API・本番のWebhook）はご利用いただけません。テストモード（テストキー sk_test_）は今すぐご利用いただけます。
        <a href="{{ route('merchant.fee-invoices.index') }}">請求書を確認する</a></div>
    @endif
    @if (session('status'))<div class="alert ok" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="alert err" role="alert">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert err" role="alert">入力内容を確認してください。</div>@endif
    {{ $slot }}
  </main>
</div>
</x-layouts.base>
