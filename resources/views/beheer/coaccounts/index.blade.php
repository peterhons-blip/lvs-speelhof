@extends('layouts.app')
@section('title','Co-accountbeheer')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / SMARTSCHOOL</p><h1>Co-accountbeheer</h1><p>Zoek een actieve leerling en raadpleeg de gekoppelde ouderaccounts rechtstreeks in Smartschool.</p></div>
@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.templates.manage'))
<a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.template') }}">E-mailsjablonen beheren</a>
@endif
</div>
<section class="library-form-card">
<form method="get" action="{{ route('beheer.coaccounts.index') }}" class="library-form-grid">
<div class="library-field"><label for="zoek">Leerling zoeken</label><input id="zoek" name="zoek" value="{{ $search }}" placeholder="Naam of gebruikersnaam"></div>
<div class="library-field"><label for="klas">Klas</label><select id="klas" name="klas"><option value="">Alle klassen</option>
@foreach($classes as $class)
<option value="{{ $class->id }}" @selected($classId===$class->id)>{{ $class->klasnaam }}</option>
@endforeach
</select></div>
<div class="library-form-actions"><button class="library-button library-button-primary">Zoeken</button><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.index') }}">Wissen</a></div>
</form>
</section>
<section class="library-form-card"><h2>Leerlingen ({{ $students->total() }})</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Klas</th><th>Gebruikersnaam</th><th>Actie</th></tr></thead><tbody>
@forelse($students as $student)
<tr><td>{{ $student->naam }} {{ $student->voornaam }}</td><td>{{ $student->klasnaam ?: '—' }}</td><td>{{ $student->gebruikersnaam }}</td><td><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Co-accounts bekijken</a></td></tr>
@empty
<tr><td colspan="4">Geen leerlingen gevonden.</td></tr>
@endforelse
</tbody></table></div><div class="library-pagination">{{ $students->links() }}</div></section>
</main>
@endsection
