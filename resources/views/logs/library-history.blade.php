@extends('layouts.app')
@section('title',$title)
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs','url'=>route('logs.index')],['label'=>$title]]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>{{ $title }}</h1><p>Registraties, wijzigingen, verwijderingen, QR-acties en uitleenhistoriek. QR bevestigd betekent handmatig bevestigd, niet automatisch bewijs van afdrukken.</p></div></div>
    @unless($catalogLogReady)
        <p class="library-errors" role="alert">De nieuwe logtabel ontbreekt nog. Voer de bibliotheekhistoriekmigratie uit. Eerdere registraties worden hieronder wel getoond op basis van de bestaande gegevens.</p>
    @endunless
    <section class="library-form-card">
        <form method="get" class="library-form-grid">
            <div class="library-field"><label for="actor">Gebruiker</label><input id="actor" name="actor" list="history-actors" autocomplete="off" placeholder="Typ een gebruikersnaam" value="{{ $filters['actor'] ?? '' }}">
                <datalist id="history-actors">@foreach($actors as $actor)<option value="{{ $actor }}"></option>@endforeach</datalist></div>
            <div class="library-field"><label for="book">Titel of barcode</label><input id="book" name="book" list="history-books" autocomplete="off" placeholder="Typ een titel of barcode" value="{{ $filters['book'] ?? '' }}">
                <datalist id="history-books">@foreach($titles as $bookTitle)<option value="{{ $bookTitle }}"></option>@endforeach @foreach($barcodes as $barcode)<option value="{{ $barcode }}"></option>@endforeach</datalist></div>
            <div class="library-field"><label for="action">Actie</label><select id="action" name="action"><option value="">Alle acties</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(($filters['action'] ?? '')===$action)>{{ $action }}</option>@endforeach</select></div>
            <div class="library-field"><label for="from">Vanaf</label><input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" onclick="try{this.showPicker()}catch(e){}"></div>
            <div class="library-field"><label for="to">Tot en met</label><input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" onclick="try{this.showPicker()}catch(e){}"></div>
            <div class="library-form-actions"><button class="library-button library-button-primary">Filteren</button><a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>'bibliotheek']) }}">Wissen</a></div>
        </form>
    </section>
    <section class="library-form-card">
        <p class="library-help">Eerdere registraties worden afgeleid uit de bewaarde registratiedatum en gebruiker. Onbekende gebruikers blijven onbekend.</p>
        <div class="library-table-wrap"><table class="library-table">
            <thead><tr><th>Tijdstip</th><th>Gebruiker</th><th>Actie</th><th>Boek / exemplaar</th><th>Wijziging</th></tr></thead>
            <tbody>@forelse($pagination ?? [] as $item)
            <tr><td>{{ $item->created_at }}</td><td>{{ $item->actor ?: 'Onbekend' }}</td><td>{{ $item->action }}</td><td><strong>{{ $item->title ?: 'Onbekend' }}</strong><div class="library-help">{{ $item->barcode }}</div></td><td>{{ $item->detail ?: '—' }}</td></tr>
            @empty<tr><td colspan="5">Geen gebeurtenissen gevonden voor deze filters.</td></tr>@endforelse</tbody>
        </table></div>
        @if($pagination)@include('partials.portal-pagination',['paginator'=>$pagination])@endif
    </section>
</main>
@endsection
