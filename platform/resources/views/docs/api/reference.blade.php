@php
    $langName = ['curl' => 'curl', 'php' => 'PHP', 'node' => 'Node.js', 'json' => 'JSON', 'text' => ''];
    $typeOf = fn (string $t) => $t;
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icon-192.png') }}"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>API リファレンス｜みなペイ Crypto</title>
<meta name="description" content="みなペイ Crypto 加盟店API（v1）のリファレンス。決済の作成、返金記録、決済リンク、請求書、Webhook。">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/apidoc.css') }}?v={{ filemtime(public_path('css/apidoc.css')) }}">
</head>
<body>
@if (app()->environment('staging'))<div class="envbar" role="note">検証環境（staging）のリファレンスです。ベース URL は {{ $base }} です。</div>@endif
<header class="bar">
  <button class="menu" type="button" aria-label="目次を開く" aria-expanded="false" aria-controls="toc"><span></span><span></span><span></span></button>
  <a class="brand" href="#intro"><img src="{{ asset('img/mark.png') }}" alt=""><span>みなペイ <b>Crypto</b></span></a>
  <span class="sep" aria-hidden="true"></span>
  <span class="title">API リファレンス</span>
  <span class="ver" title="Webhook 本文の版">v1 · {{ $apiVersion }}</span>
  <label class="search"><svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="9" cy="9" r="6"/><path d="m14 14 4 4"/></svg>
    <input type="search" id="q" placeholder="目次を絞り込む（例：返金・webhook・invoice）" autocomplete="off"><kbd>/</kbd></label>
  <nav class="links">
    <a href="{{ route('docs.api.openapi') }}">OpenAPI</a>
    <a class="cta" href="{{ route('merchant.api') }}">API キーを発行</a>
  </nav>
</header>

