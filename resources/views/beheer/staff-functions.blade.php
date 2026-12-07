@extends('layouts.app')
@section('title','Personeelsfuncties')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / PERSONEEL</p><h1>Personeelsfuncties</h1><p>Wijs organisatorische functies toe aan personeelsleden. Eén medewerker kan meerdere functies hebben; portaalrollen en rechten blijven ongewijzigd.</p></div><div class="ema-actions"><a class="library-button library-button-secondary" href="{{ route('beheer.users.index') }}">Personeelsbeheer</a><a class="library-button library-button-secondary" href="{{ route('beheer.subject-groups.index') }}">Vakgroepenbeheer</a></div></div>
<div class="ema-notice">Voor de automatische vakgroepverantwoordelijke moet de betreffende functie aan precies één medewerker zijn toegewezen. Controleer daarnaast de EMA-rechten. Bij meerdere verantwoordelijken kies je per vakgroep een specifieke persoon.</div>
<div class="ema-template-grid">
@foreach($functionLabels as $key=>$label)
@php $ids=$map[$key]??[]; @endphp
<section class="library-form-card ema-card">
<h2>{{ $label }} <span class="ema-help">· {{ count($ids) }} toegewezen</span></h2>
<form method="post" action="{{ route('beheer.staff-functions.save') }}">
@csrf
<input type="hidden" name="function" value="{{ $key }}"><input type="hidden" name="version" value="{{ old('function')===$key?old('version',$version):$version }}">
<div class="ema-field"><label>Medewerkers met deze functie</label>
<p class="ema-help">{{ collect($ids)->map(fn($id)=>$staff->has($id)?\App\Services\EmaWorkflow::name($staff->get($id)):'Onbeschikbaar account #'.$id)->implode(', ')?:'Nog niet ingesteld' }}</p>
<details @if(old('function')===$key) open @endif style="margin-top:10px">
<summary>Toewijzingen aanpassen</summary>
<input type="search" data-function-search placeholder="Zoek medewerker..." aria-label="Zoek medewerker" style="margin:10px 0">
<div class="ema-checklist" style="max-height:230px">
@foreach($staff as $person)
@php $linked=in_array((int)$person->id,$ids,true); @endphp
@if($linked || \App\Services\SchoolSubjectGroups::active($person))
<label data-function-person><input type="checkbox" name="ids[]" value="{{ $person->id }}" @checked(in_array((int)$person->id,old('function')===$key?array_map('intval',(array)old('ids',[])):$ids,true))><span>{{ \App\Services\EmaWorkflow::name($person) }}</span><small>{{ $person->username }}{{ !\App\Services\SchoolSubjectGroups::active($person)?' · inactief':'' }}</small></label>
@endif
@endforeach
@foreach($ids as $id)
@if(!$staff->has($id))<label data-function-person><input type="checkbox" name="ids[]" value="{{ $id }}" checked>Onbeschikbaar account #{{ $id }}</label>@endif
@endforeach
</div>
<button class="library-button library-button-primary" style="margin-top:10px">Functie opslaan</button>
</details>
</div>
</form>
</section>
@endforeach
</div>
</main>
<script>
document.querySelectorAll('[data-function-search]').forEach(input=>input.addEventListener('input',()=>{
    const q=input.value.trim().toLowerCase();
    input.closest('details').querySelectorAll('[data-function-person]').forEach(row=>{row.hidden=!row.textContent.toLowerCase().includes(q);});
}));
</script>
@endsection
