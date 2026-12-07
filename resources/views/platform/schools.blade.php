@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Scholen</h1><p>Centraal overzicht van de geregistreerde scholen.</p></div></div>
<section class="library-form-card"><p>Multischool is in voorbereiding. Alleen school 1 is beschikbaar. Andere scholen worden pas vrijgegeven na controle van alle modules, rechten en achtergrondtaken.</p>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>School-ID</th><th>School</th><th>Instellingsnummer</th><th>Portaalstatus</th></tr></thead><tbody>
@forelse($schools as $school)<tr><td>{{ $school->id }}</td><td>{{ $school->schoolnaam }}</td><td>{{ $school->instellingsnummer }}</td><td>{{ (int)$school->id===1?'Bestaande omgeving':'Nog niet vrijgegeven' }}</td></tr>@empty<tr><td colspan="4">Geen scholen geregistreerd.</td></tr>@endforelse
</tbody></table></div></section>
</main>
@endsection
