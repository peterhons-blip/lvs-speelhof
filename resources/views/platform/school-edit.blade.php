@extends('layouts.app')
@section('title','Platformbeheer · Schoolinstellingen')
@section('content')
<style>.platform-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:16px}.platform-fields label{display:block;font-weight:600}.platform-fields input:not([type=checkbox]){width:100%;margin-top:5px}.platform-fields small{display:block;margin-top:4px;color:#526477}</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER / SCHOLEN</p><h1>{{ $record->schoolnaam }}</h1><p>School-ID {{ $record->id }} · Voorbereiding, niet vrijgegeven</p></div><a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug</a></div>
@if(session('success'))<p role="status" class="library-message">{{ session('success') }}</p>@endif
@if($errors->any())<div role="alert" class="ema-notice">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="post" action="{{ route('platform.schools.update',$record->id) }}" autocomplete="off">@csrf
<section class="library-form-card"><h2>Schoolidentiteit</h2><div class="platform-fields">
@foreach(['school_name'=>['Schoolnaam',$record->schoolnaam],'campus'=>['Campus',''],'city'=>['Gemeente',''],'portal_name'=>['Portaalnaam','Schoolportaal'],'portal_host'=>['Portaalhost','']] as $key=>$field)
<label>{{ $field[0] }}<input name="{{ $key }}" value="{{ old($key,$settings->$key??$field[1]) }}" maxlength="{{ $key==='portal_host'?253:180 }}" @if($key!=='campus') required @endif></label>
@endforeach
</div><p>DNS en de toegestane hostmapping worden afzonderlijk door ICT ingesteld.</p></section>
<section class="library-form-card"><h2>Smartschool</h2><div class="platform-fields">
<label>Smartschool-host<input name="smartschool_host" required maxlength="253" value="{{ old('smartschool_host',$settings->smartschool_host??'') }}" placeholder="school.smartschool.be"></label>
<label>OAuth client-ID<input name="oauth_client_id" maxlength="200" value="{{ old('oauth_client_id',$settings->oauth_client_id??'') }}"></label>
<label>OAuth client secret<input type="password" name="oauth_client_secret" maxlength="2000" autocomplete="new-password"><small>{{ !empty($settings->has_oauth_secret)?'Ingesteld; leeg laten om te behouden.':'Niet ingesteld.' }}</small></label>
<label>SOAP accesscode<input type="password" name="soap_accesscode" maxlength="2000" autocomplete="new-password"><small>{{ !empty($settings->has_soap_secret)?'Ingesteld; leeg laten om te behouden.':'Niet ingesteld.' }}</small></label>
<label>WSDL-pad<input name="soap_path" value="{{ old('soap_path',$settings->soap_path??'/Webservices/V3?wsdl') }}" maxlength="200"></label>
<label>Standaardverzender<input name="smartschool_sender" maxlength="120" value="{{ old('smartschool_sender',$settings->smartschool_sender??'') }}"></label>
</div><p>Bij wijziging van de Smartschool-host worden oude geheimen verwijderd tenzij je nieuwe invoert. De callback-URL is https://&lt;portaalhost&gt;/auth/smartschool/callback.</p><p>Automatische externe berichten blijven uit voor deze school.</p></section>
@if($syncReady)
<section class="library-form-card"><h2>Synchronisaties</h2><p>Gebruik de exacte Smartschool-groepsnamen en klascodes van deze school. Een onvolledige respons mag nooit leiden tot massale uitschakeling.</p><div class="platform-fields">
<label>Groep leerkrachten<input name="teacher_group" maxlength="200" value="{{ old('teacher_group',$sync->teacher_group??'') }}"></label>
<label>Groep administratie<input name="administration_group" maxlength="200" value="{{ old('administration_group',$sync->administration_group??'') }}"></label>
@foreach(['min_teachers'=>'Minimum leerkrachten','min_administration'=>'Minimum administratie','min_total'=>'Minimum unieke accounts'] as $key=>$label)
<label>{{ $label }}<input type="number" min="1" max="100000" name="{{ $key }}" value="{{ old($key,$sync->$key??'') }}"></label>
@endforeach
<label>E-maildomein leerlingen (optioneel)<input name="student_email_domain" maxlength="253" value="{{ old('student_email_domain',$sync->student_email_domain??'') }}"><small>Leeg: enkel een geldig door Smartschool geleverd adres gebruiken.</small></label>
<label>Officiële klascodes (één per regel)<textarea name="student_class_codes" rows="6" style="width:100%">{{ old('student_class_codes',$sync->student_class_codes??'') }}</textarea><small>Verplicht voor bijkomende scholen. Alle opgegeven codes moeten betrouwbaar aanwezig zijn.</small></label>
<label>Technische accounts uitsluiten (één per regel)<textarea name="service_accounts" rows="6" style="width:100%">{{ old('service_accounts',$sync->service_accounts??"ict\nlvs\nbib\nbeleid") }}</textarea></label>
</div></section>
@endif
<section class="library-form-card"><h2>Gewenste modules</h2><p>Deze selectie wordt voorbereid; ze geeft nog geen toegang tot de modules.</p><div class="platform-fields">
@foreach($modules as $key=>$label)<label><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key,old('modules',$selected),true))> {{ $label }}</label>@endforeach
</div></section>
<div class="ema-actions"><button class="library-button library-button-primary">Instellingen bewaren</button></div>
</form>
@if($tasksReady)
<section class="library-form-card">
<h2>Geplande taken</h2>
<p>Voorbereiding van de schoolplanning (Europe/Brussels). Alle taken blijven technisch geblokkeerd voor deze school.</p>
<form method="post" action="{{ route('platform.schools.tasks.update',$record->id) }}">@csrf
<div class="platform-fields">
@foreach($tasks as $key=>$task)
<div><label><input type="checkbox" name="tasks[{{ $key }}][enabled]" value="1" @checked($task['enabled'])> {{ $task['label'] }}</label>
@if($task['time']!==null)<label>Dagelijks om <input type="time" name="tasks[{{ $key }}][time]" value="{{ $task['time'] }}" required></label>@else<input type="hidden" name="tasks[{{ $key }}][time]" value=""><small>Elke minuut; enkel wanneer vrijgegeven.</small>@endif
</div>
@endforeach
</div>
<button class="library-button library-button-secondary">Planning bewaren</button>
</form>
</section>
@endif
@if($settings)
<section class="library-form-card"><h2>Schoollogo</h2>
@if(\App\Services\SchoolBrand::hasLogo($record->id))<img src="{{ route('platform.schools.logo',$record->id) }}" alt="Schoollogo" style="max-width:180px;max-height:100px;object-fit:contain">@endif
<form method="post" enctype="multipart/form-data" action="{{ route('platform.schools.logo.upload',$record->id) }}">@csrf
<label>PNG-bestand (maximaal 2 MB, 2000 × 2000 px)<input type="file" name="logo" accept="image/png" required></label>
<button class="library-button library-button-secondary">Logo opslaan</button></form>
</section>
@endif
</main>
@endsection
