@props(['name', 'label', 'type' => 'text', 'required' => false, 'hint' => null, 'value' => null])
<div class="f">
  <label for="f-{{ $name }}">{{ $label }}@if ($required) <span class="req">*</span>@endif</label>
  <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
    @required($required) @if ($errors->has($name)) aria-invalid="true" aria-describedby="e-{{ $name }}" @endif {{ $attributes }}>
  @error($name)<div class="err" id="e-{{ $name }}">{{ $message }}</div>@enderror
  @if ($hint)<div class="hint">{{ $hint }}</div>@endif
</div>
