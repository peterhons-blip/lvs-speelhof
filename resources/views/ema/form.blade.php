@extends('layouts.app')
@section('title',$row?'EMA bewerken':'Nieuwe EMA')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
@php
$chosenClasses=array_map('intval',old('class_ids',$details['class_ids']??[]));
$chosenTeam=array_map('intval',old('team_ids',$details['team_ids']??[]));
$chosenDrivers=array_map('intval',old('driver_ids',$details['driver_ids']??[]));
$chosenTransport=old('transport',$details['transport']??[]);
$ownStaff=app(\App\Services\LibraryAccess::class)->staffId(request());
@endphp
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / AANVRAAG</p><h1>{{ $row?'EMA bewerken':'Nieuwe EMA aanvragen' }}</h1><p>Vul de activiteit in. Je kunt tussentijds bewaren en later indienen.</p></div><a class="library-button library-button-secondary" href="{{ $row?route('ema.show',$row->id):route('ema.index') }}">Terug</a></div>
@if($row && $row->status==='rejected')<div class="ema-notice">Pas de aanvraag aan volgens de afkeuringsreden. Bij herindiening doorloopt de aanvraag opnieuw alle ingestelde stappen.</div>@endif
<form id="ema-request-form" method="post" action="{{ $row?route('ema.update',$row->id):route('ema.store') }}">
@csrf
@if($row)
@method('PUT')
<input type="hidden" name="revision" value="{{ $row->revision }}">
<input type="hidden" name="updated_at" value="{{ $row->updated_at }}">
@endif
<section class="library-form-card ema-card"><h2>1. Activiteit &amp; pedagogische bedoeling</h2>
<div class="ema-form-grid">
<div class="ema-field"><label>Aanvrager</label><input value="{{ $applicant }}" readonly><p class="ema-help">Automatisch op basis van je Smartschool-login.</p></div>
<div class="ema-field"><label>Datum aanvraag</label><input value="{{ $applicationDate?\Illuminate\Support\Carbon::parse($applicationDate)->format('d/m/Y'):'Automatisch bij indiening' }}" readonly><p class="ema-help">De datum van de eerste indiening wordt geregistreerd.</p></div>
<div class="ema-field ema-full"><label for="title">Titel van de activiteit *</label><input id="title" name="title" value="{{ old('title',$row->title??$details['title']??'') }}" required maxlength="180" placeholder="Bijv. bedrijfsbezoek"></div>
<div class="ema-field ema-full"><label for="ema_category">Ligging van de activiteit *</label>
@if($row && isset($row->ema_number))
<input id="ema_category" value="{{ \App\Services\EmaSchoolForm::LOCATION[$row->ema_category]??$row->ema_category }} · {{ \App\Services\EmaNumbering::reference($row) }}" readonly>
<input type="hidden" name="ema_category" value="{{ $row->ema_category }}">
<p class="ema-help">De ligging en het officiële nummer blijven behouden bij herindiening.</p>
@else
<select id="ema_category" name="ema_category"><option value="">Kies waar de activiteit plaatsvindt...</option>
@foreach(\App\Services\EmaSchoolForm::LOCATION as $key=>$label)
<option value="{{ $key }}" @selected(old('ema_category',$row->ema_category??'')===$key)>{{ $label }}</option>
@endforeach
</select>
<p class="ema-help">De ligging bepaalt automatisch de nummerreeks (EMA IN, EMA UIT of EMA OP SCHOOL). Het nummer wordt toegekend bij indiening.</p>
@endif
</div>
<div class="ema-field"><label for="type">Soort activiteit *</label><select id="type" name="type"><option value="">Kies...</option>@foreach(\App\Services\EmaWorkflow::TYPES as $type)<option @selected(old('type',$details['type']??'')===$type)>{{ $type }}</option>@endforeach</select></div>
<div class="ema-field"><label for="subject">Vak (optioneel)</label><input id="subject" name="subject" list="ema-subjects" value="{{ old('subject',$details['subject']??(count($subjects)===1?$subjects[0]:'')) }}" maxlength="150" placeholder="Kies of typ een vak"><datalist id="ema-subjects">@foreach(array_unique(array_merge($subjects,$allSubjects)) as $subject)<option value="{{ $subject }}">@endforeach</datalist><p class="ema-help">Een vak is louter aanvullende informatie en bepaalt niet je vakgroep.</p></div>
<div class="ema-field ema-full"><label for="ema-group">Vakgroep</label>
@php
$defaultGroup=$details['group']??'';
if(!isset($ownGroups[$defaultGroup])) $defaultGroup=count($ownGroups)===1?array_key_first($ownGroups):'';
@endphp
@if(count($ownGroups)===1)
<input id="ema-group" readonly value="{{ array_key_first($ownGroups) }}"><input type="hidden" name="group" value="{{ array_key_first($ownGroups) }}">
<p class="ema-help">Automatisch ingevuld vanuit je personeelslidmaatschap.</p>
@elseif(count($ownGroups)>1)
<select id="ema-group" name="group"><option value="">Kies je vakgroep...</option>@foreach(array_keys($ownGroups) as $groupName)<option value="{{ $groupName }}" @selected(old('group',$defaultGroup)===$groupName)>{{ $groupName }}</option>@endforeach</select>
<p class="ema-help">Je bent lid van meerdere vakgroepen. Kies de groep waarvoor je deze aanvraag indient.</p>
@else
<input id="ema-group" value="Geen vakgroep gekoppeld" readonly>
<p class="ema-help">De aanvraag volgt de algemene ingestelde goedkeuringsregels. Laat je vakgroep indien nodig door Beheer koppelen.</p>
@endif
</div>
<div class="ema-field ema-full"><label for="description">Omschrijving en programma *</label><textarea id="description" name="description" maxlength="5000" rows="4">{{ old('description',$details['description']??'') }}</textarea></div>
<div class="ema-field ema-full"><label for="goals">Leerdoelen en pedagogische meerwaarde *</label><textarea id="goals" name="goals" maxlength="5000" rows="4">{{ old('goals',$details['goals']??'') }}</textarea></div>
</div></section>
<section class="library-form-card ema-card"><h2>2. Klassen &amp; deelnemers</h2>
<div class="ema-form-grid">
<div class="ema-field"><label>Betrokken klassen *</label><input type="search" data-ema-search="ema-classes" placeholder="Zoek klas..." aria-label="Klassen zoeken">
<div class="ema-checklist" id="ema-classes">
@foreach($classes->sortBy(fn($c)=>in_array((int)$c->id,$myClasses,true)?0:1) as $class)
<label><input type="checkbox" name="class_ids[]" value="{{ $class->id }}" data-count="{{ $counts[$class->id]??0 }}" @checked(in_array((int)$class->id,$chosenClasses,true))><span>{{ $class->klasnaam }}</span><small>{{ $counts[$class->id]??0 }} lln @if(in_array((int)$class->id,$myClasses,true)) · mijn klas @endif</small></label>
@endforeach
</div><p class="ema-help">Je eigen klassen staan bovenaan. Je kunt meerdere klassen kiezen.</p></div>
<div class="ema-field"><label for="student_count">Aantal deelnemende leerlingen *</label><input type="number" id="student_count" name="student_count" min="1" max="2000" value="{{ old('student_count',$details['student_count']??'') }}"><p class="ema-help">Het aantal wordt voorgesteld vanuit de gekozen klassen; pas aan bij deelgroepen.</p></div>
<div class="ema-field ema-full"><label>Begeleidende personeelsleden</label><input type="search" data-ema-search="ema-team" placeholder="Zoek personeelslid..." aria-label="Begeleiders zoeken">
<div class="ema-checklist" id="ema-team">@foreach($staff as $person)
<label><input type="checkbox" name="team_ids[]" value="{{ $person->id }}" @checked((int)$person->id===$ownStaff || in_array((int)$person->id,$chosenTeam,true)) @disabled((int)$person->id===$ownStaff)><span>{{ \App\Services\EmaWorkflow::name($person) }}</span><small>{{ (int)$person->id===$ownStaff?'Aanvrager':$person->groupname }}</small></label>
@endforeach</div><p class="ema-help">De aanvrager wordt automatisch opgenomen in het team.</p></div>
<div class="ema-field"><label for="leader_id">Leiding / verantwoordelijke begeleider</label><select id="leader_id" name="leader_id">
@foreach($staff as $person)
<option value="{{ $person->id }}" @selected((int)old('leader_id',$details['leader_id']??$ownStaff)===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}</option>
@endforeach
</select><p class="ema-help">Standaard de aanvrager. Duid een andere verantwoordelijke ook aan als begeleider.</p></div>
<div class="ema-field"><label for="external_guides">Andere begeleiders (indien van toepassing)</label><textarea id="external_guides" name="external_guides" rows="2" maxlength="1000" placeholder="Bijv. externe gids">{{ old('external_guides',$details['external_guides']??'') }}</textarea><p class="ema-help">Deze vrije namen worden niet als Smartschool-ontvanger gebruikt.</p></div>
</div></section>
<section class="library-form-card ema-card"><h2>3. Datum, tijd &amp; bestemming</h2><div class="ema-form-grid">
<div class="ema-field"><label for="starts_at">Vertrek / aanvang *</label><input type="datetime-local" id="starts_at" name="starts_at" value="{{ old('starts_at',$row&&$row->starts_at?\Illuminate\Support\Carbon::parse($row->starts_at)->format('Y-m-d\TH:i'):'') }}"></div>
<div class="ema-field"><label for="ends_at">Terugkomst / einde *</label><input type="datetime-local" id="ends_at" name="ends_at" value="{{ old('ends_at',$row&&$row->ends_at?\Illuminate\Support\Carbon::parse($row->ends_at)->format('Y-m-d\TH:i'):'') }}"></div>
<div class="ema-field ema-full"><label for="lesson_timing">Tijdens de les? *</label><select id="lesson_timing" name="lesson_timing"><option value="">Kies...</option>
@foreach(\App\Services\EmaSchoolForm::LESSON_TIMING as $key=>$label)<option value="{{ $key }}" @selected(old('lesson_timing',$details['lesson_timing']??'')===$key)>{{ $label }}</option>@endforeach
</select></div>
@foreach(['departure'=>'Vertrekplaats / verzamelpunt','destination'=>'Bestemming *','address'=>'Adres bestemming','contact'=>'Contactpersoon / contactgegevens','room'=>'Lokaal (indien op school)'] as $key=>$label)
<div class="ema-field"><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" maxlength="{{ $key==='room'?100:(in_array($key,['address','contact'])?300:200) }}" value="{{ old($key,$details[$key]??'') }}"></div>
@endforeach
</div></section>
<section class="library-form-card ema-card"><h2>4. Vervoer</h2><div class="ema-form-grid"><div class="ema-field ema-full"><label>Vervoerswijze *</label><div class="ema-checks">@foreach(\App\Services\EmaWorkflow::TRANSPORT as $key=>$label)<label><input type="checkbox" name="transport[]" value="{{ $key }}" @checked(in_array($key,$chosenTransport,true))>{{ $label }}</label>@endforeach</div></div>
<div class="ema-field"><label for="school_bus">Schoolbus / voertuig (optioneel)</label><input id="school_bus" name="school_bus" maxlength="100" value="{{ old('school_bus',$details['school_bus']??'') }}" placeholder="Bijv. Minibus 1"><p class="ema-help">Gebruik telkens dezelfde naam om dubbele reserveringen te signaleren.</p></div>
<div class="ema-field"><label for="transport_provider">Vervoer besteld bij</label><input id="transport_provider" name="transport_provider" maxlength="200" value="{{ old('transport_provider',$details['transport_provider']??'') }}" placeholder="Naam vervoersmaatschappij"></div>
<div class="ema-field"><label for="bus_cost">Totaalprijs bus (€)</label><input type="number" step=".01" min="0" max="1000000" id="bus_cost" name="bus_cost" value="{{ old('bus_cost',$details['bus_cost']??'') }}"><p class="ema-help">Indien van toepassing. Deze prijs maakt deel uit van de totale onkosten.</p></div>
<div class="ema-field ema-full" id="ema-driver-panel"><label>Chauffeurs bij eigen vervoer</label><input type="search" data-ema-search="ema-drivers" placeholder="Zoek chauffeur..." aria-label="Chauffeurs zoeken"><div class="ema-checklist" id="ema-drivers">@foreach($staff as $person)<label><input type="checkbox" name="driver_ids[]" value="{{ $person->id }}" @checked(in_array((int)$person->id,$chosenDrivers,true))><span>{{ \App\Services\EmaWorkflow::name($person) }}</span></label>@endforeach</div><p class="ema-help">Duid chauffeurs ook aan als begeleider. Na goedkeuring krijgen zij volgens de ontvangersregels het ondertekenbare vervoersformulier.</p></div>
</div></section>
<section class="library-form-card ema-card"><h2>5. Kosten &amp; praktische organisatie</h2><div class="ema-form-grid">
<div class="ema-field"><label for="cost_total">Onkosten – geschatte totale kost (€)</label><input type="number" step=".01" min="0" max="1000000" id="cost_total" name="cost_total" value="{{ old('cost_total',$details['cost_total']??'') }}"></div>
<div class="ema-field"><label for="cost_student">Bijdrage per leerling (€)</label><input type="number" step=".01" min="0" max="100000" id="cost_student" name="cost_student" value="{{ old('cost_student',$details['cost_student']??'') }}"></div>
@foreach(['funding'=>'Financiering / budget / betalingswijze','organisation'=>'Reservaties, tickets, materiaal en maaltijden','safety'=>'Risicoanalyse, toezicht, EHBO en toegankelijkheid','school_impact'=>'Aanvullende gevolgen voor de schoolwerking','remarks'=>'Aanvullende opmerkingen'] as $key=>$label)
<div class="ema-field ema-full"><label for="{{ $key }}">{{ $label }}</label><textarea id="{{ $key }}" name="{{ $key }}" maxlength="{{ $key==='funding'?2000:4000 }}" rows="3">{{ old($key,$details[$key]??'') }}</textarea></div>
@endforeach
<p class="ema-help ema-full">Vermeld geen medische gegevens of vertrouwelijke dossiers van individuele leerlingen in dit formulier.</p>
</div></section>
@include('ema.partials.school-form')
<div class="ema-notice" id="ema-live-conflicts" hidden role="status"></div>
<p class="ema-help" id="ema-autosave-status" role="status">@if($row) Wijzigingen worden na een korte pauze als concept bewaard. @else Bewaar een nieuwe aanvraag eerst één keer als concept om automatisch bewaren te activeren. @endif</p>
<div class="ema-form-footer"><a class="library-button library-button-secondary" href="{{ $row?route('ema.show',$row->id):route('ema.index') }}">Terug</a><button type="submit" class="library-button library-button-secondary" name="action" value="draft">Concept bewaren</button><button type="submit" class="library-button library-button-primary" name="action" value="submit">Aanvraag indienen</button></div>
</form>
<section class="library-form-card ema-card" style="margin-top:16px!important"><h2>Bijlagen</h2>
@if($row)
@foreach($attachments as $item)<div class="ema-list-row"><a href="{{ route('ema.attachments.download',[$row->id,$item->id]) }}">{{ $item->name }}</a><form method="post" action="{{ route('ema.attachments.remove',[$row->id,$item->id]) }}">@csrf @method('DELETE')<button class="library-button library-button-secondary ema-danger">Verwijderen</button></form></div>@endforeach
<form method="post" enctype="multipart/form-data" action="{{ route('ema.attachments.upload',$row->id) }}" class="ema-actions">@csrf<input type="file" name="attachment" required accept=".pdf,.docx,.xlsx,.jpg,.jpeg,.png"><button class="library-button library-button-secondary">Bijlage toevoegen</button></form><p class="ema-help">Maximaal 10 bijlagen van elk 10 MB. Sla wijzigingen in het aanvraagformulier eerst op.</p>
@else
<p class="ema-help">Bewaar de aanvraag eerst als concept om offertes, programma’s of andere documenten toe te voegen.</p>
@endif
</section>
<script>
(function(){
    const total=document.getElementById('cost_total'),count=document.getElementById('student_count'),student=document.getElementById('cost_student');
    if(!total||!count||!student)return;
    const hint=document.createElement('small');hint.className='ema-help';student.after(hint);
    function refresh(){const n=Number(count.value);hint.textContent=total.value!==''&&n>0?'Berekend gemiddelde: € '+(Number(total.value)/n).toFixed(2).replace('.',',')+' per leerling. Laat leeg om dit automatisch over te nemen.':'';}
    total.addEventListener('input',refresh);count.addEventListener('input',refresh);count.addEventListener('change',refresh);refresh();
})();
</script>
<script>
(function(){
    const form=document.getElementById('ema-request-form'), notice=document.getElementById('ema-live-conflicts');
    if(!form||!notice)return;
    const hints={{ \Illuminate\Support\Js::from($conflictHints) }}, periods={{ \Illuminate\Support\Js::from($schoolPeriods) }}, minimum={{ \Illuminate\Support\Js::from($minimumDays) }};
    const own=String({{ (int)$actor }});
    const norm=s=>String(s||'').trim().toLowerCase();
    const selected=name=>Array.from(form.querySelectorAll('input[name="'+name+'"]:checked')).map(x=>String(x.value));
    function warnings(){
        const start=form.elements.starts_at.value,end=form.elements.ends_at.value;
        const messages=[];
        if(start&&end&&end>start){
            const classes=selected('class_ids[]'), team=[own,...selected('team_ids[]')];
            const room=norm(form.elements.room.value), bus=norm(form.elements.school_bus.value);
            const overlaps=hints.filter(x=>x.start<end&&x.end>start&&(x.classes.some(id=>classes.includes(String(id)))||x.team.some(id=>team.includes(String(id)))||(room&&norm(x.room)===room)||(bus&&norm(x.bus)===bus)));
            if(overlaps.length)messages.push(overlaps.length+' mogelijke overlap(pen) met andere zichtbare EMA’s: klas, begeleider, lokaal of voertuig.');
            periods.forEach(p=>{if(p.from<=end.slice(0,10)&&p.to>=start.slice(0,10))messages.push('Schoolkalender: '+p.label);});
            const category=new FormData(form).get('ema_category'), days=Number(minimum[category]||0);
            if(days>0){const earliest=new Date();earliest.setHours(0,0,0,0);earliest.setDate(earliest.getDate()+days);if(new Date(start)<earliest)messages.push('Minimale aanvraagtermijn: '+days+' kalenderdagen. Pas de datum aan vóór indiening.');}
        }
        notice.textContent=messages.length?'Let op: '+messages.join(' • '):'';
        notice.hidden=!messages.length;
    }
    form.addEventListener('change',warnings);form.addEventListener('input',warnings);warnings();
    const status=document.getElementById('ema-autosave-status'), version=form.elements.updated_at;
    let dirty=false,busy=false,timer,failed=false,submitting=false;
    const buttons=Array.from(form.querySelectorAll('button[type="submit"]'));
    function changed(e){
        if(!e.target.name || e.target.type==='search')return;
        dirty=true;clearTimeout(timer);
        if(version&&!failed){status.textContent='Nog niet opgeslagen…';timer=setTimeout(save,15000);}
    }
    async function save(){
        if(!version||busy||!dirty||failed||submitting)return;
        if(!form.elements.title.value.trim())return;
        const data=new FormData(form);data.set('action','draft');data.set('autosave','1');
        dirty=false;busy=true;buttons.forEach(b=>b.disabled=true);
        status.textContent='Concept bewaren…';
        try{
            const response=await fetch(form.action,{method:'POST',body:data,headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
            if(!response.ok)throw Error('save');
            const saved=await response.json();if(!saved.updated_at)throw Error('response');
            version.value=saved.updated_at;
            status.textContent=dirty?'Nog wijzigingen te bewaren…':'Concept automatisch bewaard om '+new Date().toLocaleTimeString('nl-BE',{hour:'2-digit',minute:'2-digit'});
        }catch(e){dirty=true;failed=true;status.textContent='Automatisch bewaren niet gelukt. Controleer de velden en bewaar manueel; bij een conflict vernieuw je de pagina.';}
        finally{busy=false;buttons.forEach(b=>b.disabled=false);if(dirty&&!failed){clearTimeout(timer);timer=setTimeout(save,15000);}}
    }
    form.addEventListener('input',changed);form.addEventListener('change',changed);
    form.addEventListener('submit',e=>{if(busy){e.preventDefault();return;}submitting=true;dirty=false;clearTimeout(timer);});
    window.addEventListener('beforeunload',e=>{if(!submitting&&(dirty||busy)){e.preventDefault();e.returnValue='';}});
})();
</script>
</main>
<script src="{{ asset('js/ema-school-form.js') }}?v=1" defer></script>
<script>
// Open the native date/time picker from the whole input, not only its calendar icon.
// Keep the browser's normal keyboard/manual entry and native fallback.
document.querySelectorAll('input[type="datetime-local"]').forEach(function(input){
    input.addEventListener('click',function(){
        if(typeof input.showPicker==='function' && !input.disabled && !input.readOnly){
            try { input.showPicker(); } catch (_) { /* Native icon/manual entry remains available. */ }
        }
    });
});
document.querySelectorAll('[data-ema-search]').forEach(function(input){
    input.addEventListener('input',function(){
        const q=input.value.trim().toLowerCase();
        document.querySelectorAll('#'+input.dataset.emaSearch+' label').forEach(function(row){row.hidden=!row.textContent.toLowerCase().includes(q);});
    });
});
const count=document.getElementById('student_count');
let manual=count.value!=='';
count.addEventListener('input',()=>{manual=count.value!=='';});
document.querySelectorAll('#ema-classes input').forEach(c=>c.addEventListener('change',()=>{
    if(!manual) count.value=Array.from(document.querySelectorAll('#ema-classes input:checked')).reduce((n,x)=>n+Number(x.dataset.count||0),0)||'';
}));
function updateDrivers(){
    const own=document.querySelector('[name="transport[]"][value="own"]').checked;
    document.getElementById('ema-driver-panel').hidden=!own;
    document.querySelectorAll('#ema-drivers input').forEach(x=>{x.disabled=!own;});
}
document.querySelectorAll('[name="transport[]"]').forEach(x=>x.addEventListener('change',updateDrivers));updateDrivers();
</script>
@endsection
