{{-- The card content as entered (BusinessCardOrder::CARD_FIELDS). --}}
<dl class="kv">
  @foreach (\App\Models\BusinessCardOrder::CARD_FIELDS as $k => $label)
    <dt>{{ $label }}</dt><dd>{{ $k === 'postal' ? '〒' : '' }}{{ $card[$k] ?? '' }}</dd>
  @endforeach
</dl>
