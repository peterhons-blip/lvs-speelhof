@extends('layouts.app')
@section('title','Logs')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs']]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>Logs</h1><p>Centraal overzicht van activiteiten en uitvoeringshistoriek.</p></div></div>
    <div class="portal-management-stats">
        @forelse($sections as $key=>$label)
        <section class="library-form-card"><h2>{{ $label }}</h2><a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>$key]) }}">Bekijken</a></section>
        @empty
        <p>Je hebt toegang tot Logs, maar nog geen rechten voor afzonderlijke logonderdelen. Contacteer de ICT-coördinator.</p>
        @endforelse
    </div>
</main>
@endsection
