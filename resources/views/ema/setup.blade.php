@extends('layouts.app')
@section('title','EMA · installatie')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA</p><h1>Extra-murosactiviteiten</h1></div></div>
<section class="library-form-card ema-card"><h2>EMA is nog niet geïnstalleerd</h2><p>Vraag de ICT-coördinator om de afzonderlijke EMA-databankmigratie uit te voeren. Er zijn nog geen aanvragen mogelijk.</p></section>
</main>
@endsection
