<section class="ema-school-details">
<h2>Lessen, studie en vaste vervangingen</h2>
@if(!empty($details['lesson_rows']))
<div class="library-table-wrap"><table class="library-table ema-school-summary"><thead><tr><th>Datum</th><th>Lesuur</th><th>Klas(sen)</th><th>Taak voor studie</th><th>Vaste vervanging / opmerking</th></tr></thead><tbody>
@foreach($details['lesson_rows'] as $lesson)
<tr><td>{{ !empty($lesson['date'])?\Illuminate\Support\Carbon::parse($lesson['date'])->format('d/m/Y'):'—' }}</td><td>{{ $lesson['period'] }}</td><td>{{ $lesson['classes']?:'—' }}</td><td>{{ $lesson['study_task']?:'—' }}</td><td>{{ !empty($lesson['fixed_replacement'])?'Ja':'—' }} @if(!empty($lesson['replacement_note']))<div>{{ $lesson['replacement_note'] }}</div>@endif</td></tr>
@endforeach
</tbody></table></div>
@else
<p class="ema-help">Geen lesuren opgegeven.</p>
@endif
<h2>Toezichten</h2>
@if(!empty($details['supervision_rows']))
<div class="library-table-wrap"><table class="library-table ema-school-summary"><thead><tr><th>Datum</th><th>Uur / tijdstip</th><th>Plaats</th><th>Overgenomen door</th></tr></thead><tbody>
@foreach($details['supervision_rows'] as $supervision)
<tr><td>{{ !empty($supervision['date'])?\Illuminate\Support\Carbon::parse($supervision['date'])->format('d/m/Y'):'—' }}</td><td>{{ $supervision['time']?:'—' }}</td><td>{{ $supervision['place']==='Andere'?($supervision['other_place']?:'Andere'):($supervision['place']?:'—') }}</td><td>{{ $supervision['substitute']?:'Nog te regelen' }}</td></tr>
@endforeach
</tbody></table></div>
@else
<p class="ema-help">Geen toezichten opgegeven.</p>
@endif
<p class="ema-help">Bij afwezigheid zelf een vervanger zoeken voor de toezichten. Voorzie indien mogelijk een taak voor de klassen in de studie.</p>
</section>
