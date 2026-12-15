@extends('layouts.app')
@section('title','Platformbeheer · Nieuwe school')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=1">
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer','url'=>route('platform.schools.index')],['label'=>'Nieuwe school']]])
@endsection
@section('content')
@php
    $central = \App\Services\CentralSchoolSession::enabled();
@endphp
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading"><p class="portal-eyebrow">PLATFORMBEHEER / SCHOLEN</p><h1>Nieuwe school</h1><p>Registreer een afzonderlijke school in dezelfde databank.</p></div>
        <a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug naar scholen</a>
    </div>
    @if($errors->any())<div class="platform-notice is-error" role="alert"><strong>Controleer de invoer.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="post" action="{{ route('platform.schools.store') }}">
        @csrf
        <section class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">01</span><div><h2>Schoolidentiteit</h2><p>Administratieve gegevens en vestigingsplaats.</p></div></div>
            <div class="platform-grid">
                @foreach(['school_name'=>['Schoolnaam',180],'institution_number'=>['Instellingsnummer',12],'campus'=>['Campus',120],'city'=>['Gemeente',120]] as $key=>$field)
                <div class="platform-field"><label for="{{ $key }}">{{ $field[0] }}</label><input id="{{ $key }}" name="{{ $key }}" maxlength="{{ $field[1] }}" value="{{ old($key) }}" @if($key==='institution_number') inputmode="numeric" pattern="[0-9]{1,12}" @endif @if($key!=='campus') required @endif></div>
                @endforeach
            </div>
        </section>
        <section class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">02</span><div><h2>Portaal en Smartschool</h2><p>{{ $central?'Kies een unieke schoolcode binnen het centrale domein.':'Kies een eigen hostnaam voor het portaal.' }} Geef het bestaande Smartschool-platform op.</p></div></div>
            <div class="platform-grid">
                @if($central)
                    <div class="platform-field"><label for="portal_slug">Unieke schoolcode</label><input id="portal_slug" name="portal_slug" class="platform-mono" maxlength="80" value="{{ old('portal_slug') }}" placeholder="schoolnaam" pattern="[a-z0-9]+(-[a-z0-9]+)*" required><small>De aanmeldlink wordt {{ \App\Services\CentralSchoolSession::origin() }}/s/schoolnaam/login. Geen extra subdomein nodig.</small></div>
                @else
                    <div class="platform-field"><label for="portal_host">Portaalhost</label><input id="portal_host" name="portal_host" class="platform-mono" maxlength="253" value="{{ old('portal_host') }}" placeholder="school.voorbeeld.be" required><small>Zonder https://. DNS, SSL en hostmapping worden afzonderlijk ingesteld.</small></div>
                @endif
                <div class="platform-field"><label for="smartschool_host">Smartschool-host</label><input id="smartschool_host" name="smartschool_host" class="platform-mono" maxlength="253" value="{{ old('smartschool_host') }}" placeholder="school.smartschool.be" required><small>Gebruik de exacte hostnaam zonder https://.</small></div>
            </div>
            <div class="platform-info">
                <p><strong>Hoe werken de Smartschool-koppelingen?</strong></p>
                <p><strong>OAuth</strong> wordt centraal op het portaal ingesteld en wordt alleen gebruikt om gebruikers aan te melden. Je hoeft hier geen Client ID of Client Secret in te vullen. Smartschool moet wel elk Smartschoolplatform afzonderlijk voor de bestaande OAuth-client toelaten.</p>
                <p><strong>SOAP Webservices</strong> worden per campus ingesteld. Na registratie maak je in de Smartschoolomgeving van deze school een eigen Webservices-profiel aan via <strong>Beheer → Webservices</strong>. De bijbehorende accesscode vul je daarna in bij de schoolinstellingen.</p>
                <p><strong>Veilige voorbereiding.</strong> Er worden geen gebruikers, leerlinggegevens, bibliotheekgegevens, rechten of Smartschool-geheimen gekopieerd. Toegang en automatische taken blijven geblokkeerd.</p>
                <p>Na registratie stel je de SOAP-koppeling, personeelsgroepen, officiële leerlingklassen, veiligheidsdrempels en modules afzonderlijk in.</p>
            </div>
            <div class="platform-actions"><a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Annuleren</a><button type="submit" class="library-button library-button-primary">School registreren</button></div>
        </section>
    </form>
</main>
@endsection
