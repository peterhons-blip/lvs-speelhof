<dl class="ema-details">
@foreach([
'EMA-categorie'=>\App\Services\EmaNumbering::category($row),
'EMA-nummer'=>isset($row->ema_number)?\App\Services\EmaNumbering::format((int)$row->ema_number):'Nog niet toegekend',
'Aanvrager'=>$details['applicant_name']??'',
'Datum aanvraag'=>!empty($applicationDate)?\Illuminate\Support\Carbon::parse($applicationDate)->format('d/m/Y'):'Nog niet ingediend',
'Ligging'=>\App\Services\EmaSchoolForm::LOCATION[$row->ema_category??'']??'Nog niet ingedeeld',
'Tijdens de les'=>\App\Services\EmaSchoolForm::LESSON_TIMING[$details['lesson_timing']??'']??'',
'Leiding'=>$details['leader_name']??$details['applicant_name']??'',
'Soort activiteit'=>$details['type']??'',
'Vak'=>$details['subject']??'',
'Vakgroep'=>$details['group']??'',
'Klassen'=>implode(', ',$details['class_names']??[]),
'Aantal leerlingen'=>$details['student_count']??'',
'Vertrek / aanvang'=>$row->starts_at?\Illuminate\Support\Carbon::parse($row->starts_at)->locale('nl')->translatedFormat('l d/m/Y H:i'):'',
'Terugkomst / einde'=>$row->ends_at?\Illuminate\Support\Carbon::parse($row->ends_at)->format('d/m/Y H:i'):'',
'Vertrekplaats'=>$details['departure']??'',
'Bestemming'=>$details['destination']??'',
'Adres'=>$details['address']??'',
'Lokaal'=>$details['room']??'',
'Contact'=>$details['contact']??'',
'Vervoer'=>implode(', ',array_map(fn($t)=>\App\Services\EmaWorkflow::TRANSPORT[$t]??$t,$details['transport']??[])),
'Chauffeurs'=>implode(', ',$details['driver_names']??[]),
'Vervoer besteld bij'=>$details['transport_provider']??'',
'Schoolbus / voertuig'=>$details['school_bus']??'',
'Totaalprijs bus'=>isset($details['bus_cost'])?'€ '.number_format((float)$details['bus_cost'],2,',','.'):'',
'Totale kost'=>isset($details['cost_total'])?'€ '.number_format((float)$details['cost_total'],2,',','.'):'',
'Kost per leerling'=>isset($details['cost_student'])?'€ '.number_format((float)$details['cost_student'],2,',','.'):'',
] as $label=>$value)
<div><dt>{{ $label }}</dt><dd>{{ $value!==''?$value:'—' }}</dd></div>
@endforeach
@foreach(['Begeleidende personeelsleden'=>implode(', ',$details['team_names']??[]),'Andere begeleiders'=>$details['external_guides']??'','Omschrijving en programma'=>$details['description']??'','Leerdoelen en pedagogische meerwaarde'=>$details['goals']??'','Financiering'=>$details['funding']??'','Praktische organisatie'=>$details['organisation']??'','Veiligheid en toegankelijkheid'=>$details['safety']??'','Gevolgen schoolwerking'=>$details['school_impact']??'','Aanvullende opmerkingen'=>$details['remarks']??'','Opmerking inplanning'=>$row->planning_note??''] as $label=>$value)
<div class="ema-detail-full"><dt>{{ $label }}</dt><dd>{{ $value!==''?$value:'—' }}</dd></div>
@endforeach
</dl>
@include('ema.partials.school-details')