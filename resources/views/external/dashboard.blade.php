@extends('layouts.app')
@section('title',$titles[$section])
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>$titles[$section]]]])
@endsection
@section('content')
<style>
.external-card-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--portal-dashboard-card-gap,16px);margin:var(--portal-dashboard-section-gap,28px) 0;max-width:1100px}
.external-card{display:grid;grid-template-columns:48px minmax(0,1fr) auto;grid-template-rows:auto 1fr;column-gap:16px;row-gap:6px;align-items:start;min-height:125px;background:#fff;border:1px solid #dce5ec;border-radius:14px;padding:20px;text-decoration:none;color:inherit;box-shadow:0 2px 5px #12334a06}
.external-card:hover,.external-card:focus-visible{border-color:#008599;box-shadow:0 4px 15px #12334a12}
.external-card h2{grid-column:2;grid-row:1;font-size:17px;line-height:1.4;margin:0;color:#12365b;align-self:center}
.external-card p{grid-column:2;grid-row:2;margin:0;color:#526b83;font-size:14px;line-height:1.5}
.external-card-icon{grid-column:1;grid-row:1 / 3;display:grid;place-items:center;width:48px;height:48px;background:#e2f4f5;border-radius:12px;color:#007e90}
.external-card-icon svg{width:25px;height:25px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
.external-number{grid-column:3;grid-row:1;font-size:25px;line-height:1.4;color:#12365b;font-variant-numeric:tabular-nums}
.external-card:not(:has(.external-number))::after{content:'→';grid-column:3;grid-row:1;color:#007e90;font-size:20px;align-self:center}
.external-card-overdue{color:#a91e36!important;font-weight:600}
@media(max-width:850px){.external-card-grid{grid-template-columns:1fr}}
@media(max-width:480px){.external-card{padding:14px;column-gap:10px;grid-template-columns:40px minmax(0,1fr) auto}.external-card-icon{width:40px;height:40px}}
.personal-catalog-search{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 18px}
.personal-catalog-search-field{display:flex;align-items:center;flex:1 1 240px;min-width:0;border:1px solid #cbd9e5;border-radius:10px;padding:0 12px;background:#fff}
.personal-catalog-search-field:focus-within{border-color:#008599;box-shadow:0 0 0 2px #00859922}
.personal-catalog-search-field svg{width:20px;height:20px;flex-shrink:0;fill:none;stroke:#526b83;stroke-width:1.7;stroke-linecap:round}
.personal-catalog-search-field input{border:0!important;box-shadow:none!important;width:100%;min-width:0;padding:12px;background:transparent;outline:none}
.personal-catalog-table td{vertical-align:middle}
.personal-catalog-title{color:#12365b;font-weight:700;text-decoration:none;line-height:1.4}
.personal-catalog-title:hover,.personal-catalog-title:focus-visible{color:#007e90;text-decoration:underline}
.personal-catalog-isbn{display:block;font-size:12px;color:#61778b;margin-top:4px}
.personal-catalog-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.personal-catalog-actions form{margin:0}
.personal-catalog-actions .library-button{white-space:nowrap}
.personal-catalog-stock{display:inline-block;font-size:12px;font-weight:600;padding:5px 9px;border-radius:6px;background:#f0f3f6;color:#526b83;white-space:nowrap}
.personal-catalog-stock.is-available{background:#e5f4ef;color:#21694e}
.personal-catalog-feedback{font-size:13px;color:#526b83;margin:0 0 8px;min-height:0}
.personal-catalog-feedback:empty{display:none}
[data-catalog-results][aria-busy=true]{opacity:.65}
.personal-catalog-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px;width:100%;margin-top:4px}
.personal-catalog-filters .library-field{margin:0;min-width:0}
.personal-catalog-filters select{width:100%;min-width:0}
.personal-book-description h2{margin:0 0 12px;font-size:18px;line-height:1.4;color:#12365b}
.personal-book-description .library-description{margin:0;max-width:85ch;line-height:1.75;white-space:pre-line;overflow-wrap:anywhere}
.personal-book-description .library-help{margin:0;line-height:1.5}
</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">{{ $role==='staff'?'MIJN BIBLIOTHEEK':'MIJN PORTAAL' }}</p><h1>{{ $titles[$section] }}</h1>
@if($role==='coaccount')
<p>Portaal van {{ $student->voornaam }} {{ $student->naam }}</p>
@endif
</div></div>

@if(in_array($section,['dashboard','library']))
<div class="external-card-grid">
@if($section==='dashboard' && $can('profile.view'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'profile']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span><h2>{{ $role==='leerling'?'Mijn gegevens':'Leerlinggegevens' }}</h2><p>{{ $profile ?? 'Bekijk je profiel' }}</p></a>
@endif
@if($can('library.view'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'loans']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/></svg></span><strong class="external-number">{{ $loans->count() }}</strong><h2>Mijn uitleningen</h2><p>{{ $loans->filter(fn($loan)=>$loan->due_date < now('Europe/Brussels')->toDateString())->count() }} te laat · Bekijk je inleverdatums.</p></a>
@endif
@if($can('library.catalog.view'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'catalog']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></span><h2>Boekencatalogus</h2><p>Zoek boeken op titel, auteur of ISBN.</p></a>
@endif
@if($can('library.history.view'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'history']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 1 3 6.7M3 12V5m0 7h7m2-5v5l3 2"/></svg></span><h2>Uitleenhistoriek</h2><p>Bekijk eerder ingeleverde boeken.</p></a>
@endif
@if($can('library.reserve'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'reservations']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3h12v18l-6-4-6 4z"/></svg></span><strong class="external-number">{{ $requests->where('request_type','reserve')->where('status','pending')->count() }}</strong><h2>Mijn reserveringen</h2><p>Volg je aanvragen en af te halen boeken op.</p></a>
@endif
@if($can('library.renew.request'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'renewals']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/></svg></span><strong class="external-number">{{ $requests->where('request_type','renew')->where('status','pending')->count() }}</strong><h2>Mijn verlengingsaanvragen</h2><p>Volg aanvragen voor een langere uitleentermijn op.</p></a>
@endif
@if($section==='dashboard' && $can('lvs.view') && $can('incidents.view'))
<a class="external-card" href="{{ route($portalRoute,['section'=>'incidents']) }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span><h2>LVS-meldingen</h2><p>Bekijk vrijgegeven meldingen.</p></a>
@endif
@if($section==='dashboard' && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.view'))
<a class="external-card" href="{{ route('bibliotheek.index') }}"><span class="external-card-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg></span><h2>Bibliotheekbeheer</h2><p>Open de werkruimte voor bibliotheekmedewerkers.</p></a>
@endif
</div>
@endif

@if($section==='profile' && $can('profile.view'))
<section class="library-form-card"><h2>Leerlinggegevens</h2><dl class="lvs-details-grid"><div><dt>Naam</dt><dd>{{ $student->voornaam }} {{ $student->naam }}</dd></div><div><dt>Klas</dt><dd>{{ $profile ?? '—' }}</dd></div></dl></section>
@endif
@if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())<div class="library-errors" role="alert">{{ $errors->first() }}</div>
@endif
@if($section==='incidents' && $incidents!==null)
<section class="library-form-card"><h2>LVS-meldingen</h2>
@forelse($incidents as $incident)<article><strong>{{ $incident->soort }} · {{ $incident->gebeurdop }}</strong><p>{{ $incident->comment }}</p></article>
@empty
<p>Geen vrijgegeven meldingen.</p>
@endforelse
@include('partials.portal-pagination',['paginator'=>$incidents])
</section>
@endif
@if($section==='loans' && $loans!==null)
<section class="library-form-card"><h2>Actuele uitleningen</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Boek</th><th>Inleverdatum</th>
@if($can('library.renew.request'))<th>Actie</th>
@endif
</tr></thead><tbody>
@forelse($loans as $loan)<tr><td>{{ $loan->title }}</td><td>{{ \Illuminate\Support\Carbon::parse($loan->due_date)->format('d/m/Y') }} @if($loan->due_date < now('Europe/Brussels')->toDateString())<strong> · Te laat</strong>
@endif
</td>
@if($can('library.renew.request'))<td><form method="post" action="{{ route($submitRoute) }}">
@csrf
<input type="hidden" name="type" value="renew"><input type="hidden" name="target_id" value="{{ $loan->id }}"><button class="library-button library-button-secondary" >{{ session('portal_preview') ? 'Verlenging testen' : 'Verlenging aanvragen' }}</button></form></td>
@endif
</tr>
@empty
<tr><td colspan="2">Geen openstaande uitleningen.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
@if($section==='history' && $history!==null)
<section class="library-form-card"><h2>Uitleenhistoriek</h2><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Boek</th><th>Ingeleverd</th></tr></thead><tbody>
@forelse($history as $loan)<tr><td>{{ $loan->title }}</td><td>{{ \Illuminate\Support\Carbon::parse($loan->returned_at)->format('d/m/Y') }}</td></tr>
@empty
<tr><td colspan="2">Geen eerdere uitleningen.</td></tr>
@endforelse
</tbody></table></div>
@include('partials.portal-pagination',['paginator'=>$history])</section>
@endif
@if($section==='catalog' && $books!==null)
<section class="library-form-card personal-catalog" data-personal-catalog>
<form method="get" action="{{ route($portalRoute) }}" class="personal-catalog-search" data-catalog-search>
    <input type="hidden" name="section" value="catalog">
    <div class="personal-catalog-search-field">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Zoek op titel, auteur of ISBN..." maxlength="100" aria-label="Boeken zoeken" autocomplete="off">
    </div>
    <button class="library-button library-button-secondary" type="button" data-catalog-clear>Wissen</button>
    <button class="library-button library-button-primary" type="submit">Zoeken</button>
    <div class="personal-catalog-filters">
        @foreach(['category'=>'Genre / categorie','authors'=>'Auteur','publisher'=>'Uitgever','published_year'=>'Uitgavejaar'] as $field=>$label)
        <div class="library-field">
            <label for="catalog-{{ $field }}">{{ $label }}</label>
            <select id="catalog-{{ $field }}" name="{{ $field }}">
                <option value="">Alle</option>
                @foreach($catalogFilters[$field] as $value)
                <option value="{{ $value }}" @selected((string)request($field,'')===(string)$value)>{{ $value }}</option>
                @endforeach
            </select>
        </div>
        @endforeach
        @if($can('library.availability.view'))
        <div class="library-field"><label for="catalog-availability">Beschikbaarheid</label>
            <select id="catalog-availability" name="availability">
                <option value="">Alle boeken</option>
                <option value="available" @selected(request('availability')==='available')>Beschikbaar</option>
                <option value="unavailable" @selected(request('availability')==='unavailable')>Niet beschikbaar</option>
            </select>
        </div>
        @endif
        <div class="library-field"><label for="catalog-sort">Sorteren op</label>
            <select id="catalog-sort" name="sort">
                <option value="title" @selected(request('sort','title')==='title')>Titel (A–Z)</option>
                <option value="author" @selected(request('sort')==='author')>Auteur (A–Z)</option>
                <option value="year" @selected(request('sort')==='year')>Uitgavejaar (nieuwste eerst)</option>
                <option value="recent" @selected(request('sort')==='recent')>Laatst toegevoegd</option>
            </select>
        </div>
    </div>
</form>
<p class="personal-catalog-feedback" data-catalog-feedback role="status" aria-live="polite"></p>
<div data-catalog-results>
@include('external.partials.catalog-results')
</div>
</section>
@endif
@if($section==='book' && $book)
<div class="library-form-actions">
    <a class="library-button library-button-secondary" href="{{ route($portalRoute,array_merge(request()->only(['q','category','authors','publisher','published_year','availability','sort','page']),['section'=>'catalog'])) }}">Terug naar catalogus</a>
    @if($can('library.reserve'))
    <form method="post" action="{{ route($submitRoute) }}">
        @csrf
        <input type="hidden" name="type" value="reserve">
        <input type="hidden" name="target_id" value="{{ $book->id }}">
        <button class="library-button library-button-primary" type="submit">{{ session('portal_preview')?'Reserveren (test)':'Boek reserveren' }}</button>
    </form>
    @endif
</div>
<section class="library-detail-card">
    <div class="library-detail-cover">
        @if($book->cover_url && in_array(strtolower((string)parse_url($book->cover_url,PHP_URL_SCHEME)),['https','http'],true))
        <img src="{{ $book->cover_url }}" alt="Omslag van {{ $book->title }}" referrerpolicy="no-referrer">
        @else
        <span aria-hidden="true">▤</span>
        @endif
    </div>
    <div class="library-detail-data">
        @if($book->subtitle)
        <h2>{{ $book->subtitle }}</h2>
        @endif
        <dl>
            <div><dt>Auteur(s)</dt><dd>{{ $book->authors ?: 'Onbekend' }}</dd></div>
            <div><dt>ISBN</dt><dd>{{ $book->isbn ?: '—' }}</dd></div>
            <div><dt>Uitgever</dt><dd>{{ $book->publisher ?: '—' }}</dd></div>
            <div><dt>Uitgavejaar</dt><dd>{{ $book->published_year ?: '—' }}</dd></div>
            <div><dt>Categorie</dt><dd>{{ $book->category ?: '—' }}</dd></div>
            @if($can('library.availability.view'))
            <div><dt>Beschikbaarheid</dt><dd>{{ $book->available }} beschikbaar</dd></div>
            @endif
        </dl>
            </div>
</section>
<section class="library-form-card personal-book-description" aria-labelledby="book-description-title">
    <h2 id="book-description-title">Over dit boek</h2>
    @if($book->description)
        <p class="library-description">{{ $book->description }}</p>
    @else
        <p class="library-help">Er is nog geen beschrijving beschikbaar.</p>
    @endif
</section>
@endif
@if(in_array($section,['reservations','renewals'],true))
<section class="library-form-card"><h2>{{ $titles[$section] }}</h2>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Boek</th><th>Datum</th><th>Status</th><th>Toelichting</th></tr></thead><tbody>
@forelse($requests as $item)
<tr><td><strong>{{ ($item->request_type==='reserve'?$item->requested_book:$item->renew_book) ?? 'Boek niet beschikbaar' }}</strong></td>
<td>{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d/m/Y') }}</td>
<td><span class="library-pill">{{ $item->status==='approved' && $item->reserved_until && $item->reserved_until < now('Europe/Brussels')->toDateString() ? 'Verlopen' : (['pending'=>'Open','approved'=>'Goedgekeurd','rejected'=>'Geweigerd','fulfilled'=>'Opgehaald','cancelled'=>'Geannuleerd'][$item->status] ?? '') }}</span>
@if($item->reserved_until && $item->status==='approved')
<div>Ophalen uiterlijk {{ \Illuminate\Support\Carbon::parse($item->reserved_until)->format('d/m/Y') }}</div>
@endif
</td><td>{{ $item->decision_note ?? '—' }}</td></tr>
@empty
<tr><td colspan="4">{{ $section==='reservations'?'Je hebt nog geen reserveringen.':'Je hebt nog geen verlengingsaanvragen.' }}</td></tr>
@endforelse
</tbody></table></div></section>
@endif
</main>
@endsection

@push('scripts')
<script src="{{ asset('js/personal-catalog.js') }}?v=2" defer></script>
@endpush
