@extends('layouts.app')
@section('title','EMA · '.$row->title)
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / {{ \App\Services\EmaNumbering::reference($row) }} · {{ $row->school_year }}</p><h1>{{ $row->title }}</h1><p><span class="ema-status {{ $row->status }}">{{ \App\Services\EmaWorkflow::STATUSES[$row->status]??$row->status }}</span> · Versie {{ $row->revision ?: 'concept' }} · {{ $details['applicant_name']??'' }}</p></div><div class="ema-actions">
@if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.create') && (int)$row->applicant_id===app(\App\Services\LibraryAccess::class)->staffId(request()))<a class="library-button library-button-secondary" href="{{ route('ema.create',['duplicate'=>$row->id]) }}">Dupliceren</a>@endif
@if($canEdit)<a class="library-button library-button-primary" href="{{ route('ema.edit',$row->id) }}">Bewerken / indienen</a>@endif
@if(in_array($row->status,['approved','planning','planned','completed'],true))<a class="library-button library-button-primary" target="_blank" rel="noopener" href="{{ route('ema.document',$row->id) }}">Goedgekeurd document / PDF</a>@if(in_array('own',$details['transport']??[],true))<a class="library-button library-button-secondary" target="_blank" rel="noopener" href="{{ route('ema.document',['id'=>$row->id,'vervoer'=>1]) }}">Vervoersformulier</a>@endif @endif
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
@php $lastReject=$events->first(fn($e)=>in_array($e->event,['rejected','reopened'],true) && (int)$e->revision===(int)$row->revision); @endphp
<div class="ema-notice"><strong>Aanpassingen gevraagd</strong><p class="ema-history-note">{{ $lastReject->note??'Bekijk de historiek.' }}</p></div>
@endif
@if(count($schoolConflicts))<div class="ema-notice"><strong>Aandachtspunt schoolkalender</strong>@foreach($schoolConflicts as $period)<div>{{ $period['label'] }} · {{ $period['from'] }} – {{ $period['to'] }}</div>@endforeach</div>@endif
@if($conflicts->isNotEmpty())<div class="ema-notice"><strong>Mogelijke overlap met andere goedgekeurde of geplande EMA’s</strong>@foreach($conflicts as $conflict)<div><a href="{{ route('ema.show',$conflict->id) }}">{{ $conflict->title }}</a> · {{ $conflict->starts_at }}</div>@endforeach</div>@endif
@if($canReview)
<section class="library-form-card ema-card"><h2>Jouw beoordeling · {{ $workflow['steps'][$row->current_step-1]['name']??'' }}</h2><p>Controleer de volledige aanvraag hieronder. Een afkeuring vereist een duidelijke reden.</p>
<form method="post" action="{{ route('ema.decide',$row->id) }}" class="ema-form-grid">
@csrf
<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="step" value="{{ $row->current_step }}">
<div class="ema-field ema-full"><label for="review-note">Opmerking / reden van afkeuring</label><textarea id="review-note" name="note" rows="3" maxlength="3000">{{ old('note') }}</textarea></div>
<div class="ema-actions ema-full"><button class="library-button library-button-primary" name="decision" value="approve">Goedkeuren</button><button class="library-button library-button-secondary" name="decision" value="reject">Terugsturen voor aanpassing</button><button class="library-button library-button-secondary ema-danger" name="decision" value="refuse" onclick="return confirm('Deze aanvraag definitief weigeren?')">Definitief weigeren</button></div>
</form></section>
@endif
@if($row->status==='refused')<div class="ema-notice"><strong>Definitief geweigerd</strong><p>{{ $events->firstWhere('event','refused')->note??'Bekijk de historiek.' }}</p></div>@endif
@if($canPlan || $canComplete || in_array($row->status,['planned','completed'],true) && count($planningProgress))
<section class="library-form-card ema-card"><h2>Inplanning directiesecretariaat</h2>
@php $tasks=\App\Services\EmaWorkflow::planningTasks($row); $taskCount=count($tasks); $finished=count(array_filter(array_intersect_key($planningProgress,$tasks),fn($p)=>in_array($p['state']??'todo',['done','na'],true))); @endphp
<p>{{ $finished }} van {{ $taskCount }} taken afgewerkt of niet van toepassing.</p>
<progress value="{{ $finished }}" max="{{ max(1,$taskCount) }}" style="width:100%"></progress>
@if($canPlan)<form method="post" action="{{ route('ema.plan',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="version" value="{{ hash('sha256',\App\Services\EmaWorkflow::encode([$row->status,$row->planning_note,$planningProgress])) }}">@endif
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Taak</th><th>Status</th><th>Laatst aangepast door</th></tr></thead><tbody>
@php $taskGroups=['calendar'=>'Schoolorganisatie','untis'=>'Schoolorganisatie','substitutions'=>'Schoolorganisatie','supervision'=>'Schoolorganisatie','staff'=>'Schoolorganisatie','transport'=>'Vervoer en reserveringen','reservation'=>'Vervoer en reserveringen','timing'=>'Vervoer en reserveringen','parents'=>'Communicatie en financiën','students'=>'Communicatie en financiën','cost'=>'Communicatie en financiën','billing'=>'Communicatie en financiën','leaders'=>'Veiligheid','insurance'=>'Veiligheid','contacts'=>'Veiligheid']; $lastGroup=null; @endphp
@foreach($tasks as $key=>$label)
@if($lastGroup!==($taskGroups[$key]??'Andere taken')) @php $lastGroup=$taskGroups[$key]??'Andere taken'; @endphp <tr><th colspan="3" scope="rowgroup">{{ $lastGroup }}</th></tr> @endif
@php $item=$planningProgress[$key]??[]; $state=$item['state']??'todo'; @endphp
<tr><td>{{ $label }}</td><td>@if($canPlan)<select name="checklist[{{ $key }}]" aria-label="{{ $label }}">@foreach(['todo'=>'Te doen','done'=>'Afgewerkt','na'=>'Niet van toepassing'] as $value=>$text)<option value="{{ $value }}" @selected(old('checklist.'.$key,$state)===$value)>{{ $text }}</option>@endforeach</select>@else {{ ['todo'=>'Te doen','done'=>'Afgewerkt','na'=>'Niet van toepassing'][$state] }} @endif</td><td>{{ $item['actor_name']??'—' }}<div class="ema-help">{{ $item['at']??'' }}</div></td></tr>
@endforeach
</tbody></table></div>
@if($canPlan)<div class="ema-field"><label for="planning-note">Praktische opmerking</label><textarea id="planning-note" name="note" rows="2" maxlength="3000">{{ old('note',$row->planning_note) }}</textarea></div><div class="ema-actions"><button class="library-button library-button-secondary" name="action" value="save">Inplanning bewaren</button><button class="library-button library-button-primary" name="action" value="finish">Definitief inplannen</button></div></form>@endif
@if($canComplete)<form method="post" action="{{ route('ema.plan',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="version" value="{{ hash('sha256',\App\Services\EmaWorkflow::encode([$row->status,$row->planning_note,$planningProgress])) }}"><button class="library-button library-button-secondary" name="action" value="complete">Activiteit afronden</button></form>@endif
</section>
@endif
@if($canReopen)<section class="library-form-card ema-card"><h2>Wijzigingen na goedkeuring</h2><p>Heropen bij een wijziging van datum, bestemming, deelnemers of kosten. Het oude besluit blijft in de historiek; de organisator moet opnieuw indienen.</p><form method="post" action="{{ route('ema.plan',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="version" value="{{ hash('sha256',\App\Services\EmaWorkflow::encode([$row->status,$row->planning_note,$planningProgress])) }}"><div class="ema-field"><label for="reopen-note">Reden</label><textarea id="reopen-note" name="note" required maxlength="3000"></textarea></div><button class="library-button library-button-secondary ema-danger" name="action" value="reopen">Goedkeuring heropenen</button></form></section>@endif
<section class="library-form-card ema-card"><h2>Aanvraaggegevens</h2>@include('ema.partials.details')</section>
<section class="library-form-card ema-card"><h2>Goedkeuringsstappen</h2>
@if($row->status==='review')
@php $pendingNames=$reviews->get($row->current_step,collect())->where('status','pending')->pluck('name')->all(); @endphp
<div class="ema-notice"><strong>Stap {{ $row->current_step }} van {{ count($workflow['steps']??[]) }} · {{ $workflow['steps'][$row->current_step-1]['name']??'Beoordeling' }}</strong><p>Wacht op: {{ implode(', ',$pendingNames)?:'Geen openstaande beoordelaar' }}</p></div>
@endif
@forelse($workflow['steps']??[] as $index=>$step)
<div class="ema-step {{ $row->status==='review' && (int)$row->current_step===$index+1?'active':'' }}">
<h3>{{ $index+1 }}. {{ $step['name'] }} <span class="ema-help">· {{ $step['mode']==='all'?'Iedere toegewezen beoordelaar':'Eén toegewezen beoordelaar' }}</span></h3>
<ul>@foreach($reviews->get($index+1,collect()) as $review)<li>{{ $review->name }} · {{ ['pending'=>'Nog geen beslissing','approved'=>'Goedgekeurd','rejected'=>'Afgekeurd','not_needed'=>'Niet meer vereist'][$review->status]??$review->status }} @if($review->decided_at) · {{ $review->decided_at }} @endif @if($review->note)<div class="ema-history-note ema-help">{{ $review->note }}</div>@endif</li>@endforeach</ul>
</div>
@empty<p class="ema-help">Er is nog geen goedkeuringsketen vastgelegd. Dat gebeurt bij indiening.</p>
@endforelse
</section>
@if($canReassign)
<section class="library-form-card ema-card"><h2>Vervangende beoordelaar</h2><p class="ema-help">Wijs alleen bij afwezigheid een andere onafhankelijke beoordelaar toe. De oorspronkelijke toewijzing blijft zichtbaar in de historiek.</p>
<form method="post" action="{{ route('ema.review.reassign',$row->id) }}" class="ema-form-grid">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="step" value="{{ $row->current_step }}">
<div class="ema-field"><label for="reviewer">Huidige beoordelaar</label><select id="reviewer" name="reviewer" required><option value="">Kies...</option>@foreach($reviews->get($row->current_step,collect())->where('status','pending') as $review)<option value="{{ $review->id }}">{{ $review->name }}</option>@endforeach</select></div>
<div class="ema-field"><label for="replacement">Vervanger</label><select id="replacement" name="replacement" required><option value="">Kies...</option>@foreach($reviewCandidates as $person)<option value="{{ $person->id }}">{{ \App\Services\EmaWorkflow::name($person) }}</option>@endforeach</select></div>
<div class="ema-field ema-full"><label for="reassign-note">Reden</label><textarea id="reassign-note" name="note" required maxlength="3000"></textarea></div><div class="ema-actions"><button class="library-button library-button-secondary">Vervanger toewijzen</button></div></form></section>
@endif
@if($canFinance)
<section class="library-form-card ema-card"><h2>Financiële opvolging</h2><p class="ema-help">Registratie van de werkelijke kosten; dit wijzigt de goedgekeurde aanvraag niet.</p>
<form method="post" action="{{ route('ema.finance',$row->id) }}" class="ema-form-grid">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><input type="hidden" name="finance_version" value="{{ hash('sha256',\App\Services\EmaWorkflow::encode($finance)) }}">
<div class="ema-field"><label for="actual-cost">Werkelijke totale kost (€)</label><input id="actual-cost" name="actual_cost" type="number" step=".01" min="0" max="1000000" value="{{ old('actual_cost',$finance['actual_cost']??'') }}"></div>
<div class="ema-field"><label for="actual-student">Werkelijke bijdrage per leerling (€)</label><input id="actual-student" name="actual_student" type="number" step=".01" min="0" max="100000" value="{{ old('actual_student',$finance['actual_student']??'') }}"></div>
<div class="ema-field"><label for="invoice-state">Facturatie</label><select id="invoice-state" name="invoice_state">@foreach(['todo'=>'Te verwerken','received'=>'Factuur ontvangen','processed'=>'Verwerkt','na'=>'Niet van toepassing'] as $value=>$label)<option value="{{ $value }}" @selected(old('invoice_state',$finance['invoice_state']??'todo')===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field"><label for="finance-reference">Factuurreferentie</label><input id="finance-reference" name="reference" maxlength="200" value="{{ old('reference',$finance['reference']??'') }}"></div>
<div class="ema-field ema-full"><label for="finance-note">Financiële opmerking</label><textarea id="finance-note" name="note" maxlength="3000">{{ old('note',$finance['note']??'') }}</textarea></div><div class="ema-actions"><button class="library-button library-button-secondary">Financiële opvolging bewaren</button></div></form></section>
@endif
@if($canInternal)
<section class="library-form-card ema-card"><h2>Interne opmerkingen</h2><p class="ema-help">Alleen zichtbaar voor de organisator en het bevoegd planningspersoneel.</p>
@forelse($internalNotes as $entry)<div class="ema-list-row"><div><strong>{{ $entry->actor_name }}</strong><p class="ema-history-note">{{ $entry->note }}</p></div><small>{{ $entry->created_at }}</small></div>@empty<p class="ema-help">Nog geen interne opmerkingen.</p>@endforelse
@if((int)$row->applicant_id===app(\App\Services\LibraryAccess::class)->staffId(request()) || app(\App\Services\LibraryAccess::class)->has(request(),'ema.plan'))
<form method="post" action="{{ route('ema.note',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><div class="ema-field"><label for="internal-note">Opmerking toevoegen</label><textarea id="internal-note" name="note" maxlength="3000" required></textarea></div><button class="library-button library-button-secondary">Opmerking bewaren</button></form>
@endif
</section>
@endif
<section class="library-form-card ema-card"><h2>Bijlagen</h2>
@forelse($attachments as $item)<div class="ema-list-row"><a href="{{ route('ema.attachments.download',[$row->id,$item->id]) }}">{{ $item->name }}</a><small>{{ number_format($item->size/1024,0,',','.') }} KB</small></div>@empty<p class="ema-help">Geen bijlagen.</p>@endforelse
@if($canEdit)<a class="library-button library-button-secondary" href="{{ route('ema.edit',$row->id) }}">Bijlagen beheren</a>@endif
</section>
<section class="library-form-card ema-card"><h2>Historiek</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Datum</th><th>Versie</th><th>Actie</th><th>Uitgevoerd door</th><th>Opmerking</th></tr></thead><tbody>
@foreach($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->revision }}</td><td>{{ ['created'=>'Concept aangemaakt','edited'=>'Gewijzigd','submitted'=>'Ingediend','step_approved'=>'Stap goedgekeurd','rejected'=>'Afgekeurd','approved'=>'Definitief goedgekeurd','planning_saved'=>'Inplanning bewaard','planned'=>'Ingepland','completed'=>'Afgerond','refused'=>'Definitief geweigerd','reopened'=>'Goedkeuring heropend','review_reassigned'=>'Beoordelaar vervangen','finance_saved'=>'Financiële opvolging bijgewerkt','cancelled'=>'Geannuleerd','attachment_added'=>'Bijlage toegevoegd','attachment_removed'=>'Bijlage verwijderd','number_assigned'=>'Officieel EMA-nummer toegekend'][$event->event]??$event->event }}</td><td>{{ $event->actor_name }}</td><td class="ema-history-note">{{ $event->note??'—' }}</td></tr>@endforeach
</tbody></table></div></section>
@if($notifications->isNotEmpty())
<section class="library-form-card ema-card"><h2>Smartschool-verzending</h2><div class="ema-actions">@foreach($notifications as $state=>$number)<span class="ema-status {{ $state }}">{{ ['pending'=>'Klaargezet','sending'=>'Bezig','sent'=>'Verstuurd','uncertain'=>'Onzeker','skipped'=>'Overgeslagen'][$state]??$state }}: {{ $number }}</span>@endforeach<a href="{{ route('ema.notifications') }}">Verzendhistoriek</a></div></section>
@endif
@if($canCancel)<section class="library-form-card ema-card"><h2>Annuleren</h2><form method="post" action="{{ route('ema.cancel',$row->id) }}">@csrf<input type="hidden" name="revision" value="{{ $row->revision }}"><div class="ema-field"><label for="cancel-note">Reden van annulering</label><textarea id="cancel-note" name="note" rows="2" required maxlength="3000"></textarea></div><div class="ema-actions" style="margin-top:10px"><button class="library-button library-button-secondary ema-danger">EMA annuleren</button></div></form></section>@endif
</main>
@endsection
