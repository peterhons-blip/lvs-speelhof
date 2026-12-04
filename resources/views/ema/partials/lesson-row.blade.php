<tr data-ema-school-row>
<td><input type="date" name="lesson_rows[{{ $index }}][date]" aria-label="Datum lesuur" value="{{ $lesson['date']??'' }}" data-ema-date></td>
<td><select name="lesson_rows[{{ $index }}][period]" aria-label="Lesuur">
@foreach(range(1,8) as $period)<option value="{{ $period }}" @selected((int)($lesson['period']??1)===$period)>{{ $period }}{{ $period===1?'ste':'de' }} uur</option>@endforeach
</select></td>
<td><input name="lesson_rows[{{ $index }}][classes]" aria-label="Klas(sen) tijdens dit lesuur" list="ema-missed-classes" maxlength="250" value="{{ $lesson['classes']??'' }}" placeholder="Klas(sen)"></td>
<td><input name="lesson_rows[{{ $index }}][study_task]" aria-label="Taak voor de studie" maxlength="500" value="{{ $lesson['study_task']??'' }}" placeholder="Taak / waar te vinden"></td>
<td><label class="ema-inline-check"><input type="checkbox" name="lesson_rows[{{ $index }}][fixed_replacement]" value="1" @checked(!empty($lesson['fixed_replacement']))> Vaste vervanging</label><input name="lesson_rows[{{ $index }}][replacement_note]" aria-label="Opmerking vervanging" maxlength="250" value="{{ $lesson['replacement_note']??'' }}" placeholder="Opmerking (optioneel)"></td>
<td><button type="button" class="library-button library-button-secondary ema-danger" data-ema-school-remove aria-label="Lesuur verwijderen">×</button></td>
</tr>
