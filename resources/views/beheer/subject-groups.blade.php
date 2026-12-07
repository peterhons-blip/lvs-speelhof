@extends('layouts.app')
@section('title','Vakgroepenbeheer')
@section('content')
<main class="library-page ema-page sg-page">
@include('ema.partials.messages')
<div class="library-page-head">
<div><p class="portal-eyebrow">BEHEER / VAKGROEPEN</p><h1>Vakgroepenbeheer</h1><p>Beheer de leden en verantwoordelijken van alle vakgroepen en personeelsteams.</p></div>
<div class="ema-actions">
@if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.view') && app(\App\Services\LibraryAccess::class)->has(request(),'ema.settings.manage'))
<a href="{{ route('ema.settings',['tab'=>'groups']) }}" class="library-button library-button-secondary">EMA-instellingen</a>
@endif
<a href="{{ route('beheer.dashboard') }}" class="library-button library-button-secondary">Terug naar beheer</a>
</div></div>
@if(!$installed)
<section class="library-form-card ema-card"><h2>Vakgroepenbeheer installeren</h2><p>Vraag ICT om de migratie voor school_staff_groups uit te voeren. Eerdere gegevens blijven bewaard.</p></section>
@else
<nav class="ema-settings-tabs" aria-label="Vakgroepenbeheer">
<a class="ema-settings-tab {{ $tab==='groups'?'is-current':'' }}" href="{{ route('beheer.subject-groups.index') }}" @if($tab==='groups') aria-current="page" @endif>Groepen</a>
<a class="ema-settings-tab {{ $tab==='responsibles'?'is-current':'' }}" href="{{ route('beheer.subject-groups.index',['tab'=>'responsibles']) }}" @if($tab==='responsibles') aria-current="page" @endif>Verantwoordelijken</a>
</nav>
@php
$record=$groups[$selected]??\App\Services\SchoolSubjectGroups::blank();
$chosen=array_map('intval',old('name')!==null?(array)old('members',[]):($record['members']??[]));
$responsible=old('responsible_id',$record['responsible_id']);
$assigned=array_unique(array_merge(...array_map(fn($g)=>$g['members']??[],array_values($groups))));
$activeStaff=$staff->filter(fn($p)=>\App\Services\SchoolSubjectGroups::active($p));
$unassignedStaff=$activeStaff->reject(fn($p)=>in_array((int)$p->id,array_map('intval',$assigned),true))->sortBy(fn($p)=>\App\Services\EmaWorkflow::name($p),SORT_NATURAL|SORT_FLAG_CASE);
$unassigned=$unassignedStaff->count();
$pendingCount=array_sum(array_map(fn($g)=>count($g['pending']??[]),$groups));
@endphp
<div class="ema-kpis">
<div class="ema-kpi"><strong>{{ count(array_filter($groups,fn($g)=>($g['kind']??'vakgroep')==='vakgroep')) }}</strong><span>Vakgroepen</span></div>
<div class="ema-kpi"><strong>{{ count($assigned) }}</strong><span>Gekoppelde personeelsleden</span></div>
<button type="button" class="ema-kpi" id="sg-unassigned-toggle" aria-expanded="false" aria-controls="sg-unassigned-list" style="text-align:left;cursor:pointer;font:inherit;color:inherit"><strong>{{ $unassigned }}</strong><span style="display:block">Actief, niet gekoppeld</span><span style="display:block;margin-top:5px;font-size:12px;font-weight:600;text-decoration:underline;text-underline-offset:2px">Bekijk lijst ↓</span></button>
<div class="ema-kpi"><strong>{{ $pendingCount }}</strong><span>Namen te controleren</span></div>
</div>
<section class="library-form-card ema-card" id="sg-unassigned-list" hidden>
<div class="sg-card-head"><div><h2>Actieve personeelsleden zonder groep ({{ $unassigned }})</h2><p class="ema-help">Deze personeelsleden zijn niet als lid gekoppeld aan een vakgroep of personeelsteam.</p></div><button type="button" class="library-button library-button-secondary" id="sg-unassigned-close">Sluiten</button></div>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Personeelslid</th></tr></thead><tbody>
@forelse($unassignedStaff as $person)
<tr><td>{{ \App\Services\EmaWorkflow::name($person) }}</td></tr>
@empty
<tr><td>Alle actieve personeelsleden zijn gekoppeld.</td></tr>
@endforelse
</tbody></table></div>
</section>
<script>
(function(){
    const toggle=document.getElementById('sg-unassigned-toggle'),panel=document.getElementById('sg-unassigned-list');
    function show(open){panel.hidden=!open;toggle.setAttribute('aria-expanded',String(open));}
    toggle.addEventListener('click',()=>show(panel.hidden));
    document.getElementById('sg-unassigned-close').addEventListener('click',()=>{show(false);toggle.focus();});
})();
</script>
@if($tab==='responsibles')
@include('beheer.subject-groups.responsibles')
@elseif($editing)
@include('beheer.subject-groups.editor')
@else
@include('beheer.subject-groups.overview')
@endif
@endif
</main>
@endsection
