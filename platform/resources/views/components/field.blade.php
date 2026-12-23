@props(['name', 'label', 'type' => 'text', 'required' => false, 'hint' => null, 'value' => null])
@php
  // Phone keyboards: open the right keyboard and keep the phone from capitalizing or "correcting" codes.
  // The kind of field comes from the same list that normalizes it on the server (NormalizeInput::FIELDS);
  // attributes given in the view win over these defaults.
  $kind = \App\Http\Middleware\NormalizeInput::FIELDS[$name] ?? null;
  $plain = ['autocapitalize' => 'none', 'autocorrect' => 'off', 'spellcheck' => 'false'];
  $auto = match ($kind) {
      'email' => $plain + ['inputmode' => 'email'],
      'url', 'website' => $plain + ['inputmode' => 'url'],
      'phone' => ['inputmode' => 'tel'],
      'postal', 'digits', 'integer' => ['inputmode' => 'numeric'] + $plain,
      'decimal', 'coordinate' => ['inputmode' => 'decimal'] + $plain,
      'partnerCode', 'registrationNumber' => ['autocapitalize' => 'characters', 'autocorrect' => 'off', 'spellcheck' => 'false'],
      'code', 'token', 'asciiList' => $plain,
      default => [],
  };
  // type="number" refuses "1,000" and full-width digits in the browser before the server can accept them.
  if ($type === 'number' && in_array($kind, ['integer', 'digits', 'decimal'], true)) {
      $type = 'text';
  }
  if (in_array($type, ['email', 'url', 'password'], true)) {
      $auto += $plain;
  }
  // The browser's own check of type="email" / "url" refuses "ｔａｒｏ＠example.com" or "example.com" with its own message
  // before the server can normalize them; the keyboard stays the same through inputmode.
  if ($type === 'email' || $type === 'url') {
      $auto += ['inputmode' => $type];
      $type = 'text';
  }
@endphp
<div class="f">
  <label for="f-{{ $name }}">{{ $label }}@if ($required) <span class="req">*</span>@endif</label>
  <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
    @required($required) @if ($errors->has($name)) aria-invalid="true" aria-describedby="e-{{ $name }}" @endif {{ $attributes->merge($auto) }}>
  @error($name)<div class="err" id="e-{{ $name }}">{{ $message }}</div>@enderror
  @if ($hint)<div class="hint">{{ $hint }}</div>@endif
</div>
