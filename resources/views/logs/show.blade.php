@extends('layouts.app')
@section('title',$title)
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs','url'=>route('logs.index')],['label'=>$title]]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>{{ $title }}</h1><p>{{ $note }}</p></div><a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>$section]) }}">Vernieuwen</a></div>
    <section class="library-form-card">
        @if($section==='nieuwe-accounts')
        <form method="get" action="{{ route('logs.show',['section'=>$section]) }}" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin-bottom:18px">
            <label style="flex:1;min-width:220px">Leerling of gebruikersnaam
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Zoek leerling..." maxlength="120">
            </label>
            <label>Datum
                <input type="date" name="date" value="{{ request('date') }}">
            </label>
            <button type="submit" class="library-button">Filteren</button>
            <a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>$section]) }}">Alle registraties</a>
        </form>
        @endif
        <div class="library-table-wrap"><table class="library-table">
            <thead><tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
            <tbody>@forelse($rows as $row)<tr>@foreach($row as $cell)<td>{{ $cell === null || $cell === '' ? '—' : $cell }}</td>@endforeach</tr>
            @empty<tr><td colspan="{{ count($headers) }}">Geen geregistreerde gegevens beschikbaar.</td></tr>@endforelse</tbody>
        </table></div>
        @if($pagination && $pagination->hasPages())
            <div class="portal-sent-pagination">
                @if(!$pagination->onFirstPage())<a href="{{ $pagination->previousPageUrl() }}">Vorige</a>@endif
                <span>Pagina {{ $pagination->currentPage() }} van {{ $pagination->lastPage() }}</span>
                @if($pagination->hasMorePages())<a href="{{ $pagination->nextPageUrl() }}">Volgende</a>@endif
            </div>
        @endif
    </section>
</main>
@endsection
