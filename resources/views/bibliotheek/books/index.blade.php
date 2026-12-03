@extends('layouts.app')

@section('title', 'Boekencatalogus')

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['items' => [
        ['label' => 'Dashboard', 'url' => route('home')],
        ['label' => 'Bibliotheek', 'url' => route('bibliotheek.index')],
        ['label' => 'Boekencatalogus'],
    ]])
@endsection

@section('content')
<main class="library-page" aria-labelledby="catalog-title">
    <div class="library-page-head">
        <div>
            <p class="portal-eyebrow">BIBLIOTHEEK</p>
            <h1 id="catalog-title">Boekencatalogus</h1>
            <p>Zoek boeken op titel, auteur, ISBN of exemplaarbarcode.</p>
        </div>
        <div class="library-form-actions" style="margin:0">
            @if(Route::has('bibliotheek.books.export') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.stock.export'))
            <a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.export') }}">Lijsten exporteren (Excel)</a>
            @endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.qr.view'))
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.qr-labels') }}">QR-codes (volledig overzicht)</a>
@endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.qr.view'))
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.qr-labels', ['select' => 'latest5']) }}">QR-codes: laatste 5 exemplaren</a>
@endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.manage'))
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.import.create') }}">ISBN-lijst importeren</a>
@endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.history'))
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.import.history') }}">Importhistoriek</a>
@endif
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.books.create'))
<a class="library-button library-button-primary" href="{{ route('bibliotheek.books.create') }}">+ Boek toevoegen</a>
@endif
        </div>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    <style>
        .bib-live-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;align-items:end}
        .bib-live-filters .library-field{min-width:0;margin:0}
        .bib-live-filters select{width:100%;min-width:0}
        .bib-live-search{grid-column:1/-1}
        .bib-live-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        [data-library-results][aria-busy=true]{opacity:.55}
        [data-library-feedback]{min-height:1.4em;margin:8px 0}
    </style>
    <div data-library-catalog>
        <form class="library-form-card bib-live-filters" action="{{ route('bibliotheek.books.index') }}" method="get" role="search" data-library-filter>
            <div class="library-field bib-live-search">
                <label for="book-search">Zoeken in de catalogus</label>
                <input id="book-search" type="search" name="q" value="{{ $query }}" placeholder="Titel, auteur, ISBN, genre of barcode" autocomplete="off">
            </div>
            @foreach(['category'=>'Genre','location'=>'Rek / locatie','authors'=>'Auteur(s)'] as $key=>$label)
            <div class="library-field">
                <label for="filter-{{ $key }}">{{ $label }}</label>
                <select id="filter-{{ $key }}" name="{{ $key }}">
                    <option value="">Alle</option>
                    @foreach($options[$key] as $choice)
                    <option value="{{ $choice }}" @selected($filters[$key]===$choice)>{{ $choice }}</option>
                    @endforeach
                </select>
            </div>
            @endforeach
            @foreach(['condition'=>[''=>'Alle','nieuw'=>'Nieuw','goed'=>'Goed','gebruikt'=>'Gebruikt','beschadigd'=>'Beschadigd'],'availability'=>[''=>'Alle','available'=>'Beschikbaar','unavailable'=>'Niet beschikbaar'],'sort'=>['title'=>'Titel A–Z','title_desc'=>'Titel Z–A','author'=>'Auteur A–Z','recent'=>'Laatst toegevoegd']] as $key=>$choices)
            <div class="library-field">
                <label for="filter-{{ $key }}">{{ ['condition'=>'Staat','availability'=>'Beschikbaarheid','sort'=>'Sorteren'][$key] }}</label>
                <select id="filter-{{ $key }}" name="{{ $key }}">
                    @foreach($choices as $value=>$label)
                    <option value="{{ $value }}" @selected($filters[$key]===$value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @endforeach
            <div class="library-field"><label for="filter-per-page">Per pagina</label><select id="filter-per-page" name="per_page">@foreach([15,25,50,100] as $size)<option value="{{ $size }}" @selected($perPage===$size)>{{ $size }}</option>@endforeach</select></div>
            <div class="bib-live-actions">
                <button class="library-button library-button-primary" type="submit">Zoeken</button>
                <a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.index') }}" data-library-clear>Filters wissen</a>
            </div>
        </form>
        <p class="library-help" data-library-feedback role="status" aria-live="polite"></p>
        <div data-library-results>@include('bibliotheek.books.partials.results')</div>
    </div>
</main>
@endsection

@push('scripts')
<script src="{{ asset('js/library-catalog-live.js') }}?v=1" defer></script>
@endpush
