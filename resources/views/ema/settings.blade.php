@extends('layouts.app')
@section('title','EMA · '.$tabs[$tab])
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head">
    <div><p class="portal-eyebrow">EMA / INSTELLINGEN</p><h1>Workflow &amp; ontvangers</h1><p>Beheer de EMA-instellingen per onderdeel. Iedere pagina wordt afzonderlijk opgeslagen.</p></div>
    <a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar EMA</a>
</div>
<nav class="ema-settings-tabs" aria-label="EMA-instellingen">
@foreach($tabs as $key=>$label)
<a href="{{ route('ema.settings',['tab'=>$key]) }}" class="ema-settings-tab {{ $tab===$key?'is-current':'' }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($tab==='numbering')
@include('ema.settings.numbering')
@elseif($tab==='groups')
@include('ema.settings.groups')
@else
@if(in_array($tab,['steps','approvals','recipients','smartschool'],true))
<div class="ema-notice"><strong>Goed om te weten</strong><p style="margin:5px 0 0">Wijzigingen gelden voor nieuwe indieningen. Lopende aanvragen behouden hun vastgelegde goedkeuringsketen. Ontvangers hebben toegang tot EMA nodig; beoordelaars ook het recht om te beoordelen.</p></div>
@endif
<form method="post" action="{{ route('ema.settings.save',['tab'=>$tab]) }}" id="ema-settings-form">
@csrf
<input type="hidden" name="section" value="{{ $tab }}">
<input type="hidden" name="version" value="{{ old('section')===$tab?old('version',$version):$version }}">
@switch($tab)
@case('steps')
@include('ema.settings.steps')
@break
@case('approvals')
@include('ema.settings.approvals')
@break
@case('recipients')
@include('ema.settings.recipients')
@break
@case('planning')
<section class="library-form-card ema-card"><h2>Planning per EMA-categorie</h2><p>Vink aan welke taken op de checklist komen. De instellingen worden vastgelegd bij indiening.</p>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Taak</th>@foreach(\App\Services\EmaNumbering::CATEGORIES as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\EmaWorkflow::PLANNING_TASKS as $key=>$label)<tr><td>{{ $label }}</td>@foreach(\App\Services\EmaNumbering::CATEGORIES as $category=>$name)<td><input type="checkbox" name="planning_tasks[{{ $category }}][]" value="{{ $key }}" aria-label="{{ $label }} – {{ $name }}" @checked(in_array($key,$settings['planning_tasks'][$category]??[]))></td>@endforeach</tr>@endforeach
</tbody></table></div></section>
<section class="library-form-card ema-card"><h2>Aanvraagtermijnen en herinneringen</h2><div class="ema-form-grid">
@foreach(\App\Services\EmaNumbering::CATEGORIES as $category=>$name)<div class="ema-field"><label>Minimale aanvraagtermijn {{ $name }} (kalenderdagen)</label><input type="number" name="minimum_days[{{ $category }}]" min="0" max="365" required value="{{ $settings['minimum_days'][$category]??0 }}"></div>@endforeach
<div class="ema-field"><label for="reminder_days">Herinnering na werkdagen</label><input id="reminder_days" type="number" min="0" max="60" name="reminder_days" required value="{{ $settings['reminder_days'] }}"></div>
<div class="ema-field"><label for="escalation_days">Escalatie naar directie na werkdagen</label><input id="escalation_days" type="number" min="0" max="60" name="escalation_days" required value="{{ $settings['escalation_days'] }}"></div>
<p class="ema-help ema-full">0 schakelt de betreffende termijn uit. Werkdagen zijn maandag tot vrijdag; schoolvakanties worden niet automatisch uitgesloten. Escalatie gaat naar de directeur met volledige EMA-inzage. Smartschool-verzending moet ingeschakeld zijn.</p></div></section>
<section class="library-form-card ema-card"><h2>Schoolkalender: periodes met aandachtspunten</h2><p class="ema-help">Voeg examens, GWP, pedagogische studiedagen of andere periodes toe. Overlappingen worden als waarschuwing getoond, niet geblokkeerd.</p><div class="ema-field"><label for="school-periods-text">Eén periode per regel: JJJJ-MM-DD|JJJJ-MM-DD|Reden</label><textarea id="school-periods-text" name="school_periods_text" rows="6" maxlength="8000" placeholder="2027-06-07|2027-06-25|Examenperiode">{{ old('school_periods_text',implode("\n",array_map(fn($p)=>$p['from'].'|'.$p['to'].'|'.$p['label'],$settings['school_periods']??[]))) }}</textarea></div></section>
@break
@case('smartschool')
@include('ema.settings.smartschool')
@break
@endswitch
<div class="ema-form-footer"><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug</a><button type="submit" class="library-button library-button-primary">{{ $tabs[$tab] }} opslaan</button></div>
</form>
@endif
</main>
<script src="{{ asset('js/ema-settings.js') }}?v=2" defer></script>
@endsection
