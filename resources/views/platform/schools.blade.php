@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=3">
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer'],['label'=>'Scholen']]])
@endsection
@section('content')
@php
    $demo = \App\Services\LocalSchoolDemo::enabled();
    $available = $portalLinks->filter()->count();
    $central = \App\Services\CentralSchoolSession::enabled();
@endphp
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading"><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Scholen</h1><p>Beheer schoolportalen, afzonderlijke koppelingen en schoolinstellingen.</p></div>
        @if($ready)<a class="library-button library-button-primary" href="{{ route('platform.schools.create') }}">+ Nieuwe school</a>@endif
    </div>
    @if(session('success'))<div role="status" class="platform-notice">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="platform-notice is-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)<div class="platform-notice is-error">De schoolconfiguratietabellen zijn nog niet geïnstalleerd.</div>@endif
    <div class="platform-overview">
        <div class="platform-metric"><span>Geregistreerde scholen</span><strong>{{ $schools->count() }}</strong></div>
        <div class="platform-metric"><span>Beschikbare portalen</span><strong>{{ $available }}</strong></div>
        <div class="platform-metric"><span>Nog niet beschikbaar</span><strong>{{ $schools->count()-$available }}</strong></div>
    </div>
    @if($central)
    <section class="platform-section platform-default-login">
        <div class="platform-section-head">
            <span class="platform-section-number" aria-hidden="true">⌂</span>
            <div><h2>Standaard aanmeldpagina</h2><p>Bepaal wat bezoekers zien op het algemene startadres. Dit verandert geen schoolrechten of bestaande sessies.</p></div>
        </div>
        @if($loginReady)
            <form method="post" action="{{ route('platform.schools.default') }}" class="platform-default-form">
                @csrf
                <div class="platform-field">
                    <label for="default-school-id">Startadres openen met</label>
                    <select id="default-school-id" name="default_school_id" required>
                        <option value="0" @selected((int)old('default_school_id',$defaultSchool?->id??0)===0)>Algemene schoolkeuzepagina</option>
                        @foreach($loginChoices as $choice)
                            <option value="{{ $choice->id }}" @selected((int)old('default_school_id',$defaultSchool?->id??0)===$choice->id)>{{ $choice->name }}</option>
                        @endforeach
                    </select>
                    <small>Alleen beschikbare schoolportalen kunnen als standaard worden ingesteld.</small>
                </div>
                <button class="library-button library-button-primary" type="submit">Opslaan</button>
            </form>
            <div class="platform-default-preview">
                <span>Huidige startpagina</span>
                <strong>{{ $defaultSchool?->name ?? 'Algemene schoolkeuzepagina' }}</strong>
                <a class="portal-central-link" href="{{ $defaultSchool?route('central.school.login',$defaultSchool->slug):route('central.schools.index') }}">Bekijk aanmeldpagina →</a>
            </div>
        @else
            <p class="platform-muted">Voer eerst de migratie voor de platforminstellingen uit. De bestaande startpagina blijft actief.</p>
        @endif
    </section>
    @endif
    <div class="platform-school-list">
        @forelse($schools as $school)
            @php
                $link = $portalLinks->get($school->id);
                $schoolHost = (int)$school->id===1?parse_url(config('app.url'),PHP_URL_HOST):($configured->get($school->id)->portal_host??null);
                if ($central) $schoolHost = \App\Services\CentralSchoolSession::origin().'/s/'.\App\Services\SchoolPortalSlug::forSchool((int)$school->id,$configured->get($school->id)->portal_slug??null).'/login';
            @endphp
            <article class="platform-school-row">
                <div class="platform-school-name">
                    <span class="platform-school-icon" aria-hidden="true">▦</span>
                    <div><strong>{{ \App\Services\SchoolPortalSettings::displayName($configured->get($school->id)?->school_name??$school->schoolnaam,$configured->get($school->id)?->campus??((int)$school->id===1?config('portal_tenancy.campus'):null)) }}</strong>
                    
                    <span class="platform-muted">School-ID {{ $school->id }} · {{ $school->instellingsnummer }}</span></div>
                </div>
                <div class="platform-school-host">
                    <span class="platform-status {{ $link?'':'is-pending' }}">{{ $link?($demo?'Lokale testomgeving':'Beschikbaar'):($configured->has($school->id)?'Voorbereiding · geblokkeerd':'Nog niet beschikbaar') }}</span>
                    @if($central && $defaultSchool?->id===(int)$school->id)<span class="platform-default-tag">Standaardschool</span>@endif
                    @if($schoolHost)<code>{{ $schoolHost }}</code>@else<span class="platform-muted">Geen portaalhost ingesteld</span>@endif
                </div>
                <div class="platform-row-actions">
                    @if($link)<a class="library-button library-button-secondary" href="{{ $link }}" @unless($central) target="_blank" rel="noopener noreferrer" @endunless>Portaal openen</a>@endif
                    @if($ready && ((int)$school->id>1 || ($central && $link)))<a class="library-button library-button-primary" href="{{ route('platform.schools.edit',$school->id) }}">Instellingen</a>
                @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$school->id,'smartschool']) }}">Smartschool-instellingen</a>
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$school->id,'smtp']) }}">E-mailinstellingen (SMTP)</a>
                @endif
                @endif
                </div>
            </article>
        @empty
            <div class="platform-section"><p>Er zijn nog geen scholen geregistreerd.</p></div>
        @endforelse
    </div>
    <div class="platform-info">
        <p><strong>Toegang per school.</strong> {{ $central?'Alle scholen delen één domein. Iedere school heeft haar eigen aanmeldlink; wisselen gebeurt via de actieve sessie.':'Een portaal opent in een nieuw tabblad.' }} Je meldt je aan met het account en de rechten van die school. Platformbeheer verleent geen automatische toegang tot andere schoolportalen.</p>
        <p>{{ $demo?'Lokale testomgeving: uitsluitend de twee fictieve schoolportalen zijn toegankelijk. Externe koppelingen en geplande taken zijn geblokkeerd.':'Nieuwe scholen worden pas vrijgegeven na controle van modules, rechten en achtergrondtaken.' }}</p>
    </div>
</main>
@endsection
