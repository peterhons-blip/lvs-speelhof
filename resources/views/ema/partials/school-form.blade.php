@php
$activityDate=substr((string)old('starts_at',$row->starts_at??''),0,10)?:null;
$lessons=\App\Services\EmaSchoolForm::initialLessons($details['lesson_rows']??[],$activityDate);
$supervisions=$details['supervision_rows']??[];
if(old('action')) {
    $lessons=array_values((array)old('lesson_rows',[]));
    $supervisions=array_values((array)old('supervision_rows',[]));
}
@endphp
<section class="library-form-card ema-card" id="ema-lesson-section">
<h2>6. Lessen, studie &amp; vaste vervangingen</h2>
<p class="ema-help">Vul de lessen in waarvoor jij als aanvrager afwezig bent. Laat niet-betrokken lesuren leeg. Voor een meerdaagse EMA kun je bijkomende lesuren toevoegen met een andere datum.</p>
<p class="ema-help">Voorzie indien mogelijk steeds een taak voor de klassen in de studie.</p>
<datalist id="ema-missed-classes">
@foreach($classes as $class)<option value="{{ $class->klasnaam }}">@endforeach
</datalist>
<div class="library-table-wrap ema-school-table-wrap"><table class="library-table ema-school-table"><thead><tr><th>Datum</th><th>Lesuur</th><th>Les met klas(sen)</th><th>Taak voor studie</th><th>Vaste vervanging</th><th></th></tr></thead>
<tbody id="ema-lesson-rows">
@foreach($lessons as $index=>$lesson)
@include('ema.partials.lesson-row',compact('index','lesson'))
@endforeach
</tbody></table></div>
<div class="ema-actions" style="margin-top:12px"><button type="button" class="library-button library-button-secondary" data-ema-school-add="lesson">+ Lesuur toevoegen</button></div>
<p class="ema-help">Klasnamen worden voorgesteld vanuit de actieve klassen in het LVS. Meerdere klassen kun je in één regel combineren. Lesuren worden voorlopig handmatig opgegeven, niet uit Untis opgehaald.</p>
</section>
<section class="library-form-card ema-card" id="ema-supervision-section">
<h2>7. Toezichten</h2>
<p class="ema-help">Zoek bij afwezigheid zelf een collega die je toezicht kan overnemen en vul hieronder de afspraken in. Voeg alleen de betrokken toezichten toe.</p>
<datalist id="ema-supervision-staff">
@foreach($staff as $person)<option value="{{ \App\Services\EmaWorkflow::name($person) }}">@endforeach
</datalist>
<div class="library-table-wrap ema-school-table-wrap"><table class="library-table ema-school-table"><thead><tr><th>Datum</th><th>Uur / tijdstip</th><th>Plaats</th><th>Overgenomen door</th><th></th></tr></thead>
<tbody id="ema-supervision-rows">
@foreach($supervisions as $index=>$supervision)
@include('ema.partials.supervision-row',compact('index','supervision'))
@endforeach
</tbody></table></div>
<p class="ema-help" id="ema-no-supervisions" @if(count($supervisions)) hidden @endif>Nog geen toezichten toegevoegd.</p>
<div class="ema-actions" style="margin-top:12px"><button type="button" class="library-button library-button-secondary" data-ema-school-add="supervision">+ Toezicht toevoegen</button></div>
</section>
<template id="ema-lesson-template">
@include('ema.partials.lesson-row',['index'=>'__INDEX__','lesson'=>['period'=>1]])
</template>
<template id="ema-supervision-template">
@include('ema.partials.supervision-row',['index'=>'__INDEX__','supervision'=>[]])
</template>
