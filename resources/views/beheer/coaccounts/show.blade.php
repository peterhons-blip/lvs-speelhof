@extends('layouts.app')
@section('title','Co-accountdetails')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / CO-ACCOUNTS</p><h1>{{ $student->voornaam }} {{ $student->naam }}</h1><p>{{ $student->klasnaam }} · {{ $student->gebruikersnaam }}</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.index') }}">Terug naar zoeken</a></div>
@if($error)
<div class="library-errors" role="alert">{{ $error }}</div>
@else
@if($adult)
<div class="library-errors">Leerling is meerderjarig of leeftijd is onbekend. Controleer de privacyregels voordat je een actie uitvoert.</div>
@endif
@if($contactWarning)
<div class="library-errors">Er zijn aanvullende contact- of dossieropmerkingen in Smartschool. Controleer de geldende contactafspraken voordat je ouders contacteert.</div>
@endif
<section class="library-form-card"><h2>Actuele gegevens uit Smartschool</h2><p>{{ count(array_filter($accounts,fn($a)=>$a['status']==='actief')) }} actieve co-accounts van maximaal 6. Gegevens worden niet lokaal opgeslagen.</p><p class="library-help">Wachtwoordreset, e-mailwijziging en herstelmail zijn nog niet beschikbaar: de API-parameters en veilige herstelprocedure moeten eerst worden bevestigd.</p></section>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px">
@foreach($accounts as $account)
<section class="library-form-card" style="margin:0">
<h2>Co-account {{ $account['number'] }} @if($account['relation']) — {{ $account['relation'] }} @endif</h2>
<p><strong>{{ $account['name'] ?: 'Geen naam ingevuld' }}</strong> · {{ $account['status'] ?: 'Onbekende status' }}</p>
@if($account['status']==='actief' || $account['name'] || $account['email'])
<dl class="lvs-details-grid">
<div><dt>E-mailadres</dt><dd>{{ $account['email'] ?: 'Niet ingevuld' }}</dd></div>
<div><dt>E-mailverificatie</dt><dd>{{ $account['verified']?'Geverifieerd':'Niet geverifieerd' }}</dd></div>
<div><dt>Telefoon</dt><dd>{{ $account['phone'] ?: '—' }}</dd></div>
<div><dt>Gsm</dt><dd>{{ $account['mobile'] ?: '—' }}</dd></div>
<div><dt>Laatste aanmelding</dt><dd>{{ $account['last_login'] ?: 'Niet beschikbaar' }}</dd></div>
<div><dt>Authenticator-app</dt><dd>{{ $account['authenticator']?'Ja':'Nee / niet gemeld' }}</dd></div>
<div><dt>YubiKey</dt><dd>{{ $account['yubikey']?'Ja':'Nee / niet gemeld' }}</dd></div>
<div><dt>Wettelijk verantwoordelijke</dt><dd>{{ $account['legal']?'Ja':'Nee / niet gemeld' }}</dd></div>
</dl>
@endif
</section>
@endforeach
</div>
@endif
</main>
@endsection
