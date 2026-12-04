@extends('layouts.app')
@section('title','Co-accounts · E-mailsjablonen')
@section('content')
<style>
.ca-template-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}.ca-template-grid .library-form-card{min-width:0;margin:0;padding:20px;box-sizing:border-box}.ca-template-grid h2{font-size:1.05rem;margin:0 0 8px}.ca-template-grid .library-field{margin:16px 0;min-width:0}.ca-template-grid label{display:block;margin-bottom:7px}.ca-template-grid input,.ca-template-grid textarea{display:block;width:100%!important;max-width:100%;min-width:0;box-sizing:border-box}.ca-template-grid textarea{line-height:1.55;resize:vertical;min-height:300px;white-space:pre-wrap;overflow-wrap:break-word}.ca-template-grid .library-button{margin-top:6px}.ca-template-grid .library-help{margin:0 0 12px}@media(max-width:1100px){.ca-template-grid{grid-template-columns:1fr}}
</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / CO-ACCOUNTS</p><h1>E-mailsjablonen</h1><p>Twee afzonderlijke berichten. Alleen het resetsjabloon bevat tijdelijke aanmeldgegevens.</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.index') }}">Terug naar co-accounts</a></div>
@if(session('success'))
<p class="library-message">{{ session('success') }}</p>
@endif
@if($errors->any())
<p class="library-errors">{{ $errors->first() }}</p>
@endif
<div class="ca-template-grid">
@foreach(['recovery'=>['Herstelinstructies','Wanneer een ouder hulp nodig heeft bij het aanmelden. Er wordt geen wachtwoord gewijzigd.'],'reset'=>['Bevestiging wachtwoordreset','Wordt automatisch verstuurd na een geslaagde reset.']] as $kind=>$info)
<section class="library-form-card">
<h2>{{ $info[0] }}</h2>
<p class="library-help">{{ $info[1] }}</p>
<form method="post" action="{{ route('beheer.coaccounts.template.save') }}">
@csrf
<input type="hidden" name="kind" value="{{ $kind }}">
<div class="library-field"><label for="{{ $kind }}-subject">Onderwerp</label><input id="{{ $kind }}-subject" name="subject" required maxlength="150" value="{{ old('kind')===$kind?old('subject',$templates[$kind]['subject']):$templates[$kind]['subject'] }}"></div>
<div class="library-field"><label for="{{ $kind }}-body">Berichttekst</label><textarea id="{{ $kind }}-body" name="body" rows="14" maxlength="5000" required>{{ old('kind')===$kind?old('body',$templates[$kind]['body']):$templates[$kind]['body'] }}</textarea></div>
@if($kind==='reset')
<p class="library-help">Verplicht: <code>{gebruikersnaam}</code>, <code>{coaccount}</code>, <code>{wachtwoord}</code>. Optioneel: <code>{voornaam}</code>, <code>{leerling}</code>. Gebruik geen wachtwoord in het onderwerp.</p>
@endif
<button class="library-button library-button-primary" type="submit">Sjabloon opslaan</button>
</form>
</section>
@endforeach
</div>
</main>
@endsection
