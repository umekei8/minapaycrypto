@props(['merchant', 'title', 'wide' => false])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icon-192.png') }}"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title>{{ __(':title｜みなペイ Crypto', ['title' => $title]) }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Noto+Sans+JP:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/mp.css') }}?v={{ filemtime(public_path('css/mp.css')) }}">
</head>
<body style="background:var(--bg2)" data-forms="native">
@if (app()->environment('staging'))<div role="note" style="background:#ff1493;color:#fff;letter-spacing:.04em;text-align:center;font-size:13px;font-weight:700;padding:4px 8px">{{ __('検証環境（staging）です。本番のデータではありません。') }}@if (\App\Support\Chains::testnet())<br>{{ __('テストネット接続中（:network）：テスト用のコインだけを送ってください。', ['network' => \App\Support\Chains::testnetLabel()]) }}@endif</div>@endif
<div style="padding:24px 12px">
  <div class="co" @if ($wide) style="max-width:860px" @endif>
    <div class="shop"><b>{{ $merchant->store_name }}</b></div>
    @if (session('status'))<div class="alert ok" role="status" style="margin-top:10px">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="alert err" role="alert" style="margin-top:10px">{{ session('error') }}</div>@endif
    {{ $slot }}
    <p class="pfoot" style="margin-top:10px"><a href="{{ route('terms.user') }}" target="_blank" rel="noopener">{{ __('決済サービス利用規約') }}</a></p>
    {{-- Language switch: the same page (and query) in the other language; each name is written in its own language. --}}
    <nav class="pfoot" data-lang-switch aria-label="Language">
      @foreach (['ja' => '日本語', 'en' => 'English'] as $code => $name)
        @if (! $loop->first) / @endif
        @if (app()->getLocale() === $code)<b lang="{{ $code }}" aria-current="true">{{ $name }}</b>@else<a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}">{{ $name }}</a>@endif
      @endforeach
    </nav>
    <div class="pb">powered by <img src="{{ asset('img/logo.png') }}" alt="{{ __('みなペイ Crypto') }}"></div>
  </div>
</div>
<script src="{{ asset('js/mp.js') }}?v={{ filemtime(public_path('js/mp.js')) }}" defer></script>
</body>
</html>
