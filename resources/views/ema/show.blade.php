@extends('layouts.app')
@section('title','EMA · '.$row->title)
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / {{ \App\Services\EmaNumbering::reference($row) }} · {{ $row->school_year }}</p><h1>{{ $row->title }}</h1><p><span class="ema-status {{ $row->status }}">{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</span> · Versie {{ $row->revision ?: 'concept' }} · {{ $details['applicant_name']??'' }}</p></div><div class="ema-actions">
@if($canEdit)<a class="library-button library-button-primary" href="{{ route('ema.edit',$row->id) }}">Bewerken / indienen</a>@endif
@if(in_array($row->status,['approved','planned'],true))<a class="library-button library-button-primary" target="_blank" rel="noopener" href="{{ route('ema.document',$row->id) }}">Goedgekeurd document / PDF</a>@if(in_array('own',$details['transport']??[],true))<a class="library-button library-button-secondary" target="_blank" rel="noopener" href="{{ route('ema.document',['id'=>$row->id,'vervoer'=>1]) }}">Vervoersformulier</a>@endif @endif
<a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar overzicht</a></div></div>
@if($canAssignNumber)
<section class="library-form-card ema-card"><h2>Officiële EMA-nummering</h2><p>Deze oudere aanvraag heeft nog geen officiële categorie of volgnummer. Kies een categorie om een nummer toe te kennen volgens de ingestelde reeks.</p>
<form method="post" action="{{ route('ema.number.assign',$row->id) }}" class="ema-form-grid">
@csrf
<div class="ema-field"><label for="assign-category">EMA-categorie</label><select name="ema_category" id="assign-category" required><option value="">Kies...</option>
@foreach(\App\Services\EmaNumbering::CATEGORIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
<div class="ema-actions" style="align-self:end"><button class="library-button library-button-primary">Nummer toekennen</button></div>
</form>
</section>
@endif
@if($row->status==='rejected')
@php $lastReject=$events->first(fn($e)=>$e->event==='rejected' && (int)$e->revision===(int)$row->revision); @endphp
<div class="ema-notice"><strong>Aanpassingen gevraagd</strong><p class="ema-history-note">{{ $lastReject->note??'Bekijk de historiek.' }}</p></div>
@endif
@if($conflicts->isNotEmpty())<div class="ema-notice"><strong>Mogelijke overlap met andere goedgekeurde of geplande EMA’s</strong>@foreach($conflicts as $conflict)<div><a href="{{ route('ema.show',$conflict->id) }}">{{ $conflict->title }}</a> · {{ $conflict->starts_at }}</div>@endforeach</div>@endif
@if($canReview)
<section class="library-form-card ema-card"><h2>Jouw beoordeling · {{ $workflow['steps'][$row->current_step-1]['name']??'' }}</h2><p>Controleer de volledige aanvraag hieronder. Een afkeuring vereist een duidelijke reden.</p>
<form method="post" action="{{ route('ema.decide',$row->id) }}" class="ema-form-grid">
@csrf
<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="step" value="{{ $row->current_step }}">
<div class="ema-field ema-full"><label for="review-note">Opmerking / reden van afkeuring</label><textarea id="review-note" name="note" rows="3" maxlength="3000">{{ old('note') }}</textarea></div>
<div class="ema-actions ema-full"><button class="library-button library-button-primary" name="decision" value="approve">Goedkeuren</button><button class="library-button library-button-secondary ema-danger" name="decision" value="reject">Afkeuren / aanpassing vragen</button></div>
</form></section>
@endif
@if($canPlan)
<section class="library-form-card ema-card"><h2>Inplanning directiesecretariaat</h2><p>Registreer hier dat de activiteit in de schoolplanning is verwerkt.</p>
<form method="post" action="{{ route('ema.plan',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><div class="ema-field"><label for="planning-note">Praktische opmerking</label><textarea id="planning-note" name="note" rows="2" maxlength="3000"></textarea></div><div class="ema-actions" style="margin-top:10px"><button class="library-button library-button-primary">Markeren als gepland</button></div></form></section>
@endif
<section class="library-form-card ema-card"><h2>Aanvraaggegevens</h2>@include('ema.partials.details')</section>
<section class="library-form-card ema-card"><h2>Goedkeuringsstappen</h2>
@forelse($workflow['steps']??[] as $index=>$step)
<div class="ema-step {{ $row->status==='review' && (int)$row->current_step===$index+1?'active':'' }}">
<h3>{{ $index+1 }}. {{ $step['name'] }} <span class="ema-help">· {{ $step['mode']==='all'?'Iedere toegewezen beoordelaar':'Eén toegewezen beoordelaar' }}</span></h3>
<ul>@foreach($reviews->get($index+1,collect()) as $review)<li>{{ $review->name }} · {{ ['pending'=>'Nog geen beslissing','approved'=>'Goedgekeurd','rejected'=>'Afgekeurd','not_needed'=>'Niet meer vereist'][$review->status]??$review->status }} @if($review->decided_at) · {{ $review->decided_at }} @endif @if($review->note)<div class="ema-history-note ema-help">{{ $review->note }}</div>@endif</li>@endforeach</ul>
</div>
@empty<p class="ema-help">Er is nog geen goedkeuringsketen vastgelegd. Dat gebeurt bij indiening.</p>
@endforelse
</section>
<section class="library-form-card ema-card"><h2>Bijlagen</h2>
@forelse($attachments as $item)<div class="ema-list-row"><a href="{{ route('ema.attachments.download',[$row->id,$item->id]) }}">{{ $item->name }}</a><small>{{ number_format($item->size/1024,0,',','.') }} KB</small></div>@empty<p class="ema-help">Geen bijlagen.</p>@endforelse
@if($canEdit)<a class="library-button library-button-secondary" href="{{ route('ema.edit',$row->id) }}">Bijlagen beheren</a>@endif
</section>
<section class="library-form-card ema-card"><h2>Historiek</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Datum</th><th>Versie</th><th>Actie</th><th>Uitgevoerd door</th><th>Opmerking</th></tr></thead><tbody>
@foreach($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->revision }}</td><td>{{ ['created'=>'Concept aangemaakt','edited'=>'Gewijzigd','submitted'=>'Ingediend','step_approved'=>'Stap goedgekeurd','rejected'=>'Afgekeurd','approved'=>'Definitief goedgekeurd','planned'=>'Ingepland','cancelled'=>'Geannuleerd','attachment_added'=>'Bijlage toegevoegd','attachment_removed'=>'Bijlage verwijderd','number_assigned'=>'Officieel EMA-nummer toegekend'][$event->event]??$event->event }}</td><td>{{ $event->actor_name }}</td><td class="ema-history-note">{{ $event->note??'—' }}</td></tr>@endforeach
</tbody></table></div></section>
@if($notifications->isNotEmpty())
<section class="library-form-card ema-card"><h2>Smartschool-verzending</h2><div class="ema-actions">@foreach($notifications as $state=>$number)<span class="ema-status {{ $state }}">{{ ['pending'=>'Klaargezet','sending'=>'Bezig','sent'=>'Verstuurd','uncertain'=>'Onzeker','skipped'=>'Overgeslagen'][$state]??$state }}: {{ $number }}</span>@endforeach<a href="{{ route('ema.notifications') }}">Verzendhistoriek</a></div></section>
@endif
@if($canCancel)<section class="library-form-card ema-card"><h2>Annuleren</h2><form method="post" action="{{ route('ema.cancel',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><div class="ema-field"><label for="cancel-note">Reden van annulering</label><textarea id="cancel-note" name="note" rows="2" required maxlength="3000"></textarea></div><div class="ema-actions" style="margin-top:10px"><button class="library-button library-button-secondary ema-danger">EMA annuleren</button></div></form></section>@endif
</main>
@endsection
