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
<p>Deze accountplaats is gecontroleerd en vrij. De registratie via de webservice is nog niet vrijgegeven. Maak het account voorlopig aan via Smartschool zelf; er wordt vanuit dit scherm niets opgeslagen of verstuurd.</p>
<fieldset disabled style="border:0;padding:0;margin:0">
<div class="library-form-grid">
<div class="library-field"><label for="firstname">Voornaam</label><input id="firstname" maxlength="100"></div>
<div class="library-field"><label for="lastname">Achternaam</label><input id="lastname" maxlength="100"></div>
<div class="library-field"><label for="relation">Relatie</label><select id="relation"><option>Ouder / voogd</option><option>Vader</option><option>Moeder</option><option>Andere</option></select></div>
<div class="library-field"><label for="email">E-mailadres</label><input id="email" type="email" maxlength="254"></div>
</div>
<button type="button" class="library-button library-button-primary" disabled>Co-account aanmaken (nog niet vrijgegeven)</button>
</fieldset>
</section>
</main>
@endsection
