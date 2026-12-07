@props(['name', 'label', 'options', 'value' => null, 'required' => false, 'hint' => null])
<div class="f">
  <label for="f-{{ $name }}">{{ $label }}@if ($required) <span class="req">*</span>@endif</label>
  <select id="f-{{ $name }}" name="{{ $name }}" @required($required) @if ($errors->has($name)) aria-invalid="true" aria-describedby="e-{{ $name }}" @endif {{ $attributes }}>
    @unless ($required)<option value="">—</option>@endunless
    @foreach ($options as $k => $l)<option value="{{ $k }}" @selected((string) old($name, $value) === (string) $k)>{{ $l }}</option>@endforeach
  </select>
  @error($name)<div class="err" id="e-{{ $name }}">{{ $message }}</div>@enderror
  @if ($hint)<div class="hint">{{ $hint }}</div>@endif
</div>
