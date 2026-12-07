@extends('layouts.app')
@section('title','Vakgroepenbeheer')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / VAKGROEPEN</p><h1>Vakgroepenbeheer</h1><p>Beheer de samenstelling van personeelsgroepen en hun verantwoordelijken. EMA gebruikt deze groepen rechtstreeks.</p></div><div class="ema-actions">
@if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.view') && app(\App\Services\LibraryAccess::class)->has(request(),'ema.settings.manage'))
<a href="{{ route('ema.settings',['tab'=>'groups']) }}" class="library-button library-button-secondary">Naar EMA-instellingen</a>
@endif
<a href="{{ route('beheer.dashboard') }}" class="library-button library-button-secondary">Terug naar beheer</a>
</div></div>
@if(!$installed)
<section class="library-form-card ema-card"><h2>Vakgroepenbeheer installeren</h2><p>Vraag ICT om de migratie voor school_staff_groups uit te voeren. Eerdere gegevens blijven bewaard.</p></section>
@else
@php
$record=$groups[$selected]??\App\Services\SchoolSubjectGroups::blank();
$chosen=array_map('intval',old('name')!==null?(array)old('members',[]):($record['members']??[]));
$responsible=old('responsible_id',$record['responsible_id']);
$assigned=array_unique(array_merge(...array_map(fn($g)=>$g['members']??[],array_values($groups))));
$activeStaff=$staff->filter(fn($p)=>\App\Services\SchoolSubjectGroups::active($p));
$unassigned=$activeStaff->reject(fn($p)=>in_array((int)$p->id,array_map('intval',$assigned),true))->count();
$pendingCount=array_sum(array_map(fn($g)=>count($g['pending']??[]),$groups));
@endphp
<div class="ema-kpis">
<div class="ema-kpi"><strong>{{ count(array_filter($groups,fn($g)=>($g['kind']??'vakgroep')==='vakgroep')) }}</strong><span>Vakgroepen</span></div>
<div class="ema-kpi"><strong>{{ count($assigned) }}</strong><span>Gekoppelde personeelsleden</span></div>
<div class="ema-kpi"><strong>{{ $unassigned }}</strong><span>Actief, niet gekoppeld</span></div>
<div class="ema-kpi"><strong>{{ $pendingCount }}</strong><span>Importvermeldingen te controleren</span></div>
</div>
<section class="library-form-card ema-card">
<h2>Verantwoordelijken per functie</h2>
@if(\App\Services\StaffFunctions::installed() && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.staff.manage'))<div class="ema-actions"><a class="library-button library-button-secondary" href="{{ route('beheer.staff-functions.index') }}">Personeelsfuncties instellen</a></div>@endif
<p class="ema-help">Bij voorkeur stel je de functies centraal in bij Personeelsbeheer. Zonder individuele keuze gebruikt elke vakgroep automatisch de unieke medewerker met de ingestelde functie. Hieronder kun je indien nodig specifieke personen vastleggen.</p>
<form method="post" action="{{ route('beheer.subject-groups.responsibles') }}" style="margin-top:14px!important">
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<div class="ema-responsible-grid">
@foreach(\App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES as $role=>$label)
@php
$roleGroups=array_filter($groups,fn($group)=>($group['kind']??'vakgroep')==='vakgroep' && ($group['responsible_role']??'')===$role);
$missing=count(array_filter($roleGroups,fn($group)=>empty($group['responsible_id']) && !\App\Services\StaffFunctions::unique($functionMap,$role)));
@endphp
<div class="ema-field"><label for="role-staff-{{ $role }}">{{ $label }}</label><select id="role-staff-{{ $role }}" name="role_staff[{{ $role }}]" @disabled(!$missing)>
<option value="">Niet wijzigen</option>
@foreach($activeStaff as $person)
<option value="{{ $person->id }}" @selected((int)old('role_staff.'.$role,0)===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}{{ !$person->allowed_login?' (portaal nog niet actief)':'' }}</option>
@endforeach
</select><p class="ema-help">{{ $missing }} van {{ count($roleGroups) }} vakgroepen nog toe te wijzen</p></div>
@endforeach
</div>
<div class="ema-actions" style="margin-top:14px"><button class="library-button library-button-primary">Ontbrekende verantwoordelijken invullen</button></div>
</form>
</section>
<section class="library-form-card ema-card">
<h2>Excel-overzicht importeren</h2>
<p class="ema-help">Gebruik het originele Excel-bestand Samenstelling Vakwerkgroep. Je krijgt eerst een controleoverzicht. De import voegt lidmaatschappen toe, verwijdert niets en wijzigt geen eerder ingestelde verantwoordelijken.</p>
<form method="post" enctype="multipart/form-data" action="{{ route('beheer.subject-groups.import.preview') }}" class="ema-actions" style="margin-top:12px!important">
@csrf
<input type="file" name="roster" accept=".xlsx" required aria-label="Excel-overzicht">
<button class="library-button library-button-primary">Import voorbereiden</button>
</form>
</section>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px;align-items:start">
<section class="library-form-card ema-card"><div class="ema-actions" style="justify-content:space-between"><h2>Groepen</h2><a href="{{ route('beheer.subject-groups.index',['new'=>1]) }}" class="library-button library-button-primary">+ Nieuwe groep</a></div>
@forelse($groups as $name=>$group)
@php $lead=$staff->get($effectiveGroups[$name]['responsible_id']??0); @endphp
<div class="ema-list-row" @if($selected===$name) style="background:#eff8f9;padding:10px;border-radius:6px" @endif>
<div><a href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}" @if($selected===$name) aria-current="page" @endif><strong>{{ $name }}</strong></a><div class="ema-help">{{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']??'']??\App\Services\SchoolSubjectGroups::KINDS[$group['kind']??'vakgroep'] }} @if(!empty($group['room'])) · {{ $group['room'] }} @endif</div><div class="ema-help">{{ $lead?\App\Services\EmaWorkflow::name($lead):'Geen verantwoordelijke ingesteld' }} @if($lead && empty($group['responsible_id'])) · via functie @endif</div>@if(!empty($group['pending']))<div class="ema-help" style="color:#805510">{{ count($group['pending']) }} te controleren</div>@endif</div>
<span class="ema-status">{{ count($group['members']??[]) }} leden</span>
</div>
@empty<p class="ema-help">Maak een groep aan of importeer de samenstelling.</p>@endforelse
</section>
<section class="library-form-card ema-card"><h2>{{ $selected===null?'Nieuwe groep':$selected.' bewerken' }}</h2>
<form method="post" action="{{ route('beheer.subject-groups.save') }}">
@csrf
<input type="hidden" name="original" value="{{ $selected??'' }}">
<input type="hidden" name="version" value="{{ old('version',$version) }}">
<div class="ema-form-grid">
<div class="ema-field ema-full"><label for="group-name">Naam</label><input id="group-name" name="name" value="{{ old('name',$selected??'') }}" required maxlength="100"></div>
<div class="ema-field"><label for="kind">Type groep</label><select id="kind" name="kind">@foreach(\App\Services\SchoolSubjectGroups::KINDS as $key=>$label)<option value="{{ $key }}" @selected(old('kind',$record['kind'])===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field"><label for="room">Lokaal / werkruimte</label><input id="room" name="room" maxlength="100" value="{{ old('room',$record['room']) }}"></div>
<div class="ema-field ema-full"><label for="responsible-role">Functie verantwoordelijke</label><select id="responsible-role" name="responsible_role"><option value="">Niet ingesteld / andere functie</option>@foreach(\App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES as $key=>$label)<option value="{{ $key }}" @selected(old('responsible_role',$record['responsible_role'])===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field ema-full"><label for="responsible-id">Verantwoordelijke persoon</label><select name="responsible_id" id="responsible-id"><option value="">Automatisch via functie</option>
@foreach($staff as $person)
@if(\App\Services\SchoolSubjectGroups::active($person) || (int)$responsible===(int)$person->id)
<option value="{{ $person->id }}" @selected((int)$responsible===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}{{ !\App\Services\SchoolSubjectGroups::active($person)?' (inactief)':(!$person->allowed_login?' (portaal nog niet actief)':'') }}</option>
@endif
@endforeach
@if($responsible && !$staff->has((int)$responsible))<option value="{{ $responsible }}" selected>Onbeschikbaar account #{{ $responsible }}</option>@endif
</select><p class="ema-help">Een specifieke persoon heeft voorrang op de functie. Zonder specifieke persoon moet de functie aan precies één medewerker toegewezen zijn. De verantwoordelijke hoeft geen lid te zijn en heeft afzonderlijk EMA-beoordelingsrechten nodig.</p></div>
</div>
<div class="ema-field" style="margin-top:14px"><label for="member-search">Personeelsleden koppelen</label><input id="member-search" type="search" placeholder="Zoek naam of gebruikersnaam..." autocomplete="off">
<div class="ema-checklist" id="member-list" style="max-height:430px;margin-top:8px">
@forelse($staff as $person)
@php $active=\App\Services\SchoolSubjectGroups::active($person); $linked=in_array((int)$person->id,$chosen,true); @endphp
@if($active || $linked)
<label data-member-row><input type="checkbox" name="members[]" value="{{ $person->id }}" @checked($linked)><span>{{ \App\Services\EmaWorkflow::name($person) }} <small>({{ $person->username }})</small></span><small>{{ $active?($person->allowed_login?'':'Login niet actief'):'Inactief' }}</small></label>
@endif
@empty<p class="ema-help">Nog geen personeelsaccounts gevonden.</p>@endforelse
@foreach($chosen as $id)
@if(!$staff->has($id))<label data-member-row><input type="checkbox" name="members[]" value="{{ $id }}" checked>Onbeschikbaar account #{{ $id }}</label>@endif
@endforeach
</div><p class="ema-help">Meerdere vakgroepen per personeelslid zijn mogelijk. De nachtelijke synchronisatie wijzigt deze lidmaatschappen niet.</p></div>
@if(!empty($record['pending']))
<div class="ema-notice" style="margin-top:14px"><strong>Nog te controleren uit de Excel-import</strong><p>Zoek de juiste accounts in de lijst hierboven en vink ze aan. Markeer vervolgens de afgehandelde vermeldingen hieronder. De overige vermeldingen blijven bewaard.</p>
@foreach($record['pending'] as $pendingName)<label style="display:flex;gap:6px;margin:6px 0"><input type="checkbox" name="resolve_pending[]" value="{{ $pendingName }}"> {{ $pendingName }}</label>@endforeach
</div>
@endif
<div class="ema-actions" style="margin-top:14px"><button class="library-button library-button-primary">Groep opslaan</button></div>
</form>
@if($selected!==null)
<form method="post" action="{{ route('beheer.subject-groups.destroy') }}" style="margin-top:20px!important;padding-top:14px;border-top:1px solid #dce5ed">
@csrf
@method('DELETE')
<input type="hidden" name="group" value="{{ $selected }}"><input type="hidden" name="version" value="{{ $version }}">
<label class="ema-small"><input type="checkbox" name="confirm" value="1" required> Ik wil deze groep verwijderen.</label>
<div class="ema-actions" style="margin-top:8px"><button class="library-button library-button-secondary ema-danger">Groep verwijderen</button></div>
<p class="ema-help">Een groep die in een EMA-regel wordt gebruikt, kan pas worden verwijderd of hernoemd nadat die regel is aangepast.</p>
</form>
@endif
</section>
</div>
<script>
document.getElementById('member-search').addEventListener('input',function(){
    const q=this.value.trim().toLowerCase();
    document.querySelectorAll('[data-member-row]').forEach(row=>{row.hidden=!row.textContent.toLowerCase().includes(q);});
});
</script>
@endif
</main>
@endsection
