@extends('layouts.app')
@section('title','Boekenlijsten exporteren')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Bibliotheek','url'=>route('bibliotheek.index')],['label'=>'Boekencatalogus','url'=>route('bibliotheek.books.index')],['label'=>'Boekenlijsten exporteren']]])
@endsection
@section('content')
<style>
.export-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;align-items:end}
.export-filters .library-field{margin:0;min-width:0}
.export-filters input,.export-filters select{width:100%;min-width:0}
.export-summary{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:14px 0}
.export-count{padding:10px 16px;border:1px solid #d6e2ef;border-radius:10px;background:#fff}
.export-count strong{font-size:1.35rem}
.export-sort-header{border:0;background:transparent;color:inherit;font:inherit;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-align:left;padding:4px 0}
.export-sort-header:hover{text-decoration:underline}
.export-sort-header[aria-pressed=true]{color:#007b86}
</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BIBLIOTHEEK</p><h1>Boekenlijsten exporteren</h1><p>Maak een lijst op maat voor Excel of de inventaris. Alleen exemplaren die aan alle gekozen filters voldoen worden opgenomen.</p></div><a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.index') }}">Terug naar catalogus</a></div>
@if($errors->any())<div class="library-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="library-form-card">
<form id="catalog-export-form" method="get" action="{{ route('bibliotheek.books.export') }}">
<div class="export-filters">
<div class="library-field"><label for="q">Zoeken</label><input id="q" name="q" value="{{ $filters['q']??'' }}" placeholder="Titel, auteur, ISBN of barcode"></div>
@foreach(['category'=>'Genre','authors'=>'Auteur(s)','location'=>'Rek / locatie'] as $key=>$label)
<div class="library-field"><label for="{{ $key }}">{{ $label }}</label><select id="{{ $key }}" name="{{ $key }}"><option value="">Alle</option>
@if($key==='location')<option value="__missing__" @selected(($filters[$key]??'')==='__missing__')>Geen locatie ingevuld</option>@endif
@foreach($options[$key] as $choice)<option value="{{ $choice }}" @selected(($filters[$key]??'')===$choice)>{{ $choice }}</option>@endforeach
</select></div>
@endforeach
@foreach([
'condition'=>['Staat',[''=>'Alle','nieuw'=>'Nieuw','goed'=>'Goed','gebruikt'=>'Gebruikt','beschadigd'=>'Beschadigd']],
'availability'=>['Beschikbaarheid',[''=>'Alle','available'=>'Beschikbaar','unavailable'=>'Niet beschikbaar']],
'qr'=>['QR-etiket',[''=>'Alle','confirmed'=>'Bevestigd','pending'=>'Nog niet bevestigd']],
'mode'=>['Type lijst',['copies'=>'Per fysiek exemplaar','titles'=>'Per unieke boektitel']]
] as $key=>[$label,$choices])
<div class="library-field"><label for="{{ $key }}">{{ $label }}</label><select id="{{ $key }}" name="{{ $key }}">@foreach($choices as $value=>$text)<option value="{{ $value }}" @selected(($filters[$key]??array_key_first($choices))===$value)>{{ $text }}</option>@endforeach</select></div>
@endforeach
@php
$commonSort=['title'=>'Titel','author'=>'Auteur(s)','isbn'=>'ISBN','category'=>'Genre','publisher'=>'Uitgever','year'=>'Uitgavejaar'];
$copySort=['barcode'=>'Barcode','location'=>'Reklocatie','condition'=>'Staat','status'=>'Status','qr'=>'QR bevestigd','registration'=>'Registratiedatum'];
$titleSort=['count'=>'Aantal','location'=>'Reklocaties','registration'=>'Laatste registratiedatum'];
$sortOptions=$commonSort+(($filters['mode']??'copies')==='titles'?$titleSort:$copySort);
@endphp
<div class="library-field"><label for="sort-column">Sorteren op</label><select id="sort-column" name="sort_column">@foreach($sortOptions as $key=>$label)<option value="{{ $key }}" @selected($filters['sort_column']===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="library-field"><label for="sort-direction">Sorteervolgorde</label><select id="sort-direction" name="sort_direction"><option value="asc" @selected($filters['sort_direction']==='asc')>Oplopend (A–Z)</option><option value="desc" @selected($filters['sort_direction']==='desc')>Aflopend (Z–A)</option></select></div>
<div class="library-field"><label for="from">Geregistreerd vanaf</label><input type="date" id="from" name="from" value="{{ $filters['from']??'' }}"></div>
<div class="library-field"><label for="to">Geregistreerd tot en met</label><input type="date" id="to" name="to" value="{{ $filters['to']??'' }}"></div>
</div>
<div class="library-form-actions" style="margin-top:16px">
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.export') }}">Filters wissen</a>
<button class="library-button library-button-secondary" type="submit">Voorbeeld bijwerken</button>
@if(class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class))
<button class="library-button library-button-primary" type="submit" name="format" value="xlsx" formaction="{{ route('bibliotheek.books.export.download') }}">Download Excel (.xlsx)</button>
@else
<span class="library-help">Excel-export nog niet geïnstalleerd; CSV blijft beschikbaar.</span>
@endif
<button class="library-button library-button-secondary" type="submit" name="format" value="csv" formaction="{{ route('bibliotheek.books.export.download') }}">Download CSV</button>
</div>
<p class="library-help">Excel bevat een overzichtsblad en een filterbare boekenlijst. CSV met puntkomma's en UTF-8 blijft beschikbaar. De download bevat alle resultaten, niet alleen het voorbeeld. Bij een lijst per titel telt het aantal uitsluitend de passende fysieke exemplaren.</p>
</form>
</section>
<div class="export-summary"><div class="export-count"><strong>{{ number_format($counts['titles'],0,',','.') }}</strong> titels</div><div class="export-count"><strong>{{ number_format($counts['copies'],0,',','.') }}</strong> exemplaren</div><span class="library-help">Voorbeeld: maximaal 25 rijen</span></div>
<section class="library-form-card"><div class="library-table-wrap"><table class="library-table">
<thead><tr>
@foreach($sortOptions as $key=>$label)
<th @if($filters['sort_column']===$key) aria-sort="{{ $filters['sort_direction']==='asc'?'ascending':'descending' }}" @endif><button type="button" class="export-sort-header" data-sort-column="{{ $key }}" aria-pressed="{{ $filters['sort_column']===$key?'true':'false' }}">{{ $label }} <span aria-hidden="true">{{ $filters['sort_column']===$key?($filters['sort_direction']==='asc'?'↑':'↓'):'↕' }}</span></button></th>
@endforeach
</tr></thead>
<tbody>@forelse($preview as $row)<tr><td>{{ $row->title }}</td><td>{{ $row->authors ?: '—' }}</td><td>{{ $row->isbn ?: '—' }}</td><td>{{ $row->category ?: '—' }}</td><td>{{ $row->publisher ?: '—' }}</td><td>{{ $row->published_year ?: '—' }}</td>@if(($filters['mode']??'copies')==='titles')<td>{{ $row->copies_count }}</td><td>{{ $row->locations ?: '—' }}</td><td>{{ $row->latest_registration ?: '—' }}</td>@else<td>{{ $row->barcode }}</td><td>{{ $row->shelf_location ?: '—' }}</td><td>{{ ucfirst($row->condition) }}</td><td>{{ ucfirst($row->actual_status) }}</td><td>{{ $row->qr_printed_at?'Ja':'Nee' }}</td><td>{{ $row->created_at }}</td>@endif</tr>
@empty<tr><td colspan="{{ ($filters['mode']??'copies')==='titles'?9:12 }}">Geen resultaten voor deze filters.</td></tr>@endforelse</tbody>
</table></div></section>
</main>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const form=document.getElementById('catalog-export-form');
 const column=document.getElementById('sort-column'), direction=document.getElementById('sort-direction');
 if(!form||!column||!direction)return;
 const common=@json($commonSort), copies=@json($copySort), titles=@json($titleSort);
 form.querySelector('[name=mode]').addEventListener('change',e=>{
  const previous=column.value;
  const options={...common,...(e.target.value==='titles'?titles:copies)};
  column.replaceChildren(...Object.entries(options).map(([key,label])=>new Option(label,key)));
  column.value=Object.hasOwn(options,previous)?previous:'title';
  if(column.value!==previous)direction.value='asc';
 });
 document.querySelectorAll('[data-sort-column]').forEach(button=>button.addEventListener('click',()=>{
  const key=button.dataset.sortColumn;
  if(![...column.options].some(option=>option.value===key))return;
  direction.value=column.value===key&&direction.value==='asc'?'desc':'asc';
  column.value=key;
  form.requestSubmit();
 }));
});
</script>
@endsection
