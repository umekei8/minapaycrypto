<x-layouts.base :portal="$portal" :title="$label" :public="$public">
<div style="padding:24px 16px">
  <div class="login" style="max-width:820px">
    <img class="lg" src="{{ asset('img/logo.png') }}" alt="みなペイ Crypto">
    @if (! $terms)
      <h2 style="border:0;padding:0;text-align:center">{{ $label }}</h2>
      <div class="alert i">{{ $label }}は準備中です。</div>
    @else
      <article class="doc"><h1>{{ $label }}</h1><p class="hint">{{ $terms->version }}　{{ $terms->effective_at->format('Y年n月j日') }} 施行</p>
        <div style="white-space:pre-wrap">{{ $terms->body }}</div></article>
    @endif
  </div>
</div>
</x-layouts.base>
