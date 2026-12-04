@extends('layouts.app')
@section('title','Vakgroepenbeheer')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / VAKGROEPEN</p><h1>Vakgroepenbeheer</h1><p>Beheer één centrale vakgroepindeling voor de school. EMA gebruikt deze automatisch.</p></div><div class="ema-actions">
@if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.view') && app(\App\Services\LibraryAccess::class)->has(request(),'ema.settings.manage'))
<a href="{{ route('ema.settings',['tab'=>'groups']) }}" class="library-button library-button-secondary">Naar EMA-instellingen</a>
@endif
<a href="{{ route('beheer.dashboard') }}" class="library-button library-button-secondary">Terug naar beheer</a>
</div></div>
@if(!$installed)
<section class="library-form-card ema-card"><h2>Vakgroepenbeheer installeren</h2><p>De centrale vakgroepentabel is nog niet geïnstalleerd. Vraag ICT om de afzonderlijke migratie uit te voeren. De bestaande EMA-indeling blijft intussen behouden.</p></section>
@else
@php
$chosen=array_map([\App\Services\SchoolSubjectGroups::class,'key'],(array)old('subjects',$groups[$selected]??[]));
$unassigned=count(array_filter($subjects,fn($s)=>\App\Services\SchoolSubjectGroups::groupFor($s,$groups)===''));
@endphp
<div class="ema-kpis">
<div class="ema-kpi"><strong>{{ count($groups) }}</strong><span>Vakgroepen</span></div>
<div class="ema-kpi"><strong>{{ count($subjects) }}</strong><span>Beschikbare vakken</span></div>
<div class="ema-kpi"><strong>{{ $unassigned }}</strong><span>Nog niet gekoppeld</span></div>
</div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:16px;align-items:start">
<section class="library-form-card ema-card"><div class="ema-actions" style="justify-content:space-between"><h2>Vakgroepen</h2><a href="{{ route('beheer.subject-groups.index',['new'=>1]) }}" class="library-button library-button-primary">+ Nieuwe vakgroep</a></div>
@forelse($groups as $name=>$items)
<div class="ema-list-row"><a href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}" @if($selected===$name) aria-current="page" style="font-weight:bold" @endif>{{ $name }}</a><span class="ema-status">{{ count($items) }} vakken</span></div>
@empty<p class="ema-help">Nog geen vakgroepen. Maak een nieuwe groep aan en koppel de gewenste vakken.</p>@endforelse
</section>
<section class="library-form-card ema-card"><h2>{{ $selected===null?'Nieuwe vakgroep':$selected.' bewerken' }}</h2>
<form method="post" action="{{ route('beheer.subject-groups.save') }}">
@csrf
<input type="hidden" name="original" value="{{ $selected??'' }}">
<input type="hidden" name="version" value="{{ old('version',$version) }}">
<div class="ema-field"><label for="group-name">Naam vakgroep</label><input id="group-name" name="name" value="{{ old('name',$selected??'') }}" required maxlength="100"></div>
<div class="ema-field" style="margin-top:14px"><label for="subject-search">Vakken koppelen</label><input id="subject-search" type="search" placeholder="Zoek een vak..." autocomplete="off">
<div class="ema-checklist" id="subject-list" style="max-height:430px;margin-top:8px">
@forelse($subjects as $subject)
@php $owner=\App\Services\SchoolSubjectGroups::groupFor($subject,$groups); @endphp
<label data-subject-row><input type="checkbox" name="subjects[]" value="{{ $subject }}" @checked(in_array(\App\Services\SchoolSubjectGroups::key($subject),$chosen,true))><span>{{ $subject }}</span><small>{{ $owner!==''?$owner:'Niet gekoppeld' }}</small></label>
@empty<p class="ema-help">Er zijn nog geen vakken in de actuele klaskoppelingen.</p>@endforelse
</div>
<p class="ema-help">Vakken komen uit de huidige Smartschool-klas- en vakleerkrachtkoppelingen. Een vak hoort bij maximaal één vakgroep. Als je een vak uit een andere vakgroep aanvinkt, verhuist het bij het opslaan naar deze vakgroep.</p></div>
<div class="ema-field" style="margin-top:14px"><label for="extra-subjects">Aanvullende vaknamen (optioneel)</label><textarea name="extra_subjects" id="extra-subjects" rows="3" maxlength="8000" placeholder="Eén vak per regel">{{ old('extra_subjects') }}</textarea><p class="ema-help">Gebruik dit alleen voor vakken die niet in de lijst staan. Neem de exacte Smartschool-benaming over.</p></div>
<div class="ema-actions" style="margin-top:14px"><button class="library-button library-button-primary">Vakgroep opslaan</button></div>
</form>
@if($selected!==null)
<form method="post" action="{{ route('beheer.subject-groups.destroy') }}" style="margin-top:20px!important;padding-top:14px;border-top:1px solid #dce5ed">
@csrf
@method('DELETE')
<input type="hidden" name="group" value="{{ $selected }}"><input type="hidden" name="version" value="{{ $version }}">
<label class="ema-small"><input type="checkbox" name="confirm" value="1" required> Ik wil deze vakgroep verwijderen.</label>
<div class="ema-actions" style="margin-top:8px"><button class="library-button library-button-secondary ema-danger">Vakgroep verwijderen</button></div>
<p class="ema-help">Een vakgroep die in een EMA-regel wordt gebruikt, kan pas worden verwijderd of hernoemd nadat die regel is aangepast.</p>
</form>
@endif
</section>
</div>
<script>
document.getElementById('subject-search').addEventListener('input',function(){
    const q=this.value.trim().toLowerCase();
    document.querySelectorAll('[data-subject-row]').forEach(row=>{row.hidden=!row.textContent.toLowerCase().includes(q);});
});
</script>
@endif
</main>
@endsection
