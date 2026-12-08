@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=1">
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
    @if(!$ready)<div class="platform-notice is-error">De schoolconfiguratietabellen zijn nog niet geïnstalleerd.</div>@endif
    <div class="platform-overview">
        <div class="platform-metric"><span>Geregistreerde scholen</span><strong>{{ $schools->count() }}</strong></div>
        <div class="platform-metric"><span>Beschikbare portalen</span><strong>{{ $available }}</strong></div>
        <div class="platform-metric"><span>Nog niet beschikbaar</span><strong>{{ $schools->count()-$available }}</strong></div>
    </div>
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
                    <div><strong>{{ $school->schoolnaam }}</strong><span class="platform-muted">School-ID {{ $school->id }} · {{ $school->instellingsnummer }}</span></div>
                </div>
                <div class="platform-school-host">
                    <span class="platform-status {{ $link?'':'is-pending' }}">{{ $link?($demo?'Lokale testomgeving':'Beschikbaar'):($configured->has($school->id)?'Voorbereiding · geblokkeerd':'Nog niet beschikbaar') }}</span>
                    @if($schoolHost)<code>{{ $schoolHost }}</code>@else<span class="platform-muted">Geen portaalhost ingesteld</span>@endif
                </div>
                <div class="platform-row-actions">
                    @if($link)<a class="library-button library-button-secondary" href="{{ $link }}" @unless($central) target="_blank" rel="noopener noreferrer" @endunless>Portaal openen</a>@endif
                    @if($ready && (int)$school->id>1)<a class="library-button library-button-primary" href="{{ route('platform.schools.edit',$school->id) }}">Instellingen</a>@elseif((int)$school->id===1)<span class="platform-muted">Bestaande configuratie</span>@endif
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
