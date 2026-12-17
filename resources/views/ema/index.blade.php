@extends('layouts.app')
@section('title','EMA · Overzicht')
@section('content')
<main class="library-page ema-page ema-dashboard-page">
@include('ema.partials.messages')
@php $access=app(\App\Services\LibraryAccess::class); @endphp
<div class="library-page-head"><div><p class="portal-eyebrow">{{ app(\App\Services\SchoolPortalSettings::class)->branding()['display_name'] }} / EMA</p><h1>Extra-murosactiviteiten</h1><p>Aanvragen, beoordelen en plannen vanuit één centrale omgeving.</p></div><div class="ema-actions">
@if($access->has(request(),'ema.create'))<a class="library-button library-button-primary" href="{{ route('ema.create') }}">+ Nieuwe EMA</a>@endif
<a class="library-button library-button-secondary" href="{{ route('ema.calendar') }}">Kalender</a>
</div></div>
<div class="ema-kpis">
@foreach(['all'=>['Alle zichtbare aanvragen',$counts->sum()],'mine'=>['Mijn aanvragen',$mine],'review'=>['Te beoordelen',$inbox],'approved'=>['In te plannen',$counts['approved']??0],'planning'=>['Inplanning bezig',$counts['planning']??0],'urgent'=>['Binnen 7 dagen / te laat',$urgent],'planned'=>['Definitief ingepland',$counts['planned']??0],'completed'=>['Afgerond',$counts['completed']??0],'refused'=>['Geweigerd',$counts['refused']??0],'rejected'=>['Aan te passen',$counts['rejected']??0],'draft'=>['Concepten',$counts['draft']??0]] as $key=>$tile)
@if($key!=='review' || $access->has(request(),'ema.approve'))
<a class="ema-kpi {{ $filter===$key?'is-selected':'' }}" href="{{ route('ema.index',['filter'=>$key,'year'=>$year,'category'=>$category]) }}"><strong>{{ $tile[1] }}</strong><span>{{ $tile[0] }}</span></a>
@endif
@endforeach
</div>
<section class="library-form-card ema-card">
<form method="get" action="{{ route('ema.index') }}" class="ema-form-grid">
<div class="ema-field"><label for="q">Zoeken op titel of EMA-nummer</label><input id="q" name="q" value="{{ $search }}" placeholder="Bijv. EMA IN 043"></div>
<div class="ema-field"><label for="year">Schooljaar</label><select name="year" id="year">@foreach($years as $item)<option value="{{ $item }}" @selected($item===$year)>{{ $item }}</option>@endforeach</select></div>
<div class="ema-field"><label for="category">EMA-categorie</label><select name="category" id="category"><option value="">Alle categorieën</option>
@foreach(\App\Services\EmaNumbering::CATEGORIES as $key=>$label)<option value="{{ $key }}" @selected($category===$key)>{{ $label }}</option>@endforeach
<option value="legacy" @selected($category==='legacy')>Nog niet ingedeeld</option></select></div>
<input type="hidden" name="filter" value="{{ $filter }}">
<div class="ema-actions ema-full"><button class="library-button library-button-primary">Zoeken</button><a class="library-button library-button-secondary" href="{{ route('ema.index',['year'=>$year]) }}">Filters wissen</a></div>
</form>
</section>
@if($upcoming->isNotEmpty())
<section class="library-form-card ema-card"><h2>Komende activiteiten (30 dagen)</h2>
@foreach($upcoming as $activity)<div class="ema-list-row"><div><strong>{{ \Illuminate\Support\Carbon::parse($activity->starts_at)->format('d/m H:i') }}</strong> · <a href="{{ route('ema.show',$activity->id) }}">{{ $activity->title }}</a></div><span class="ema-status {{ $activity->status }}">{{ \App\Services\EmaWorkflow::STATUSES[$activity->status] }}</span></div>@endforeach
</section>
@endif
<section class="library-form-card ema-card">
<h2>Aanvragen ({{ $rows->total() }})</h2>
<div class="library-table-wrap"><table class="library-table ema-table">
<thead><tr><th>Activiteit</th><th>Datum</th><th>Klassen</th><th>Aanvrager</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($rows as $row)
@php $d=\App\Services\EmaWorkflow::decode($row->details); @endphp
<tr><td><a href="{{ route('ema.show',$row->id) }}">{{ $row->title }}</a><div class="ema-help">{{ \App\Services\EmaNumbering::reference($row) }} · {{ $d['subject']??'—' }}</div></td><td>{{ $row->starts_at?\Illuminate\Support\Carbon::parse($row->starts_at)->format('d/m/Y H:i'):'—' }}</td><td>{{ implode(', ',$d['class_names']??[])?:'—' }}</td><td>{{ $d['applicant_name']??'—' }}</td><td><span class="ema-status {{ $row->status }}">{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</span></td><td><a class="library-button library-button-secondary" href="{{ route('ema.show',$row->id) }}">Bekijken</a></td></tr>
@empty
<tr><td colspan="6">Geen aanvragen binnen deze selectie.</td></tr>
@endforelse
</tbody></table></div>
<div class="library-pagination">{{ $rows->links() }}</div>
</section>
@if($access->has(request(),'ema.settings.manage') || $access->has(request(),'ema.templates.manage') || $access->has(request(),'ema.notifications.manage'))
<section class="library-form-card ema-card"><h2>Beheer</h2><div class="ema-actions">
@if($access->has(request(),'ema.settings.manage'))<a class="library-button library-button-secondary" href="{{ route('ema.settings') }}">Workflow &amp; ontvangers</a>@endif
@if($access->has(request(),'ema.templates.manage'))<a class="library-button library-button-secondary" href="{{ route('ema.templates') }}">Smartschool-sjablonen</a>@endif
@if($access->has(request(),'ema.notifications.manage'))<a class="library-button library-button-secondary" href="{{ route('ema.notifications') }}">Verzendhistoriek</a>@endif
</div></section>
@endif
</main>
@endsection
