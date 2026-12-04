@extends('layouts.app')
@section('title','EMA · Smartschool-sjablonen')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / COMMUNICATIE</p><h1>Smartschool-berichtsjablonen</h1><p>Pas per gebeurtenis de titel en inhoud van het Smartschool-bericht aan. Er worden geen gewone e-mails verstuurd.</p></div><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar EMA</a></div>
<section class="library-form-card ema-card"><h2>Beschikbare dynamische velden</h2><p class="ema-help"><code>{ema_code}</code> · <code>{ema_nummer}</code> · <code>{ema_categorie}</code> · <code>{schooljaar}</code> · <code>{titel}</code> · <code>{aanvrager}</code> · <code>{datum}</code> · <code>{klassen}</code> · <code>{vervoer}</code> · <code>{stap}</code> · <code>{reden}</code> · <code>{link}</code> · <code>{vervoerlink}</code></p><p class="ema-help">De aanvraaglink is verplicht. Voor afkeuring is de reden verplicht en voor eigen vervoer de formulierlink. Wijzigingen gelden voor nieuwe indieningen.</p></section>
<div class="ema-template-grid">
@foreach(\App\Services\EmaWorkflow::EVENTS as $event=>$label)
<section class="library-form-card ema-card"><h2>{{ $label }}</h2>
<form method="post" action="{{ route('ema.templates.save') }}">@csrf<input type="hidden" name="event" value="{{ $event }}">
<div class="ema-field"><label for="subject-{{ $event }}">Onderwerp</label><input name="subject" id="subject-{{ $event }}" value="{{ old('event')===$event?old('subject',$templates[$event]['subject']):$templates[$event]['subject'] }}" maxlength="180" required></div>
<div class="ema-field" style="margin-top:12px"><label for="body-{{ $event }}">Berichttekst</label><textarea id="body-{{ $event }}" name="body" rows="10" maxlength="5000" required>{{ old('event')===$event?old('body',$templates[$event]['body']):$templates[$event]['body'] }}</textarea></div>
<div class="ema-actions" style="margin-top:12px"><button type="submit" class="library-button library-button-primary">Sjabloon opslaan</button></div>
</form></section>
@endforeach
</div>
</main>
@endsection
