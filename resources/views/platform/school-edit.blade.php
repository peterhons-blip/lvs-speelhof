@extends('layouts.app')
@section('title','Platformbeheer · Schoolinstellingen')
@section('content')
<style>.platform-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:16px}.platform-fields label{display:block;font-weight:600}.platform-fields input:not([type=checkbox]){width:100%;margin-top:5px}.platform-fields small{display:block;margin-top:4px;color:#526477}</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER / SCHOLEN</p><h1>{{ $record->schoolnaam }}</h1><p>School-ID {{ $record->id }} · Voorbereiding, niet vrijgegeven</p></div><a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug</a></div>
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
<section class="library-form-card"><h2>Gewenste modules</h2><p>Deze selectie wordt voorbereid; ze geeft nog geen toegang tot de modules.</p><div class="platform-fields">
@foreach($modules as $key=>$label)<label><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key,old('modules',$selected),true))> {{ $label }}</label>@endforeach
</div></section>
<div class="ema-actions"><button class="library-button library-button-primary">Instellingen bewaren</button></div>
</form>
</main>
@endsection
