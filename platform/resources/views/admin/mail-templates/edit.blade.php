@php
    $portal = \App\Support\Portal::Admin;
    $canEdit = auth('admin')->user()->hasRole('super', 'admin');
    $current = fn ($part) => $t->{$part} ?? (is_array($builtIn[$part]) ? \App\Mail\SystemMail::join($builtIn[$part]) : $builtIn[$part]);
@endphp
<x-app :portal="$portal" :title="'メールテンプレート：'.$class::LABEL.'（'.($class::texts()[$variant]['label'] ?? $variant).'）'" :crumbs="[['メールテンプレート', route('admin.mail-templates.index')]]">
  <div class="alert i">宛先：{{ $class::RECIPIENT }}。段落は空行で区切ります。空欄にした項目、標準と同じ文面の項目は標準の文面を使います。HTML は使えません。</div>
  @if ($class::placeholders())
    <div class="card"><h3>差し込み項目</h3><p class="hint">次の { } を文中に書くと、送信時に実際の値に置き換わります。</p>
      <ul>@foreach ($class::placeholders() as $k => $d)<li><code>{{ '{'.$k.'}' }}</code> … {{ $d }}</li>@endforeach</ul></div>
  @endif
  <form class="card form" style="max-width:none" method="post" action="{{ route('admin.mail-templates.update', [$mail, $variant]) }}">@csrf @method('PUT')
    @foreach ($parts as $part => $label)
      <div class="f"><label for="f-{{ $part }}">{{ $label }}</label>
        @if ($part === 'subject')
          <input id="f-{{ $part }}" name="subject" maxlength="200" value="{{ old('subject', $current('subject')) }}" @disabled(! $canEdit)>
        @else
          <textarea id="f-{{ $part }}" name="{{ $part }}" rows="6" style="height:auto;padding:12px 16px;line-height:1.7" @disabled(! $canEdit)>{{ old($part, $current($part)) }}</textarea>
        @endif
        @error($part)<div class="err">{{ $message }}</div>@enderror
        @if ($t->{$part} !== null)<div class="hint">標準の文面：{{ is_array($builtIn[$part]) ? implode(' ／ ', $builtIn[$part]) : $builtIn[$part] }}</div>@endif
      </div>
    @endforeach
    @if ($canEdit)
      <div class="row"><button class="btn p" type="submit">保存する</button><a class="btn" href="{{ route('admin.mail-templates.index') }}">キャンセル</a></div>
    @endif
  </form>
  @if ($canEdit && $t->exists)
    <form method="post" action="{{ route('admin.mail-templates.update', [$mail, $variant]) }}" data-confirm="このメールを標準の文面に戻しますか？">@csrf @method('PUT')
      <button class="btn" type="submit">標準の文面に戻す</button></form>
  @endif
</x-app>
