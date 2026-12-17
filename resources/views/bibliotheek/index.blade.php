@extends('layouts.app')

@section('title', 'Bibliotheekbeheer')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['items' => [
        ['label' => 'Dashboard', 'url' => route('home')],
        ['label' => 'Bibliotheekbeheer'],
    ]])
@endsection

@section('content')
    <main class="portal-library" aria-labelledby="library-title">
        <div class="portal-library-heading">
            <div>
                <p class="portal-eyebrow">{{ app(\App\Services\SchoolPortalSettings::class)->branding()['display_name'] }}</p>
                <h1 id="library-title">Bibliotheekbeheer</h1>
                <p>Beheer boeken, fysieke exemplaren, uitleningen, Smartschool-berichten en QR-etiketten.</p>
            </div>
            <span class="portal-library-status">Catalogus en uitleningen</span>
        </div>

        @php
            $libraryAccess=app(\App\Services\LibraryAccess::class);
            $canCountBooks=$libraryAccess->has(request(),'bibliotheek.books.view');
            $canCountLoans=$libraryAccess->has(request(),'bibliotheek.loans.view');
        @endphp
        <style>
            .bib-overview-counts {display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px;margin:0 0 20px}
            .bib-overview-count {display:flex;flex-direction:column;gap:4px;padding:14px 16px;border:1px solid #dce5ec;border-radius:12px;background:#fff;color:inherit;text-decoration:none}
            .bib-overview-count strong {font-size:28px;line-height:1.2;font-variant-numeric:tabular-nums;color:#12365b}
            .bib-overview-count span {font-size:13px;color:#526b83}
            .bib-overview-count.is-late strong {color:#b42318}
            .bib-overview-count.is-pending strong {color:#91601b}
            .bib-overview-count:hover {border-color:#7c9aaf;background:#f7fafb}
        </style>
        @if($canCountBooks || $canCountLoans)
        <div class="bib-overview-counts" aria-label="Bibliotheek in cijfers">
            @if($canCountBooks)
                @php
                    $bookCount=\App\Models\LibraryBook::count();
                    $copyCount=\App\Models\LibraryCopy::count();
                @endphp
                <a class="bib-overview-count" href="{{ route('bibliotheek.books.index') }}"><span>Boeken (unieke titels)</span><strong>{{ number_format($bookCount,0,',','.') }}</strong></a>
                <a class="bib-overview-count" href="{{ route('bibliotheek.books.index') }}"><span>Fysieke exemplaren</span><strong>{{ number_format($copyCount,0,',','.') }}</strong></a>
            @endif
            @if($canCountLoans)
                @php
                    $loanCounts=\App\Services\SchoolData::table('library_loans')
                        ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN returned_at IS NULL THEN 1 END) AS open_count, COUNT(CASE WHEN returned_at IS NULL AND due_date < ? THEN 1 END) AS overdue_count',[now('Europe/Brussels')->toDateString()])->first();
                @endphp
                <a class="bib-overview-count" href="{{ route('bibliotheek.loans.index',['filter'=>'all']) }}"><span>Uitleningen (totaal)</span><strong>{{ number_format($loanCounts->total,0,',','.') }}</strong></a>
                <a class="bib-overview-count" href="{{ route('bibliotheek.loans.index',['filter'=>'open']) }}"><span>Momenteel uitgeleend</span><strong>{{ number_format($loanCounts->open_count,0,',','.') }}</strong></a>
            @endif
        </div>
        @endif

        @php
            $followup=app(\App\Services\LibraryOverview::class)->followup(request(), isset($loanCounts)?(int)$loanCounts->overdue_count:null);
        @endphp
        @if($followup)
            <h2 style="font-size:1.15rem;margin:22px 0 6px">Opvolging</h2>
            <p style="font-size:.87rem;color:#526b83;margin:0 0 12px">Openstaande acties en aandachtspunten. Klik op een cijfer om de betreffende lijst te openen.</p>
            <div class="bib-overview-counts" aria-label="Opvolging bibliotheek">
                @foreach($followup as $action)
                    <a class="bib-overview-count {{ $action['count']>0?($action['danger']?'is-late':'is-pending'):'' }}" href="{{ $action['url'] }}">
                        <span>{{ $action['label'] }}</span>
                        <strong>{{ number_format($action['count'],0,',','.') }}</strong>
                        <span aria-hidden="true" style="margin-top:auto">Bekijken →</span>
                    </a>
                @endforeach
            </div>
        @endif

        @if($libraryAccess->has(request(),'bibliotheek.books.view') || $libraryAccess->has(request(),'bibliotheek.books.create') || $libraryAccess->has(request(),'bibliotheek.import.manage') || $libraryAccess->has(request(),'bibliotheek.import.history') || $libraryAccess->has(request(),'bibliotheek.qr.view') || $libraryAccess->has(request(),'bibliotheek.stock.export'))
        <h2 style="font-size:1.15rem;margin:22px 0 12px">Catalogus en registratie</h2>
        <div class="portal-library-feature-grid" aria-label="Catalogus en registratie">
            @if(Route::has('bibliotheek.books.index') && $libraryAccess->has(request(),'bibliotheek.books.view'))
            <a href="{{ route('bibliotheek.books.index',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">▤</span><h2>Boekencatalogus</h2><p>Zoek en beheer boeken en exemplaren.</p><span class="portal-library-feature-state">Open de catalogus →</span></a>
            @endif
            @if(Route::has('bibliotheek.books.create') && $libraryAccess->has(request(),'bibliotheek.books.create'))
            <a href="{{ route('bibliotheek.books.create',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">+</span><h2>Boek toevoegen</h2><p>Registreer een nieuw boek of exemplaar.</p><span class="portal-library-feature-state">Boek registreren →</span></a>
            @endif
            @if(Route::has('bibliotheek.books.import.create') && $libraryAccess->has(request(),'bibliotheek.import.manage'))
            <a href="{{ route('bibliotheek.books.import.create',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">⇧</span><h2>ISBN-lijst importeren</h2><p>Registreer meerdere exemplaren tegelijk.</p><span class="portal-library-feature-state">Import starten →</span></a>
            @endif
            @if(Route::has('bibliotheek.books.import.history') && $libraryAccess->has(request(),'bibliotheek.import.history'))
            <a href="{{ route('bibliotheek.books.import.history',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">☷</span><h2>Importhistoriek</h2><p>Bekijk resultaten van ISBN-imports.</p><span class="portal-library-feature-state">Importhistoriek bekijken →</span></a>
            @endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(), 'bibliotheek.qr.view'))
@php
                    $today = now()->toDateString();
                    $todayCopies = \App\Models\LibraryCopy::whereDate('created_at', $today)->count();
                    $todayBooks = \App\Models\LibraryBook::whereDate('created_at', $today)->count();
                    $todayUnprinted = \App\Models\LibraryCopy::whereDate('created_at', $today)->whereNull('qr_printed_at')->count();
                @endphp
                @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.qr.view'))
<a href="{{ route('bibliotheek.books.qr-labels', ['today' => 1, 'qr_status' => 'unprinted', 'sort' => 'registration']) }}" class="portal-library-feature portal-library-feature-active">
                    <span class="portal-library-feature-icon" aria-hidden="true">▥</span>
                    <h2>Vandaag geregistreerd</h2>
                    <p><strong>{{ $todayCopies }}</strong> exemplaren<br>
                       <strong>{{ $todayBooks }}</strong> nieuwe titels<br>
                       <strong>{{ $todayUnprinted }}</strong> etiketten nog niet bevestigd</p>
                    <span class="portal-library-feature-state">Open QR-overzicht van vandaag →</span>
                </a>
@endif
            @endif
            @if(Route::has('bibliotheek.books.qr-labels') && $libraryAccess->has(request(),'bibliotheek.qr.view'))
            <a href="{{ route('bibliotheek.books.qr-labels',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">▦</span><h2>QR-codes en etiketten</h2><p>Selecteer exemplaren en druk QR-etiketten af.</p><span class="portal-library-feature-state">QR-codes maken →</span></a>
            @endif
            @if(Route::has('bibliotheek.books.export') && $libraryAccess->has(request(),'bibliotheek.stock.export'))
            <a href="{{ route('bibliotheek.books.export',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">⇩</span><h2>Boekenlijsten exporteren</h2><p>Maak gefilterde lijsten per titel of exemplaar voor Excel.</p><span class="portal-library-feature-state">Export samenstellen →</span></a>
            @endif
        </div>
        @endif
        @if($libraryAccess->has(request(),'bibliotheek.loans.create') || $libraryAccess->has(request(),'bibliotheek.loans.view') || $libraryAccess->has(request(),'bibliotheek.requests.manage') || $libraryAccess->has(request(),'bibliotheek.escalations.view'))
        <h2 style="font-size:1.15rem;margin:22px 0 12px">Uitleningen en opvolging</h2>
        <div class="portal-library-feature-grid" aria-label="Uitleningen en opvolging">
            @if(Route::has('bibliotheek.loans.create') && $libraryAccess->has(request(),'bibliotheek.loans.create'))
            <a href="{{ route('bibliotheek.loans.create',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">↗</span><h2>Boek uitlenen</h2><p>Scan of zoek een exemplaar en registreer de uitlening.</p><span class="portal-library-feature-state">Start een uitlening →</span></a>
            @endif
            @if(Route::has('bibliotheek.loans.index') && $libraryAccess->has(request(),'bibliotheek.loans.view'))
            <a href="{{ route('bibliotheek.loans.index',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">↩</span><h2>Uitleningen</h2><p>Bekijk de uitleningen en beschikbare acties.</p><span class="portal-library-feature-state">Open uitleningen →</span></a>
            @endif
            @if(Route::has('bibliotheek.requests.index') && $libraryAccess->has(request(),'bibliotheek.requests.manage'))
            <a href="{{ route('bibliotheek.requests.index',['type'=>'reserve']) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">☷</span><h2>Reserveringen</h2><p>Beheer aanvragen, wachtlijsten en af te halen boeken.</p><span class="portal-library-feature-state">Reserveringen bekijken →</span></a>
            @endif
            @if(Route::has('bibliotheek.requests.index') && $libraryAccess->has(request(),'bibliotheek.requests.manage'))
            <a href="{{ route('bibliotheek.requests.index',['type'=>'renew']) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">↻</span><h2>Verlengingsaanvragen</h2><p>Beoordeel aanvragen voor een langere uitleentermijn.</p><span class="portal-library-feature-state">Aanvragen bekijken →</span></a>
            @endif
            @if(Route::has('bibliotheek.loans.index') && $libraryAccess->has(request(),'bibliotheek.loans.view'))
            <a href="{{ route('bibliotheek.loans.index',['filter'=>'overdue']) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">◎</span><h2>Achterstallige uitleningen</h2><p>Bekijk vervallen inleverdatums.</p><span class="portal-library-feature-state">Bekijk te late boeken →</span></a>
            @endif
            @if(Route::has('bibliotheek.loans.index') && $libraryAccess->has(request(),'bibliotheek.loans.view'))
            <a href="{{ route('bibliotheek.loans.index',['filter'=>'departed']) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">↗</span><h2>Uitgeschreven leerlingen</h2><p>Openstaande uitleningen bij niet-actieve leerlingen.</p><span class="portal-library-feature-state">Bekijk opvolging →</span></a>
            @endif
            @if(Route::has('bibliotheek.loans.escalations.index') && $libraryAccess->has(request(),'bibliotheek.escalations.view'))
            <a href="{{ route('bibliotheek.loans.escalations.index',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">!</span><h2>Opvolging niet-ingeleverde boeken</h2><p>Bekijk geëscaleerde uitleningen.</p><span class="portal-library-feature-state">Open opvolging →</span></a>
            @endif
        </div>
        @endif
        @if($libraryAccess->has(request(),'bibliotheek.reports.view') || $libraryAccess->has(request(),'bibliotheek.messages.manage') || $libraryAccess->has(request(),'bibliotheek.settings.manage'))
        <h2 style="font-size:1.15rem;margin:22px 0 12px">Rapportages en instellingen</h2>
        <div class="portal-library-feature-grid" aria-label="Rapportages en instellingen">
            @if(Route::has('bibliotheek.reports.index') && $libraryAccess->has(request(),'bibliotheek.reports.view'))
            <a href="{{ route('bibliotheek.reports.index',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">▥</span><h2>Rapportages</h2><p>Voorraad, uitleningen, populaire boeken en QR-status.</p><span class="portal-library-feature-state">Rapportages bekijken →</span></a>
            @endif
            @if(Route::has('bibliotheek.messages.index') && $libraryAccess->has(request(),'bibliotheek.messages.manage'))
            <a href="{{ route('bibliotheek.messages.index',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">✉</span><h2>Smartschool-berichten</h2><p>Beheer berichten en automatische herinneringen.</p><span class="portal-library-feature-state">Berichten instellen →</span></a>
            @endif
            @if(Route::has('bibliotheek.loans.settings') && $libraryAccess->has(request(),'bibliotheek.settings.manage'))
            <a href="{{ route('bibliotheek.loans.settings',[]) }}" class="portal-library-feature portal-library-feature-active"><span class="portal-library-feature-icon" aria-hidden="true">⚙</span><h2>Uitleeninstellingen</h2><p>Beheer termijnen, aantallen en verlengingen.</p><span class="portal-library-feature-state">Instellingen openen →</span></a>
            @endif
        </div>
        @endif
        @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.messages.manage'))
<p class="portal-library-notice">Smartschool-berichten vertrekken vanuit account bib. Beheer de teksten en schakel verzending in via de tegel Smartschool-berichten.</p>
@endif
    </main>
@endsection
