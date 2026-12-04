<tr data-ema-school-row>
<td><input type="date" name="supervision_rows[{{ $index }}][date]" aria-label="Datum toezicht" value="{{ $supervision['date']??'' }}" data-ema-date></td>
<td><input name="supervision_rows[{{ $index }}][time]" aria-label="Uur toezicht" maxlength="80" value="{{ $supervision['time']??'' }}" placeholder="Bijv. 10u10–10u25"></td>
<td><select name="supervision_rows[{{ $index }}][place]" aria-label="Plaats toezicht" data-ema-supervision-place><option value="">Kies plaats...</option>
@foreach(\App\Services\EmaSchoolForm::SUPERVISION_PLACES as $place)<option value="{{ $place }}" @selected(($supervision['place']??'')===$place)>{{ $place }}</option>@endforeach
</select><input name="supervision_rows[{{ $index }}][other_place]" aria-label="Andere plaats" maxlength="150" value="{{ $supervision['other_place']??'' }}" placeholder="Andere plaats" data-ema-other-place></td>
<td><input name="supervision_rows[{{ $index }}][substitute]" aria-label="Wie neemt het toezicht over?" list="ema-supervision-staff" maxlength="150" value="{{ $supervision['substitute']??'' }}" placeholder="Naam / nog te regelen"></td>
<td><button type="button" class="library-button library-button-secondary ema-danger" data-ema-school-remove aria-label="Toezicht verwijderen">×</button></td>
</tr>
