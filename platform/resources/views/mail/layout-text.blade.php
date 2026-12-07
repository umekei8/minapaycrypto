{!! $greeting !!}

@foreach ($intro as $p)
{!! $p !!}

@endforeach
@if ($code)
{!! $code !!}

@endif
@foreach ($rows as $label => $value)
{!! $label !!}：{!! $value !!}
@endforeach
@if ($rows)

@endif
@if ($button)
{!! $button[0] !!}：
{!! $button[1] !!}

@endif
@foreach ($outro as $p)
{!! $p !!}
@endforeach

--
このメールは送信専用です。返信いただいてもお答えできません。
お問い合わせ：{{ config('operator.support_email') }}
みなペイ Crypto ／ 運営：{{ config('operator.name') }}
