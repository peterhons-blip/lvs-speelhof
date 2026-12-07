@php
$approvals=old('section')==='approvals'?array_values((array)old('approval_rules',[])):$settings['approval_rules'];
@endphp
<datalist id="ema-rule-subjects">@foreach($allSubjects as $subject)<option value="{{ $subject }}">@endforeach</datalist>
<datalist id="ema-rule-groups">@foreach(array_keys($settings['groups']) as $group)<option value="{{ $group }}">@endforeach</datalist>
<section class="library-form-card ema-card">
<h2>Vakgroepverantwoordelijken</h2>
<div class="ema-recipient-fixed"><strong>Finale goedkeuring · Directeur:</strong>
@forelse($directorReviewStatus as $director)
{{ $director['name'] }} ({{ $director['ready']?'EMA-rechten in orde':'controleer account en EMA-rechten' }})
@empty Nog geen personeelsfunctie Directeur toegewezen.
@endforelse
@if(\App\Services\StaffFunctions::installed() && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.staff.manage'))
 · <a href="{{ route('beheer.staff-functions.index') }}">Functies instellen</a>
@endif
</div>
<p class="ema-help">De standaardketen gebruikt bij stap 1 de verantwoordelijke van de gekozen vakgroep en bij stap 2 de personeelsfunctie Directeur. Deze koppeling geldt automatisch voor iedere vakgroep; specifieke regels hieronder kunnen de standaardketen aanpassen. Controleer de actuele personen en hun rechten.</p>
@php $readyGroups=count(array_filter($groupReviewStatus,fn($g)=>$g['status']==='Klaar voor beoordeling')); @endphp
<div class="ema-actions" style="margin:12px 0">
<strong>{{ $readyGroups }} / {{ count($groupReviewStatus) }} vakgroepen hebben een actieve verantwoordelijke met EMA-rechten</strong>
@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage'))
<a class="library-button library-button-secondary" href="{{ route('beheer.subject-groups.index') }}">Verantwoordelijken instellen</a>
@endif
</div>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Vakgroep</th><th>Functie</th><th>Verantwoordelijke</th><th>Controle</th></tr></thead><tbody>
@forelse($groupReviewStatus as $name=>$record)
<tr><td>@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage'))<a href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">{{ $name }}</a>@else {{ $name }} @endif</td><td>{{ $record['role'] }}</td><td>{{ $record['person'] }}</td><td><span class="ema-status {{ $record['status']==='Klaar voor beoordeling'?'approved':'review' }}">{{ $record['status'] }}</span></td></tr>
@empty<tr><td colspan="4">Er zijn nog geen centrale vakgroepen geïnstalleerd.</td></tr>@endforelse
</tbody></table></div>
<p class="ema-help">Een verantwoordelijke kan zijn eigen EMA niet goedkeuren. Stel waar nodig een andere expliciete beoordelaar in. Aanvragers zonder vakgroep hebben een aparte passende regel nodig.</p>
</section>
<section class="library-form-card ema-card ema-settings-section" id="ema-approvals"><h2>Goedkeuringsregels</h2><p class="ema-help">Koppel iedere stap aan een personeelslid, schoolrol, personeelsfunctie of de ingestelde verantwoordelijke van de gekozen vakgroep. Bij die laatste optie hoeft er geen individuele regel voor iedere vakgroep te bestaan. Je kunt meerdere regels per stap gebruiken. De meest specifieke passende regels krijgen voorrang, per betrokken klas. Een regel zonder filters is een algemene terugvalregel. Bij meerdere gelijkwaardige regels worden de beoordelaars samengevoegd.</p>
<div id="ema-approval-list" data-ema-list>
@foreach($approvals as $index=>$rule) @include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>$index,'rule'=>$rule]) @endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="approval_rules">+ Goedkeuringsregel toevoegen</button>
</section>
<template id="ema-template-approval_rules">
@include('ema.partials.rule-config',['kind'=>'approval_rules','index'=>'__INDEX__','rule'=>['step'=>1,'target'=>'user']])
</template>
