<!doctype html>
<html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title></head>
<body style="margin:0;background:#f1f5f8;color:#19344b;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:20px 8px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#fff;border-radius:12px">
<tr><td style="padding:25px 24px;background:#15354e;color:white;border-top:5px solid #c50046;border-radius:12px 12px 0 0">
<div style="font-size:13px;color:#dbe9f5">{{ $schoolName ?? 'Schoolportaal' }}</div>
<h1 style="font-size:24px;margin:12px 0 6px">{{ $title }}</h1>
<div style="font-size:14px">{{ $stamp }} · Belgische tijd</div></td></tr>
@if(count($items)>1)
<tr><td style="padding:18px 24px;background:#f8fafc;font-size:15px;line-height:1.9">
<strong style="color:#176344">{{ $counts['ok'] }} gelukt</strong> &nbsp; · &nbsp;
<strong style="color:#9e2440">{{ $counts['attention'] }} te controleren</strong> &nbsp; · &nbsp;
{{ $counts['waiting'] }} gepland of gestart
</td></tr>
@endif
@foreach($items as $item)
@php($color = ['ok'=>'#176344','attention'=>'#a02642','waiting'=>'#315e80'][$item['group']])
<tr><td style="padding:18px 24px;border-bottom:1px solid #e1e8ef">
<div style="font-size:13px;font-weight:bold;color:{{ $color }}">{{ $item['label'] }}</div>
@if(count($items)>1)<h2 style="margin:6px 0;font-size:17px">{{ $item['title'] }}</h2>@endif
<div style="font-size:13px;color:#516779;line-height:1.7">{{ $item['timing'] }}</div>
@if($item['detail'])
<div style="margin-top:9px;font-size:14px;line-height:1.6;white-space:pre-line;overflow-wrap:anywhere">{{ $item['detail'] }}</div>
@endif
</td></tr>
@endforeach
<tr><td style="padding:24px">
<a href="{{ $url }}" style="display:inline-block;background:#c50046;color:white;text-decoration:none;padding:13px 18px;font-size:14px;font-weight:bold;border-radius:7px">Open het schoolportaal</a>
<p style="color:#546a7b;font-size:12px;line-height:1.5;margin:16px 0 0">Deze momentopname toont de laatst geregistreerde uitvoering per taak. Een verzendmelding bevestigt geen ontvangst.</p>
</td></tr></table></td></tr></table></body></html>
