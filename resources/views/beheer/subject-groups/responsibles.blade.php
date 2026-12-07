<section class="library-form-card ema-card">
<h2>Verantwoordelijken per functie</h2>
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
<h2>Verantwoordelijken per vakgroep</h2>
<div class="library-table-wrap"><table class="library-table sg-overview-table"><thead><tr><th>Vakgroep</th><th>Functie</th><th>Verantwoordelijke</th><th>Actie</th></tr></thead><tbody>
@foreach($groups as $name=>$group)
@if(($group['kind']??'vakgroep')==='vakgroep')
@php $lead=$staff->get($effectiveGroups[$name]['responsible_id']??0); @endphp
<tr><td><strong>{{ $name }}</strong></td><td>{{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']??'']??'—' }}</td><td>{{ $lead?\App\Services\EmaWorkflow::name($lead):'Nog niet ingesteld' }} @if($lead && empty($group['responsible_id']))<small class="ema-help">via functie</small>@endif</td><td><a class="library-button library-button-secondary sg-small-button" href="{{ route('beheer.subject-groups.index',['group'=>$name]) }}">Bewerken</a></td></tr>
@endif
@endforeach
</tbody></table></div>
</section>
