@extends('layouts.app')
@section('title','Platformbeheer · '.$brand['display_name'])
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=3">
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer','url'=>route('platform.schools.index')],['label'=>'Scholen','url'=>route('platform.schools.index')],['label'=>'Instellingen']]])
@endsection
@section('content')
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading">
            <p class="portal-eyebrow">PLATFORMBEHEER</p>
            <h1>{{ $brand['display_name'] }}</h1>
            <p>Schoolinstellingen</p>
            <div class="platform-status-line"><span class="platform-status">Beschikbaar</span><span class="platform-muted">School-ID {{ $record->id }} · Instellingsnummer {{ $record->instellingsnummer }}</span></div>
        </div>
        <a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">← Alle scholen</a>
    </div>
    @if(session('success'))<div class="platform-notice" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="platform-notice is-error" role="alert">{{ $errors->first() }}</div>@endif
    <nav class="platform-jump" aria-label="Schoolinstellingen">
        <a href="#identiteit">Schoolidentiteit</a><a href="#logo">Schoollogo</a><a href="#koppelingen">Smartschool</a><a href="#schoolwerking">Schoolwerking</a>
    </nav>
    <section class="platform-section" id="identiteit">
        <div class="platform-section-head"><span class="platform-section-number">01</span><div><h2>Schoolidentiteit</h2><p>Deze gegevens verschijnen op de aanmeldpagina, in de schoolkeuze en in de werkomgeving.</p></div></div>
        <form method="post" action="{{ route('platform.schools.update',1) }}">
            @csrf
            <div class="platform-grid">
                <div class="platform-field"><label for="school_name">Schoolnaam</label><input id="school_name" name="school_name" maxlength="180" required value="{{ old('school_name',$brand['school_name']) }}"></div>
                <div class="platform-field"><label for="portal_name">Naam van het portaal</label><input id="portal_name" name="portal_name" maxlength="120" required value="{{ old('portal_name',$brand['name']) }}"></div>
                <div class="platform-field"><label for="campus">Campus</label><input id="campus" name="campus" maxlength="120" value="{{ old('campus',$brand['campus']) }}"></div>
                <div class="platform-field"><label for="city">Gemeente</label><input id="city" name="city" maxlength="120" required value="{{ old('city',$brand['city']) }}"></div>
            </div>
            <div class="platform-subsection">
                <h3>Registratiegegevens (referentie voor een nieuwe school)</h3>
                <dl class="platform-readonly-grid">
                    <div><dt>Schoolnaam</dt><dd>{{ $brand['school_name'] }}</dd></div>
                    <div><dt>Instellingsnummer</dt><dd>{{ $record->instellingsnummer }}</dd></div>
                    <div><dt>Campus</dt><dd>{{ $brand['campus'] ?: 'Niet ingesteld' }}</dd></div>
                    <div><dt>Gemeente</dt><dd>{{ $brand['city'] }}</dd></div>
                    <div><dt>Unieke schoolcode</dt><dd><code>{{ $released->slug }}</code></dd></div>
                    <div><dt>Smartschool-host</dt><dd><code>{{ $released->host }}</code></dd></div>
                </dl>
                <p class="platform-muted">Dit zijn dezelfde velden als bij Nieuwe school. Gebruik ze als referentie; het instellingsnummer en de schoolcode van een andere campus moeten afzonderlijk gecontroleerd worden. De bestaande administratieve identiteit en unieke schoollink blijven behouden.</p>
                @if($link)<div class="platform-link-box"><code>{{ $link }}</code><a class="library-button library-button-secondary" href="{{ $link }}">Aanmeldpagina bekijken</a></div>@endif
            </div>
            <div class="platform-actions"><span class="platform-muted">Wijzigt alleen de zichtbare schoolgegevens.</span><button class="library-button library-button-primary" type="submit">Schoolinstellingen bewaren</button></div>
        </form>
    </section>
    <section class="platform-section" id="logo">
        <div class="platform-section-head"><span class="platform-section-number">02</span><div><h2>Schoollogo</h2><p>Vervang het logo van deze school. Zonder eigen upload blijft het oorspronkelijke logo in gebruik.</p></div></div>
        <div class="platform-logo-grid">
            <div class="platform-logo-preview">@if($brand['logo_url'])<img src="{{ $brand['logo_url'] }}" alt="Huidig schoollogo">@endif</div>
            <form method="post" enctype="multipart/form-data" action="{{ route('platform.schools.logo.upload',1) }}">
                @csrf
                <div class="platform-field"><label for="logo-file">Nieuw logo</label><input id="logo-file" type="file" name="logo" accept="image/png" required><small>PNG-bestand, maximaal 2 MB en 2000 × 2000 pixels.</small></div>
                <div class="platform-actions"><button type="submit" class="library-button library-button-primary">Logo opslaan</button></div>
            </form>
        </div>
    </section>
    <section class="platform-section" id="koppelingen">
        <div class="platform-section-head"><span class="platform-section-number">03</span><div><h2>Smartschool-koppeling</h2><p>OAuth wordt gebruikt voor aanmelden. De Smartschool-webservices (SOAP) verzorgen de gegevensuitwisseling en bestaande berichtenfuncties.</p></div></div>
        @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[1,'smartschool']) }}">Smartschool-instellingen</a>
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[1,'smtp']) }}">E-mailinstellingen (SMTP)</a>
                @endif
        <dl class="platform-readonly-grid">
            <div><dt>Smartschoolplatform</dt><dd>{{ $released->host }}</dd></div>
            <div><dt>OAuth-aanmelding</dt><dd>{{ $oauthReady?'Geconfigureerd':'Niet bevestigd' }}</dd></div>
            <div><dt>OAuth-scope</dt><dd><code>userinfo</code> · basisidentiteit</dd></div>
            <div><dt>Webservices (SOAP)</dt><dd>{{ $soapReady?'Geconfigureerd':'Niet bevestigd' }}</dd></div>
            <div><dt>WSDL</dt><dd><code>{{ \App\Services\SchoolConnections::smart(1)['wsdl']??'' }}</code></dd></div>
            <div><dt>Centrale callback</dt><dd><code>{{ \App\Services\SchoolConnections::smart(1)['redirect_uri']??'' }}</code></dd></div>
        </dl>
        <div class="platform-info">
            <p><strong>OAuth · alleen aanmelden</strong></p>
            <p>Vul de Client ID en Client Secret per campus in bij Smartschool-instellingen. De gebruiker wordt naar het Smartschoolplatform van de gekozen campus gestuurd. Atheneum Portaal gebruikt de scope <code>userinfo</code> en controleert de teruggestuurde <code>state</code>.</p>
            <p><strong>SOAP · synchronisatie en webservices</strong></p>
            <p>Beheer de WSDL en accesscode per campus bij Smartschool-instellingen.</p>
            <p>De bestaande productiecredentials en synchronisatieconfiguratie van Speelhof blijven ongewijzigd.</p>
        </div>
    </section>
    <section class="platform-section" id="schoolwerking">
        <div class="platform-section-head"><span class="platform-section-number">04</span><div><h2>Schoolwerking</h2><p>Beheer de actieve school via de bestaande beheerpagina's. De ingestelde rechten en taken blijven behouden.</p></div></div>
        <div class="platform-info"><p><strong>Synchronisatiebronnen</strong></p><p>De personeelsgroepen hieronder zijn de bronnen voor de personeelssynchronisatie. Leerlingen en klassen worden via de bestaande Smartschool-leerlingensynchronisatie opgehaald. De tests, veiligheidsdrempels en nachtelijke schrijfmodus beheer je via de gekoppelde beheerpagina's.</p></div>
        <div class="platform-choice-grid platform-management-links">
            <a class="platform-choice" href="{{ route('beheer.smartschool-sync.index') }}"><span><strong>Leerlingensynchronisatie</strong><small>Leerlingen en klassen opvolgen.</small></span><span aria-hidden="true">→</span></a>
            <a class="platform-choice" href="{{ route('beheer.staff-sync.index') }}"><span><strong>Personeelssynchronisatie</strong><small>Personeelsaccounts opvolgen.</small></span><span aria-hidden="true">→</span></a>
            <a class="platform-choice" href="{{ route('beheer.scheduled-tasks.index') }}"><span><strong>Geplande taken</strong><small>{{ collect($tasks)->where('enabled',true)->count() }} ingestelde taken en uitvoeringshistoriek.</small></span><span aria-hidden="true">→</span></a>
            <a class="platform-choice" href="{{ route('beheer.birthdays.index') }}"><span><strong>Verjaardagen en 18-jarigen</strong><small>Automatische meldingen en privacy-instellingen.</small></span><span aria-hidden="true">→</span></a>
        </div>
        <div class="platform-subsection"><h3>Personeelsgroepen Smartschool</h3><dl class="platform-readonly-grid">@foreach($sync['groups'] as $name=>$role)<div><dt>{{ ucfirst($role) }}</dt><dd>{{ $name }}</dd></div>@endforeach</dl></div>
    </section>
</main>
@endsection
