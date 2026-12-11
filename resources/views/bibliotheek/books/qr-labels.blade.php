@extends('layouts.app')
@section('title', 'QR-labels exemplaren')
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['items' => [
        ['label' => 'Dashboard', 'url' => route('home')],
        ['label' => 'Bibliotheek', 'url' => route('bibliotheek.index')],
        ['label' => 'Boekencatalogus', 'url' => route('bibliotheek.books.index')],
        ['label' => 'QR-labels'],
    ]])
@endsection
@section('content')
<style>
.qr-top-actions { margin-left:auto; display:flex; flex-wrap:wrap; justify-content:flex-end; align-items:center; gap:8px; }
.qr-bottom-actions { margin-top:16px; padding-top:16px; border-top:1px solid #d6e2ef; }
.qr-status-overview { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; margin:0 0 12px; }
.qr-status-tile { display:block; padding:12px 14px; border:1px solid #d6e2ef; border-radius:10px; background:#fff; color:inherit; text-decoration:none; }
.qr-status-tile:hover,.qr-status-tile.is-active { border-color:#647f9b; box-shadow:0 0 0 1px #647f9b; }
.qr-status-tile strong { display:block; font-size:1.55rem; line-height:1.2; margin-bottom:5px; }
.qr-status-tile span { font-size:.85rem; }
.qr-status-tile.is-confirmed strong { color:#16734b; }
.qr-status-tile.is-pending strong { color:#b45309; }
.qr-status-tile.is-generated strong { color:#245d91; }
.qr-status-progress { height:8px; background:#e1e8ef; border-radius:8px; overflow:hidden; margin:8px 0; }
.qr-status-progress > span { display:block; height:100%; background:#16734b; }
.qr-filter-card { background:#f6f9fc; border:1px solid #d6e2ef; border-radius:12px; padding:16px; margin:0 0 16px; }
.qr-filter-card h2 { margin:0 0 4px; font-size:1.05rem; }
.qr-filter-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:14px; align-items:start; }
.qr-filter-grid .library-field { margin:0; min-width:0; }
.qr-filter-grid select,.qr-filter-grid input:not([type=checkbox]) { width:100%; min-width:0; }
.qr-filter-footer { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-top:14px; padding-top:12px; border-top:1px solid #d6e2ef; }
.qr-filter-footer label { display:flex; align-items:center; gap:8px; }
.qr-filter-buttons { display:flex; gap:8px; flex-wrap:wrap; }
.qr-filter-summary { margin:12px 0 0; font-weight:600; }
.library-label-sheet.qr-format-24 {
    grid-template-columns: repeat(3, 70mm);
    grid-template-rows: repeat(8, 37mm);
    padding: .5mm 0;
    gap: 0;
}
.library-label-sheet.qr-format-24 .library-sheet-label {
    width: 70mm;
    height: 37mm;
    padding: 3mm 9mm;
}
.library-label-sheet.qr-format-24 .library-sheet-label img {
    width: 22mm;
    height: 22mm;
    flex: 0 0 22mm;
}
.library-sheet-label-text { gap: 1mm; }
.library-sheet-label-text strong { -webkit-line-clamp: 3; }
.library-sheet-label-text .library-label-condition { font-size: 8pt; font-weight: 650; }
@@page { size: A4 portrait; margin: 0; }
@media print {
    html, body { width: 210mm !important; margin: 0 !important; padding: 0 !important; background: white !important; }
    .portal-topbar, .portal-sidebar, .portal-page-breadcrumb, .library-page-head,
    .library-qr-toolbar, .library-label-selection, .library-label-settings, .qr-status-panel, #qr-status-form, #qr-feedback, .library-message, .library-errors, .qr-screen-only { display: none !important; }
    .app, .portal-workspace, .portal-content, .library-page, .library-form-card, .library-label-sheets {
        display: block !important; width: 210mm !important; min-width: 0 !important;
        max-width: none !important; height: auto !important; margin: 0 !important;
        padding: 0 !important; border: 0 !important; box-shadow: none !important;
        background: transparent !important; overflow: visible !important;
    }
    .library-label-sheet {
        margin: 0 !important; box-shadow: none !important;
        break-after: page; page-break-after: always;
    }
    .library-label-sheet:last-child { break-after: auto; page-break-after: auto; }
    .library-sheet-label, .library-sheet-label-empty { border: 0 !important; }
}
</style>
<main class="library-page">
    <div class="library-page-head">
        <div><p class="portal-eyebrow">BIBLIOTHEEK / INVENTARIS</p>
            <h1>QR-codes voor exemplaren</h1>
            <p>Elke QR-code bevat de unieke exemplaarbarcode. Op het A4-etiket staat ook de staat van het exemplaar op het moment van afdrukken. Gebruik een QR-scanner om hetzelfde exemplaar te herkennen bij het uitlenen.</p>
        </div>
        <a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.index', $search ? ['q' => $search] : []) }}">Terug naar catalogus</a>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="library-form-card">
        @php
            $qrTotal=(int)$qrCounts->total;
            $qrConfirmed=(int)$qrCounts->confirmed;
            $qrPending=$qrTotal-$qrConfirmed;
            $qrPercent=$qrTotal ? round(100*$qrConfirmed/$qrTotal) : 0;
            $qrTiles=[
                ['all','Totaal exemplaren',$qrTotal,''],
                ['generated','QR-codes aangemaakt (totaal)',$qrConfirmed+(int)$qrCounts->generated_unconfirmed,'is-generated'],
                ['printed','Etiket bevestigd',$qrConfirmed,'is-confirmed'],
                ['unprinted','Nog te bevestigen',$qrPending,'is-pending'],
                ['generated_unprinted','QR gemaakt, niet bevestigd',(int)$qrCounts->generated_unconfirmed,'is-generated'],
                ['not_generated','Nog geen QR gemaakt',(int)$qrCounts->not_generated,''],
            ];
        @endphp
        <div class="qr-status-panel" style="margin-bottom:20px">
            <h2 style="font-size:1.05rem;margin:0 0 8px">Voortgang QR-etiketten</h2>
            <div class="qr-status-overview">
                @foreach($qrTiles as [$status,$label,$number,$class])
                <a class="qr-status-tile {{ $class }} {{ $qrStatus===$status?'is-active':'' }}" href="{{ route('bibliotheek.books.qr-labels',array_merge(request()->only(['q','book','copy','registrar','today','sort','select']),['qr_status'=>$status])) }}" @if($qrStatus===$status) aria-current="true" @endif>
                    <strong>{{ number_format($number,0,',','.') }}</strong><span>{{ $label }}</span>
                </a>
                @endforeach
            </div>
            <div class="qr-status-progress" role="progressbar" aria-label="Bevestigde QR-etiketten" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $qrPercent }}"><span style="width:{{ $qrPercent }}%"></span></div>
            <p class="library-help" style="margin:0">{{ $qrPercent }}% bevestigd · Tellers volgen de toegepaste gebruiker-, datum- en boekfilters, onafhankelijk van QR-status en batchgrootte. Klik op een teller om die exemplaren te tonen. Een geopend afdrukvenster of download geldt niet als bevestiging.</p>
        </div>
        <div class="library-qr-toolbar">
            <strong id="qr-selection-count">0 geselecteerd</strong>
            <button type="button" class="library-button library-button-secondary" id="qr-refresh">Lijst vernieuwen</button>
            <span class="library-help">{{ $total }} exemplaren voldoen aan de filters.</span>
            <div class="qr-top-actions">
            <button type="button" class="library-button library-button-primary" id="qr-download-zip">Geselecteerde QR-codes downloaden (ZIP)</button>
            <button type="button" class="library-button library-button-secondary" id="qr-print">A4-etiketten afdrukken / PDF opslaan</button>
            </div>
        </div>
        @if($total > 500)
            <p class="library-help qr-screen-only">Er zijn meer dan 500 exemplaren. Om de browser vlot te houden worden maximaal 500 labels per keer gegenereerd. Filter op titel of ISBN in de catalogus om de overige exemplaren afzonderlijk te downloaden.</p>
        @endif
        <div class="library-label-selection">
            <div class="qr-filter-card">
            <h2>1. Exemplaren filteren</h2>
            <p class="library-help">Combineer filters en pas ze toe voordat je etiketten selecteert of afdrukt.</p>
            <form method="get" action="{{ route('bibliotheek.books.qr-labels') }}">
                <div class="qr-filter-grid">
                @if($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
                @if($bookId !== null)<input type="hidden" name="book" value="{{ $bookId }}">@endif
                @if($copyId !== null)<input type="hidden" name="copy" value="{{ $copyId }}">@endif
                @if($mayFilterRegistrar && $hasRegistrar)
                <div class="library-field">
                    <label for="qr-registrar">Geregistreerd door</label>
                    <input id="qr-registrar" name="registrar" list="qr-registrars" value="{{ $registrar }}" placeholder="Alle gebruikers · typ een naam" autocomplete="off">
                    <datalist id="qr-registrars"><option value="Onbekend (geen registratiegebruiker)"></option>@foreach($registrars as $person)<option value="{{ $person }}"></option>@endforeach</datalist>
                    <p class="library-help">Kies de invoerder of ‘Onbekend’ voor exemplaren zonder registratiegebruiker.</p>
                </div>
                @endif
                <div class="library-field">
                    <label for="qr-status-filter">QR-etiketstatus</label>
                    <select id="qr-status-filter" name="qr_status">
                        <option value="all" @selected($qrStatus === 'all')>Alle exemplaren</option>
                        <option value="generated" @selected($qrStatus === 'generated')>QR-codes aangemaakt (alle)</option>
                        <option value="not_generated" @selected($qrStatus === 'not_generated')>QR-code nog niet gemaakt</option>
                        <option value="generated_unprinted" @selected($qrStatus === 'generated_unprinted')>QR gemaakt, etiket niet bevestigd</option>
                        <option value="unprinted" @selected($qrStatus === 'unprinted')>Nog geen etiket bevestigd</option>
                        <option value="printed" @selected($qrStatus === 'printed')>Etiket reeds bevestigd</option>
                    </select>
                </div>
                <div class="library-field">
                    <label for="qr-selection-mode">Welke exemplaren?</label>
                    <select name="select" id="qr-selection-mode">
                        <option value="all" @selected($mode === 'all')>Alle exemplaren in de selectie (max. 500)</option>
                        <option value="next21" @selected($mode === 'next21')>Volgende 21 exemplaren (registratievolgorde)</option>
                        <option value="next24" @selected($mode === 'next24')>Volgende 24 exemplaren (registratievolgorde)</option>
                        <option value="latest5" @selected($mode === 'latest5')>5 laatst toegevoegde exemplaren</option>
                        <option value="selected" @selected($mode === 'selected')>Zelf kiezen uit de lijst (max. 500)</option>
                    </select>
                </div>
                <div class="library-field">
                    <label for="qr-sort">Sortering</label>
                    <select id="qr-sort" name="sort">
                        <option value="title" @selected($sort === 'title')>Titel</option>
                        <option value="registration" @selected($sort === 'registration')>Registratievolgorde (oudste eerst)</option>
                    </select>
                </div>
                </div>
                <div class="qr-filter-footer">
                    <label><input type="checkbox" name="today" value="1" @checked($todayOnly)> Alleen vandaag geregistreerd</label>
                    <div class="qr-filter-buttons">
                        <a class="library-button library-button-secondary" href="{{ route('bibliotheek.books.qr-labels',array_filter(['q'=>$search,'book'=>$bookId,'copy'=>$copyId],fn($value)=>$value!==null && $value!=='')) }}">Filters wissen</a>
                        <button type="submit" class="library-button library-button-primary">Filters toepassen</button>
                    </div>
                </div>
            </form>
            <p class="qr-filter-summary">{{ $total }} passende exemplaren · {{ $copies->count() }} in de huidige selectie @if($registrar !== '') · Geregistreerd door: {{ $registrar }} @endif</p>
            @if($mayFilterRegistrar && !$hasRegistrar)<p class="library-help">De migratie voor registratiegebruikers ontbreekt nog.</p>@endif
            </div>
            <h2 style="font-size:1.05rem;margin:0 0 8px">2. Etiketten selecteren</h2>
            <p class="library-help">{{ $mode === 'latest5' ? 'Gesorteerd op laatst toegevoegd.' : 'Vink alleen de exemplaren aan waarvoor je een QR-etiket wilt maken. Vernieuw de lijst pas nadat je de huidige etiketten hebt verwerkt.' }}</p>
            <div class="library-qr-toolbar">
                <button type="button" class="library-button library-button-secondary" id="qr-select-all">Alles selecteren</button>
                <button type="button" class="library-button library-button-secondary" id="qr-select-none">Alles deselecteren</button>
            </div>
            <div class="library-qr-choices">
                @foreach($copies as $copy)
                    <label class="library-qr-choice">
                        <input class="qr-copy-checkbox" type="checkbox" value="{{ $copy->id }}" checked>
                        <span><strong>{{ $copy->title }}</strong><small>{{ $copy->barcode }} · Staat: {{ ucfirst($copy->condition ?? 'onbekend') }} · {{ $copy->qr_printed_at ? 'Etiket bevestigd' : ($copy->qr_generated_at ? 'QR gemaakt' : 'Nog geen QR gemaakt') }}@if($mayFilterRegistrar && $hasRegistrar) · Door: {{ trim((string)$copy->registered_by) !== '' ? $copy->registered_by : 'Onbekend' }}@endif</small></span>
                    </label>
                @endforeach
            </div>
        </div>
        @if(app(\App\Services\LibraryAccess::class)->has(request(), 'bibliotheek.qr.track'))
            <form method="post" id="qr-status-form" action="{{ route('bibliotheek.books.qr-status') }}"
                onsubmit="return confirm('De geselecteerde exemplaren als voorzien van een fysiek QR-etiket markeren (of die status wissen)?');">
                @csrf
                <input type="hidden" name="printed" id="qr-printed-value" value="1">
                <div id="qr-status-fields"></div>
                <div class="library-qr-toolbar">
                    <button type="submit" class="library-button library-button-secondary" id="qr-mark-printed">Geselecteerde etiketten als afgedrukt markeren</button>
                    <button type="submit" class="library-button library-button-secondary" id="qr-clear-printed">QR-status selectie wissen</button>
                </div>
                <p class="library-help">Bevestig dit pas nadat je de etiketten echt hebt afgedrukt en aangebracht. Downloaden of de afdrukdialoog openen registreert alleen QR gemaakt, niet dat het etiket is aangebracht.</p>
            </form>
        @endif
        <div class="library-field library-label-settings">
            <h2 style="font-size:1.05rem;margin:0 0 8px">3. Afdrukinstellingen</h2>
            <label for="qr-label-format">Etiketformaat</label>
            <select id="qr-label-format">
                <option value="21" @selected($mode !== 'next24')>63,5 × 38,1 mm — 21 etiketten per A4 (3 × 7)</option>
                <option value="24" @selected($mode === 'next24')>70 × 37 mm — 24 etiketten per A4 (3 × 8, zonder tussenruimte)</option>
            </select>
            <label for="qr-start-position" style="margin-top:12px">Eerste etiket op het eerste A4-vel</label>
            <select id="qr-start-position">
                @for($position = 1; $position <= 21; $position++)
                    <option value="{{ $position }}" @selected($position === 1)>Positie {{ $position }} (rij {{ intdiv($position - 1, 3) + 1 }}, kolom {{ ($position - 1) % 3 + 1 }})</option>
                @endfor
            </select>
            <p class="library-help" id="qr-format-description"></p>
            <p class="library-help">Kies bijvoorbeeld positie 8 als de eerste zeven etiketten al gebruikt zijn. Voor het formaat 70 × 37 mm is er geen horizontale marge of tussenruimte; boven en onder blijft 0,5 mm over op A4.</p>
            <p class="library-help">Kies bij het afdrukken A4, schaal 100%, marges 'Geen' en schakel kop- en voetteksten uit. Als je een PDF wilt, kies je 'Opslaan als PDF' als printer. Druk eerst één testvel af op gewoon papier.</p>
        </div>
        <p id="qr-feedback" class="library-help" role="status">QR-codes genereren...</p>
        <div id="qr-sheets" class="library-label-sheets"></div>
        <div class="library-qr-toolbar qr-bottom-actions">
            <strong id="qr-selection-count-bottom">0 geselecteerd</strong>
            <div class="qr-top-actions">
                <button type="button" class="library-button library-button-primary" id="qr-download-zip-bottom">Geselecteerde QR-codes downloaden (ZIP)</button>
                <button type="button" class="library-button library-button-secondary" id="qr-print-bottom">A4-etiketten afdrukken / PDF opslaan</button>
            </div>
            <p id="qr-feedback-bottom" class="library-help" role="status" style="width:100%;margin:0"></p>
        </div>
    </section>
</main>
@endsection
@push('scripts')
<script src="{{ asset('js/vendor/qrcode.js') }}"></script>
<script src="{{ asset('js/vendor/jszip.min.js') }}"></script>
<script src="{{ asset('js/library-qr.js') }}"></script>
<script>
(() => {
    document.getElementById('qr-refresh').addEventListener('click', () => window.location.reload());
    const copies = @json($copies);
    const checks = Array.from(document.querySelectorAll('.qr-copy-checkbox'));
    const generatedEndpoint = @json(route('bibliotheek.books.qr-generated'));
    const mayTrack = @json(app(\App\Services\LibraryAccess::class)->has(request(), 'bibliotheek.qr.track'));
    const csrf = @json(csrf_token());
    async function recordGenerated(copies) {
        if (!copies.length) return;
        if (!mayTrack) throw new Error('Geen recht om QR-status te registreren.');
        const response = await fetch(generatedEndpoint, {
                method: 'POST',
                headers: {'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify({copies: copies.map(item => item.id)})
            });
        if (!response.ok || response.redirected) throw new Error('QR-status opslaan mislukt (HTTP '+response.status+').');
        const result=await response.json();
        if (typeof result.recorded !== 'number') throw new Error('QR-status niet bevestigd door de server.');
    }
    const countElement = document.getElementById('qr-selection-count');
    const statusForm = document.getElementById('qr-status-form');
    if (statusForm) {
        document.getElementById('qr-mark-printed').addEventListener('click', () => {
            document.getElementById('qr-printed-value').value = '1';
        });
        document.getElementById('qr-clear-printed').addEventListener('click', () => {
            document.getElementById('qr-printed-value').value = '0';
        });
        statusForm.addEventListener('submit', event => {
            const selected = selectedCopies();
            if (!selected.length) {
                event.preventDefault();
                return;
            }
            const container = document.getElementById('qr-status-fields');
            container.replaceChildren();
            for (const copy of selected) {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'copies[]';
                field.value = copy.id;
                container.appendChild(field);
            }
        });
    }
    function selectedCopies() {
        const selectedIds = new Set(checks.filter(box => box.checked).map(box => String(box.value)));
        return copies.filter(copy => selectedIds.has(String(copy.id)));
    }
    document.getElementById('qr-select-all').addEventListener('click', () => {
        checks.forEach(box => { box.checked = true; });
        renderSheets();
    });
    document.getElementById('qr-select-none').addEventListener('click', () => {
        checks.forEach(box => { box.checked = false; });
        renderSheets();
    });
    checks.forEach(box => box.addEventListener('change', renderSheets));
    const feedback = document.getElementById('qr-feedback');
    const sheets = document.getElementById('qr-sheets');
    const startPosition = document.getElementById('qr-start-position');
    const format = document.getElementById('qr-label-format');
    const formatDescription = document.getElementById('qr-format-description');
    function updateFormat() {
        const capacity = Number(format.value);
        const previous = Number(startPosition.value) || 1;
        startPosition.replaceChildren();
        for (let i=1;i<=capacity;i++) {
            startPosition.add(new Option('Positie '+i+' (rij '+(Math.floor((i-1)/3)+1)+', kolom '+((i-1)%3+1)+')',String(i)));
        }
        startPosition.value=String(Math.min(previous,capacity));
        formatDescription.textContent=capacity===24?'Etiketten: 70 × 37 mm · 3 kolommen × 8 rijen · 24 per A4.':'Etiketten: 63,5 × 38,1 mm · 3 kolommen × 7 rijen · 21 per A4.';
    }
    function makeLabel(copy) {
        const label = document.createElement('div');
        label.className = 'library-sheet-label';
        const qr = document.createElement('img');
        qr.src = LibraryQr.dataUrl(copy.barcode);
        qr.alt = 'QR-code ' + copy.barcode;
        const text = document.createElement('div');
        text.className = 'library-sheet-label-text';
        const title = document.createElement('strong');
        title.textContent = copy.title || 'Boek';
        title.title = copy.title || '';
        const code = document.createElement('span');
        code.textContent = copy.barcode;
        const condition = document.createElement('span');
        condition.className = 'library-label-condition';
        const conditions = {nieuw:'Nieuw',goed:'Goed',gebruikt:'Gebruikt',beschadigd:'Beschadigd'};
        condition.textContent = 'Staat: ' + (conditions[copy.condition] || 'Onbekend');
        text.append(title, code, condition);
        label.append(qr, text);
        return label;
    }
    function renderSheets() {
        sheets.replaceChildren();
        const offset = Number(startPosition.value) - 1;
        const selected = selectedCopies();
        countElement.textContent = selected.length + ' van ' + copies.length + ' exemplaren geselecteerd';
        document.getElementById('qr-selection-count-bottom').textContent = countElement.textContent;
        const slots = Array(offset).fill(null).concat(selected);
        const capacity = Number(format.value);
        const sheetCount = selected.length ? Math.ceil(slots.length / capacity) : 0;
        for (let page = 0; page < sheetCount; page++) {
            const sheet = document.createElement('div');
            sheet.className = 'library-label-sheet' + (capacity===24?' qr-format-24':'');
            for (let i = 0; i < capacity; i++) {
                const copy = slots[page * capacity + i];
                const slot = copy ? makeLabel(copy) : document.createElement('div');
                if (!copy) slot.className = 'library-sheet-label library-sheet-label-empty';
                sheet.appendChild(slot);
            }
            sheets.appendChild(sheet);
        }
    }
    startPosition.addEventListener('change', () => { if (ready) renderSheets(); });
    let ready = false;
    format.addEventListener('change', () => { updateFormat(); if (ready) renderSheets(); });
    try {
        updateFormat();
        renderSheets();
        ready = true;
        feedback.textContent = copies.length ? 'Selecteer de gewenste exemplaren en download hun QR-codes of print etiketten.' : 'Geen exemplaren gevonden.';
    } catch (error) {
        feedback.textContent = 'QR-codes genereren is mislukt: ' + error.message;
    }
    const bottomFeedback = document.getElementById('qr-feedback-bottom');
    const notify = message => { feedback.textContent = message; bottomFeedback.textContent = message; };
    const printLabels = () => {
        const selected = selectedCopies();
        if (ready && selected.length) {
            void recordGenerated(selected).then(()=>notify('QR-status opgeslagen. Vernieuw de lijst voor actuele tellers.')).catch(error=>notify(error.message));
            window.print();
        } else notify('Selecteer eerst minstens één exemplaar.');
    };
    const downloadButtons = ['qr-download-zip','qr-download-zip-bottom'].map(id=>document.getElementById(id));
    const downloadLabels = async () => {
        if (!ready || !selectedCopies().length) {
            notify('Selecteer eerst minstens één exemplaar.');
            return;
        }
        downloadButtons.forEach(button=>button.disabled=true);
        notify('ZIP-bestand wordt samengesteld...');
        try {
            const selected = selectedCopies();
            await LibraryQr.downloadZip(selected, 'bibliotheek-exemplaren-qr.zip');
            try {
                await recordGenerated(selected);
                notify('ZIP met ' + selected.length + ' QR-codes klaar. Vernieuw de lijst voor actuele tellers.');
            } catch(error) { notify('ZIP klaar, maar '+error.message); }
        } catch (error) {
            notify('Download mislukt: ' + error.message);
        } finally {
            downloadButtons.forEach(button=>button.disabled=false);
        }
    };
    downloadButtons.forEach(button=>button.addEventListener('click',downloadLabels));
    ['qr-print','qr-print-bottom'].forEach(id=>document.getElementById(id).addEventListener('click',printLabels));
})();
</script>
@endpush
