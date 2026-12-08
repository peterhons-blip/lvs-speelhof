@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Scholen</h1><p>Centraal overzicht van de geregistreerde scholen.</p></div>@if($ready)<a class="library-button library-button-primary" href="{{ route('platform.schools.create') }}">+ Nieuwe school</a>@endif</div>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if(!$ready)<p>De nieuwe schoolconfiguratietabellen zijn nog niet geïnstalleerd in deze testomgeving.</p>@endif
<section class="library-form-card"><p>Open een beschikbaar schoolportaal in een nieuw tabblad. Je meldt je daar aan met het account en de rechten van die school. Platformbeheer verleent geen automatische toegang tot andere schoolportalen.</p>
@if(\App\Services\LocalSchoolDemo::enabled())
<p>Lokale testomgeving: uitsluitend de twee fictieve schoolportalen zijn toegankelijk. Externe koppelingen en geplande taken zijn geblokkeerd.</p>
@else
<p>Andere scholen worden pas vrijgegeven na controle van alle modules, rechten en achtergrondtaken.</p>
@endif
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>School-ID</th><th>School</th><th>Instellingsnummer</th><th>Portaalhost</th><th>Portaalstatus</th><th>Acties</th></tr></thead><tbody>
@forelse($schools as $school)
<tr>
    <td>{{ $school->id }}</td><td>{{ $school->schoolnaam }}</td><td>{{ $school->instellingsnummer }}</td>
    <td>{{ (int)$school->id===1?parse_url(config('app.url'),PHP_URL_HOST):($configured->get($school->id)->portal_host??'—') }}</td>
    <td>{{ $portalLinks->get($school->id)?(\App\Services\LocalSchoolDemo::enabled()?'Lokale testomgeving':'Beschikbaar'):($configured->has($school->id)?'Geconfigureerd · geblokkeerd':'Nog niet beschikbaar') }}</td>
    <td><div style="display:flex;flex-wrap:wrap;gap:6px">
        @if($portalLinks->get($school->id))<a class="library-button library-button-secondary" href="{{ $portalLinks->get($school->id) }}" target="_blank" rel="noopener noreferrer">Portaal openen ↗</a>@endif
        @if($ready && (int)$school->id>1)<a class="library-button library-button-secondary" href="{{ route('platform.schools.edit',$school->id) }}">Instellen</a>@endif
    </div></td>
</tr>
@empty<tr><td colspan="6">Geen scholen geregistreerd.</td></tr>@endforelse
</tbody></table></div></section>
</main>
@endsection
