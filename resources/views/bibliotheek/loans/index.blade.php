@extends('layouts.app')
@section('title', 'Uitleningen')
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['items' => [
        ['label' => 'Dashboard', 'url' => route('home')],
        ['label' => 'Bibliotheek', 'url' => route('bibliotheek.index')],
        ['label' => 'Uitleningen'],
    ]])
@endsection
@section('content')
<style>
.loan-history-banner { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; border-left:4px solid #ce0058; }
.loan-history-banner h2 { margin:4px 0; }
.loan-history-banner p { margin:0; }
.loan-list-card .loan-list-filters { display:grid; grid-template-columns:minmax(200px,2fr) minmax(150px,1fr) auto; gap:12px; align-items:end; margin-bottom:16px; }
.loan-list-card .loan-list-filters .loan-clear-filter { grid-column:1/-1; }
.loan-list-card .loan-list-filters input,.loan-list-card .loan-list-filters select { min-height:38px; padding:8px 10px; font-size:14px; }
.loan-list-card .loan-list-table { font-size:14px; }
.loan-list-card .loan-list-table th,.loan-list-card .loan-list-table td { padding:10px 9px; vertical-align:middle; }
.loan-list-card .loan-list-table th { font-size:12px; }
.loan-list-card .loan-list-table tbody tr:nth-child(even) { background:#f8fafc; }
.loan-list-card .loan-list-table .library-help { margin:3px 0 0; font-size:12px; line-height:1.35; }
.loan-list-card .loan-select { width:32px; text-align:center; }
.loan-list-card .loan-select input { width:16px; height:16px; margin:0; cursor:pointer; }
.loan-list-card .loan-date { white-space:nowrap; font-variant-numeric:tabular-nums; }
.loan-list-card .loan-date-late { color:#b42318; font-weight:700; }
.loan-list-card .loan-name { color:inherit; font-weight:700; text-decoration:none; }
.loan-list-card .loan-name:hover,.loan-list-card .loan-name:focus-visible { text-decoration:underline; }
.loan-list-card .loan-history-link { font-size:12px; color:#526b85; text-decoration:underline; }
.loan-list-card .loan-row-actions { display:flex; flex-wrap:wrap; align-items:center; gap:5px; }
.loan-list-card .loan-row-actions form { margin:0; }
.loan-list-card .loan-row-actions .library-button { min-height:32px; padding:6px 9px; font-size:12px; line-height:1.4; white-space:nowrap; }
.loan-bulk-panel > summary { cursor:pointer; font-weight:700; }
.loan-bulk-panel[open] > summary { margin-bottom:12px; }
.loan-bulk-panel textarea { display:block; width:100%; margin:6px 0 10px; }
.loan-bulk-panel .loan-bulk-actions { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
@media(max-width:720px) { .loan-list-card .loan-list-filters { grid-template-columns:1fr; } }
</style>
@php($canBulk = app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.bulk'))
<main class="library-page">
    <div class="library-page-head">
        <div>
            <p class="portal-eyebrow">BIBLIOTHEEK / UITLEENBEHEER</p>
            <h1>{{ $historyLabels ? 'Uitleenhistoriek' : 'Uitleningen' }}</h1>
            <p>{{ $historyLabels ? implode(' · ', $historyLabels) : 'Registreer, verleng en sluit uitleningen af per fysiek exemplaar.' }}</p>
        </div>
        @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.create'))
<a href="{{ route('bibliotheek.loans.create') }}" class="library-button library-button-primary">+ Boek uitlenen</a>
@endif
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @if($historyLabels)
    <section class="library-form-card loan-history-banner" aria-label="Actieve historiekfilter">
        <div><p class="portal-eyebrow">GEFILTERDE UITLEENHISTORIEK</p><h2>{{ implode(' · ', $historyLabels) }}</h2><p>De lijst en de aantallen hieronder gelden uitsluitend voor deze selectie.</p></div>
        <a class="library-button library-button-secondary" href="{{ route('bibliotheek.loans.index',['filter'=>'all']) }}">Terug naar alle uitleningen</a>
    </section>
    @endif
    <div class="library-loan-stats">
        <a href="{{ route('bibliotheek.loans.index', ['filter' => 'open'] + $historyFilters) }}" class="library-loan-stat">
            <span>Openstaande uitleningen</span><strong>{{ $totals['open'] }}</strong>
        </a>
        <a href="{{ route('bibliotheek.loans.index', ['filter' => 'overdue'] + $historyFilters) }}" class="library-loan-stat {{ $totals['overdue'] ? 'library-loan-stat-alert' : '' }}">
            <span>Te laat</span><strong>{{ $totals['overdue'] }}</strong>
        </a>
        <a href="{{ route('bibliotheek.loans.index', ['filter' => 'returned'] + $historyFilters) }}" class="library-loan-stat">
            <span>Ingeleverd</span><strong>{{ $totals['returned'] }}</strong>
        </a>
    </div>

    <section class="library-form-card">
        <h2>Snel inleveren met barcode</h2>
        @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.return'))
<form method="post" action="{{ route('bibliotheek.loans.return-barcode') }}" class="library-loan-filters">
            @csrf
            <div class="library-field">
                <label for="return-barcode">Scan of typ de barcode van het exemplaar</label>
                <input id="return-barcode" name="barcode" placeholder="BIB-..." required maxlength="60">
            </div>
            <button type="submit" class="library-button library-button-primary">Als ingeleverd registreren</button>
        </form>
@endif
    </section>

    @if($canBulk)
    <details class="library-form-card loan-bulk-panel" id="loan-bulk-panel">
        <summary>Meerdere uitleningen verwerken <span id="loan-selection-count" aria-live="polite"></span></summary>
        <form id="bulk-loans" method="post" action="{{ route('bibliotheek.loans.bulk') }}" onsubmit="return confirm('Geselecteerde uitleningen verwerken?')">@csrf
            <label>Scan meerdere exemplaarcodes (één per regel, maximaal 100; enkel voor inleveren)<textarea name="barcodes" rows="3" maxlength="7000"></textarea></label>
            <div class="loan-bulk-actions">
            <button class="library-button library-button-primary" name="action" value="return">Selectie / barcodes inleveren</button>
            <button class="library-button library-button-secondary" name="action" value="extend">Selectie verlengen</button>
            <button type="button" id="loan-clear-selection" class="library-button library-button-secondary">Selectie wissen</button>
            </div>
        </form>
    </details>
    @endif
    <section class="library-form-card loan-list-card">
        <form method="get" class="library-loan-filters loan-list-filters">
            @foreach(['student_id','staff_id','copy_id'] as $key)@if(request()->filled($key))<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endif @endforeach
            <div class="library-field"><label for="loan-search">Zoeken op ontlener, titel of barcode</label>
                <input id="loan-search" name="q" value="{{ $search }}" placeholder="Naam, gebruikersnaam, boek of barcode">
            </div>
            <div class="library-field"><label for="loan-filter">Toon</label>
                <select name="filter" id="loan-filter">
                    @foreach(['open' => 'Openstaand', 'overdue' => 'Te laat', 'returned' => 'Ingeleverd', 'all' => 'Alle uitleningen', 'departed' => 'Uitgeschreven leerlingen'] as $value => $label)
                        <option value="{{ $value }}" @selected($mode === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="library-button library-button-secondary">Filteren</button>
        </form>

        <div class="library-table-wrap">
            <table class="library-table loan-list-table">
                <thead><tr>@if($canBulk)<th class="loan-select"><input type="checkbox" id="loan-select-all" aria-label="Alle openstaande uitleningen op deze pagina selecteren"></th>@endif<th>Ontlener</th><th>Boek / exemplaar</th><th>Uitgeleend</th><th>Inleveren voor</th><th>Status</th><th>Acties</th></tr></thead>
                <tbody>
                @forelse($loans as $loan)
                    @php($late = !$loan->returned_at && $loan->due_date < now('Europe/Brussels')->toDateString())
                    <tr>
                        @if($canBulk)
                            <td class="loan-select">@unless($loan->returned_at)<input class="bulk-loan-check" type="checkbox" form="bulk-loans" name="ids[]" value="{{ $loan->id }}" aria-label="Uitlening {{ $loan->barcode }} selecteren">@endunless</td>
                        @endif
                        <td>
                            @if($loan->staff_user_id)
                                <strong>{{ trim(($loan->staff_voornaam ?? '').' '.($loan->staff_naam ?? '')) ?: 'Personeelslid #'.$loan->staff_user_id }}</strong>
                                <div class="library-help">Personeel · {{ $loan->staff_gebruikersnaam ?: 'Geen gebruikersnaam' }}</div>
                            @else
                                <strong>{{ trim(($loan->voornaam ?? '').' '.($loan->naam ?? '')) ?: 'Leerling #'.$loan->leerling_id }}</strong>
                                <div class="library-help">Leerling · {{ $loan->gebruikersnaam ?: 'Niet beschikbaar' }}</div>
                            @endif
                            <a href="{{ route('bibliotheek.loans.index',['filter'=>'all',($loan->staff_user_id ? 'staff_id' : 'student_id')=>($loan->staff_user_id ?: $loan->leerling_id)]) }}" class="loan-history-link">Historiek</a>
                        </td>
                        <td><strong>{{ $loan->title }}</strong><div class="library-help">{{ $loan->barcode }}</div></td>
                        <td class="loan-date">{{ \Illuminate\Support\Carbon::parse($loan->loan_date)->format('d/m/Y') }}</td>
                        <td class="loan-date {{ $late ? 'loan-date-late' : '' }}">{{ \Illuminate\Support\Carbon::parse($loan->due_date)->format('d/m/Y') }}</td>
                        <td>
                            @if($loan->returned_at)
                                <span class="library-pill">Ingeleverd</span>
                            @elseif($late)
                                <span class="library-loan-overdue">Te laat ({{ now('Europe/Brussels')->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($loan->due_date)) }} dagen)</span>
                            @else
                                <span class="library-pill">Uitgeleend</span>
                            @endif
                            @if(!$loan->returned_at && $loan->reminders_paused_until && $loan->reminders_paused_until >= now('Europe/Brussels')->toDateString())<div class="library-help">Herinneringen gepauzeerd t/m {{ $loan->reminders_paused_until }}</div>@endif
                        </td>
                        <td>
                            @unless($loan->returned_at)
                                <div class="loan-row-actions">
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.return'))
<form method="post" action="{{ route('bibliotheek.loans.return', $loan->id) }}" onsubmit="return confirm('Exemplaar {{ $loan->barcode }} als ingeleverd registreren?');">
                                        @csrf
                                        <button type="submit" class="library-button library-button-primary">Inleveren</button>
                                    </form>
@endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.reminders.edit'))
<a class="library-button library-button-secondary" href="{{ route('bibliotheek.loans.reminders.edit', $loan->id) }}" title="Herinneringen beheren of een bericht sturen">Herinneringen</a>
@endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.extend'))
<form method="post" action="{{ route('bibliotheek.loans.extend', $loan->id) }}">
                                        @csrf
                                        <button type="submit" class="library-button library-button-secondary">Verlengen ({{ $loan->extensions }})</button>
                                    </form>
@endif
                                </div>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canBulk ? 7 : 6 }}">Geen uitleningen gevonden.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="library-pagination">{{ $loans->links() }}</div>
    </section>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const all=document.getElementById('loan-select-all');
    if (!all) return;
    const boxes=Array.from(document.querySelectorAll('.bulk-loan-check'));
    const count=document.getElementById('loan-selection-count');
    const panel=document.getElementById('loan-bulk-panel');
    function update(openPanel=false) {
        const selected=boxes.filter(box=>box.checked).length;
        all.checked=boxes.length>0 && selected===boxes.length;
        all.indeterminate=selected>0 && selected<boxes.length;
        all.disabled=boxes.length===0;
        if(count) count.textContent=selected ? '('+selected+' geselecteerd)' : '';
        if(openPanel && selected && panel) panel.open=true;
    }
    all.addEventListener('change',()=>{boxes.forEach(box=>box.checked=all.checked);update(true);});
    boxes.forEach(box=>box.addEventListener('change',()=>update(true)));
    document.getElementById('loan-clear-selection')?.addEventListener('click',()=>{boxes.forEach(box=>box.checked=false);update();});
    update();
})();
</script>
@endpush
