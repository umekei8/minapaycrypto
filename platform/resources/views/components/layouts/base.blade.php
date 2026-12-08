@props(['portal', 'title' => null, 'public' => false])
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>{{ $title ?? '' }}{{ isset($title) ? '｜' : '' }}みなペイ Crypto</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Noto+Sans+JP:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/mp.css') }}?v={{ filemtime(public_path('css/mp.css')) }}">
</head>
<body>
<header class="top">
  @if ($public)
    <span class="logo"><img src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto"></span>
  @else
    <a class="logo" href="{{ $portal->route('dashboard') }}"><img src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto"></a>
    <span class="hint">{{ $portal->label() }}</span>
  @endif
</header>
{{ $slot }}
<script src="{{ asset('js/mp.js') }}?v={{ filemtime(public_path('js/mp.js')) }}" defer></script>
</body>
</html>
