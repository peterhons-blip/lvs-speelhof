@extends('layouts.app')
@section('title','Individuele rechten')
@section('content')
<main class="library-page portal-roles-page">
<div class="library-page-head"><div><h1>Individuele rechten</h1><p>Erven van rol, toestaan of weigeren per medewerker.</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.permissions.index') }}">Rollen en rechten</a></div>
@if(session('success'))<div class="library-message">{{ session('success') }}</div>@endif
@if($errors->any())<div class="library-errors">{{ $errors->first() }}</div>@endif
<section class="library-form-card"><form method="get" class="library-loan-filters"><input name="q" value="{{ $q }}" placeholder="Naam of gebruikersnaam"><button class="library-button library-button-secondary">Zoeken</button></form>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Medewerker</th><th>Schoolrol</th><th></th></tr></thead><tbody>@foreach($users as $user)<tr><td>{{ $user->voornaam }} {{ $user->name }}</td><td>{{ $user->groupname }}</td><td style="text-align:right;white-space:nowrap"><a class="library-button library-button-secondary" href="{{ route('beheer.permissions.individual',['user_id'=>$user->id,'q'=>$q]) }}#individuele-instellingen">Rechten bekijken <span aria-hidden="true">→</span></a></td></tr>@endforeach</tbody></table></div>@include('partials.portal-pagination', ['paginator'=>$users,'label'=>'Medewerkers'])</section>
@if($selected)
<section id="individuele-instellingen" class="library-form-card" style="scroll-margin-top:100px"><h2>{{ $selected->voornaam }} {{ $selected->name }}</h2>
@if($role==='ict_coordinator')<p>ICT heeft vaste volledige toegang.</p>
@elseif(!$role)<p>Geen geldige schoolrol.</p>
@else
<form method="post" action="{{ route('beheer.permissions.individual.save',$selected->id) }}" data-individual-rights>@csrf
<style>
.ind-rights-table td{padding:7px 10px;vertical-align:middle}
.ind-rights-table select{min-height:32px;padding:4px 8px}
.ind-rights-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px 0}
.ind-rights-actions button{min-height:32px;padding:6px 12px}
.ind-rights-sticky{position:sticky;bottom:0;background:#fff;border-top:1px solid #dce5ec;padding:12px;display:flex;justify-content:space-between;align-items:center;gap:12px;z-index:2}
</style>
<div class="ind-rights-actions"><button type="button" class="library-button library-button-secondary" data-expand="open">Alles openklappen</button><button type="button" class="library-button library-button-secondary" data-expand="close">Alles dichtklappen</button></div>
<p class="library-help">Stel rechten per module tegelijk in. Controleer de uitzonderingen vóór je opslaat. De schoolrol blijft ongewijzigd.</p>
@foreach($modules as $module)
<details class="portal-permission-module"><summary class="portal-permission-module-summary">{{ $module['label'] }}</summary>
<div class="ind-rights-actions">
@foreach(['inherit'=>'Alles erven','allow'=>'Alles toestaan','deny'=>'Alles weigeren'] as $value=>$text)
<button type="button" class="library-button library-button-secondary" data-bulk-right="{{ $value }}">{{ $text }}</button>
@endforeach
</div>
<div class="library-table-wrap"><table class="library-table ind-rights-table"><thead><tr><th>Recht</th><th>Via rol</th><th>Individueel</th><th>Effectief</th></tr></thead><tbody>
@foreach($module['permissions'] as $key=>$label)
@php
$base=in_array($key,$inherited,true);
$override=array_key_exists($key,$overrides)?($overrides[$key]?'allow':'deny'):'inherit';
@endphp
@php($fixed=$key==='lvs.visibility.manage' || ($role==='leerkracht' && $key==='lvs.meldingen.confidential.create'))
<tr data-right-row data-base="{{ $base?'1':'0' }}" data-key="{{ $key }}"><td>{{ $label }} @if($fixed)<small>(vast systeemrecht)</small>@endif</td><td>{{ $base?'Ja':'Nee' }}</td><td><select @disabled($fixed) name="rights[{{ $key }}]">@foreach(['inherit'=>'Erven','allow'=>'Toestaan','deny'=>'Weigeren'] as $value=>$text)<option value="{{ $value }}" @selected($override===$value)>{{ $text }}</option>@endforeach</select></td><td data-effective>{{ $key==='lvs.visibility.manage'?'Nee':(($override==='allow'||($override==='inherit'&&$base))?'Ja':'Nee') }}</td></tr>
@endforeach
</tbody></table></div></details>
@endforeach
<p class="library-help">Effectief toont de gekozen rechten na opslaan. Aanmeldblokkering en vaste systeemregels blijven gelden. Alleen ICT kan uitzonderingen opslaan.</p>
<div class="ind-rights-sticky"><span data-change-count aria-live="polite">Geen wijzigingen</span><button class="library-button library-button-primary">Rechten opslaan</button></div></form>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('[data-individual-rights]');if(!form)return;
 const rows=[...form.querySelectorAll('[data-right-row]')];
 const controls=rows.map(r=>r.querySelector('select')).filter(s=>!s.disabled);
 const initial=new Map(controls.map(s=>[s,s.value]));
 const refresh=()=>{
  const values=new Map();
  for(const row of rows){
   const select=row.querySelector('select');
   let yes=select.value==='allow'||(select.value==='inherit'&&row.dataset.base==='1');
   if(row.dataset.key==='lvs.visibility.manage')yes=false;
   values.set(row.dataset.key,yes);
   row.querySelector('[data-effective]').textContent=yes?'Ja':'Nee';
  }
  const confidential=rows.find(r=>r.dataset.key==='lvs.meldingen.confidential.create');
  if(confidential?.querySelector('select').disabled)confidential.querySelector('[data-effective]').textContent=values.get('lvs.meldingen.create')?'Ja':'Nee';
  const n=controls.filter(s=>s.value!==initial.get(s)).length;
  form.querySelector('[data-change-count]').textContent=n?n+' gewijzigde rechten (nog niet opgeslagen)':'Geen wijzigingen';
 };
 form.addEventListener('change',refresh);
 form.addEventListener('click',e=>{
  const bulk=e.target.closest('[data-bulk-right]');
  if(bulk){
   const module=bulk.closest('details');
   if(bulk.dataset.bulkRight!=='inherit'&&!confirm('Alle wijzigbare rechten in deze module '+(bulk.dataset.bulkRight==='allow'?'toestaan':'weigeren')+'?'))return;
   module.querySelectorAll('select:not(:disabled)').forEach(s=>s.value=bulk.dataset.bulkRight);refresh();
  }
  const expand=e.target.closest('[data-expand]');
  if(expand)form.querySelectorAll('details').forEach(d=>d.open=expand.dataset.expand==='open');
 });refresh();
});
</script>
@endif
</section>
@endif
</main>
@endsection
