@extends('layouts.app')
@section('title',$smart?'Smartschool-instellingen':'E-mailinstellingen (SMTP)')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=3">
@endpush
@section('breadcrumbs')
@php($localCampus = ($platformActor ?? null) === null && \App\Services\SchoolContext::id() > 1)
@include('partials.breadcrumbs',['items'=>[($localCampus ? ['label'=>'Beheer','url'=>route('beheer.dashboard')] : ['label'=>'Platformbeheer','url'=>route('platform.schools.index')]),['label'=>$name],['label'=>$smart?'Smartschool':'E-mail']]])
@endsection
@section('content')
<main class="library-page platform-page">
<style>
.connection-form{max-width:950px;margin:0 auto}.connection-form .platform-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0}
.connection-form .platform-field{min-width:0}.connection-form input:not([type=checkbox]),.connection-form select{width:100%;box-sizing:border-box}
.connection-form .wide{grid-column:1/-1}.connection-form .platform-section{margin:18px 0}.connection-form h2{margin:0 0 6px}
.connection-form small{display:block;color:#526579;margin-top:5px}.connection-nav{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:18px}
@media(max-width:700px){.connection-form .platform-grid{grid-template-columns:1fr}}
</style>
<div class="connection-form">
<p class="portal-eyebrow">{{ $name }} · School {{ $school }}</p>
<h1>{{ $smart?'Smartschool-instellingen':'E-mailinstellingen (SMTP)' }}</h1>
<p>{{ $configured?'Deze school gebruikt de versleutelde instellingen in de databank.':($school===1?'De bestaande serverinstellingen blijven actief tot je dit formulier opslaat.':'Deze koppeling is nog niet overgezet. Opslaan geeft deze school geen toegang tot het portaal.') }}</p>
@if(session('success'))<div class="platform-info" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="platform-info" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="post" action="{{ route('platform.connections',[$school,$kind]) }}" autocomplete="off">
@csrf
@if($smart)
<section class="platform-section">
<h2>Aanmelden via Smartschool (OAuth)</h2>
<p>Gebruik de gegevens uit de bevestiging van Smartschool. Als beide campussen dezelfde client mogen gebruiken, vul je die bij elke school apart in.</p>
<div class="platform-grid">
<div class="platform-field wide"><label for="url">Smartschoolplatform</label><input id="url" type="url" name="url" value="{{ $current['url']??'' }}" required @readonly(!empty($current['url']))><small>Controleer het platform van deze campus voor je opslaat.</small></div>
<div class="platform-field"><label for="client_id">Client-ID</label><input id="client_id" name="client_id" value="{{ $current['client_id']??'' }}" required autocomplete="off"></div>
<div class="platform-field"><label for="client_secret">Client secret</label><input id="client_secret" type="password" name="client_secret" autocomplete="new-password" @required(!$present['client_secret'])><small>{{ $present['client_secret']?'Leeg laten om te behouden bij dezelfde Client-ID.':'Vul het geheim van de OAuth-client in.' }}</small></div>
<div class="platform-field wide"><label for="redirect_uri">Redirect URI</label><input id="redirect_uri" name="redirect_uri" value="{{ $callback }}" readonly><small>Geef dit exacte adres door aan Smartschool. De centrale aanmelding gebruikt voor beide campussen dezelfde callback.</small></div>
</div></section>
<section class="platform-section"><h2>Webservices (SOAP)</h2>
<p>Maak de accesscode aan in Smartschool via Beheer → Webservices. Deze code geeft toegang tot de toegestane gegevens en berichtenfuncties.</p>
<div class="platform-grid">
<div class="platform-field"><label for="wsdl">Volledige WSDL-URL</label><input id="wsdl" type="url" name="wsdl" required value="{{ $current['wsdl']??rtrim($current['url']??'','/').'/Webservices/V3?wsdl' }}"></div>
<div class="platform-field"><label for="accesscode">SOAP-accesscode</label><input type="password" id="accesscode" name="accesscode" autocomplete="new-password" @required(!$present['accesscode'])><small>{{ $present['accesscode']?'Leeg laten om de huidige code te behouden.':'Vul de webservicecode van deze campus in.' }}</small></div>
<div class="platform-field"><label for="identifier">Gebruikersidentificatie</label><select name="identifier" id="identifier"><option value="username">Gebruikersnaam (username)</option><option value="number" @selected(($current['identifier']??'')==='number')>Nummer (number)</option></select><small>De bestaande synchronisatie blijft leerlingen op gebruikersnaam koppelen.</small></div>
<div class="platform-field"><label for="sender">Standaardverzender (optioneel)</label><input id="sender" name="sender" value="{{ $current['sender']??'' }}"><small>Specifieke afzenders per module behouden voorrang.</small></div>
</div>
<label><input type="checkbox" name="separate" value="1" id="separate" @checked($present['sync_accesscode'])> Aparte SOAP-gegevens voor synchronisaties gebruiken</label>
<small>Laat dit aangevinkt als synchronisaties een eigen code gebruiken. Uitvinken en bewaren vervangt die door de algemene SOAP-code.</small>
<div id="sync-fields"><div class="platform-grid">
<div class="platform-field"><label for="sync_wsdl">WSDL voor synchronisaties</label><input id="sync_wsdl" name="sync_wsdl" type="url" value="{{ $current['sync_wsdl']??$current['wsdl']??'' }}"></div>
<div class="platform-field"><label for="sync_accesscode">Accesscode voor synchronisaties</label><input id="sync_accesscode" type="password" name="sync_accesscode" autocomplete="new-password"><small>{{ $present['sync_accesscode']?'Leeg laten om te behouden.':'Vul de aparte code in.' }}</small></div>
</div></div>
<script>const separateSoap=document.getElementById('separate');function showSyncFields(){document.getElementById('sync-fields').hidden=!separateSoap.checked}separateSoap.addEventListener('change',showSyncFields);showSyncFields()</script>
</section>
@else
<section class="platform-section"><h2>Uitgaande mailserver</h2>
<p>Deze instellingen gelden voor de e-mails van deze school, waaronder taakrapporten en waarschuwingen.</p>
<div class="platform-grid">
<div class="platform-field"><label for="host">SMTP-server</label><input id="host" name="host" required placeholder="smtp.gmail.com" value="{{ $current['host']??'' }}"></div>
<div class="platform-field"><label for="port">Poort</label><input id="port" type="number" name="port" min="1" max="65535" required value="{{ $current['port']??587 }}"></div>
<div class="platform-field wide"><label for="scheme">Beveiliging</label><select id="scheme" name="scheme"><option value="smtp">STARTTLS (meestal poort 587)</option><option value="smtps" @selected(($current['scheme']??'')==='smtps')>TLS (meestal poort 465)</option></select></div>
<div class="platform-field"><label for="username">Gebruikersnaam</label><input id="username" name="username" required value="{{ $current['username']??'' }}"></div>
<div class="platform-field"><label for="password">SMTP-wachtwoord</label><input type="password" id="password" name="password" autocomplete="new-password" @required(!$present['password'])><small>{{ $present['password']?'Leeg laten om te behouden. Vul opnieuw in als de verbinding of gebruikersnaam wijzigt.':'Gebruik het wachtwoord of app-wachtwoord van dit mailaccount.' }}</small></div>
</div></section>
<section class="platform-section"><h2>Afzender</h2><div class="platform-grid">
<div class="platform-field"><label for="from_address">E-mailadres</label><input type="email" name="from_address" id="from_address" required value="{{ $current['from_address']??'' }}"></div>
<div class="platform-field"><label for="from_name">Weergavenaam</label><input name="from_name" id="from_name" required value="{{ $current['from_name']??$name }}"></div>
</div></section>
@endif
<div class="connection-nav"><button class="library-button library-button-primary" type="submit">Instellingen opslaan</button>
<a class="library-button library-button-secondary" href="{{ $localCampus ? route('beheer.dashboard') : route('platform.schools.index') }}">{{ $localCampus ? 'Terug naar beheer' : 'Terug naar scholen' }}</a></div>
</form>
<section class="platform-section">
<h2>{{ $smart?'Smartschool testen':'SMTP testen' }}</h2>
<p>Tests gebruiken de laatst opgeslagen instellingen van {{ $name }}. Sla wijzigingen eerst op.</p>
@if($configured)
<form class="connection-nav" method="post" action="{{ route('platform.connections.test',[$school,$kind]) }}">
@csrf
@if($smart)
<button class="library-button library-button-secondary" name="check" value="oauth">OAuth-instellingen controleren</button>
<button class="library-button library-button-secondary" name="check" value="soap">SOAP testen</button>
@else
<button class="library-button library-button-secondary" name="check" value="smtp">SMTP-verbinding testen</button>
@endif
</form>
@if($smart)<small>De SOAP-test leest groepen en klassen met de synchronisatiecode. Een testbericht gebruikt de code voor berichten.</small>@endif
@else
<p>Sla deze koppeling op om de tests te activeren.</p>
@endif
@if($school===\App\Services\SchoolContext::id() && app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed() && \App\Services\SchoolContext::canRunSchool($school))
@if($smart && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.smartschool_test.send'))
<div class="connection-nav"><a class="library-button library-button-secondary" href="{{ route('beheer.smartschool-test.create') }}">Smartschool-testbericht</a></div>
<small>Kies op de volgende pagina de ontvanger en bevestig de verzending.</small>
@elseif(!$smart && $configured)
<h3>Testmail versturen</h3>
<form method="post" action="{{ route('platform.connections.test',[$school,$kind]) }}">
@csrf
<div class="platform-field"><label for="recipient">E-mailadres ontvanger</label><input id="recipient" name="recipient" type="email" required maxlength="254"></div>
<p><label><input type="checkbox" name="confirm_send" value="1" required> Ik wil één echte testmail naar dit adres sturen.</label></p>
<button class="library-button library-button-primary" name="check" value="mail">Testmail versturen</button>
</form>
@endif
@else
<p>Testberichten versturen kan alleen vanuit een actieve school waarvoor verzending is vrijgegeven.</p>
@endif
</section>
</div></main>
@endsection
