@php
$recipients=old('section')==='recipients'?array_values((array)old('recipient_rules',[])):$settings['recipient_rules'];
@endphp
<datalist id="ema-rule-subjects">@foreach($allSubjects as $subject)<option value="{{ $subject }}">@endforeach</datalist>
<datalist id="ema-rule-groups">@foreach(array_keys($settings['groups']) as $group)<option value="{{ $group }}">@endforeach</datalist>
<section class="library-form-card ema-card ema-settings-section" id="ema-recipients"><h2>Automatische ontvangersregels</h2><p class="ema-help">Alle passende regels worden gecombineerd. Per gebeurtenis ontvangt elke medewerker hoogstens één bericht. De aanvrager ontvangt automatisch een bericht bij indiening, afkeuring, definitieve goedkeuring, inplanning en annulering. Toegewezen beoordelaars ontvangen automatisch hun beoordelingsverzoek.</p>
<p class="ema-help">Gebruik specifieke personen voor directiesecretariaat, LLS, LLB of andere verantwoordelijken als de bestaande schoolrol te breed is. De standaardregels hieronder zijn voorstellen; controleer ze voor ingebruikname.</p>
<div id="ema-recipient-list" data-ema-list>
@foreach($recipients as $index=>$rule) @include('ema.partials.rule-config',['kind'=>'recipient_rules','index'=>$index,'rule'=>$rule]) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="recipient_rules">+ Ontvangersregel toevoegen</button>
</section>
<template id="ema-template-recipient_rules">
@include('ema.partials.rule-config',['kind'=>'recipient_rules','index'=>'__INDEX__','rule'=>['event'=>'approved','target'=>'user']])
</template>
