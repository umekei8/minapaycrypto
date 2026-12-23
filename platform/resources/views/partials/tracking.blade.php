{{-- Carrier and tracking number, linked to the carrier's tracking page when the number looks like theirs. --}}
{{ $carrier }} @if ($url = \App\Support\Tracking::url($carrier, $number))<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $number }}（配送状況を確認）</a>@else{{ $number }}@endif
