@extends('layouts.app')
@section('title','EMA · Workflow & ontvangers')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
@php
$steps=is_array(old('steps'))?array_values(old('steps')):$settings['steps'];
$approvals=is_array(old('approval_rules'))?array_values(old('approval_rules')):$settings['approval_rules'];
$recipients=is_array(old('recipient_rules'))?array_values(old('recipient_rules')):$settings['recipient_rules'];
@endphp
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / INSTELLINGEN</p><h1>Workflow &amp; ontvangers</h1><p>Configureer de goedkeuringsketen, vakgroepindeling en de automatische Smartschool-berichten. Nieuwe instellingen gelden voor nieuwe indieningen, niet voor lopende aanvragen.</p></div><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar EMA</a></div>
<div class="ema-notice"><strong>Voor ingebruikname</strong><p style="margin:5px 0 0">Stel verantwoordelijken in voor elke stap en geef de betrokken medewerkers de juiste EMA-rechten in Portaalbeheer. De aanvrager kan zijn eigen aanvraag niet goedkeuren. Ontvangers moeten EMA kunnen openen; beoordelaars hebben ook het recht om te beoordelen.</p></div>
<div class="ema-actions" style="margin-bottom:16px"><a class="library-button library-button-secondary" href="#ema-numbering">EMA-nummering</a><a class="library-button library-button-secondary" href="#ema-steps">Goedkeuringsstappen</a><a class="library-button library-button-secondary" href="#ema-groups">Vakgroepen</a><a class="library-button library-button-secondary" href="#ema-approvals">Verantwoordelijken</a><a class="library-button library-button-secondary" href="#ema-recipients">Ontvangers</a></div>
<section class="library-form-card ema-card" id="ema-numbering">
<h2>EMA-nummering</h2>
<p class="ema-help" style="margin:0 0 15px">Beheer de eerstvolgende nummers per EMA-categorie en schooljaar. Een nieuw schooljaar begint standaard bij 001. De drie categorieën worden gebruikt zoals in de schoolplanning; hun verdere betekenis wordt bepaald door het secretariaat.</p>
@foreach(\App\Services\EmaNumbering::CATEGORIES as $numberCategory=>$numberLabel)
<form method="post" action="{{ route('ema.settings.numbering') }}" class="ema-form-grid" data-ema-number-form style="border-top:1px solid #dce5ed;padding:14px 0">
@csrf
<input type="hidden" name="number_category" value="{{ $numberCategory }}">
<div class="ema-field ema-full"><h3 style="margin:0">{{ $numberLabel }}</h3></div>
<div class="ema-field"><label for="number-year-{{ $numberCategory }}">Schooljaar</label><select name="number_year" id="number-year-{{ $numberCategory }}" data-number-year>
@foreach($numbering as $numberYear=>$series)
@php $info=$series[$numberCategory]; @endphp
<option value="{{ $numberYear }}" data-next="{{ $info['next'] }}" data-highest="{{ $info['highest'] }}" data-count="{{ $info['count'] }}" @selected((old('number_category')===$numberCategory?old('number_year',$currentYear):$currentYear)===$numberYear)>{{ $numberYear }}{{ $numberYear===$currentYear?' (huidig)':'' }}</option>
@endforeach
</select></div>
<div class="ema-field"><label for="next-number-{{ $numberCategory }}">Volgend nummer</label><input id="next-number-{{ $numberCategory }}" type="number" name="next_number" value="{{ old('number_category')===$numberCategory?old('next_number',$numbering[$currentYear][$numberCategory]['next']):$numbering[$currentYear][$numberCategory]['next'] }}" min="1" max="{{ \App\Services\EmaNumbering::MAX }}" required data-number-next></div>
<div class="ema-actions ema-full"><button type="submit" class="library-button library-button-primary">Volgend nummer opslaan</button><span class="ema-help" data-number-summary>Hoogste toegewezen nummer: {{ $numbering[$currentYear][$numberCategory]['highest']?\App\Services\EmaNumbering::format($numbering[$currentYear][$numberCategory]['highest']):'—' }} · {{ $numbering[$currentYear][$numberCategory]['count'] }} in gebruik.</span></div>
</form>
@endforeach
<p class="ema-help" style="margin:10px 0 0">Geef bijvoorbeeld 45 in voor nummer 045. Concepten krijgen pas een nummer bij indiening. Herindieningen en geannuleerde aanvragen behouden hun nummer. Een reeds toegewezen nummer kan niet opnieuw worden gebruikt binnen dezelfde categorie en hetzelfde schooljaar. Een vrij lager nummer instellen kan wel.</p>
</section>
<script>
document.querySelectorAll('[data-ema-number-form]').forEach(form=>{
    const year=form.querySelector('[data-number-year]'),next=form.querySelector('[data-number-next]'),summary=form.querySelector('[data-number-summary]');
    function update(reset){
        const option=year.selectedOptions[0];
        if(!option)return;
        if(reset)next.value=option.dataset.next;
        const highest=Number(option.dataset.highest);
        summary.textContent='Hoogste toegewezen nummer: '+(highest?String(highest).padStart(3,'0'):'—')+' · '+option.dataset.count+' in gebruik.';
    }
    year.addEventListener('change',()=>update(true));update(false);
});
</script>
<form method="post" action="{{ route('ema.settings.save') }}" id="ema-settings-form">
@csrf
<section class="library-form-card ema-card">
<h2>Smartschool-verzending</h2>
<label class="ema-send-toggle" for="ema-enabled">
<input type="checkbox" id="ema-enabled" name="enabled" value="1" @checked(old('enabled',$settings['enabled']?1:0))>
<span class="ema-send-copy"><strong>Automatische Smartschool-berichten</strong><span>Verstuur actuele berichten automatisch zodra de instellingen zijn opgeslagen. Wanneer uitgeschakeld worden berichten alleen klaargezet.</span></span>
<span class="ema-send-state" aria-hidden="true"><span class="ema-send-on">Ingeschakeld</span><span class="ema-send-off">Uitgeschakeld</span></span>
</label>
<p class="ema-send-hint">Opgeslagen status: <strong>{{ $settings['enabled']?'Ingeschakeld':'Uitgeschakeld' }}</strong>. Klik onderaan op Instellingen opslaan om de wijziging toe te passen.</p>
</section>
<section class="library-form-card ema-card ema-settings-section" id="ema-steps"><h2>1. Goedkeuringsstappen</h2><p class="ema-help">Voeg stappen toe, verwijder ze of verander hun volgorde. Maximaal acht. Pas na wijziging ook de stapnummers van de verantwoordelijkenregels aan.</p>
<div id="ema-step-list" data-ema-list>
@foreach($steps as $index=>$step) @include('ema.partials.step-config',compact('index','step')) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="steps">+ Goedkeuringsstap toevoegen</button>
</section>
<section class="library-form-card ema-card ema-settings-section" id="ema-groups"><h2>2. Vakken &amp; vakgroepen</h2>
<div class="ema-field"><label for="ema-groups-text">Vakgroepindeling</label><textarea id="ema-groups-text" name="groups" rows="6" maxlength="12000" placeholder="Techniek|Elektriciteit;Mechanica&#10;Talen|Nederlands;Frans;Engels">{{ old('groups',$groupsText) }}</textarea><p class="ema-help">Eén vakgroep per regel. Noteer de naam, een verticaal streepje en de vaknamen gescheiden door puntkomma’s. Gebruik de benamingen uit Smartschool. De voorbeelden zijn geen vooraf ingestelde vakgroepen.</p></div>
@if(count($allSubjects))<details style="margin-top:12px"><summary>Beschikbare vaknamen uit de huidige klaskoppelingen ({{ count($allSubjects) }})</summary><p class="ema-help">{{ implode(' · ',$allSubjects) }}</p></details>@endif
</section>
<datalist id="ema-rule-subjects">@foreach($allSubjects as $subject)<option value="{{ $subject }}">@endforeach</datalist>
<datalist id="ema-rule-groups">@foreach(array_keys($settings['groups']) as $group)<option value="{{ $group }}">@endforeach</datalist>
<section class="library-form-card ema-card ema-settings-section" id="ema-approvals"><h2>3. Goedkeuringsverantwoordelijken</h2><p class="ema-help">Koppel iedere stap aan een personeelslid of schoolrol. Je kunt meerdere regels per stap gebruiken. De meest specifieke passende regels krijgen voorrang, per betrokken klas. Een regel zonder filters is een algemene terugvalregel. Bij meerdere gelijkwaardige regels worden de beoordelaars samengevoegd.</p>
<div id="ema-approval-list" data-ema-list>
@foreach($approvals as $index=>$rule) @include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>$index,'rule'=>$rule]) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="approval_rules">+ Goedkeuringsregel toevoegen</button>
</section>
<section class="library-form-card ema-card ema-settings-section" id="ema-recipients"><h2>4. Automatische ontvangersregels</h2><p class="ema-help">Alle passende regels worden gecombineerd. Per gebeurtenis ontvangt elke medewerker hoogstens één bericht. De aanvrager ontvangt automatisch een bericht bij indiening, afkeuring, definitieve goedkeuring, inplanning en annulering. Toegewezen beoordelaars ontvangen automatisch hun beoordelingsverzoek.</p>
<p class="ema-help">Gebruik specifieke personen voor directiesecretariaat, LLS, LLB of andere verantwoordelijken als de bestaande schoolrol te breed is. De standaardregels hieronder zijn voorstellen; controleer ze voor ingebruikname.</p>
<div id="ema-recipient-list" data-ema-list>
@foreach($recipients as $index=>$rule) @include('ema.partials.rule-config',['kind'=>'recipient_rules','index'=>$index,'rule'=>$rule]) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="recipient_rules">+ Ontvangersregel toevoegen</button>
</section>
<div class="ema-form-footer"><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug</a><button type="submit" class="library-button library-button-primary">Instellingen opslaan</button></div>
</form>
<template id="ema-template-steps">@include('ema.partials.step-config',['index'=>'__INDEX__','step'=>['name'=>'','mode'=>'any']])</template>
<template id="ema-template-approval_rules">@include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>'__INDEX__','rule'=>['step'=>1,'target'=>'user']])</template>
<template id="ema-template-recipient_rules">@include('ema.partials.rule-config',['kind'=>'recipient_rules','index'=>'__INDEX__','rule'=>['event'=>'approved','target'=>'user']])</template>
</main>
<script>
(function(){
    const lists={steps:document.getElementById('ema-step-list'),approval_rules:document.getElementById('ema-approval-list'),recipient_rules:document.getElementById('ema-recipient-list')};
    const limits={steps:8,approval_rules:50,recipient_rules:50};
    let index=1000;
    function renumber(){
        Array.from(lists.steps.children).forEach(function(row,i){
            row.querySelector('[data-ema-step-number]').textContent=i+1;
            row.querySelectorAll('[data-step-field]').forEach(x=>{x.name='steps['+i+']['+x.dataset.stepField+']';});
        });
    }
    function target(row){
        const type=row.querySelector('[data-ema-target]');
        if(!type)return;
        const value=row.querySelector('[data-ema-value]');
        const required=['user','role'].includes(type.value);
        value.disabled=!required;
        value.required=required;
        row.querySelector('[data-ema-value-field]').style.opacity=required?'1':'.45';
        value.querySelectorAll('option[data-target-type]').forEach(o=>{o.disabled=o.dataset.targetType!==type.value;o.hidden=o.disabled;});
        if(value.selectedOptions[0]&&value.selectedOptions[0].disabled)value.value='';
    }
    function initialize(root){root.querySelectorAll('[data-ema-row]').forEach(target);}
    initialize(document.getElementById('ema-settings-form'));
    document.querySelectorAll('[data-ema-add]').forEach(function(button){
        button.addEventListener('click',function(){
            const key=button.dataset.emaAdd,list=lists[key];
            if(list.children.length>=limits[key]){alert('Maximum bereikt.');return;}
            const html=document.getElementById('ema-template-'+key).innerHTML.replaceAll('__INDEX__',String(index++));
            list.insertAdjacentHTML('beforeend',html);
            target(list.lastElementChild);
            renumber();
        });
    });
    document.getElementById('ema-settings-form').addEventListener('change',function(e){
        if(e.target.matches('[data-ema-target]'))target(e.target.closest('[data-ema-row]'));
    });
    document.getElementById('ema-settings-form').addEventListener('click',function(e){
        const remove=e.target.closest('[data-ema-remove]');
        if(remove){const row=remove.closest('[data-ema-row]');if(row.parentElement===lists.steps&&lists.steps.children.length===1){alert('Behoud minstens één goedkeuringsstap.');return;}row.remove();renumber();return;}
        const move=e.target.closest('[data-ema-move]');
        if(move){const row=move.closest('[data-ema-row]');if(move.dataset.emaMove==='-1'&&row.previousElementSibling)lists.steps.insertBefore(row,row.previousElementSibling);else if(move.dataset.emaMove==='1'&&row.nextElementSibling)lists.steps.insertBefore(row.nextElementSibling,row);renumber();}
    });
    const text=document.getElementById('ema-groups-text'),groupList=document.getElementById('ema-rule-groups');
    function groups(){groupList.replaceChildren();text.value.split(/\r?\n/).forEach(line=>{const name=line.split('|')[0].trim();if(name){const o=document.createElement('option');o.value=name;groupList.appendChild(o);}});}
    text.addEventListener('input',groups);groups();renumber();
})();
</script>
@endsection
