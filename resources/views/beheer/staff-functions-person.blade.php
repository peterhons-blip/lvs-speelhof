@extends('layouts.app')
@section('title','Functies personeelslid')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / PERSONEEL</p><h1>{{ \App\Services\EmaWorkflow::name($person) }}</h1><p>{{ $person->username }} · Portaalrol: {{ $person->groupname }}</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.users.index') }}">Terug naar personeel</a></div>
<section class="library-form-card ema-card">
<h2>Personeelsfuncties</h2><p class="ema-help">Deze functies dienen voor organisatie en workflows. Ze geven op zichzelf geen extra portaalrechten.</p>
<form method="post" action="{{ route('beheer.staff-functions.person.save',$person->id) }}">
@csrf
@method('PUT')
<input type="hidden" name="version" value="{{ old('version',$version) }}">
<div class="ema-form-grid" style="margin:15px 0">
@foreach($functionLabels as $key=>$label)
<label class="ema-inline-check"><input type="checkbox" name="functions[]" value="{{ $key }}" @checked(in_array($key,old('version')!==null?(array)old('functions',[]):$selected,true))> {{ $label }}</label>
@endforeach
</div>
<div class="ema-actions"><button class="library-button library-button-primary">Functies opslaan</button><a class="library-button library-button-secondary" href="{{ route('beheer.staff-functions.index') }}">Alle functietoewijzingen</a></div>
</form>
</section>
</main>
@endsection
