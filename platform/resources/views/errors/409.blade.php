{{-- 409 Conflict: the record changed between loading the page and pressing a button. Self-contained (no layout, no assets). --}}
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>操作できませんでした｜みなペイ Crypto</title>
<style>
  body { margin: 0; font-family: system-ui, -apple-system, "Hiragino Sans", "Noto Sans JP", sans-serif; background: #f6f7f9; color: #222; }
  main { max-width: 520px; margin: 12vh auto 0; padding: 32px 28px; background: #fff; border-radius: 12px; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
  h1 { font-size: 20px; margin: 0 0 12px; }
  p { line-height: 1.8; margin: 0 0 20px; }
  .code { color: #888; font-size: 13px; margin-bottom: 8px; }
  a { display: inline-block; padding: 10px 18px; border-radius: 8px; background: #d93a3a; color: #fff; text-decoration: none; margin-right: 8px; }
  a.sub { background: #eee; color: #222; }
</style>
</head>
<body>
<main>
  <div class="code">409</div>
  <h1>操作できませんでした</h1>
  <p>状態が変わったため、この操作はできませんでした。画面を更新して、最新の状態をご確認ください。</p>
  <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}">前の画面に戻る</a>
  <a class="sub" href="{{ url('/') }}">トップへ</a>
</main>
</body>
</html>
