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
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td valign="top">@if(count($items)>1)<h2 style="margin:0 0 7px;font-size:17px">{{ $item['title'] }}</h2>@endif
<div style="font-size:12px;color:#516779;line-height:1.7">{{ $item['timing'] }}</div></td>
<td align="right" valign="top"><span style="display:inline-block;font-size:12px;font-weight:bold;color:{{ $color }};background:{{ ['ok'=>'#e8f5ee','attention'=>'#fce9ed','waiting'=>'#e8f0f8'][$item['group']] }};padding:6px 9px;border-radius:6px">{{ $item['label'] }}</span></td>
</tr></table>
@if($item['detail'])
@php($presentation = \App\Services\NightlyReportDetails::presentation($item['detail']))
@if($presentation['metrics'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:13px;border:1px solid #dfe8ee;border-radius:8px;overflow:hidden">
@foreach(array_chunk($presentation['metrics'],2) as $pair)
<tr>
@foreach($pair as $metric)
<td width="50%" valign="top" style="padding:10px 12px;border-bottom:1px solid #e6edf2;background:#f8fafc">
<div style="font-size:12px;line-height:1.35;color:#516779">{{ $metric['label'] }}</div>
<div style="margin-top:4px;font-size:21px;font-weight:bold;color:#15354e">{{ $metric['value'] }}</div>
</td>
@endforeach
@if(count($pair)===1)<td width="50%" style="border-bottom:1px solid #e6edf2;background:#f8fafc">&nbsp;</td>@endif
</tr>
@endforeach
</table>
@endif
@if($presentation['notes'])
<div style="margin-top:12px;font-size:13px;line-height:1.55;color:#425b70">
@foreach($presentation['notes'] as $note)<p style="margin:5px 0;white-space:pre-line;overflow-wrap:anywhere">{{ $note }}</p>@endforeach
</div>
@endif
@foreach($presentation['sections'] as $section)
@if($section['names'])
<div style="margin-top:14px;padding:12px 14px;background:#f5f8fa;border-left:3px solid #759aad;border-radius:4px">
<strong style="font-size:14px;color:#15354e">{{ $section['title'] }} ({{ count($section['names']) }})</strong>
<ul style="padding-left:19px;margin:6px 0 0;font-size:14px;line-height:1.65;color:#19344b">
@foreach($section['names'] as $name)
@php($entry = $section['title']==='Bijgewerkt' ? explode(' · Gewijzigd: ', $name, 2) : [$name])
<li style="margin:5px 0;overflow-wrap:anywhere">{{ $entry[0] }}
@if(isset($entry[1]))<div style="font-size:13px;color:#516779">Gewijzigd: {{ $entry[1] }}</div>@endif
</li>
@endforeach
</ul>
</div>
@endif
@endforeach
@endif
</td></tr>
@endforeach
<tr><td style="padding:24px">
<a href="{{ $url }}" style="display:inline-block;background:#c50046;color:white;text-decoration:none;padding:13px 18px;font-size:14px;font-weight:bold;border-radius:7px">Open het schoolportaal</a>
<p style="color:#546a7b;font-size:12px;line-height:1.5;margin:16px 0 0">Deze momentopname toont de laatst geregistreerde uitvoering per taak. Een verzendmelding bevestigt geen ontvangst.</p>
</td></tr></table></td></tr></table></body></html>
