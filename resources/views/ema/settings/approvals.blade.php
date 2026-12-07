@php
$approvals=old('section')==='approvals'?array_values((array)old('approval_rules',[])):$settings['approval_rules'];
@endphp
<datalist id="ema-rule-subjects">@foreach($allSubjects as $subject)<option value="{{ $subject }}">@endforeach</datalist>
<datalist id="ema-rule-groups">@foreach(array_keys($settings['groups']) as $group)<option value="{{ $group }}">@endforeach</datalist>
<section class="library-form-card ema-card ema-settings-section" id="ema-approvals"><h2>Goedkeuringsverantwoordelijken</h2><p class="ema-help">Koppel iedere stap aan een personeelslid, schoolrol of de ingestelde verantwoordelijke van de gekozen vakgroep. Bij die laatste optie hoeft er geen individuele regel voor iedere vakgroep te bestaan. Je kunt meerdere regels per stap gebruiken. De meest specifieke passende regels krijgen voorrang, per betrokken klas. Een regel zonder filters is een algemene terugvalregel. Bij meerdere gelijkwaardige regels worden de beoordelaars samengevoegd.</p>
<div id="ema-approval-list" data-ema-list>
@foreach($approvals as $index=>$rule) @include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>$index,'rule'=>$rule]) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="approval_rules">+ Goedkeuringsregel toevoegen</button>
</section>
<template id="ema-template-approval_rules">
@include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>'__INDEX__','rule'=>['step'=>1,'target'=>'user']])
</template>
