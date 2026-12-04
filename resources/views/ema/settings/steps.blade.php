@php
$steps=old('section')==='steps' && is_array(old('steps'))?array_values(old('steps')):$settings['steps'];
@endphp
<section class="library-form-card ema-card ema-settings-section" id="ema-steps"><h2>Goedkeuringsstappen</h2><p class="ema-help">Voeg stappen toe, verwijder ze of verander hun volgorde. Maximaal acht. De gekoppelde verantwoordelijken verhuizen automatisch mee bij herordening. Verwijder eerst gekoppelde regels voordat je een stap verwijdert.</p>
<div id="ema-step-list" data-ema-list>
@foreach($steps as $index=>$step)
@include('ema.partials.step-config',['index'=>$index,'step'=>$step,'originalStep'=>$step['original_step']??($index+1)])
@endforeach
</div>
<button type="button" class="library-button library-button-secondary" data-ema-add="steps">+ Goedkeuringsstap toevoegen</button>
</section>
<template id="ema-template-steps">
@include('ema.partials.step-config',['index'=>'__INDEX__','step'=>['name'=>'','mode'=>'any'],'originalStep'=>0])
</template>
