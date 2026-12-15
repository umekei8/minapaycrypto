{!! $greeting !!}

@foreach ($intro as $p)
{!! $p !!}

@endforeach
@if ($code)
{!! $code !!}

@endif
@foreach ($rows as $label => $value)
{!! $label !!}{{ __('：') }}{!! $value !!}
@endforeach
@if ($rows)

@endif
@if ($button)
{!! $button[0] !!}{{ __('：') }}
{!! $button[1] !!}

@endif
@foreach ($outro as $p)
{!! $p !!}
@endforeach

--
{{ __('このメールは送信専用です。返信いただいてもお答えできません。') }}
{{ __('お問い合わせ：') }}{{ config('operator.support_email') }}
{{ __('みなペイ Crypto ／ 運営：:operator', ['operator' => app()->getLocale() === 'en' ? config('operator.name_en') : config('operator.name')]) }}
