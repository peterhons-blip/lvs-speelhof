<section class="library-form-card ema-card"><h2>Vakgroepen voor EMA</h2>
<p>Vakgroepen bestaan uit personeelsleden. Eén personeelslid kan tot meerdere groepen behoren. EMA gebruikt de groepskeuze van de aanvrager, niet de vaknaam. Personeelsteams worden in dit overzicht niet getoond.</p>
@if(\Illuminate\Support\Facades\Route::has('beheer.subject-groups.index') && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage'))
<div class="ema-actions" style="margin:12px 0 16px"><a class="library-button library-button-primary" href="{{ route('beheer.subject-groups.index') }}">Vakgroepenbeheer openen</a></div>
@else
<p class="ema-help">Vraag een medewerker met het recht op vakgroepenbeheer om de samenstelling en verantwoordelijken aan te passen.</p>
@endif
@php
$emaGroups=array_filter($settings['groups'],fn($group)=>($group['kind']??'vakgroep')==='vakgroep');
uksort($emaGroups,'strnatcasecmp');
@endphp
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Groep</th><th>Lokaal</th><th>Functie EMA-goedkeuring</th><th>EMA-goedkeuringsverantwoordelijke</th><th>Vakgroepverantwoordelijke</th><th>Leden</th></tr></thead><tbody>
@forelse($emaGroups as $name=>$group)
@php $person=$groupStaff->get($group['responsible_id']??0); $leader=$groupStaff->get($group['leader_id']??0); @endphp
<tr><td><strong>{{ $name }}</strong><div class="ema-help">{{ \App\Services\SchoolSubjectGroups::KINDS[$group['kind']??'vakgroep']??'Vakgroep' }}</div></td><td>{{ $group['room']??'—' }}</td><td>{{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']??'']??'—' }}</td><td>{{ $person?\App\Services\EmaWorkflow::name($person):'Nog niet ingesteld' }} @if($person && !\App\Services\SchoolSubjectGroups::active($person)) (inactief) @endif</td><td>{{ $leader?\App\Services\EmaWorkflow::name($leader):(!empty($group['leader_id'])?'Account onbeschikbaar':'Nog niet ingesteld') }} @if($leader && !\App\Services\SchoolSubjectGroups::active($leader)) (inactief) @endif</td><td>{{ count($group['members']??[]) }}</td></tr>
@empty<tr><td colspan="6">Er zijn nog geen vakgroepen ingesteld.</td></tr>
@endforelse
</tbody></table></div>
<p class="ema-help">Stel bij Verantwoordelijken desgewenst als type ontvanger “Verantwoordelijke gekozen vakgroep” in. De persoon heeft daarnaast EMA-beoordelingsrechten nodig. Lopende aanvragen behouden hun vastgelegde keten.</p>
</section>
