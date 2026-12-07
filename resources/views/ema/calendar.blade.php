@extends('layouts.app')
@section('title','EMA · Kalender')
@section('content')
<style>
.ema-calendar-event[data-category="in"]{border-left:4px solid #19766f}.ema-calendar-event[data-category="out"]{border-left:4px solid #4965a3}.ema-calendar-event[data-category="school"]{border-left:4px solid #a47730}
@media print{.portal-sidebar,.portal-topbar,.portal-page-breadcrumb,.ema-calendar-tools,.ema-actions{display:none!important}.portal-content,.ema-page{width:100%!important;margin:0!important;padding:0!important}.ema-calendar{display:none!important}.ema-calendar-print{display:block!important}}
</style>
<main class="library-page ema-page">
@include('ema.partials.messages')
@php $base=collect($filters)->except(['month','week','export'])->all(); $period=$week?$week->format('d/m').' – '.$week->copy()->addDays(6)->format('d/m/Y'):$month->translatedFormat('F Y'); @endphp
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / KALENDER</p><h1>Kalender · {{ $period }}</h1><p>Goedgekeurde, geplande en afgeronde activiteiten waarvoor je inzage hebt.</p></div><div class="ema-actions">
@if($week)<a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['week'=>$week->copy()->subWeek()->toDateString()]) }}">← Vorige week</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['week'=>$week->copy()->addWeek()->toDateString()]) }}">Volgende week →</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['month'=>$week->format('Y-m')]) }}">Maand</a>
@else<a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['month'=>$month->copy()->subMonth()->format('Y-m')]) }}">← Vorige</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['month'=>$month->copy()->addMonth()->format('Y-m')]) }}">Volgende →</a><a class="library-button library-button-secondary" href="{{ route('ema.calendar',$base+['week'=>($month->isCurrentMonth()?now():$month)->toDateString()]) }}">Weekoverzicht</a>@endif
<a class="library-button library-button-secondary" href="{{ route('ema.calendar') }}">Vandaag</a>
<a class="library-button library-button-secondary" href="{{ route('ema.calendar',array_merge($filters,['export'=>'csv'])) }}">Export CSV / Excel</a><button type="button" class="library-button library-button-secondary" onclick="window.print()">Afdrukken</button></div></div>
<section class="library-form-card ema-card ema-calendar-tools"><form method="get" action="{{ route('ema.calendar') }}" class="ema-form-grid">
@if($week)<input type="hidden" name="week" value="{{ $week->toDateString() }}">@else<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
@foreach(['category'=>['Categorie',\App\Services\EmaNumbering::CATEGORIES],'status'=>['Status',array_intersect_key(\App\Services\EmaWorkflow::STATUSES,array_flip(['approved','planning','planned','completed']))],'class_id'=>['Klas',$classOptions],'staff_id'=>['Begeleider',$staffOptions],'group'=>['Vakgroep',$groupOptions]] as $key=>$option)
<div class="ema-field"><label for="calendar-{{ $key }}">{{ $option[0] }}</label><select id="calendar-{{ $key }}" name="{{ $key }}"><option value="">Alles</option>@foreach($option[1] as $value=>$label)<option value="{{ $value }}" @selected((string)($filters[$key]??'')===(string)$value)>{{ $label }}</option>@endforeach</select></div>
@endforeach
<div class="ema-actions ema-full"><button class="library-button library-button-primary">Filter toepassen</button><a class="library-button library-button-secondary" href="{{ route('ema.calendar',$week?['week'=>$week->toDateString()]:['month'=>$month->format('Y-m')]) }}">Wissen</a></div>
</form><p class="ema-help">Legenda: <span style="color:#19766f">● EMA IN</span> · <span style="color:#4965a3">● EMA UIT</span> · <span style="color:#a47730">● EMA OP SCHOOL</span></p></section>
@php $day=$week?$week->copy():$month->copy()->startOfWeek();$last=$week?$week->copy()->endOfWeek():$month->copy()->endOfMonth()->endOfWeek(); @endphp
<div class="ema-calendar">
@foreach(['Ma','Di','Wo','Do','Vr','Za','Zo'] as $label)<div class="ema-weekday">{{ $label }}</div>@endforeach
@while($day->lte($last))
<div class="ema-day {{ !$week && $day->month!==$month->month?'outside':'' }} {{ $day->isToday()?'today':'' }}"><div class="ema-day-title">{{ $day->format('d/m') }}</div>
@if($week || $day->month===$month->month)
@foreach($rows as $row)
@if(substr($row->starts_at,0,10)<=$day->toDateString() && substr($row->ends_at,0,10)>=$day->toDateString())
<a class="ema-calendar-event" data-category="{{ $row->ema_category }}" href="{{ route('ema.show',$row->id) }}">{{ \App\Services\EmaNumbering::reference($row) }}<br>{{ $row->title }}<br>{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</a>
@endif
@endforeach
@endif
</div>
@php $day->addDay(); @endphp
@endwhile
</div>
@if($rows->isEmpty())<p class="ema-help">Geen activiteiten in deze selectie.</p>@endif
<section class="library-form-card ema-card ema-calendar-print" @if(!$week) style="display:none" @endif><h2>Activiteitenoverzicht</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Van – tot</th><th>Activiteit</th><th>Klassen</th><th>Begeleiders</th><th>Status</th></tr></thead><tbody>
@forelse($rows as $row) @php $d=\App\Services\EmaWorkflow::decode($row->details); @endphp<tr><td>{{ $row->starts_at }} – {{ $row->ends_at }}</td><td>{{ \App\Services\EmaNumbering::reference($row) }} · {{ $row->title }}</td><td>{{ implode(', ',$d['class_names']??[]) }}</td><td>{{ implode(', ',$d['team_names']??[]) }}</td><td>{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</td></tr>@empty<tr><td colspan="5">Geen activiteiten.</td></tr>@endforelse
</tbody></table></div></section>
</main>
@endsection
