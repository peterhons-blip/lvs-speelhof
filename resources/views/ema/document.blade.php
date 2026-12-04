<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ \App\Services\EmaNumbering::reference($row) }} · {{ $transport?'Vervoersformulier':$row->title }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#edf2f5;color:#182b3d;font:14px/1.5 Arial,sans-serif}main{max-width:210mm;margin:20px auto;background:#fff;padding:15mm;box-shadow:0 2px 15px #172a3d18}header{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:3px solid #ce0050;padding-bottom:14px;margin-bottom:20px}header img{max-width:65mm;max-height:23mm;object-fit:contain;object-position:left top}header .ref{text-align:right;font-size:12px;color:#516477}h1{font-size:23px;line-height:1.2;color:#173b60;margin:0 0 8px}h2{font-size:15px;margin:20px 0 9px;padding-bottom:5px;border-bottom:1px solid #dfe7ed;color:#173b60}h3{font-size:13px;margin:13px 0 5px}p{margin:5px 0}.meta{color:#516477;font-size:12px}.approved{font-size:12px;font-weight:bold;color:#17633d;display:inline-block;background:#e4f2e9;border-radius:4px;padding:4px 8px;margin:8px 0 0}.ema-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;margin:0}.ema-details>div{break-inside:avoid;padding:0 0 5px}.ema-details .ema-detail-full{grid-column:1/-1}.ema-details dt{font-size:11px;font-weight:bold;color:#516477;margin-bottom:3px}.ema-details dd{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;font-size:13px;line-height:1.5}table{width:100%;border-collapse:collapse;font-size:12px;margin:8px 0}th,td{text-align:left;padding:7px;vertical-align:top;border-bottom:1px solid #dce5ed;overflow-wrap:anywhere}th{background:#edf3f7;color:#173b60}thead{display:table-header-group}tr{break-inside:avoid}footer{margin-top:20px;border-top:1px solid #dce5ed;padding-top:8px;font-size:10px;color:#637587}ul{padding-left:20px}.toolbar{max-width:210mm;margin:16px auto 0;display:flex;gap:10px;justify-content:flex-end}.toolbar button,.toolbar a{font:600 13px Arial,sans-serif;border:0;border-radius:5px;background:#173b60;color:#fff;padding:10px 14px;text-decoration:none;cursor:pointer}.toolbar a{background:#fff;color:#173b60;border:1px solid #ccd7e2}.signature{border:1px solid #dce5ed;padding:12px;margin:12px 0;break-inside:avoid}.line{display:block;min-height:28px;border-bottom:1px dotted #8294a5;margin:6px 0 12px}.note{font-size:11px;color:#516477}
.ema-school-summary{table-layout:fixed}.ema-school-summary td{white-space:pre-wrap;overflow-wrap:anywhere}.ema-school-details h2{break-after:avoid}.ema-school-summary th:first-child{width:17%}.ema-school-summary th:nth-child(2){width:13%}.ema-help{font-size:11px;color:#516477}.ema-school-details .library-table-wrap{overflow:visible}
@page{size:A4;margin:13mm}
@media print{body{background:#fff;font-size:12px}main{max-width:none;margin:0;padding:0;box-shadow:none}.toolbar{display:none!important}header,h2,h3{break-after:avoid}.approved,th{-webkit-print-color-adjust:exact;print-color-adjust:exact}h1{font-size:20px}a{color:inherit;text-decoration:none}}
@media(max-width:600px){main{margin:0;padding:18px}.toolbar{padding:10px}.ema-details{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="toolbar"><a href="{{ route('ema.show',$row->id) }}">Terug naar EMA</a><button type="button" onclick="window.print()">Afdrukken / opslaan als PDF</button></div>
<main>
<header><img src="{{ asset('images/logo.jpg') }}" alt="GO! Atheneum Sint-Truiden"><div class="ref"><strong>GO! Atheneum Sint-Truiden</strong><br>Campus Speelhof<br>{{ \App\Services\EmaNumbering::reference($row) }} · versie {{ $row->revision }}<br>Schooljaar {{ $row->school_year }}</div></header>
@if($transport)
<div class="meta">EXTRA-MUROSACTIVITEIT / EIGEN VERVOER</div><h1>Vervoersformulier</h1>
<p><strong>{{ $row->title }}</strong></p><p>{{ $details['destination']??'' }} · {{ implode(', ',$details['class_names']??[]) }}</p>
<p>Vertrek: {{ \Illuminate\Support\Carbon::parse($row->starts_at)->format('d/m/Y H:i') }} · Terugkomst: {{ \Illuminate\Support\Carbon::parse($row->ends_at)->format('d/m/Y H:i') }}</p>
<span class="approved">EMA goedgekeurd</span>
<h2>Gegevens van de chauffeur(s)</h2>
@foreach($details['driver_names']??[] as $name)
<div class="signature"><strong>{{ $name }}</strong><p>Nummerplaat / voertuig:</p><span class="line"></span><p>Aantal beschikbare zitplaatsen:</p><span class="line"></span><p>Ik bevestig dat ik de vervoersafspraken van de school heb nagekeken en het vervoer veilig en volgens de geldende afspraken organiseer.</p><p>Datum en handtekening chauffeur:</p><span class="line"></span></div>
@endforeach
<p class="note">Bezorg het ingevulde en ondertekende formulier aan het directiesecretariaat. Dit is een intern organisatieformulier; eventuele aanvullende verzekerings- of vervoersvoorwaarden van de school blijven van toepassing.</p>
@else
<div class="meta">EXTRA-MUROSACTIVITEIT / GOEDGEKEURDE AANVRAAG</div><h1>{{ $row->title }}</h1><span class="approved">{{ $row->status==='planned'?'Goedgekeurd en ingepland':'Definitief goedgekeurd' }}</span>
<p class="meta">Goedgekeurd op {{ \Illuminate\Support\Carbon::parse($row->approved_at)->format('d/m/Y H:i') }} @if($row->planned_at) · Ingepland op {{ \Illuminate\Support\Carbon::parse($row->planned_at)->format('d/m/Y H:i') }} @endif</p>
<h2>Aanvraaggegevens</h2>
@include('ema.partials.details')
<h2>Advies en toestemming · versie {{ $row->revision }}</h2>
<p class="note">De digitale goedkeuringen registreren het advies en de toestemming op de aanvraag.</p>
<table><thead><tr><th>Stap</th><th>Akkoord door</th><th>Datum</th><th>Opmerking</th></tr></thead><tbody>
@foreach($reviews as $review)<tr><td>{{ $workflow['steps'][$review->step-1]['name']??$review->step }}</td><td>{{ $review->name }}</td><td>{{ \Illuminate\Support\Carbon::parse($review->decided_at)->format('d/m/Y H:i') }}</td><td>{{ $review->note??'—' }}</td></tr>@endforeach
</tbody></table>
<h2>Bijlagen</h2>
@forelse($attachments as $item)<p>{{ $item->name }}</p>@empty<p>Geen bijlagen.</p>@endforelse
<p class="note">Bijlagen zijn afzonderlijk beschikbaar in het beveiligde LVS. Dit document bevat de definitief goedgekeurde aanvraaggegevens.</p>
@endif
<footer>GO! Atheneum Sint-Truiden · Campus Speelhof · {{ \App\Services\EmaNumbering::reference($row) }} · versie {{ $row->revision }}<br>Dit document werd gegenereerd vanuit het schoolportaal op {{ now('Europe/Brussels')->format('d/m/Y H:i') }}.</footer>
</main>
</body>
</html>
