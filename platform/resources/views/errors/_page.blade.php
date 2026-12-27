{{--
  Shared body of the error pages (403, 404, 409, 419, 429, 500, 503, 4xx, 5xx). Self-contained: no layout,
  no assets, no session or database, so it also renders when the app itself is failing.
  Variables: $code, $title / $text (Japanese), $titleEn / $textEn (English, shown on the customer payment pages),
  $retry (offer to reload), $alwaysBack (always offer "前の画面に戻る").
  The way back: the portal's top page for a portal URL (path or host), else the corporate site.
--}}
@php
    $request = request();
    $host = $request->getHost();
    $first = strtolower((string) $request->segment(1));
    $domains = array_filter((array) config('portals.domains'));
    // Customer payment pages (/pay, /l, /i, /b) speak Japanese and English.
    $customer = in_array($first, ['pay', 'l', 'i', 'b'], true) || (($domains['pay'] ?? null) === $host && ! in_array($first, ['admin', 'merchant', 'agent'], true));
    $portal = null;
    if (! $customer) {
        foreach (['admin', 'merchant', 'agent'] as $name) {
            if (($domains[$name] ?? null) === $host || (empty($domains[$name]) && $first === $name)) {
                $portal = \App\Support\Portal::from($name);
                break;
            }
        }
    }
    try {
        $home = $portal ? url($portal->pathPrefix() ?: '/') : (config('portals.site_origins')[0] ?? url('/'));
    } catch (\Throwable) {
        $home = '/';
    }
    $homeLabel = $portal ? $portal->label().'のトップへ' : 'みなペイ Crypto のトップへ';
    // A message given with abort() is shown when it is written for people (Japanese), e.g. the read-only view mode.
    $given = isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $code < 500
        ? trim((string) $exception->getMessage()) : '';
    if ($given !== '' && preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $given)) {
        $text = $given;
    }
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icon-192.png') }}"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }}{{ $customer && ! empty($titleEn) ? ' / '.$titleEn : '' }}｜みなペイ Crypto</title>
<style>
  body { margin: 0; font-family: system-ui, -apple-system, "Hiragino Sans", "Noto Sans JP", sans-serif; background: #f6f7f9; color: #222; }
  main { max-width: 520px; margin: 12vh auto 0; padding: 32px 28px; background: #fff; border-radius: 12px; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
  @media (max-width: 560px) { main { margin: 16px 12px; padding: 24px 20px; } }
  h1 { font-size: 20px; margin: 0 0 12px; }
  p { line-height: 1.8; margin: 0 0 20px; }
  .code { color: #888; font-size: 13px; margin-bottom: 8px; }
  .en { border-top: 1px solid #eee; padding-top: 16px; margin-top: 4px; }
  .en h1 { font-size: 17px; }
  .links { display: flex; flex-wrap: wrap; gap: 8px; }
  .links a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 18px; border-radius: 8px; background: #d93a3a; color: #fff; text-decoration: none; }
  .links a.sub { background: #eee; color: #222; }
</style>
</head>
<body>
<main>
  <div class="code">{{ $code }}</div>
  <h1>{{ $title }}</h1>
  <p>{{ $text }}</p>
  @if ($customer && ! empty($titleEn))
    <div class="en" lang="en">
      <h1>{{ $titleEn }}</h1>
      <p>{{ $textEn }}</p>
    </div>
  @endif
  <div class="links">
    @if ($retry ?? false)
      <a href="{{ $request->fullUrl() }}">{{ $customer ? '画面を更新 / Reload' : '画面を更新する' }}</a>
    @endif
    @php
        try {
            $back = url()->previous();
        } catch (\Throwable) {
            $back = null;
        }
        // Only a real previous page (url()->previous() falls back to the site root); pages that ask for
        // it ($alwaysBack: 409, 419) offer the way back anyway, to the top page when there is none.
        $back = $back && $back !== $request->fullUrl() && $back !== url('/') ? $back : (($alwaysBack ?? false) ? $home : null);
    @endphp
    @if ($back)<a @class(['sub' => $retry ?? false]) href="{{ $back }}">{{ $customer ? '前の画面に戻る / Back' : '前の画面に戻る' }}</a>@endif
    @if ($back !== $home)<a @class(['sub' => ($retry ?? false) || $back]) href="{{ $home }}">{{ $customer ? 'みなペイ Crypto トップ / Home' : $homeLabel }}</a>@endif
  </div>
</main>
</body>
</html>
