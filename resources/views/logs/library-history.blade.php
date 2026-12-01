@extends('layouts.app')
@section('title',$title)
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs','url'=>route('logs.index')],['label'=>$title]]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>{{ $title }}</h1><p>Registraties, wijzigingen, verwijderingen, QR-acties en uitleenhistoriek. QR bevestigd betekent handmatig bevestigd, niet automatisch bewijs van afdrukken.</p></div></div>
    <section class="library-form-card">
        <form method="get" class="library-form-grid">
            <div class="library-field"><label for="actor">Gebruiker</label><input id="actor" name="actor" value="{{ $filters['actor'] ?? '' }}"></div>
            <div class="library-field"><label for="book">Titel of barcode</label><input id="book" name="book" value="{{ $filters['book'] ?? '' }}"></div>
            <div class="library-field"><label for="action">Actie</label><select id="action" name="action"><option value="">Alle acties</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(($filters['action'] ?? '')===$action)>{{ $action }}</option>@endforeach</select></div>
            <div class="library-field"><label for="from">Vanaf</label><input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="library-field"><label for="to">Tot en met</label><input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="library-form-actions"><button class="library-button library-button-primary">Filteren</button><a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>'bibliotheek']) }}">Wissen</a></div>
        </form>
    </section>
    <section class="library-form-card">
        <div class="library-table-wrap"><table class="library-table">
            <thead><tr><th>Tijdstip</th><th>Gebruiker</th><th>Actie</th><th>Boek / exemplaar</th><th>Wijziging</th></tr></thead>
            <tbody>@forelse($pagination ?? [] as $item)
            <tr><td>{{ $item->created_at }}</td><td>{{ $item->actor ?: 'Onbekend' }}</td><td>{{ $item->action }}</td><td><strong>{{ $item->title ?: 'Onbekend' }}</strong><div class="library-help">{{ $item->barcode }}</div></td><td>{{ $item->detail ?: '—' }}</td></tr>
            @empty<tr><td colspan="5">Geen gebeurtenissen gevonden.</td></tr>@endforelse</tbody>
        </table></div>
        @if($pagination)@include('partials.portal-pagination',['paginator'=>$pagination])@endif
    </section>
</main>
@endsection
