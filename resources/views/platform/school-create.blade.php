@extends('layouts.app')
@section('title','Platformbeheer · Nieuwe school')
@section('content')
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">PLATFORMBEHEER / SCHOLEN</p><h1>Nieuwe school</h1><p>Registreer een afzonderlijke school in dezelfde databank. Toegang en automatische taken blijven geblokkeerd.</p></div><a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug</a></div>
@if($errors->any())<div class="library-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="post" action="{{ route('platform.schools.store') }}">@csrf
<section class="library-form-card"><h2>Schoolidentiteit</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:16px">
@foreach(['school_name'=>['Schoolnaam',180],'institution_number'=>['Instellingsnummer',12],'campus'=>['Campus',120],'city'=>['Gemeente',120],'portal_host'=>['Portaalhost (zonder https://)',253],'smartschool_host'=>['Smartschool-host',253]] as $key=>$field)
<div class="library-field"><label for="{{ $key }}">{{ $field[0] }}</label><input id="{{ $key }}" name="{{ $key }}" maxlength="{{ $field[1] }}" value="{{ old($key) }}" @if($key==='institution_number') inputmode="numeric" pattern="[0-9]{1,12}" @endif @if($key!=='campus') required @endif></div>
@endforeach
</div>
<p class="ema-help">Er worden geen personeelsaccounts, leerlingen, bibliotheekgegevens, rechten of Smartschool-geheimen gekopieerd. Als de bestaande scholen-tabel niet compatibel is, stopt de registratie zonder wijzigingen.</p>
<button type="submit" class="library-button library-button-primary">School registreren</button>
</section>
</form>
</main>
@endsection
