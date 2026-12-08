@php
$prefix='recipient_rules['.$index.']';
$hasFilters=!empty($rule['ema_category'])||!empty($rule['subject'])||!empty($rule['group'])||!empty($rule['class_id'])||!empty($rule['transport']);
@endphp
<div class="ema-recipient-row" data-ema-row>
<input type="hidden" name="{{ $prefix }}[event]" value="{{ $rule['event'] }}">
<div class="ema-recipient-main">
<div class="ema-field"><label>Type ontvanger</label><select name="{{ $prefix }}[target]" data-ema-target>
@foreach(\App\Services\EmaWorkflow::TARGETS as $value=>$label)
<option value="{{ $value }}" @selected(($rule['target']??'user')===$value)>{{ $label }}</option>
@endforeach
</select></div>
<div class="ema-field" data-ema-value-field><label>Personeelslid / rol / functie</label><select name="{{ $prefix }}[value]" data-ema-value><option value="">Kies...</option>
<optgroup label="Schoolrollen" data-ema-option-group="role">@foreach(\App\Services\LibraryAccess::LABELS as $value=>$label)<option data-target-type="role" value="{{ $value }}" @selected(($rule['target']??'')==='role' && (string)($rule['value']??'')===(string)$value)>{{ $label }}</option>@endforeach</optgroup>
<optgroup label="Personeelsfuncties" data-ema-option-group="function">@foreach(\App\Services\StaffFunctions::LABELS as $value=>$label)<option data-target-type="function" value="{{ $value }}" @selected(($rule['target']??'')==='function' && (string)($rule['value']??'')===(string)$value)>{{ $label }}</option>@endforeach</optgroup>
<optgroup label="Personeelsleden" data-ema-option-group="user">@foreach($staff as $person)<option data-target-type="user" value="{{ $person->id }}" @selected(($rule['target']??'')==='user' && (string)($rule['value']??'')===(string)$person->id)>{{ \App\Services\EmaWorkflow::name($person) }}</option>@endforeach</optgroup>
</select></div>
<button type="button" class="library-button library-button-secondary ema-danger" data-ema-remove aria-label="Ontvanger verwijderen">Verwijderen</button>
</div>
<p class="ema-help" data-ema-recipient-preview aria-live="polite"></p>
<details class="ema-recipient-filters" @if($hasFilters) open @endif>
<summary>{{ $hasFilters?'Voorwaarden ingesteld':'Alle aanvragen voor deze gebeurtenis · voorwaarden toevoegen' }}</summary>
<div class="ema-recipient-filter-grid">
<div class="ema-field"><label>EMA-categorie (optioneel)</label><select name="{{ $prefix }}[ema_category]"><option value="">Alle categorieën</option>@foreach(\App\Services\EmaNumbering::CATEGORIES as $key=>$label)<option value="{{ $key }}" @selected(($rule['ema_category']??'')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="ema-field"><label>Vak (optioneel)</label><input name="{{ $prefix }}[subject]" list="ema-rule-subjects" value="{{ $rule['subject']??'' }}" maxlength="150" placeholder="Alle vakken"></div>
<div class="ema-field"><label>Vakgroep van aanvrager (optioneel)</label><select name="{{ $prefix }}[group]"><option value="">Alle vakgroepen</option>
@foreach($settings['groups'] as $groupName=>$groupRecord)
@if(($groupRecord['kind']??'vakgroep')==='vakgroep' || ($rule['group']??'')===$groupName)
<option value="{{ $groupName }}" @selected(($rule['group']??'')===$groupName)>{{ $groupName }}</option>
@endif
@endforeach
@if(!empty($rule['group']) && !array_key_exists($rule['group'],$settings['groups']))
<option value="{{ $rule['group'] }}" selected>{{ $rule['group'] }} (niet meer beschikbaar)</option>
@endif
</select></div>
<div class="ema-field"><label>Klas (optioneel)</label><select name="{{ $prefix }}[class_id]"><option value="0">Alle klassen</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected((int)($rule['class_id']??0)===(int)$class->id)>{{ $class->klasnaam }}</option>@endforeach</select></div>
<div class="ema-field"><label>Vervoer (optioneel)</label><select name="{{ $prefix }}[transport]"><option value="">Alle vervoer</option>@foreach(\App\Services\EmaWorkflow::TRANSPORT as $value=>$label)<option value="{{ $value }}" @selected(($rule['transport']??'')===$value)>{{ $label }}</option>@endforeach</select></div>
</div>
</details>
</div>
