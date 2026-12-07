<div class="ema-step-config" data-ema-row style="display:block;padding:16px;margin:12px 0">
<input type="hidden" name="steps[{{ $index }}][original_step]" data-step-field="original_step" value="{{ $originalStep??0 }}">
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <strong style="font-size:.95rem;color:#173b60">Stap <span data-ema-step-number>{{ is_numeric($index)?$index+1:'—' }}</span></strong>
    <div class="ema-actions" style="gap:6px;margin:0">
        <button type="button" class="library-button library-button-secondary" data-ema-move="-1" aria-label="Stap omhoog" title="Stap omhoog" style="min-height:32px;padding:5px 10px">↑</button>
        <button type="button" class="library-button library-button-secondary" data-ema-move="1" aria-label="Stap omlaag" title="Stap omlaag" style="min-height:32px;padding:5px 10px">↓</button>
        <button type="button" class="library-button library-button-secondary ema-danger" data-ema-remove style="min-height:32px;padding:5px 10px">Verwijderen</button>
    </div>
</div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:12px;align-items:start">
    <div class="ema-field"><label>Naam van de stap<input name="steps[{{ $index }}][name]" data-step-field="name" value="{{ $step['name']??'' }}" required maxlength="100" placeholder="Bijv. Directie" style="margin-top:6px;font-weight:400"></label></div>
    <div class="ema-field"><label>Goedkeuringswijze<select name="steps[{{ $index }}][mode]" data-step-field="mode" style="margin-top:6px;font-weight:400"><option value="any" @selected(($step['mode']??'any')==='any')>Eén beoordelaar volstaat</option><option value="all" @selected(($step['mode']??'')==='all')>Alle beoordelaars</option></select></label></div>
</div>
<div style="border-top:1px solid #dfe7ed;margin-top:12px;padding-top:12px">
    <h3 style="font-size:.82rem;margin:0 0 10px;color:#526477">Voorwaarden en termijnen</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,175px),1fr));gap:12px;align-items:start">
        <div class="ema-field"><label>Minimumkost (€)<input name="steps[{{ $index }}][min_cost]" data-step-field="min_cost" type="number" min="0" max="1000000" step=".01" value="{{ $step['min_cost']??'' }}" placeholder="Geen drempel" style="margin-top:6px;font-weight:400"></label><p class="ema-help">Leeg = altijd van toepassing.</p></div>
        <div class="ema-field"><label>Herinnering (werkdagen)<input name="steps[{{ $index }}][reminder_days]" data-step-field="reminder_days" type="number" min="0" max="60" value="{{ $step['reminder_days']??'' }}" placeholder="Standaard" style="margin-top:6px;font-weight:400"></label><p class="ema-help">Leeg = standaard; 0 = uit.</p></div>
        <div class="ema-field"><label>Escalatie (werkdagen)<input name="steps[{{ $index }}][escalation_days]" data-step-field="escalation_days" type="number" min="0" max="60" value="{{ $step['escalation_days']??'' }}" placeholder="Standaard" style="margin-top:6px;font-weight:400"></label><p class="ema-help">Leeg = standaard; 0 = uit.</p></div>
    </div>
</div>
</div>
