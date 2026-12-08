<section class="library-form-card ema-card">
<div class="sg-card-head"><div><h2>{{ $selected===null?'Nieuwe groep':$selected }}</h2><p class="ema-help">{{ $selected===null?'Maak een personeelsgroep aan.':'Bewerk de samenstelling en de verantwoordelijke.' }}</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.subject-groups.index') }}">Terug naar groepen</a></div>
<form method="post" action="{{ route('beheer.subject-groups.save') }}">
@csrf
<input type="hidden" name="original" value="{{ $selected??'' }}">
<input type="hidden" name="version" value="{{ old('version',$version) }}">
<div class="sg-edit-grid"><div><h3>Groepsgegevens</h3><div class="ema-form-grid">
<div class="ema-field ema-full"><label for="group-name">Naam</label><input id="group-name" name="name" value="{{ old('name',$selected??'') }}" required maxlength="100"></div>
<div class="ema-field"><label for="kind">Type groep</label><select id="kind" name="kind">@foreach(\App\Services\SchoolSubjectGroups::KINDS as $key=>$label)<option value="{{ $key }}" @selected(old('kind',$record['kind'])===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field"><label for="room">Lokaal / werkruimte</label><input id="room" name="room" maxlength="100" value="{{ old('room',$record['room']) }}"></div>
<div class="ema-field ema-full"><label for="leader-id">Vakgroepverantwoordelijke</label><select name="leader_id" id="leader-id"><option value="">Nog niet ingesteld</option>
@php $leader=old('leader_id',$record['leader_id']??null); @endphp
@foreach($staff as $person)
@if(\App\Services\SchoolSubjectGroups::active($person) || (int)$leader===(int)$person->id)
<option value="{{ $person->id }}" @selected((int)$leader===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}{{ !\App\Services\SchoolSubjectGroups::active($person)?' (inactief)':'' }}</option>
@endif
@endforeach
@if($leader && !$staff->has((int)$leader))<option value="{{ $leader }}" selected>Onbeschikbaar account #{{ $leader }}</option>@endif
</select><p class="ema-help">De organisatorische verantwoordelijke van de groep. Dit wijzigt geen EMA-goedkeuringsrechten of meldingen.</p></div>
<div class="ema-field ema-full"><label for="responsible-role">Functie EMA-goedkeuringsverantwoordelijke</label><select id="responsible-role" name="responsible_role"><option value="">Niet ingesteld / andere functie</option>@foreach(\App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES as $key=>$label)<option value="{{ $key }}" @selected(old('responsible_role',$record['responsible_role'])===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field ema-full"><label for="responsible-id">EMA-goedkeuringsverantwoordelijke</label><select name="responsible_id" id="responsible-id"><option value="">Automatisch via functie</option>
@foreach($staff as $person)
@if(\App\Services\SchoolSubjectGroups::active($person) || (int)$responsible===(int)$person->id)
<option value="{{ $person->id }}" @selected((int)$responsible===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}{{ !\App\Services\SchoolSubjectGroups::active($person)?' (inactief)':(!$person->allowed_login?' (portaal nog niet actief)':'') }}</option>
@endif
@endforeach
@if($responsible && !$staff->has((int)$responsible))<option value="{{ $responsible }}" selected>Onbeschikbaar account #{{ $responsible }}</option>@endif
</select><p class="ema-help">Een specifieke persoon heeft voorrang op de functie. Zonder specifieke persoon moet de functie aan precies één medewerker toegewezen zijn. De verantwoordelijke hoeft geen lid te zijn en heeft afzonderlijk EMA-beoordelingsrechten nodig.</p></div>
</div>
</div>
<div class="sg-member-panel">
<h3>Leden <span class="ema-status" id="sg-member-count">{{ count($chosen) }}</span></h3>
<p class="ema-help">Vink personeelsleden aan om ze te koppelen. Een personeelslid mag in meerdere groepen zitten.</p>
<div class="ema-field" style="margin-top:12px"><label for="member-search">Zoek personeelslid</label><input id="member-search" type="search" placeholder="Naam of Smartschool-account..." autocomplete="off">
<div class="sg-member-controls"><label><input type="checkbox" id="sg-only-members" @checked(count($chosen)>0)> Alleen geselecteerde leden</label></div>
<div class="ema-checklist sg-member-list" id="member-list">
@forelse($staff as $person)
@php $active=\App\Services\SchoolSubjectGroups::active($person); $linked=in_array((int)$person->id,$chosen,true); @endphp
@if($active || $linked)
<label data-member-row><input type="checkbox" name="members[]" value="{{ $person->id }}" @checked($linked)><span>{{ \App\Services\EmaWorkflow::name($person) }} <small>({{ $person->username }})</small></span><small>{{ $active?($person->allowed_login?'':'Login niet actief'):'Inactief' }}</small></label>
@endif
@empty<p class="ema-help">Nog geen personeelsaccounts gevonden.</p>@endforelse
@foreach($chosen as $id)
@if(!$staff->has($id))<label data-member-row><input type="checkbox" name="members[]" value="{{ $id }}" checked>Onbeschikbaar account #{{ $id }}</label>@endif
@endforeach
</div><p id="sg-member-empty" class="ema-help" hidden>Geen personeelsleden gevonden. Pas je zoekterm of filter aan.</p><p class="ema-help">De nachtelijke synchronisatie wijzigt deze lidmaatschappen niet.</p></div></div></div>
@if(!empty($record['pending']))
<div class="ema-notice" style="margin-top:14px"><strong>Nog te controleren uit de aangeleverde personeelslijst</strong><p>Zoek de juiste accounts in de lijst hierboven en vink ze aan. Markeer vervolgens de afgehandelde vermeldingen hieronder. De overige vermeldingen blijven bewaard.</p>
@foreach($record['pending'] as $pendingName)<label style="display:flex;gap:6px;margin:6px 0"><input type="checkbox" name="resolve_pending[]" value="{{ $pendingName }}"> {{ $pendingName }}</label>@endforeach
</div>
@endif
<div class="sg-edit-footer"><a class="library-button library-button-secondary" href="{{ route('beheer.subject-groups.index') }}">Annuleren</a><button class="library-button library-button-primary">Groep opslaan</button></div>
</form>
@if($selected!==null)
<details class="sg-disclosure sg-delete">
<summary>Groep verwijderen</summary>
<form method="post" action="{{ route('beheer.subject-groups.destroy') }}" style="margin-top:12px!important">
@csrf
@method('DELETE')
<input type="hidden" name="group" value="{{ $selected }}"><input type="hidden" name="version" value="{{ $version }}">
<label class="ema-small"><input type="checkbox" name="confirm" value="1" required> Ik wil deze groep verwijderen.</label>
<div class="ema-actions" style="margin-top:8px"><button class="library-button library-button-secondary ema-danger">Groep verwijderen</button></div>
<p class="ema-help">Een groep die in een EMA-regel wordt gebruikt, kan pas worden verwijderd of hernoemd nadat die regel is aangepast.</p>
</form>
</details>
@endif
</section>

<script>
(function(){
    const search=document.getElementById('member-search'),only=document.getElementById('sg-only-members'),list=document.getElementById('member-list'),count=document.getElementById('sg-member-count'),empty=document.getElementById('sg-member-empty');
    if(!search||!only||!list)return;
    const rows=Array.from(list.querySelectorAll('[data-member-row]'));
    function refresh(){
        const q=search.value.trim().toLowerCase();
        let visible=0,selected=0;
        rows.forEach(row=>{
            const checked=row.querySelector('input').checked;
            if(checked)selected++;
            row.hidden=(!row.textContent.toLowerCase().includes(q))||(only.checked&&!checked);
            if(!row.hidden)visible++;
        });
        count.textContent=selected;empty.hidden=visible!==0;
    }
    search.addEventListener('input',()=>{if(search.value.trim())only.checked=false;refresh();});
    only.addEventListener('change',refresh);list.addEventListener('change',refresh);refresh();
})();
</script>
