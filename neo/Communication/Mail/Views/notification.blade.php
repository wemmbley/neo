<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $subject ?? '' }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#374151;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">
<tr><td style="padding:20px 32px;background:#111827;color:#ffffff;font-size:18px;font-weight:600;">{{ $appName }}</td></tr>
<tr><td style="padding:32px;font-size:15px;line-height:1.6;">
@if($greeting !== '')
<h1 style="margin:0 0 16px;font-size:20px;color:#111827;">{{ $greeting }}</h1>
@endif
@foreach($introLines as $line)
<p style="margin:0 0 16px;">{{ $line }}</p>
@endforeach
@if($actionText !== null)
<p style="margin:24px 0;text-align:center;"><a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 24px;background:{{ $color }};color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">{{ $actionText }}</a></p>
@endif
@foreach($outroLines as $line)
<p style="margin:0 0 16px;">{{ $line }}</p>
@endforeach
<p style="margin:24px 0 0;">{{ $salutation }}</p>
@if($actionText !== null)
<p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">Если кнопка «{{ $actionText }}» не работает, скопируйте ссылку в браузер:<br><span style="word-break:break-all;">{{ $actionUrl }}</span></p>
@endif
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
