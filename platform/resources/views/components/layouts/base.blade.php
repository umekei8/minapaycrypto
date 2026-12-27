@props(['portal', 'title' => null, 'public' => false, 'menu' => false, 'switch' => null])
@php
    // Application pages are seen before any account exists: name the service, not a portal.
    $applying = request()->routeIs('merchant.apply.*', 'agent.apply.*', 'agent.join-fees.signed') && ! auth($portal->guard())->check();
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icon-192.png') }}"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>{{ $title ?? '' }}{{ isset($title) ? '｜' : '' }}みなペイ Crypto</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Noto+Sans+JP:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/mp.css') }}?v={{ filemtime(public_path('css/mp.css')) }}">
{{-- Marks that scripts run, so the phone menu may be folded away behind its button (without scripts it stays open). --}}
<script>document.documentElement.classList.add('js')</script>
</head>
<body>
@if (app()->environment('staging'))<div role="note" style="background:#ff1493;color:#fff;letter-spacing:.04em;text-align:center;font-size:13px;font-weight:700;padding:4px 8px">検証環境（staging）です。本番のデータではありません。@if (\App\Support\Chains::testnet())<br>テストネット接続中（{{ \App\Support\Chains::testnetLabel() }}）：テスト用のコインだけを送ってください。@endif</div>@endif
@if (($view = session('admin_view')) && \App\Support\Portal::tryFromRequest(request()) === \App\Support\Portal::Merchant)<div role="note" style="background:#1f5fa8;color:#fff;text-align:center;font-size:13px;font-weight:700;padding:6px 8px;display:flex;gap:12px;justify-content:center;align-items:center;flex-wrap:wrap">運営の閲覧専用モード（{{ $view['admin_name'] }}）：表示のみで、操作はできません（{{ date('H:i', $view['until']) }}まで）。<form method="post" action="{{ route('merchant.view-as.end') }}" data-native style="margin:0">@csrf<button class="btn s" type="submit">閲覧を終了</button></form></div>@endif
<header class="top">
  @if ($public)
    <span class="logo"><img src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto"></span>
  @elseif ($applying)
    <span class="logo"><img src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto"></span>
    <span class="hint">みなペイ Crypto お申込み</span>
  @else
    <a class="logo" href="{{ $portal->route('dashboard') }}"><img src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto"></a>
    <span @class(['hint', 'tportal', 'tportal-'.$portal->value => $menu])>{{ $portal->label() }}</span>
    @if ($switch)<a class="tswitch" href="{{ $switch[0] }}" title="{{ $switch[1] }}">{{ $switch[2] ?? $switch[1] }}</a>@endif
    @if ($menu)
      <button type="button" class="menubtn" data-menu-toggle aria-controls="side" aria-expanded="false" aria-label="メニューを開く"><span class="bars" aria-hidden="true"></span><span aria-hidden="true">メニュー</span></button>
    @endif
  @endif
</header>
{{ $slot }}
<script src="{{ asset('js/mp.js') }}?v={{ filemtime(public_path('js/mp.js')) }}" defer></script>
</body>
</html>
