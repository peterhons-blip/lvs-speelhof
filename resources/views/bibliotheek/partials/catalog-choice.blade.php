@php
    $chosenValue = (string) old($name, $value ?? '');
    $choiceValues = $choices;
    if ($chosenValue !== '' && !in_array($chosenValue,$choiceValues,true)) $choiceValues[]=$chosenValue;
@endphp
<div class="library-field {{ $fieldClass ?? '' }}" data-catalog-choice>
    <label for="{{ $name }}">{{ $label }}{{ !empty($required) ? ' *' : '' }}</label>
    <select id="{{ $name }}" name="{{ $name }}" @if(!empty($required)) required @endif>
        <option value="">{{ $placeholder }}</option>
        @foreach($choiceValues as $choice)
            <option value="{{ $choice }}" @selected($chosenValue===$choice)>{{ $choice }}</option>
        @endforeach
        <option value="" data-add-choice>+ {{ $addLabel }}</option>
    </select>
    <div data-new-choice hidden style="margin-top:8px">
        <label for="{{ $name }}_new">{{ $addLabel }}</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            <input id="{{ $name }}_new" type="text" maxlength="{{ $maxLength }}" placeholder="{{ $addLabel }}" style="flex:1;min-width:120px" disabled>
            <button type="button" class="library-button library-button-secondary" data-confirm-choice>Toevoegen</button>
            <button type="button" class="library-button library-button-secondary" data-cancel-choice>Annuleren</button>
        </div>
    </div>
    <p class="library-help">Nieuwe keuzes verschijnen bij volgende registraties zodra ze opgeslagen zijn bij een boek of exemplaar.</p>
</div>
@once
@push('scripts')
<script src="{{ asset('js/library-catalog-choices.js') }}?v=1"></script>
@endpush
@endonce
