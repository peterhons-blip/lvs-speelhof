@extends('layouts.app')
@section('title','Co-accounts · E-mailsjabloon')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / CO-ACCOUNTS</p><h1>E-mailsjabloon herstelinstructies</h1><p>Dit bericht bevat uitsluitend instructies, geen wachtwoorden of herstelcodes.</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.index') }}">Terug naar co-accounts</a></div>
@if(session('success'))
<p class="library-message">{{ session('success') }}</p>
@endif
@if($errors->any())
<p class="library-errors">{{ $errors->first() }}</p>
@endif
<section class="library-form-card"><form method="post" action="{{ route('beheer.coaccounts.template.save') }}">
@csrf
<div class="library-field"><label for="subject">Onderwerp</label><input id="subject" name="subject" required maxlength="150" value="{{ old('subject',$template['subject']) }}"></div>
<div class="library-field"><label for="body">Berichttekst</label><textarea id="body" name="body" rows="12" maxlength="5000" required>{{ old('body',$template['body']) }}</textarea></div>
<button class="library-button library-button-primary" type="submit">Sjabloon opslaan</button>
</form></section></main>
@endsection
