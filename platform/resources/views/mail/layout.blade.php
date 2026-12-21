<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>{{ $greeting }}</title></head>
<body style="margin:0;padding:0;background:#f7f7f8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f7f7f8;">
<tr><td align="center" style="padding:24px 12px;">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #e8e9ed;border-radius:10px;font-family:'Hiragino Sans','Hiragino Kaku Gothic ProN','Noto Sans JP',Meiryo,sans-serif;color:#2a2e35;">
    <tr><td style="padding:18px 24px;border-bottom:3px solid #e11714;">
      <img src="{{ $message->embed(public_path('img/logo.png')) }}" alt="{{ __('みなペイ Crypto') }}" width="141" height="26" style="display:block;border:0;height:26px;width:141px;">
    </td></tr>
    <tr><td style="padding:24px;font-size:14px;line-height:1.8;">
      <p style="margin:0 0 14px;">{{ $greeting }}</p>
      @foreach ($intro as $p)<p style="margin:0 0 14px;">{{ $p }}</p>@endforeach
      @if ($code)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 16px;"><tr><td style="background:#fdeeed;border-radius:8px;padding:12px 24px;font-size:28px;font-weight:700;letter-spacing:.2em;color:#b8120f;font-family:Menlo,Consolas,monospace;">{{ $code }}</td></tr></table>
      @endif
      @if ($rows)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:4px 0 16px;border-collapse:collapse;font-size:14px;">
          @foreach ($rows as $label => $value)
            <tr><td style="padding:8px 10px;border:1px solid #e8e9ed;background:#f7f7f8;color:#6a707b;width:34%;">{{ $label }}</td><td style="padding:8px 10px;border:1px solid #e8e9ed;white-space:pre-wrap;">{{ $value }}</td></tr>
          @endforeach
        </table>
      @endif
      @if ($button)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:8px auto 18px;"><tr><td style="background:#e11714;border-radius:10px;">
          <a href="{{ $button[1] }}" style="display:inline-block;padding:12px 28px;color:#ffffff;font-weight:700;text-decoration:none;font-size:15px;">{{ $button[0] }}</a>
        </td></tr></table>
        <p style="margin:0 0 14px;font-size:12px;color:#6a707b;word-break:break-all;">{{ __('ボタンが押せない場合は、次のURLをブラウザに貼り付けてください。') }}<br>{{ $button[1] }}</p>
      @endif
      @foreach ($outro as $p)<p style="margin:0 0 12px;font-size:13px;color:#4a505a;">{{ $p }}</p>@endforeach
    </td></tr>
    <tr><td style="padding:14px 24px;background:#f1f2f4;font-size:11px;line-height:1.7;color:#6a707b;border-radius:0 0 10px 10px;">
      {{ __('このメールは送信専用です。返信いただいてもお答えできません。') }}<br>{{ __('お問い合わせ：') }}<a href="mailto:{{ config('operator.support_email') }}" style="color:#6a707b;">{{ config('operator.support_email') }}</a><br>{{ __('みなペイ Crypto ／ 運営：:operator', ['operator' => app()->getLocale() === 'en' ? config('operator.name_en') : config('operator.name')]) }}
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
