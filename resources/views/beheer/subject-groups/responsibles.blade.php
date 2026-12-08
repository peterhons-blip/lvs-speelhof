<section class="library-form-card ema-card">
<h2>EMA-goedkeuringsverantwoordelijken per functie</h2>
@if(\App\Services\StaffFunctions::installed() && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.staff.manage'))<div class="sg-section-actions"><a class="library-button library-button-secondary" href="{{ route('beheer.staff-functions.index') }}">Personeelsfuncties instellen</a></div>@endif
<p class="ema-help">Bij voorkeur stel je de functies centraal in bij Personeelsbeheer. Zonder individuele keuze gebruikt elke vakgroep automatisch de unieke medewerker met de ingestelde functie. Hieronder kun je indien nodig specifieke personen vastleggen.</p>
<details class="sg-disclosure" @if(old('role_staff')) open @endif>
<summary>Ontbrekende individuele verantwoordelijken toewijzen</summary>
<form method="post" action="{{ route('beheer.subject-groups.responsibles') }}" style="margin-top:14px!important">
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<div class="ema-responsible-grid">
@foreach(\App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES as $role=>$label)
@php
$roleGroups=array_filter($groups,fn($group)=>($group['kind']??'vakgroep')==='vakgroep' && ($group['responsible_role']??'')===$role);
$missing=count(array_filter($roleGroups,fn($group)=>empty($group['responsible_id']) && !\App\Services\StaffFunctions::unique($functionMap,$role)));
@endphp
<div class="ema-field"><label for="role-staff-{{ $role }}">{{ $label }}</label><select id="role-staff-{{ $role }}" name="role_staff[{{ $role }}]" @disabled(!$missing)>
<option value="">Niet wijzigen</option>
@foreach($activeStaff as $person)
<option value="{{ $person->id }}" @selected((int)old('role_staff.'.$role,0)===(int)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}{{ !$person->allowed_login?' (portaal nog niet actief)':'' }}</option>
@endforeach
</select><p class="ema-help">{{ $missing }} van {{ count($roleGroups) }} vakgroepen nog toe te wijzen</p></div>
@endforeach
</div>
<div class="ema-actions" style="margin-top:14px"><button class="library-button library-button-primary">Ontbrekende verantwoordelijken invullen</button></div>
</form>
</details>
</section>
<section class="library-form-card ema-card">
<h2>EMA-goedkeuringsverantwoordelijken per vakgroep</h2>
<div class="library-table-wrap"><table class="library-table sg-overview-table"><thead><tr><th scope="col" aria-sort="ascending"><button type="button" data-sg-sort="0" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Vakgroep <span aria-hidden="true">↑</span></button></th><th scope="col" aria-sort="none"><button type="button" data-sg-sort="1" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Functie <span aria-hidden="true">↕</span></button></th><th scope="col" aria-sort="none"><button type="button" data-sg-sort="2" style="display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;color:inherit;font:inherit;cursor:pointer;padding:0;text-align:left">Verantwoordelijke <span aria-hidden="true">↕</span></button></th><th>Actie</th></tr></thead><tbody>
@foreach($groups as $name=>$group)
@if(($group['kind']??'vakgroep')==='vakgroep')
@php $lead=$staff->get($effectiveGroups[$name]['responsible_id']??0); @endphp
<tr data-sg-row><td><strong>{{ $name }}</strong></td><td>{{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']??'']??'—' }}</td><td><strong style="font-weight:inherit">{{ $lead?\App\Services\EmaWorkflow::name($lead):'Nog niet ingesteld' }}</strong> @if($lead && empty($group['responsible_id']))<small class="ema-help">via functie</small>@endif</td><td><a class="library-button library-button-secondary sg-small-button" href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">Bewerken</a></td></tr>
@endif
@endforeach
</tbody></table></div>
</section>

<script>
(function(){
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
})();
</script>
