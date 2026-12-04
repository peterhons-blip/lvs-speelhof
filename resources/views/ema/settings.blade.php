@extends('layouts.app')
@section('title','EMA · '.$tabs[$tab])
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head">
    <div><p class="portal-eyebrow">EMA / INSTELLINGEN</p><h1>Workflow &amp; ontvangers</h1><p>Beheer de EMA-instellingen per onderdeel. Iedere pagina wordt afzonderlijk opgeslagen.</p></div>
    <a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar EMA</a>
</div>
<nav class="ema-settings-tabs" aria-label="EMA-instellingen">
@foreach($tabs as $key=>$label)
<a href="{{ route('ema.settings',['tab'=>$key]) }}" class="ema-settings-tab {{ $tab===$key?'is-current':'' }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($tab==='numbering')
@include('ema.settings.numbering')
@elseif($tab==='groups')
@include('ema.settings.groups')
@else
@if(in_array($tab,['steps','approvals','recipients','smartschool'],true))
<div class="ema-notice"><strong>Goed om te weten</strong><p style="margin:5px 0 0">Wijzigingen gelden voor nieuwe indieningen. Lopende aanvragen behouden hun vastgelegde goedkeuringsketen. Ontvangers hebben toegang tot EMA nodig; beoordelaars ook het recht om te beoordelen.</p></div>
@endif
<form method="post" action="{{ route('ema.settings.save',['tab'=>$tab]) }}" id="ema-settings-form">
@csrf
<input type="hidden" name="section" value="{{ $tab }}">
<input type="hidden" name="version" value="{{ old('section')===$tab?old('version',$version):$version }}">
@switch($tab)
@case('steps')
@include('ema.settings.steps')
@break
@case('approvals')
@include('ema.settings.approvals')
@break
@case('recipients')
@include('ema.settings.recipients')
@break
@case('smartschool')
@include('ema.settings.smartschool')
@break
@endswitch
<div class="ema-form-footer"><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug</a><button type="submit" class="library-button library-button-primary">{{ $tabs[$tab] }} opslaan</button></div>
</form>
@endif
</main>
<script src="{{ asset('js/ema-settings.js') }}?v=1" defer></script>
@endsection
