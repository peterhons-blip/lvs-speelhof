@extends('layouts.app')
@section('title',$title)
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs','url'=>route('logs.index')],['label'=>$title]]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>{{ $title }}</h1><p>{{ $note }}</p></div><a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>$section]) }}">Vernieuwen</a></div>
    <section class="library-form-card">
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
