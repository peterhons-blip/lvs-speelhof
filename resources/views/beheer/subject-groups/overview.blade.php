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
<div class="library-table-wrap"><table class="library-table sg-overview-table"><thead><tr><th scope="col" aria-sort="ascending"><button type="button" data-sg-sort="0" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Groep <span aria-hidden="true">↑</span></button></th><th scope="col" aria-sort="none"><button type="button" data-sg-sort="1" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Lokaal <span aria-hidden="true">↕</span></button></th><th scope="col" aria-sort="none"><button type="button" data-sg-sort="2" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">EMA-goedkeuring <span aria-hidden="true">↕</span></button></th><th scope="col" aria-sort="none"><button type="button" data-sg-sort="3" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Leden <span aria-hidden="true">↕</span></button></th><th>Vakgroepverantwoordelijke</th><th>Actie</th></tr></thead><tbody>
@foreach(['vakgroep'=>'Vakgroepen','team'=>'Personeelsteams'] as $kind=>$label)
@php
$section=array_filter($groups,fn($g)=>($g['kind']??'vakgroep')===$kind);
uksort($section,'strnatcasecmp');
@endphp
@if(count($section))
<tr class="sg-table-section" data-sg-section="{{ $kind }}"><th colspan="6">{{ $label }} ({{ count($section) }})</th></tr>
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
<td>@php $leader=$staff->get($group['leader_id']??0); @endphp
{{ $leader?\App\Services\EmaWorkflow::name($leader):(!empty($group['leader_id'])?'Account onbeschikbaar':'Nog niet ingesteld') }} @if($leader && !\App\Services\SchoolSubjectGroups::active($leader)) (inactief) @endif</td>
<td><a class="library-button library-button-secondary sg-small-button" href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">Bewerken <span aria-hidden="true">›</span></a></td>
</tr>
@endforeach
@endif
@endforeach
<tr id="sg-no-results" hidden><td colspan="6">Geen groepen die voldoen aan de zoekopdracht.</td></tr>
</tbody></table></div>
</section>
<script>
(function(){
    const search=document.getElementById('sg-search'),role=document.getElementById('sg-role'),empty=document.getElementById('sg-empty-only');
    const rows=Array.from(document.querySelectorAll('[data-sg-row]'));
    const table=document.querySelector('.sg-overview-table');
    const buttons=Array.from(table.querySelectorAll('[data-sg-sort]'));
    const collator=new Intl.Collator('nl-BE',{numeric:true,sensitivity:'base'});
    let column=0, ascending=true;
    function sortRows(){
        const sections=Array.from(table.querySelectorAll('[data-sg-section]'));
        const groups=sections.length?sections.map(section=>({anchor:section,rows:rows.filter(row=>row.dataset.kind===section.dataset.sgSection)})):[{anchor:null,rows:[...rows]}];
        groups.forEach(group=>{
            const value=(row,index)=>row.cells[index].querySelector('strong,.sg-group-link')?.textContent.trim()??row.cells[index].textContent.trim();
            group.rows.sort((a,b)=>{
                const cmp=column===3?Number(a.dataset.members)-Number(b.dataset.members):collator.compare(value(a,column),value(b,column));
                return (ascending?cmp:-cmp)||collator.compare(value(a,0),value(b,0));
            });
            let cursor=group.anchor;
            group.rows.forEach(row=>{if(cursor)cursor.after(row);else table.tBodies[0].append(row);cursor=row;});
        });
        buttons.forEach(button=>{
            const active=Number(button.dataset.sgSort)===column;
            button.closest('th').setAttribute('aria-sort',active?(ascending?'ascending':'descending'):'none');
            button.querySelector('span').textContent=active?(ascending?'↑':'↓'):'↕';
        });
    }
    buttons.forEach(button=>button.addEventListener('click',()=>{
        const next=Number(button.dataset.sgSort);
        ascending=next===column?!ascending:true;
        column=next;sortRows();
    }));
    sortRows();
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
