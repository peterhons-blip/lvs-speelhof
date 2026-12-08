@php
$recipients=old('section')==='recipients'?array_values((array)old('recipient_rules',[])):$settings['recipient_rules'];
$eventDescriptions=[
'submitted'=>['Aanvraag ingediend','De aanvrager krijgt automatisch een ontvangstbevestiging.','Aanvrager'],
'review'=>['Goedkeuring gevraagd','De toegewezen beoordelaars krijgen bij het starten van hun stap een link naar de aanvraag.','Toegewezen beoordelaars'],
'rejected'=>['Aanpassing gevraagd','De aanvrager krijgt de reden en kan opnieuw indienen.','Aanvrager'],
'refused'=>['Definitief geweigerd','De aanvraag kan niet opnieuw worden ingediend.','Aanvrager'],
'reopened'=>['Goedkeuring heropend','De eerdere goedkeuring wordt ingetrokken; de organisator moet opnieuw indienen.','Aanvrager en eerder geïnformeerde ontvangers'],
'reminder'=>['Herinnering beoordeling','Eenmalig na de ingestelde termijn; alleen nog wachtende beoordelaars.','Openstaande beoordelaars'],
'escalation'=>['Escalatie beoordeling','Eenmalig na de ingestelde termijn; ontvangers moeten volledige EMA-inzage hebben.','Directeur met volledige EMA-inzage'],
'approved'=>['Definitief goedgekeurd','Na de laatste goedkeuring worden de betrokken medewerkers geïnformeerd.','Aanvrager'],
'planned'=>['Definitief ingepland','Wanneer de checklist volledig is afgewerkt.','Aanvrager en betrokken ontvangers van goedkeuring/vervoer/tickets'],
'completed'=>['Activiteit afgerond','Wanneer de activiteit na afloop wordt afgesloten.','Aanvrager'],
'cancelled'=>['Geannuleerd','Na annulering van een ingediende aanvraag.','Aanvrager en eerder geïnformeerde ontvangers'],
'transport'=>['Eigen vervoer','Alleen na goedkeuring van een EMA met eigen vervoer.',''],
'tickets'=>['Bus / trein','Alleen na goedkeuring van een EMA met bus- of treinvervoer.',''],
];
@endphp
<script type="application/json" id="ema-recipient-preview-data">@json($recipientPreview, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)</script>
<datalist id="ema-rule-subjects">@foreach($allSubjects as $subject)<option value="{{ $subject }}">@endforeach</datalist>
<section class="library-form-card ema-card">
<h2>Wie krijgt wanneer een Smartschool-bericht?</h2>
<p>Per gebeurtenis zie je de vaste automatische ontvangers en de aanvullende ontvangers die je zelf instelt. Alle passende regels worden gecombineerd; per gebeurtenis en beoordelingsstap wordt dezelfde persoon maar één keer opgenomen.</p>
<p class="ema-help">Kies bij voorkeur een personeelsfunctie voor directiesecretariaat, LLS, LLB en boekhouding. Zo hoef je de regels niet aan te passen wanneer iemand van functie verandert. Een schoolrol verwijst naar de bestaande portaalrol. Alle ontvangers hebben EMA-inzagerecht nodig.</p>
<div class="ema-actions" style="margin-top:12px">
@if(\App\Services\StaffFunctions::installed() && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.staff.manage'))
<a class="library-button library-button-secondary" href="{{ route('beheer.staff-functions.index') }}">Personeelsfuncties beheren</a>
@endif
@if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.templates.manage'))
<a class="library-button library-button-secondary" href="{{ route('ema.templates') }}">Berichtsjablonen bekijken</a>
@endif
</div>
<div class="ema-recipient-jump">
@foreach($eventDescriptions as $event=>$description)
<a href="#ema-event-{{ $event }}">{{ $description[0] }}</a>
@endforeach
</div>
</section>
@foreach($eventDescriptions as $event=>$description)
@php $rows=array_filter($recipients,fn($rule)=>($rule['event']??'')===$event); @endphp
<section class="library-form-card ema-card ema-recipient-event" id="ema-event-{{ $event }}">
<div class="ema-recipient-heading"><div><h2>{{ $description[0] }}</h2><p class="ema-help">{{ $description[1] }}</p></div><span class="ema-status" data-ema-event-count="{{ $event }}">{{ count($rows) }} extra {{ count($rows)===1?'regel':'regels' }}</span></div>
<div class="ema-recipient-fixed"><strong>Automatisch:</strong> {{ $description[2]?:'Geen vaste ontvangers. Gebruik de regels hieronder.' }}</div>
<h3>Aanvullende ontvangers</h3>
<div id="ema-recipient-{{ $event }}" data-ema-recipient-list="{{ $event }}">
@foreach($rows as $index=>$rule)
@include('ema.partials.recipient-config',compact('index','rule'))
@endforeach
</div>
<p class="ema-help" data-ema-recipient-empty="{{ $event }}" @if(count($rows)) hidden @endif>Geen aanvullende ontvangers ingesteld.</p>
<button type="button" class="library-button library-button-secondary" data-ema-add-recipient="{{ $event }}">+ Ontvanger toevoegen</button>
</section>
@endforeach
<template id="ema-recipient-template">
@include('ema.partials.recipient-config',['index'=>'__INDEX__','rule'=>['event'=>'__EVENT__','target'=>'user']])
</template>
