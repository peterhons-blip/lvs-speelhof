@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Scholen</h1><p>Centraal overzicht van de geregistreerde scholen.</p></div>@if($ready)<a class="library-button library-button-primary" href="{{ route('platform.schools.create') }}">+ Nieuwe school</a>@endif</div>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if(!$ready)<p>De nieuwe schoolconfiguratietabellen zijn nog niet geïnstalleerd in deze testomgeving.</p>@endif
<section class="library-form-card"><p>Multischool is in voorbereiding. Alleen school 1 is beschikbaar. Andere scholen worden pas vrijgegeven na controle van alle modules, rechten en achtergrondtaken.</p>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>School-ID</th><th>School</th><th>Instellingsnummer</th><th>Portaalhost</th><th>Portaalstatus</th><th>Acties</th></tr></thead><tbody>
@forelse($schools as $school)<tr><td>{{ $school->id }}</td><td>{{ $school->schoolnaam }}</td><td>{{ $school->instellingsnummer }}</td><td>{{ $configured->get($school->id)->portal_host??'—' }}</td><td>{{ (int)$school->id===1?'Bestaande omgeving':($configured->has($school->id)?'Geconfigureerd · geblokkeerd':'Nog niet geconfigureerd') }}</td><td>@if($ready && (int)$school->id>1)<a class="library-button library-button-secondary" href="{{ route('platform.schools.edit',$school->id) }}">Instellen</a>@endif</td></tr>@empty<tr><td colspan="6">Geen scholen geregistreerd.</td></tr>@endforelse
</tbody></table></div></section>
</main>
@endsection