<div class="layout">
  <aside class="toc" id="toc" aria-label="目次">
    @foreach ($groups as $g)
      <div class="grp" data-grp>
        <h4>{{ $g['title'] }}</h4>
        @foreach ($g['items'] as $it)
          <a href="#{{ $it['id'] }}" data-k="{{ mb_strtolower($g['title'].' '.$it['nav'].' '.($it['path'] ?? '').' '.$it['id']) }}" @class(['obj' => $it['kind'] === 'object'])>
            @if ($it['kind'] === 'endpoint')<span class="m m-{{ strtolower($it['method']) }}">{{ $it['method'] === 'DELETE' ? 'DEL' : $it['method'] }}</span>@endif
            <span class="t">{{ $it['nav'] }}</span>
          </a>
        @endforeach
      </div>
    @endforeach
    <p class="none" hidden>見つかりません</p>
    <div class="tocfoot"><a href="{{ route('docs.api.openapi') }}">openapi.json</a></div>
  </aside>

  <main class="doc">
    <section class="hero">
      <div class="in">
        <p class="eyebrow">MINAPAY CRYPTO API · v1</p>
        <h1>みなペイ Crypto API リファレンス</h1>
        <p class="lead">自社のサイト・システムから、暗号資産での支払いの作成・状態の確認、返金の記録、決済リンク・請求書の発行、Webhook の設定ができます。代金はお客様から加盟店のウォレットに直接届き、当社は預かりません。</p>
        <dl class="facts4">
          <div><dt>ベース URL</dt><dd><code>{{ $base }}</code></dd></div>
          <div><dt>認証</dt><dd><code>Bearer sk_live_…</code></dd></div>
          <div><dt>形式</dt><dd><code>HTTPS · JSON（UTF-8）</code></dd></div>
          <div><dt>通貨</dt><dd><code>{{ implode(' · ', \App\Support\PaymentView::publicCoins()) }}</code></dd></div>
        </dl>
        <div class="quick">
          <a href="#payments.create"><b>支払いを作る</b><span>checkout_url へお客様を案内する</span></a>
          <a href="#webhooks"><b>Webhook を受け取る</b><span>署名を確かめて注文に反映する</span></a>
          <a href="#errors"><b>エラーに備える</b><span>形・コード・再試行してよいか</span></a>
          <a href="#testing"><b>テストモードで試す</b><span>sk_test_ ではお金は動かない</span></a>
        </div>
      </div>
    </section>

    @foreach ($groups as $g)
      @foreach ($g['items'] as $it)
        <section class="sec {{ $it['kind'] }}" id="{{ $it['id'] }}">
          <div class="txt">
            @if ($loop->first)<p class="gname">{{ $g['title'] }}</p>@endif
            <h2>{{ $it['title'] }}<a class="anchor" href="#{{ $it['id'] }}" aria-label="このセクションへのリンク">#</a></h2>

            @if ($it['kind'] === 'endpoint')
              <div class="ep"><span class="m m-{{ strtolower($it['method']) }}">{{ $it['method'] }}</span><code>{{ $it['path'] }}</code><button class="cp" type="button" data-copy="{{ $it['method'] }} {{ $it['path'] }}" aria-label="コピー">コピー</button></div>
              <p class="desc">{!! $it['desc'] !!}</p>
              @if ($it['note'])<div class="callout">{!! $it['note'] !!}</div>@endif
              @if ($it['params'])
                <div class="params">
                  <div class="ph">{{ $it['in'] === 'query' ? 'クエリパラメーター' : 'パラメーター' }}</div>
                  @foreach ($it['params'] as [$n, $t, $req, $d])
                    <div class="prm"><div class="nm"><code>{{ $n }}</code><span class="ty">{{ $t }}</span>@if ($req)<span class="rq">必須</span>@endif</div><p>{{ $d }}</p></div>
                  @endforeach
                </div>
              @else
                <div class="params"><div class="ph">パラメーター</div><p class="noprm">なし{{ str_contains($it['path'], '{id}') ? '（パスの {id} だけ）' : '' }}</p></div>
              @endif
              <div class="resp">
                <div class="ph">応答</div>
                <p><span class="st s2">{{ $it['response'][0] }}</span> {{ $it['response'][1] === null ? 'SVG 画像' : (str_starts_with($it['response'][1], 'list:') ? explode('@', explode('|', substr($it['response'][1], 5))[0])[0].' の一覧' : explode('@', $it['response'][1])[0].' オブジェクト') }}</p>
                @if ($it['errors'])
                  <p class="errs">主なエラー：@foreach ($it['errors'] as $c)<a href="#error-{{ $c }}"><code>{{ $c }}</code></a>@endforeach</p>
                @endif
              </div>
            @elseif ($it['kind'] === 'object')
              <p class="desc">{!! $it['desc'] !!}</p>
              @if ($it['note'])<div class="callout">{!! $it['note'] !!}</div>@endif
              <div class="params">
                <div class="ph">項目</div>
                @foreach ($it['fields'] as [$n, $t, $d])
                  <div class="prm"><div class="nm"><code>{{ $n }}</code><span class="ty">{{ $t }}</span></div><p>{{ $d }}</p></div>
                @endforeach
              </div>
              @if ($it['events'])
                <div class="params" id="event-types">
                  <div class="ph">イベントの種類</div>
                  @foreach ($events as $type => $label)
                    <div class="prm ev"><div class="nm"><code>{{ $type }}</code></div><p>{{ $label }}</p></div>
                  @endforeach
                </div>
              @endif
            @else
              <div class="prose">@include($it['view'], ['base' => $base])</div>
            @endif
          </div>

          @if ($it['blocks'])
            <div class="stack">
              @foreach ($it['blocks'] as $b)
                @php $langs = array_keys($b['tabs']); @endphp
                <div class="cb" data-langs="{{ implode(' ', $langs) }}">
                  <div class="ch">
                    <span class="ttl">{{ $b['title'] }}@if ($b['badge'])<span class="st s{{ $b['badge'][0] }}">{{ $b['badge'] }}</span>@endif</span>
                    <span class="r">
                      @if (count($langs) > 1)
                        <span class="langs" role="tablist">@foreach ($langs as $l)<button type="button" role="tab" data-l="{{ $l }}" @class(['on' => $loop->first]) aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $langName[$l] }}</button>@endforeach</span>
                      @endif
                      <button class="cp" type="button">コピー</button>
                    </span>
                  </div>
                  @foreach ($b['tabs'] as $l => $html)
                    <pre class="code" data-l="{{ $l }}" @if (! $loop->first) hidden @endif><code>{!! $html !!}</code></pre>
                  @endforeach
                </div>
              @endforeach
            </div>
          @endif
        </section>
      @endforeach
    @endforeach

    <footer class="foot">
      <p>© GANECCI · みなペイ Crypto　<a href="{{ route('docs.api.openapi') }}">OpenAPI（JSON）</a>　<a href="{{ route('terms.merchant') }}">加盟店規約</a></p>
    </footer>
  </main>
</div>
<script src="{{ asset('js/apidoc.js') }}?v={{ filemtime(public_path('js/apidoc.js')) }}" defer></script>
</body>
</html>
