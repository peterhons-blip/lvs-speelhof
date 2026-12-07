<section class="library-form-card ema-card">
<div class="sg-card-head"><div><h2>Vakgroepen en personeelsteams</h2><p class="ema-help">Kies een groep om de leden en verantwoordelijke te bekijken of te wijzigen.</p></div><a class="library-button library-button-primary" href="{{ route('beheer.subject-groups.index',['new'=>1]) }}">+ Nieuwe groep</a></div>
<div class="sg-toolbar">
<div class="ema-field"><label for="sg-search">Zoeken</label><input id="sg-search" type="search" placeholder="Groep, verantwoordelijke of lokaal..." autocomplete="off"></div>
<div class="ema-field"><label for="sg-role">Verantwoordelijkheid</label><select id="sg-role"><option value="">Alle groepen</option>@foreach(\App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES as $role=>$label)<option value="{{ $role }}">{{ $label }}</option>@endforeach<option value="team">Personeelsteams</option></select></div>
<div class="sg-filter-check"><label><input type="checkbox" id="sg-empty-only"> Alleen zonder leden</label></div>
</div>
@if(!$assigned)
<div class="sg-empty-note"><strong>De groepen zijn aangemaakt, maar er zijn nog geen leden gekoppeld.</strong><p>De leden kunnen rechtstreeks per groep worden gekoppeld. De eenmalige invulling van de bestaande personeelslijst gebeurt door ICT.</p></div>
@endif
<div class="library-table-wrap"><table class="library-table sg-overview-table"><thead><tr><th>Groep</th><th>Lokaal</th><th>Verantwoordelijke</th><th>Leden</th><th>Actie</th></tr></thead><tbody>
@foreach(['vakgroep'=>'Vakgroepen','team'=>'Personeelsteams'] as $kind=>$label)
@php
$section=array_filter($groups,fn($g)=>($g['kind']??'vakgroep')===$kind);
uksort($section,'strnatcasecmp');
@endphp
@if(count($section))
<tr class="sg-table-section" data-sg-section="{{ $kind }}"><th colspan="5">{{ $label }} ({{ count($section) }})</th></tr>
@foreach($section as $name=>$group)
@php
$lead=$staff->get($effectiveGroups[$name]['responsible_id']??0);
$role=$group['responsible_role']??'';
$members=count($group['members']??[]);
$pending=count($group['pending']??[]);
@endphp
<tr data-sg-row data-kind="{{ $kind }}" data-role="{{ $kind==='team'?'team':$role }}" data-members="{{ $members }}">
<td><a class="sg-group-link" href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">{{ $name }}</a>@if($pending)<div class="sg-pending">{{ $pending }} te controleren</div>@endif</td>
<td>{{ $group['room']?:'—' }}</td>
<td><strong>{{ $lead?\App\Services\EmaWorkflow::name($lead):'Nog niet ingesteld' }}</strong><div class="sg-role-label"><span class="sg-role-dot sg-role-{{ $role }}"></span>{{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$role]??'Geen functie' }} @if($lead && empty($group['responsible_id'])) · via functie @endif</div></td>
<td><span class="sg-member-total">{{ $members }}</span></td>
<td><a class="library-button library-button-secondary sg-small-button" href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">Bewerken <span aria-hidden="true">›</span></a></td>
</tr>
@endforeach
@endif
@endforeach
<tr id="sg-no-results" hidden><td colspan="5">Geen groepen die voldoen aan de zoekopdracht.</td></tr>
</tbody></table></div>
</section>
<script>
(function(){
    const search=document.getElementById('sg-search'),role=document.getElementById('sg-role'),empty=document.getElementById('sg-empty-only');
    const rows=Array.from(document.querySelectorAll('[data-sg-row]'));
    function filter(){
        const q=search.value.trim().toLowerCase();
        let count=0;
        rows.forEach(row=>{row.hidden=!(row.textContent.toLowerCase().includes(q)&&(!role.value||row.dataset.role===role.value)&&(!empty.checked||row.dataset.members==='0'));if(!row.hidden)count++;});
        document.querySelectorAll('[data-sg-section]').forEach(section=>{section.hidden=!rows.some(row=>row.dataset.kind===section.dataset.sgSection&&!row.hidden);});
        document.getElementById('sg-no-results').hidden=count>0;
    }
    search.addEventListener('input',filter);role.addEventListener('change',filter);empty.addEventListener('change',filter);filter();
})();
</script>
