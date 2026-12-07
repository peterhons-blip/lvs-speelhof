@extends('layouts.app')
@section('title','EMA · Kalender')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / KALENDER</p><h1>Kalender · {{ $month->translatedFormat('F Y') }}</h1><p>Goedgekeurde en geplande activiteiten waarvoor je inzage hebt.</p></div><div class="ema-actions"><a class="library-button library-button-secondary" href="{{ route('ema.calendar',['month'=>$month->copy()->subMonth()->format('Y-m')]) }}">← Vorige</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar') }}">Vandaag</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar',['month'=>$month->copy()->addMonth()->format('Y-m')]) }}">Volgende →</a></div></div>
@php $day=$month->copy()->startOfWeek();$last=$month->copy()->endOfMonth()->endOfWeek(); @endphp
<div class="ema-calendar">
@foreach(['Ma','Di','Wo','Do','Vr','Za','Zo'] as $label)<div class="ema-weekday">{{ $label }}</div>@endforeach
@while($day->lte($last))
<div class="ema-day {{ $day->month!==$month->month?'outside':'' }} {{ $day->isToday()?'today':'' }}"><div class="ema-day-title">{{ $day->format('d/m') }}</div>
@if($day->month===$month->month)
@foreach($rows as $row)
@if(substr($row->starts_at,0,10)<=$day->toDateString() && substr($row->ends_at,0,10)>=$day->toDateString())
<a class="ema-calendar-event" href="{{ route('ema.show',$row->id) }}">{{ \App\Services\EmaNumbering::reference($row) }}<br>{{ $row->title }}<br>{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</a>
@endif
@endforeach
@endif
</div>
@php $day->addDay(); @endphp
@endwhile
</div>
@if($rows->isEmpty())<p class="ema-help">Geen activiteiten in deze maand.</p>@endif
</main>
@endsection
