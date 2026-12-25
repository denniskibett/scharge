{{-- Any day on the greetings calendar (App\Support\Greeting::mail). Data: $key, $alt, $subject, $heading, $body1, $body2, $unsubscribeUrl, $seenUrl. --}}
@php
  $picture = 'images/email/greetings/'.$key.'.png';
  $logoSrc = isset($message) ? $message->embed(public_path('images/email/scharge-logo-white.png')) : asset('images/email/scharge-logo-white.png');
  $artSrc = isset($message) ? $message->embed(public_path($picture)) : asset($picture);
  $headline = isset($message) ? \App\Support\EmailHeadline::draw($heading) : null; // a picture, so Gmail shows the company font
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light only">
<title>{{ $subject }}</title>
<link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@700&amp;family=DM+Sans:wght@400;600&amp;display=swap" rel="stylesheet">
<style>@@media (max-width:620px){.px{padding-left:24px!important;padding-right:24px!important}.h1{font-size:22px!important}}</style>
</head>
<body style="margin:0;padding:0;background:#EDE8E8">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $body1 }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#EDE8E8">
<tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#FFFFFF;border-radius:6px;overflow:hidden">
<tr><td class="px" style="background:#1A1214;padding:24px 36px"><img src="{{ $logoSrc }}" width="104" alt="scharge" style="display:block;width:104px;height:auto;border:0"></td></tr>
<tr><td style="background:#1A1214;font-size:0;line-height:0"><img src="{{ $artSrc }}" width="600" alt="{{ $alt }}" style="display:block;width:100%;height:auto;border:0"></td></tr>
<tr><td class="px" style="background:#fff;padding:32px 36px 0"><h1 class="h1" style="margin:0;font-family:'Unbounded','Arial Black',Arial,sans-serif;font-size:25px;line-height:1.3;font-weight:700;color:#1A1214">@if ($headline)<img src="{{ $message->embedData($headline['png'], 'headline.png', 'image/png') }}" width="{{ $headline['width'] }}" alt="{{ $heading }}" style="display:block;width:{{ $headline['width'] }}px;max-width:100%;height:auto;border:0">@else {{ $heading }}@endif</h1></td></tr>
<tr><td class="px" style="padding:16px 36px 34px;font-family:'DM Sans','Segoe UI',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.65;color:#1A1214">
<p style="margin:0 0 14px">{{ $body1 }}</p>
<p style="margin:0 0 22px">{{ $body2 }}</p>
<p style="margin:0">Warm wishes,<br><strong>The scharge team</strong></p>
</td></tr>
<tr><td class="px" style="background:#1A1214;padding:22px 36px;font-family:'DM Sans','Segoe UI',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.65;color:#CDBFC2"><strong style="color:#fff">scharge</strong> · Sharet Africa · Nairobi, Kenya<br><br>You are receiving this because you have a scharge account. <a href="{{ $unsubscribeUrl }}" style="color:#CDBFC2;text-decoration:underline">Unsubscribe</a></td></tr>
</table>
</td></tr></table>
@if ($seenUrl ?? null)<img src="{{ $seenUrl }}" width="1" height="1" alt="" style="display:block;border:0">@endif
</body>
</html>
