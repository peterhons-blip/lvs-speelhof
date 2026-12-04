@extends('layouts.app')
@section('title','Co-account toevoegen')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / CO-ACCOUNTS</p><h1>Co-account {{ $account }} toevoegen</h1><p>{{ $student->voornaam }} {{ $student->naam }} · {{ $student->klasnaam }}</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Terug naar co-accounts</a></div>
@if($contactWarning)
<div class="library-errors">Aandacht: controleer de contactafspraken in Smartschool.</div>
@endif
<section class="library-form-card">
<h2>Nieuwe accountgegevens</h2>
@php
$testEnabled=\App\Http\Controllers\CoAccountController::testSlotAllowed($student,$account) && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator';
@endphp
<p>{{ $testEnabled?'Testregistratie: de velden worden afzonderlijk opgeslagen en gecontroleerd. Bij een fout kunnen deelwijzigingen achterblijven.':'Registratie is uitsluitend beschikbaar voor de ingestelde testaccountplaats.' }}</p>
<form method="post" action="{{ route('beheer.coaccounts.store',[$student->id,$account]) }}">
@csrf
<fieldset @disabled(!$testEnabled) style="border:0;padding:0;margin:0">
<div class="library-form-grid">
<div class="library-field"><label for="firstname">Voornaam</label><input id="firstname" name="firstname" required maxlength="100"></div>
<div class="library-field"><label for="lastname">Achternaam</label><input id="lastname" name="lastname" required maxlength="100"></div>
<p>Relatie voorlopig instellen in Smartschool (schrijfwaarde nog niet bevestigd).</p>
<div class="library-field"><label for="email">E-mailadres</label><input id="email" name="email" type="email" maxlength="254"></div>
</div>
<p><label><input type="checkbox" name="confirm" value="1" required> Ik bevestig de vrije testaccountplaats en de contactafspraken.</label></p>
<button type="submit" class="library-button library-button-primary">Test-co-account aanmaken</button>
</fieldset></form>
</section>
</main>
@endsection
