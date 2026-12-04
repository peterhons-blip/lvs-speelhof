<section class="library-form-card ema-card" id="ema-numbering">
<h2>EMA-nummering</h2>
<p class="ema-help" style="margin:0 0 15px">Beheer de eerstvolgende nummers per EMA-categorie en schooljaar. Een nieuw schooljaar begint standaard bij 001. De ligging van de activiteit bepaalt de reeks: EMA IN voor in Sint-Truiden, EMA UIT voor buiten Sint-Truiden, EMA OP SCHOOL voor activiteiten op school.</p>
@foreach(\App\Services\EmaNumbering::CATEGORIES as $numberCategory=>$numberLabel)
<form method="post" action="{{ route('ema.settings.numbering') }}" class="ema-form-grid" data-ema-number-form style="border-top:1px solid #dce5ed;padding:14px 0">
@csrf
<input type="hidden" name="number_category" value="{{ $numberCategory }}">
<div class="ema-field ema-full"><h3 style="margin:0">{{ $numberLabel }}</h3></div>
<div class="ema-field"><label for="number-year-{{ $numberCategory }}">Schooljaar</label><select name="number_year" id="number-year-{{ $numberCategory }}" data-number-year>
@foreach($numbering as $numberYear=>$series)
@php $info=$series[$numberCategory]; @endphp
<option value="{{ $numberYear }}" data-next="{{ $info['next'] }}" data-highest="{{ $info['highest'] }}" data-count="{{ $info['count'] }}" @selected((old('number_category')===$numberCategory?old('number_year',$currentYear):$currentYear)===$numberYear)>{{ $numberYear }}{{ $numberYear===$currentYear?' (huidig)':'' }}</option>
@endforeach
</select></div>
<div class="ema-field"><label for="next-number-{{ $numberCategory }}">Volgend nummer</label><input id="next-number-{{ $numberCategory }}" type="number" name="next_number" value="{{ old('number_category')===$numberCategory?old('next_number',$numbering[$currentYear][$numberCategory]['next']):$numbering[$currentYear][$numberCategory]['next'] }}" min="1" max="{{ \App\Services\EmaNumbering::MAX }}" required data-number-next></div>
<div class="ema-actions ema-full"><button type="submit" class="library-button library-button-primary">Volgend nummer opslaan</button><span class="ema-help" data-number-summary>Hoogste toegewezen nummer: {{ $numbering[$currentYear][$numberCategory]['highest']?\App\Services\EmaNumbering::format($numbering[$currentYear][$numberCategory]['highest']):'—' }} · {{ $numbering[$currentYear][$numberCategory]['count'] }} in gebruik.</span></div>
</form>
@endforeach
<p class="ema-help" style="margin:10px 0 0">Geef bijvoorbeeld 45 in voor nummer 045. Concepten krijgen pas een nummer bij indiening. Herindieningen en geannuleerde aanvragen behouden hun nummer. Een reeds toegewezen nummer kan niet opnieuw worden gebruikt binnen dezelfde categorie en hetzelfde schooljaar. Een vrij lager nummer instellen kan wel.</p>
</section>
<script>
document.querySelectorAll('[data-ema-number-form]').forEach(form=>{
    const year=form.querySelector('[data-number-year]'),next=form.querySelector('[data-number-next]'),summary=form.querySelector('[data-number-summary]');
    function update(reset){
        const option=year.selectedOptions[0];
        if(!option)return;
        if(reset)next.value=option.dataset.next;
        const highest=Number(option.dataset.highest);
        summary.textContent='Hoogste toegewezen nummer: '+(highest?String(highest).padStart(3,'0'):'—')+' · '+option.dataset.count+' in gebruik.';
    }
    year.addEventListener('change',()=>update(true));update(false);
});
</script>
