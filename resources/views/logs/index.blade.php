@extends('layouts.app')
@section('title','Logs')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Logs']]])
@endsection
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAAL / LOGS</p><h1>Logs</h1><p>Centraal overzicht van activiteiten en uitvoeringshistoriek.</p></div></div>
    <style>
        .logs-overview-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr)); gap:var(--portal-dashboard-card-gap,14px); }
        .logs-overview-tile { display:flex; flex-direction:column; gap:9px; margin:0; }
        .logs-overview-tile h2 { font-size:16px; margin:0; }
        .logs-overview-number { font-size:30px; line-height:1.15; font-weight:750; font-variant-numeric:tabular-nums; }
        .logs-overview-meta { font-size:13px; color:#526b85; margin:0; }
        .logs-overview-tile .library-button { align-self:flex-start; margin-top:auto; }
    </style>
    <div class="logs-overview-grid">
        @forelse($sections as $key=>$label)
        <section class="library-form-card logs-overview-tile">
            @php($summary=$summaries[$key])
            <h2>{{ $label }}</h2>
            <div class="logs-overview-number">{{ $summary['available'] ? number_format($summary['count'],0,',','.') : '—' }}</div>
            <p class="logs-overview-meta">{{ $summary['available'] ? $summary['scope'] : 'Historiekbron niet beschikbaar' }}</p>
            <p class="logs-overview-meta">Laatste registratie: <strong>{{ $summary['latest'] ? \Illuminate\Support\Carbon::parse($summary['latest'])->format('d/m/Y H:i') : '—' }}</strong></p>
            @if($summary['secondary'] !== null)<p class="logs-overview-meta">{{ $summary['secondary'] }}</p>@endif
            <a class="library-button library-button-secondary" href="{{ route('logs.show',['section'=>$key]) }}">Bekijken</a>
        </section>
        @empty
        <p>Je hebt toegang tot Logs, maar nog geen rechten voor afzonderlijke logonderdelen. Contacteer de ICT-coördinator.</p>
        @endforelse
    </div>
</main>
@endsection
