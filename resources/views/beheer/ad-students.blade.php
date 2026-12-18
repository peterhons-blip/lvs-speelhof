@extends('layouts.app')
@section('title','Active Directory')
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAALBEHEER / LEERLINGEN</p><h1>Active Directory</h1><p>Beheer en synchroniseer leerlingenaccounts tussen LVS en Active Directory.</p></div></div>
    @if(session('success'))<div class="library-message">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @php($adSchool=\App\Services\SchoolContext::id())
    @php($adNightly=\App\Services\NightlyReport::settings($adSchool))
    @php($adScheduled=app()->environment('production') && $ready && $adNightly['ad_enabled'] && \App\Services\SchoolTaskPlan::mayExecute($adSchool,'ad_sync'))
    <style>
    .ad-sync-summary{border:1px solid #dbe3eb;border-radius:12px;background:#fff;padding:18px 22px;margin:18px 0}
    .ad-sync-summary-head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
    .ad-sync-summary-title{display:flex;align-items:center;gap:9px;font-weight:700;font-size:1rem}
    .ad-sync-dot{width:9px;height:9px;border-radius:50%;background:#8593a1;flex-shrink:0}
    .ad-sync-dot.active{background:#187b50}
    .ad-sync-summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:16px 0;padding:14px 0;border-top:1px solid #e5ebf0;border-bottom:1px solid #e5ebf0}
    .ad-sync-summary-grid span{display:block;color:#596b7d;font-size:.8rem;margin-bottom:5px}
    .ad-sync-summary-grid strong{font-size:1rem}
    .ad-sync-summary p{margin:0;color:#596b7d;font-size:.85rem;line-height:1.5}
    @media(max-width:600px){.ad-sync-summary-grid{grid-template-columns:1fr;gap:10px}.ad-sync-summary{padding:14px}}
    </style>
    <section class="ad-sync-summary" aria-label="Status automatische synchronisatie">
        <div class="ad-sync-summary-head">
            <div class="ad-sync-summary-title"><span class="ad-sync-dot {{ $adScheduled?'active':'' }}"></span>{{ $adScheduled?'Automatische synchronisatie ingepland':'Automatische synchronisatie niet actief' }}</div>
            @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
            <a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.index') }}">Geplande taken</a>
            @endif
        </div>
        <div class="ad-sync-summary-grid">
            <div><span>Uitvoeringsmodus</span><strong>{{ !$adScheduled?'Uitgeschakeld':($adNightly['ad_apply']?'Schrijfmodus':'Testmodus (alleen lezen)') }}</strong></div>
            <div><span>Dagelijkse uitvoering</span><strong>{{ $adScheduled?$adNightly['ad_time'].' uur':'—' }}</strong></div>
            <div><span>Maximum wijzigingen per nacht</span><strong>{{ $adScheduled && $adNightly['ad_apply']?(int)$adNightly['ad_limit']:'—' }}</strong></div>
        </div>
        <p>Handmatige testsynchronisaties wijzigen niets. Individuele acties en bulksynchronisaties vereisen expliciete bevestiging. Nachtelijke wijzigingen vereisen een geslaagde, volledige Smartschool-leerlingensynchronisatie.</p>
    </section>
    @if(!$ready)<section class="library-form-card">Voer eerst de AD-instellingenmigratie uit.</section>@else
    <style>
    .ad-tabs{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:7px;border:1px solid #dbe3eb;border-radius:12px;background:#f7f9fb;margin:20px 0;padding:8px}
    .ad-tabs button{font:inherit;font-size:.86rem;font-weight:650;display:flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:10px 12px;border:1px solid transparent;border-radius:8px;background:transparent;color:#53657a;cursor:pointer;line-height:1.35;text-align:left;transition:background .15s,border-color .15s}
    .ad-tabs button svg{width:18px;height:18px;flex-shrink:0;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
    .ad-tabs button:hover{background:#fff;border-color:#dbe3eb;color:#34465b}
    .ad-tabs button[aria-selected="true"]{color:#a00039;border-color:#e4b7c8;background:#fff0f5;box-shadow:0 1px 2px #a0003910}
    .ad-tabs button:focus-visible,.ad-year:focus-within{outline:2px solid #c50046;outline-offset:3px}
    @media(max-width:1100px){.ad-tabs{grid-template-columns:repeat(3,minmax(0,1fr))}}
    @media(max-width:580px){.ad-tabs{grid-template-columns:repeat(2,minmax(0,1fr));gap:5px}.ad-tabs button{justify-content:flex-start;font-size:.82rem}}
    .ad-panel[hidden],#ad-results[hidden],[data-ad-result][hidden]{display:none!important}
    .ad-header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
    .ad-header h2{margin:0 0 6px}
    .ad-header p{margin:0}
    .ad-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:18px 0}
    .ad-metric{border:1px solid #dbe3eb;border-radius:10px;padding:14px 16px;background:#fff;min-width:0}
    .ad-metric span{display:block;color:#53657a;font-size:.84rem;line-height:1.35;font-weight:600}
    .ad-metric strong{display:block;font-size:1.8rem;line-height:1.15;margin:7px 0 0;font-variant-numeric:tabular-nums}
    .ad-metric-good strong{color:#18734d}
    .ad-metric-attention strong{color:#a65a12}
    .ad-split{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:14px 0 0}
    .ad-breakdown{background:#f7f9fb;border:1px solid #e1e7ee;border-radius:10px;padding:14px 16px}
    .ad-breakdown h3{margin:0 0 10px;font-size:.92rem}
    .ad-breakdown dl{margin:0}
    .ad-breakdown dl div{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:8px 0;border-top:1px solid #e1e7ee;font-size:.85rem}
    .ad-breakdown dt{color:#53657a}
    .ad-breakdown dd{margin:0;font-weight:700;font-variant-numeric:tabular-nums}
    .ad-statusline{display:flex;align-items:center;gap:10px;flex-wrap:wrap;color:#53657a;font-size:.85rem}
    .ad-status{display:inline-flex;align-items:center;gap:6px;border:1px solid #dbe3eb;border-radius:999px;padding:4px 10px;font-size:.78rem;font-weight:600}
    .ad-status:before{content:'';width:7px;height:7px;background:#18734d;border-radius:50%}
    .ad-note{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 16px;border:1px solid #dbe3eb;border-radius:10px;margin-bottom:16px;background:#fff}
    .ad-note p{font-size:.84rem;margin:0;color:#53657a;flex:1;min-width:180px}
    .ad-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 20px;margin-top:20px}
    .ad-form-grid .library-field{min-width:0}
    .ad-reset-form{margin:20px 0 16px;padding:18px;border:1px solid #dbe3eb;border-radius:10px;background:#fff;display:grid;gap:16px}
    .ad-reset-form .library-field{display:flex;flex-direction:column;gap:7px;margin:0;min-width:0}
    .ad-reset-form input,.ad-reset-form select{width:100%;min-width:0;box-sizing:border-box}
    .ad-reset-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
    .ad-reset-fields[hidden]{display:none}
    .ad-reset-policy{margin:0;padding:12px 14px;border-radius:8px;background:#f0f7f9;color:#344b5e;line-height:1.55}
    @media(max-width:850px){.ad-reset-fields{grid-template-columns:1fr}}
    .ad-form-grid input,.ad-panel select{width:100%;min-width:0;box-sizing:border-box}
    .ad-panel,.ad-panel .library-form-card{min-width:0;max-width:100%;box-sizing:border-box}
    .ad-panel .library-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:10px 18px;font-size:.88rem;font-weight:650;border-radius:8px;line-height:1.35;white-space:normal;text-align:center;box-sizing:border-box}
    .ad-panel .ad-secondary{background:#fff;color:#34465b;border:1px solid #cbd5e1}
    .ad-panel .ad-secondary:hover{background:#f0f4f8;border-color:#94a3b8}
    .ad-panel .library-button:focus-visible{outline:2px solid #c50046;outline-offset:3px}
    .ad-connection-result{border:1px solid #cce5d8;border-radius:10px;background:#f6fbf8;padding:14px 16px;margin:18px 0;overflow-wrap:anywhere}
    .ad-connection-result h3{margin:0 0 6px;font-size:.95rem;color:#17603f}
    .ad-connection-result p{margin:5px 0;font-size:.85rem;color:#53657a}
    .ad-policy{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}
    .ad-policy span{border:1px solid #dbe3eb;background:#fff;padding:6px 10px;border-radius:6px;font-size:.8rem}
    .ad-action-form{margin:0}
    .ad-option-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
    .ad-option{display:flex;align-items:flex-start;gap:10px;border:1px solid #dbe3eb;border-radius:8px;padding:12px 14px;font-size:.88rem;line-height:1.45;cursor:pointer}
    .ad-option:has(input:checked){background:#fff4f8;border-color:#d58aa6}
    .ad-option input{accent-color:#c50046;flex-shrink:0;margin-top:3px}
    @media(max-width:850px){.ad-option-grid{grid-template-columns:1fr}}
    .ad-identity-choices{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:16px 0 8px}
    .ad-identity-choice{display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:14px;border:1px solid #dbe3eb;border-radius:9px;background:#fff;min-width:0;overflow-wrap:anywhere}
    .ad-identity-choice h4,.ad-identity-choice p{margin:0}.ad-identity-choice p{font-size:.85rem;line-height:1.5}.ad-identity-choice button{margin-top:auto}
    @media(max-width:900px){.ad-identity-choices{grid-template-columns:1fr}}
    .ad-batch-toolbar{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;flex-wrap:wrap;border:1px solid #dbe3eb;border-radius:10px;background:#f7f9fb;padding:16px;margin:20px 0}
    .ad-batch-intro{flex:1 1 240px;min-width:0;align-self:center}.ad-batch-intro p{font-size:.85rem;color:#53657a;margin:5px 0 0}
    .ad-batch-controls{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap}.ad-batch-limit{margin:0;min-width:145px}.ad-batch-limit label{display:block;margin-bottom:6px;font-size:.82rem;font-weight:600}.ad-batch-limit select,.ad-batch-controls .library-button{height:44px;min-height:44px;margin:0;box-sizing:border-box}.ad-batch-limit select{width:100%}
    @media(max-width:580px){.ad-batch-controls{width:100%}.ad-batch-limit{flex:1 1 100%}.ad-batch-controls .library-button{width:100%}}
    .ad-result-status{display:inline-block;font-size:.85rem;font-weight:600;border-radius:6px;padding:4px 8px;background:#edf1f5;color:#53657a}.ad-result-success{background:#e8f5ee;color:#176344}.ad-result-failed,.ad-result-unconfirmed{background:#fdecef;color:#9e2538}
    .ad-token-list{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0}
    .ad-token-list code{font-size:.82rem;background:#f0f4f8;border:1px solid #dbe3eb;padding:4px 7px;border-radius:5px}
    .ad-field-help{font-size:.83rem;color:#53657a;margin:8px 0}
    .ad-actions{flex-wrap:wrap}
    @media(max-width:850px){.ad-form-grid{grid-template-columns:1fr}}
    .ad-scope{border:0;padding:18px 0;margin:8px 0;border-top:1px solid #e1e7ee;min-width:0}
    .ad-scope legend{font-weight:700;font-size:.95rem;padding:0 10px 0 0}
    .ad-scope p{font-size:.85rem;color:#53657a;margin:0 0 12px}
    .ad-years{display:flex;gap:8px;flex-wrap:wrap}
    .ad-year{display:inline-flex;align-items:center;gap:8px;border:1px solid #d5dfe8;border-radius:8px;padding:10px 14px;cursor:pointer;font-size:.9rem;font-weight:600;background:white}
    .ad-year:has(input:checked){border-color:#d58aa6;background:#fff4f8;color:#a00039}
    .ad-year input{accent-color:#c50046;margin:0}
    .ad-advanced{border:1px solid #e1e7ee;border-radius:9px;padding:12px 16px;margin:0 0 20px;background:#f7f9fb}
    .ad-advanced summary{font-size:.88rem;font-weight:600;cursor:pointer}
    .ad-advanced[open] summary{margin-bottom:14px}
    .ad-actions{display:flex;justify-content:flex-end;align-items:center;gap:12px;padding-top:16px;margin-top:12px;border-top:1px solid #e1e7ee}
    .ad-panel select{max-width:100%;width:100%;padding:7px}
    .ad-target{font-weight:600}.ad-dn{margin-top:5px;font-size:.78rem;color:#53657a;overflow-wrap:anywhere;max-width:330px}.ad-dn summary{cursor:pointer}
    @media(max-width:900px){.ad-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media(max-width:580px){.ad-split,.ad-form-grid{grid-template-columns:1fr}.ad-tabs button{padding:9px 10px}.ad-actions{justify-content:flex-start}.ad-metric{padding:12px}}
    </style>
    <nav class="ad-tabs" role="tablist" aria-label="Active Directory beheer">
    @foreach(['overview'=>'Overzicht','manual'=>'Handmatig beheer','batch'=>'Bulksynchronisatie','departures'=>'Uitstroom','history'=>'Historiek','connection'=>'Verbinding','accounts'=>'Accountinstellingen','classes'=>'Klaskoppelingen','identities'=>'Accountkoppelingen'] as $tab=>$label)
    <button type="button" id="ad-tab-{{ $tab }}" role="tab" aria-controls="ad-panel-{{ $tab }}" aria-selected="{{ $tab==='overview'?'true':'false' }}" data-ad-tab="{{ $tab }}">
    <svg viewBox="0 0 24 24" aria-hidden="true">
    @switch($tab)
    @case('overview')<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>@break
    @case('manual')<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 11-5M16 17h6m-3-3v6"/>@break
    @case('batch')<path d="M20 7a9 9 0 0 0-15-2L2 8m0-5v5h5m-3 9a9 9 0 0 0 15 2l3-3m0 5v-5h-5"/>@break
    @case('departures')<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 11-5m3 3h6"/>@break
    @case('history')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
    @case('connection')<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>@break
    @case('accounts')<path d="M12 3l8 3v6c0 5-5 8-8 9-3-1-8-4-8-9V6l8-3z"/><path d="m9 12 2 2 4-4"/>@break
    @case('classes')<path d="M3 7h7l2 2h9v12H3zM3 7V4h7l2 3"/>@break
    @case('identities')<path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2m2 6a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2"/>@break
    @endswitch
    </svg><span>{{ $label }}</span></button>
    @endforeach
    </nav>
    <div id="ad-panel-overview" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-overview">
    <section class="library-form-card">
    <div class="ad-header"><div><h2>Synchronisatieoverzicht</h2><p class="ad-statusline"><strong>{{ $config['server'] }}</strong><span>·</span><span>Leerjaren {{ implode(', ',$config['years']) }}</span></p></div>
    <form method="post" action="{{ route('beheer.ad.preview') }}">@csrf<button class="library-button library-button-primary">Testsynchronisatie starten</button></form></div>
    <div class="ad-split" style="margin-top:16px">
    <div class="ad-breakdown"><h3>1. Verbinding controleren</h3><p>Test de opgeslagen server, het domein, de OU's en de standaard wachtwoordpolicy. Zonder leerlingenvergelijking.</p><form method="post" action="{{ route('beheer.ad.connection') }}">@csrf<button class="library-button ad-secondary">Verbinding testen</button></form></div>
    <div class="ad-breakdown"><h3>2. Testsynchronisatie</h3><p>Bekijk de afwijkingen per leerling. Er wordt niets aangemaakt, verplaatst of verwijderd.</p><p><strong>3. Echte synchronisatie:</strong> individueel of maximaal 100 leerlingen per batch via Bulksynchronisatie.</p></div>
    </div>
    @if($report===null)
    <p style="margin-top:20px">Start een testsynchronisatie om de verschillen tussen LVS en AD te berekenen. Er worden geen wijzigingen uitgevoerd.</p>
    @else
    @php($okCount=collect($report['rows'])->filter(fn($r)=>empty($r['actions']))->count())
    <div class="ad-metrics">
    <div class="ad-metric"><span>Actieve LVS-leerlingen</span><strong>{{ count($report['rows']) }}</strong></div>
    <div class="ad-metric"><span>AD-accounts in bereik</span><strong>{{ $report['ad_count'] }}</strong></div>
    <div class="ad-metric ad-metric-good"><span>Zonder aandachtspunten</span><strong>{{ $okCount }}</strong></div>
    <div class="ad-metric ad-metric-attention"><span>Te controleren</span><strong>{{ count($report['rows'])-$okCount }}</strong></div>
    </div>
    <div class="ad-split">
    <div class="ad-breakdown"><h3>AD-accounts zonder actieve LVS-match</h3><dl>
    <div><dt><a href="#ad-unmatched-former" data-ad-unmatched-link="former">Inactief in LVS (gebruikersnaam komt overeen)</a></dt><dd>{{ $report['former'] }}</dd></div>
    <div><dt><a href="#ad-unmatched-unknown" data-ad-unmatched-link="unknown">Onbekend in LVS</a></dt><dd>{{ $report['unknown'] }}</dd></div>
    <div><dt><strong>Totaal</strong></dt><dd>{{ $report['unmatched'] }}</dd></div>
    </dl></div>
    <div class="ad-breakdown"><h3>Buiten synchronisatiebereik (leerlingen-OU)</h3><dl>
    <div><dt>Andere leerjaren</dt><dd>{{ $report['tichelrij'] }}</dd></div>
    <div><dt>Overige OU's</dt><dd>{{ $report['other_ou'] }}</dd></div>
    <div><dt><strong>Totaal uitgesloten</strong></dt><dd>{{ $report['tichelrij']+$report['other_ou'] }}</dd></div>
    </dl></div>
    </div>
    <section class="ad-breakdown" style="margin-top:16px" aria-label="Onderzoek niet-gekoppelde accounts">
        <h3>AD-accounts onderzoeken</h3>
        <p>Momentopname van de testsynchronisatie. Een ontbrekende actieve match bewijst niet dat een account mag worden geblokkeerd. Er worden hier geen wijzigingen uitgevoerd.</p>
        @if(!isset($report['unmatched_details']))
        <p>Start een nieuwe testsynchronisatie om de accountdetails op te halen.</p>
        @else
        @foreach(['former'=>'Inactief in LVS','unknown'=>'Onbekend in LVS'] as $kind=>$heading)
        @php($investigationRows=collect($report['unmatched_details'])->where('category',$kind))
        <details class="ad-advanced" id="ad-unmatched-{{ $kind }}" style="margin:12px 0">
            <summary>{{ $heading }} ({{ $investigationRows->count() }})</summary>
            @if($kind==='former')<p>De AD-gebruikersnaam komt overeen met een inactieve LVS-leerling. Controleer de identiteit en uitschrijving.</p>@else<p>Geen actieve match en geen overeenkomstige inactieve LVS-gebruikersnaam volgens de huidige vergelijking. Controleer mogelijke naamwijzigingen, andere campussen of historische accounts.</p>@endif
            @if($investigationRows->isEmpty())<p>Geen accounts in deze categorie.</p>@else
            <div class="library-field"><label for="ad-investigation-{{ $kind }}">Zoeken op naam, gebruikersnaam, OU of status</label><input id="ad-investigation-{{ $kind }}" type="search" data-ad-investigation-search="{{ $kind }}" placeholder="Zoek account…"></div>
            <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Naam</th><th>Gebruikersnaam / UPN</th><th>Leerjaar en OU</th><th>AD-status</th></tr></thead><tbody>
            @foreach($investigationRows as $account)
            <tr data-ad-investigation-row="{{ $kind }}"><td>{{ $account['name'] ?: '—' }}</td><td><strong>{{ $account['sam'] }}</strong><br>{{ $account['upn'] ?: '—' }}</td><td>{{ $account['year'] ?: '—' }}<details class="ad-dn"><summary>Volledig OU-pad</summary>{{ $account['dn'] }}</details></td><td><span class="ad-result-status {{ $account['enabled']?'ad-result-success':'ad-result-skipped' }}">{{ $account['enabled']?'Actief':'Uitgeschakeld' }}</span></td></tr>
            @endforeach
            </tbody></table></div>
            @endif
        </details>
        @endforeach
        <script>
        document.querySelectorAll('[data-ad-unmatched-link]').forEach(link=>link.addEventListener('click',()=>{const details=document.getElementById('ad-unmatched-'+link.dataset.adUnmatchedLink);if(details)details.open=true;}));
        document.querySelectorAll('[data-ad-investigation-search]').forEach(input=>input.addEventListener('input',()=>{const term=input.value.trim().toLocaleLowerCase();document.querySelectorAll('[data-ad-investigation-row="'+input.dataset.adInvestigationSearch+'"]').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase().includes(term);});}));
        </script>
        @endif
    </section>
    @endif
    </section>
    </div>
    <div id="ad-panel-connection" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-connection">
    <section class="library-form-card">
        <div class="ad-header"><div><h2>Verbindingsinstellingen</h2><p class="ad-field-help">Configureer de directory en het bereik van deze school.</p></div>
        <form class="ad-action-form" method="post" action="{{ route('beheer.ad.connection') }}">@csrf<button class="library-button ad-secondary">Verbinding testen</button></form></div>
        @if(session('ad_connection.'.$adSchool))
        <div class="ad-connection-result"><h3>Verbinding geslaagd</h3><p>{{ session('ad_connection.'.$adSchool.'.server') }} · {{ session('ad_connection.'.$adSchool.'.time') }}</p>
        <div class="ad-policy"><span>Minimumlengte: <strong>{{ session('ad_connection.'.$adSchool.'.min_length') }} tekens</strong></span><span>Complexiteit: <strong>{{ session('ad_connection.'.$adSchool.'.complexity')?'vereist':'niet vereist' }}</strong></span></div>
        <p>Authenticatie: {{ session('ad_connection.'.$adSchool.'.identity') }}. Standaard domeinpolicy; afwijkende gebruikerspolicies zijn mogelijk.</p></div>
        @endif
        <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
            <input type="hidden" name="ad_tab" value="connection">
            <div class="ad-form-grid">
            @foreach(['server'=>'Domain controller','domain'=>'AD-domein','student_ou'=>'Leerlingen-OU (volledige DN)','group_ou'=>'Groepen-OU (volledige DN)','upn_suffix'=>'UPN-suffix'] as $key=>$label)
            <div class="library-field"><label for="ad-{{ $key }}">{{ $label }}</label><input id="ad-{{ $key }}" name="{{ $key }}" value="{{ $config[$key] }}" required></div>
            @endforeach
            </div>
            <fieldset class="ad-scope"><legend>Authenticatie</legend>
            <p>Gebruik een afzonderlijk serviceaccount met gedelegeerde rechten. Schrijfoperaties vereisen dit account.</p>
            <div class="ad-form-grid">
            <div class="library-field"><label for="ad-auth">Authenticatiemethode</label><select name="auth_mode" id="ad-auth"><option value="windows" @selected($config['auth_mode']==='windows')>Windows-identiteit (lezen)</option><option value="service" @selected($config['auth_mode']==='service')>AD-serviceaccount</option></select></div>
            <div class="library-field"><label for="ad-service-user">Serviceaccount</label><input id="ad-service-user" name="service_username" value="{{ $config['service_username'] }}" placeholder="atheneum\svc-lvs-ad" autocomplete="off"></div>
            <div class="library-field"><label for="ad-service-password">Serviceaccountwachtwoord</label><input id="ad-service-password" name="service_password" type="password" autocomplete="new-password" placeholder="{{ !empty($config['service_password_set'])?'Ingesteld — leeg laten om te behouden':'Nog niet ingesteld' }}"><p class="ad-field-help">Versleuteld opgeslagen. Nooit teruggetoond.</p></div>
            </div></fieldset>
            <fieldset class="ad-scope"><legend>Leerjaren binnen deze school</legend>
            <p>Alleen geselecteerde leerjaren worden meegenomen in de vergelijking met AD.</p>
            <div class="ad-years">
            @foreach(range(1,7) as $year)<label class="ad-year"><input type="checkbox" name="years[]" value="{{ $year }}" @checked(in_array($year,$config['years'],true))> {{ $year }}{{ $year===1?'ste':'de' }}</label>@endforeach
            </div></fieldset>
            <div class="library-field"><label for="ad-archive">Archief-OU (volledige DN)</label><input id="ad-archive" name="archive_ou" value="{{ $config['archive_ou']??'' }}"><p class="library-help">Eigen OU voor uitgeschreven leerlingen. Laat leeg voor de voorgestelde aparte archief-OU; maak die aan in AD vóór archivering.</p></div>
            @if($config['change_password'])<input type="hidden" name="change_password" value="1">@endif
            <details class="ad-advanced"><summary>Geavanceerde klaskoppelingen (optioneel)</summary><div class="library-field"><label for="ad-map">Afwijkende klaskoppelingen</label><textarea id="ad-map" name="class_map" rows="5">{{ json_encode((object)$config['class_map'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</textarea><p class="library-help">Standaard: klas 3 EL → OU=3 EL,OU=3de onder Leerlingen; klasgroep 3 EL onder Groepen. Afwijking: {"3 EL":{"ou":"volledige DN","group":"groepsnaam"}}.</p></div></details>
            <div class="ad-actions"><button type="submit" class="library-button library-button-primary">Instellingen opslaan</button></div>
        </form>
    </section>
    </div>
    <div id="ad-panel-accounts" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-accounts">
    <section class="library-form-card"><h2>Accountinstellingen</h2><p>Deze instellingen worden nog niet toegepast op Active Directory.</p>
    <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
    <input type="hidden" name="ad_tab" value="accounts">
    @foreach(['server','domain','student_ou','group_ou'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $config[$key]??'' }}">@endforeach
    @foreach($config['years'] as $year)<input type="hidden" name="years[]" value="{{ $year }}">@endforeach
    <input type="hidden" name="class_map" value="{{ json_encode((object)$config['class_map']) }}">
    <div class="library-field"><label for="ad-upn">UPN-suffix</label><input id="ad-upn" name="upn_suffix" value="{{ $config['upn_suffix'] }}" required></div>
            <div class="library-field"><label for="ad-password">Initieel wachtwoord of wachtwoordsjabloon</label><input id="ad-password" name="initial_password" type="text" autocomplete="off" spellcheck="false" autocapitalize="off" placeholder="{{ $passwordSet?'Ingesteld — leeg laten om te behouden':'Nog niet ingesteld' }}" maxlength="128"><p class="library-help">De nieuwe invoer is zichtbaar. Een eerder opgeslagen sjabloon wordt niet teruggestuurd naar de browser. Beschikbare variabelen:</p><div class="ad-token-list">
            @foreach(\App\Services\AdPasswordTemplate::TOKENS as $token)<code>{{ $token }}</code> @endforeach
            </div><p class="ad-field-help">Je kunt ook uitsluitend &lt;gebruikersnaam&gt; gebruiken. Dit is voorspelbaar; een willekeurig tijdelijk wachtwoord is veiliger. De geldende AD-policy wordt bij toekomstige accountaanmaak gecontroleerd.</p></div>
    <fieldset class="ad-scope"><legend>Accountopties</legend>
    <p>Standaardwaarden voor toekomstige nieuwe accounts. Bestaande accounts worden alleen na voorbereiding en expliciete bevestiging aangepast.</p>
    <div class="ad-option-grid">
    @foreach(['change_password'=>'Wachtwoord wijzigen bij volgende aanmelding','cannot_change_password'=>'Gebruiker kan wachtwoord niet wijzigen','password_never_expires'=>'Wachtwoord verloopt nooit','account_enabled'=>'Nieuw account onmiddellijk actief'] as $key=>$label)
    <label class="ad-option"><input type="checkbox" name="{{ $key }}" value="1" @checked($config[$key])><span>{{ $label }}</span></label>
    @endforeach
    <label class="ad-option"><input type="checkbox" name="check_password_options" value="1" @checked($config['check_password_options'])><span>Wachtwoordopties ook bij bestaande leerlingenaccounts controleren en corrigeren (na bevestiging van synchronisatie). Bestaande wachtwoorden worden niet gereset.</span></label>
    </div>
    <p class="ad-field-help">Beschrijving wordt automatisch gevuld met dezelfde variabele naam als de weergavenaam: voornaam + achternaam.</p>
    <div class="library-field" style="margin-top:16px"><label for="ad-expiry">Account verloopt op</label><input id="ad-expiry" type="date" name="account_expiry" value="{{ $config['account_expiry'] }}"><p class="ad-field-help">Leeg laten als het account nooit mag verlopen.</p></div>
    <p class="ad-field-help">Omkeerbare wachtwoordversleuteling blijft uitgeschakeld. Verplicht wijzigen bij eerste aanmelding kan niet samen met nooit verlopen of niet kunnen wijzigen.</p>
    </fieldset>
    <fieldset class="ad-scope"><legend>Organisatiegegevens</legend>
    <p>Standaard AD-attributen voor deze school.</p>
    <div class="ad-form-grid">
    @foreach(['title'=>'Functie','department'=>'Afdeling','company'=>'Bedrijf'] as $key=>$label)
    <div class="library-field"><label for="ad-org-{{ $key }}">{{ $label }}</label><input id="ad-org-{{ $key }}" name="{{ $key }}" value="{{ $config[$key] }}" maxlength="64"></div>
    @endforeach
    </div>
    <label class="ad-option"><input type="checkbox" name="check_organization" value="1" @checked($config['check_organization'])><span>Functie, afdeling, bedrijf en de automatisch bepaalde beschrijving van bestaande accounts controleren en corrigeren na expliciete bevestiging</span></label>
    </fieldset>
    <fieldset class="ad-scope"><legend>Groepslidmaatschappen</legend>
    <div class="ad-breakdown"><dl><div><dt>Klasgroep</dt><dd>Automatisch volgens LVS-klas</dd></div><div><dt>Primaire groep</dt><dd>Domain Users</dd></div><div><dt>Overige bestaande groepen</dt><dd>Behouden</dd></div></dl></div>
    <p class="ad-field-help">De testsynchronisatie houdt rekening met rechtstreekse en indirecte klaslidmaatschappen. Er worden geen groepen gewijzigd.</p>
    </fieldset>

    <p>Gebruikersnaam: Smartschool-gebruikersnaam. Weergavenaam: Voornaam Familienaam. Mailattribuut: leeg. Bestaande wachtwoorden blijven ongewijzigd.</p>
    <div class="ad-actions"><button class="library-button library-button-primary">Accountinstellingen opslaan</button></div></form></section>
    </div>
    <div id="ad-panel-classes" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-classes">
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <section class="library-form-card"><h2>AD-klasstructuur controleren en herstellen</h2><p>Ontbrekende standaard klas-OU's en beveiligingsgroepen per klas, niet per leerling. Afwijkende klaskoppelingen en ontbrekende leerjaar-OU's worden niet automatisch aangemaakt.</p>
    <form method="post" action="{{ route('beheer.ad.structure') }}">@csrf<div class="ad-actions"><button class="library-button ad-secondary">Ontbrekende structuur voorbereiden</button></div></form>
    @if(isset($structure))
    @if($structure['status']==='preview')
    <h3>{{ count($structure['plan']) }} ontbrekende onderdelen</h3>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Klas</th><th>Actie</th><th>Locatie</th></tr></thead><tbody>@foreach($structure['plan'] as $item)<tr><td>{{ $item['class'] }}</td><td>{{ $item['kind']==='ou'?'Klas-OU aanmaken':'Beveiligingsgroep aanmaken' }}</td><td style="overflow-wrap:anywhere">{{ $item['path'] }}</td></tr>@endforeach</tbody></table></div>
    @foreach($structure['blocked'] as $item)<p>{{ $item['class'] }} — {{ $item['reason'] }}</p>@endforeach
    @if(count($structure['plan'])>0 && count($structure['plan'])<=50)<form method="post" action="{{ route('beheer.ad.structure') }}" onsubmit="return confirm('Alle getoonde ontbrekende onderdelen aanmaken in AD?')">@csrf<input type="hidden" name="confirm" value="1"><input type="hidden" name="token" value="{{ $structureToken }}"><div class="ad-actions"><button class="library-button library-button-primary">Ontbrekende onderdelen aanmaken</button></div></form>@endif
    @elseif($structure['status']==='success')<p role="status">{{ count($structure['done']) }} onderdelen aangemaakt en gecontroleerd. Start een nieuwe testsynchronisatie.</p>
    @else<p role="alert">Structuuractie niet voltooid: {{ $structure['stage']??'onbekend' }} · {{ $structure['error_type']??'' }}. {{ count($structure['done']??[]) }} onderdelen bevestigd. Controleer AD voor je opnieuw start.</p>@endif
    @endif
    </section>@endif
    @if($report===null)
    <section class="library-form-card"><h2>Klaskoppelingen</h2><p>Haal de bestaande OU's en groepen op om de klaskoppelingen te beheren.</p>
    <form method="post" action="{{ route('beheer.ad.preview') }}">@csrf<input type="hidden" name="ad_tab" value="classes"><button class="library-button library-button-primary">OU's en groepen ophalen</button></form></section>
    @else
    @php($differences=collect($report['rows'])->filter(fn($row)=>count($row['actions'])>0))
    <section class="library-form-card"><h2>Klaskoppelingen</h2>
    <p>Laat beide velden op automatisch staan als klasnaam, OU en groep overeenkomen. Kies bij afwijkingen een bestaande OU en leerlingengroep. LK-groepen en leerjaargroepen zijn uitgesloten.</p>
    <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
    <input type="hidden" name="ad_tab" value="classes">
    @foreach(['server','domain','student_ou','group_ou','upn_suffix','archive_ou'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $config[$key] }}">@endforeach
    @if($config['change_password'])<input type="hidden" name="change_password" value="1">@endif
    @foreach($config['years'] as $year)<input type="hidden" name="years[]" value="{{ $year }}">@endforeach
    <input type="hidden" name="class_map" value="{{ json_encode((object)$config['class_map']) }}">
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>LVS-klas</th><th>AD-klas-OU</th><th>AD-klasgroep</th></tr></thead><tbody>
    @foreach($report['classes'] as $i=>$class)
    @php($mapping=$config['class_map'][$class]??[])
    <tr><td>{{ $class }}<input type="hidden" name="mapping[{{ $i }}][class]" value="{{ $class }}"></td>
    <td><select name="mapping[{{ $i }}][ou]"><option value="">Automatisch</option>
    @foreach($report['ous'] as $ou)
    @if(preg_match('/^OU=[1-7][^,]+,OU=[1-7]de,/i',$ou))
    <option value="{{ $ou }}" @selected(strcasecmp($mapping['ou']??'',$ou)===0)>{{ $ou }}</option>
    @endif
    @endforeach
    @if(isset($mapping['ou']) && !in_array($mapping['ou'],$report['ous']))<option selected value="{{ $mapping['ou'] }}">Niet gevonden: {{ $mapping['ou'] }}</option>@endif
    </select></td>
    <td><select name="mapping[{{ $i }}][group]"><option value="">Automatisch</option>
    @foreach($report['class_groups'] as $group)<option value="{{ $group }}" @selected(strcasecmp($mapping['group']??'',$group)===0)>{{ $group }}</option>@endforeach
    @if(isset($mapping['group']) && !in_array($mapping['group'],$report['class_groups']))<option selected value="{{ $mapping['group'] }}">Niet gevonden: {{ $mapping['group'] }}</option>@endif
    </select></td></tr>
    @endforeach
    </tbody></table></div><div class="ad-actions"><button class="library-button library-button-primary">Klaskoppelingen opslaan</button></div></form></section>
    @endif
    </div>
    @if($report!==null)
    <section id="ad-results" class="library-form-card"><h2>Resultaat testsynchronisatie</h2><p>Momentopname: {{ now()->format('d/m/Y H:i:s') }} · {{ $report['domain_accounts'] }} accounts in het AD-domein gecontroleerd · Geen AD-wijzigingen uitgevoerd.</p>
    <p>{{ count($report['rows']) }} actieve LVS-leerlingen · {{ $report['ad_count'] }} AD-accounts binnen schoolbereik · {{ $differences->count() }} met aandachtspunten · {{ $report['unmatched'] }} AD-accounts binnen schoolbereik zonder actieve LVS-match (geen actie). Andere leerjaren en overige OU's zijn uitgesloten.</p>
    <div class="ad-form-grid"><div class="library-field"><label for="ad-search">Zoeken</label><input id="ad-search" type="search" placeholder="Naam, gebruikersnaam of klas"></div><div class="library-field"><label for="ad-filter">Type aandachtspunt</label><select id="ad-filter"><option value="">Alle aandachtspunten</option>@foreach(['Account niet gevonden'=>'Account ontbreekt','lange gebruikersnaam'=>'Lange gebruikersnaam','OU controleren'=>'Verkeerde OU','Klaslidmaatschap'=>'Klaslidmaatschap','Oude klasgroep'=>'Oude klasgroep','Klas-OU ontbreekt'=>'Ontbrekende OU','Klasgroep ontbreekt'=>'Ontbrekende groep','Handmatige controle'=>'Handmatige controle','uitgeschakeld'=>'Uitgeschakeld','buiten schoolbereik'=>'Buiten bereik','Campusovergang'=>'Campusovergang Tichelrij → Speelhof','Mogelijk bestaand'=>'Mogelijke accountkoppeling','wijkt af'=>'Organisatiegegevens'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div></div><p id="ad-visible-count" aria-live="polite"></p>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Gebruikersnaam</th><th>Klas</th><th>Doel-OU en groep</th><th>Controle</th></tr></thead><tbody>
    @foreach($differences as $row)<tr data-ad-result data-issues="{{ implode(' · ',$row['actions']) }}"><td>{{ $row['name'] }}</td><td>{{ $row['username'] }}</td><td>{{ $row['class'] }}</td><td><span class="ad-target">{{ $row['group'] ?: 'Niet bepaald' }}</span>@if($row['target'])<details class="ad-dn"><summary>OU-pad bekijken</summary>{{ $row['target'] }}</details>@endif</td><td>{{ implode(' · ',$row['actions']) }}
    @foreach($row['candidates']??[] as $candidate)
    <div class="ad-breakdown" style="margin-top:8px"><strong>{{ $candidate['name'] }} · {{ $candidate['sam'] }}</strong><p>{{ $candidate['upn'] }}<br>AD-klas: <strong>{{ preg_match('/,OU=([^,]+),OU=[1-7]de,/i',$candidate['dn'],$adClass)?$adClass[1]:'Onbekend' }}</strong> · LVS-klas: <strong>{{ $row['class'] }}</strong></p><details class="ad-dn"><summary>Huidige OU</summary>{{ $candidate['dn'] }}</details>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && in_array(\App\Services\AdStudentPreview::campusYear($candidate['dn'],$config['student_ou']),[1,2,3,4,5,6,7],true))
    <form method="post" action="{{ route('beheer.ad.link') }}" onsubmit="return event.submitter?.value==='exclude' || confirm('Bevestig dat dit dezelfde leerling is. Alleen de LVS-koppeling wordt opgeslagen.')">@csrf<input type="hidden" name="student_id" value="{{ $row['id'] }}"><input type="hidden" name="guid" value="{{ $candidate['guid'] }}"><div class="ad-identity-choices">
    <div class="ad-identity-choice"><h4>Andere leerling (naamgenoot)</h4><p><strong>{{ $candidate['sam'] }}</strong> blijft ongewijzigd in AD ({{ $adClass[1]??'huidige OU' }}).</p><p>Een nieuw account <strong>{{ $row['username'] }}</strong> in <strong>{{ $row['class'] }}</strong> kan daarna worden voorbereid, als alle controles slagen.</p><button class="library-button ad-secondary" name="decision" value="exclude" onclick="return confirm('Naamgenoot registreren? Het bestaande AD-account blijft ongewijzigd.')">Naamgenoot registreren</button></div>
    <div class="ad-identity-choice"><h4>Zelfde leerling</h4><p>Koppel <strong>{{ $row['username'] }}</strong> aan bestaand AD-account <strong>{{ $candidate['sam'] }}</strong>.</p><p>Bij een later goedgekeurde synchronisatie kan dit account naar <strong>{{ $row['class'] }}</strong> worden verplaatst. De bestaande gebruikersnaam en het wachtwoord blijven behouden. Campusovergangen vereisen afzonderlijke toestemming via Handmatig beheer of Geplande taken.</p><button class="library-button ad-secondary" name="decision" value="link">Bestaand account koppelen</button></div>
    </div><p class="ad-field-help">Beide keuzes registreren alleen een beslissing in LVS. Er wordt nu niets aangemaakt, verplaatst of gewijzigd in AD. Bij twijfel: kies nog niets.</p></form>
    @endif</div>
    @endforeach
    </td></tr>@endforeach
    </tbody></table></div></section>
    @endif
    <div id="ad-panel-manual" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-manual">
    <section class="library-form-card"><h2>Handmatig beheer</h2>
    <p>Test één bestaande LVS-leerling. Verplaatsen gebruikt altijd de actuele LVS-klas; er wordt geen klas in LVS gewijzigd. Alleen een ICT-coördinator kan deze acties bevestigen.</p>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.manual') }}">@csrf
    @php($manualStudents=\App\Services\AdManualStudent::students($config))
    @php($manualSelectedId=(int)($data['student_id']??session('ad_manual_student.'.$adSchool,0)))
    @if($manualStudents->isEmpty())<p class="ad-field-help">{{ empty($config['years'])?'Selecteer eerst leerjaren onder Verbinding en bewaar de instellingen.':'Geen actieve leerlingen gevonden in de ingestelde leerjaren. Controleer de klassen en leerlingensynchronisatie.' }}</p>@endif
    <div class="library-field"><label for="ad-manual-student">Leerling</label><select required name="student_id" id="ad-manual-student"><option value="">Selecteer leerling</option>
    @foreach($manualStudents as $student)<option value="{{ $student->id }}" @selected((int)$student->id===$manualSelectedId)>{{ $student->naam }} {{ $student->voornaam }} · {{ $student->klasnaam }} · {{ $student->gebruikersnaam }}</option>@endforeach
    </select></div>
    <div class="ad-actions"><button class="library-button ad-secondary" name="operation" value="reset_password">Wachtwoord resetten testen</button><button class="library-button ad-secondary" name="operation" value="move">Verplaats naar LVS-klas testen</button><button class="library-button ad-secondary" name="operation" value="transfer" @disabled($adSchool!==1)>Campusovergang testen</button><button class="library-button library-button-primary" name="operation" value="create">Toevoegen aan AD testen</button></div></form>
    <details class="ad-advanced" style="margin-top:20px"><summary>Nieuw account handmatig invoeren (zonder LVS-leerling)</summary>
    <p class="ad-field-help">Maakt alleen een AD-account aan, geen leerling in LVS. Dit account zal bij een volgende testsynchronisatie als onbekend worden weergegeven.</p>
    <form method="post" action="{{ route('beheer.ad.manual') }}">@csrf
    <input type="hidden" name="student_id" value="0"><input type="hidden" name="operation" value="create">
    <div class="ad-form-grid">
    <div class="library-field"><label for="ad-new-first">Voornaam</label><input id="ad-new-first" name="first" required maxlength="64"></div>
    <div class="library-field"><label for="ad-new-last">Familienaam</label><input id="ad-new-last" name="last" required maxlength="64"></div>
    <div class="library-field"><label for="ad-new-username">Gebruikersnaam</label><input id="ad-new-username" name="username" required maxlength="20" pattern="[a-zA-Z0-9._-]+" autocomplete="off"></div>
    <div class="library-field"><label for="ad-new-class">Klas</label><select id="ad-new-class" name="class_id" required><option value="">Selecteer klas</option>@foreach(\App\Services\AdManualStudent::classes($config) as $class)<option value="{{ $class->id }}">{{ $class->klasnaam }}</option>@endforeach</select></div>
    </div><div class="ad-actions"><button class="library-button library-button-primary">Handmatig account testen</button></div></form></details>
    @if(isset($manual))
        @if($manual['status']==='preview')
        @if(!empty($manual['restore_transfer']))<p><strong>Bij bevestiging wordt het gearchiveerde AD-account van Tichelrij opnieuw geactiveerd in Speelhof.</strong></p>@endif
        <div class="ad-breakdown" id="ad-manual-result"><h3>{{ $data['operation']==='reset_password'?'Wachtwoordreset (nog niets uitgevoerd)':'Voorgestelde wijziging (nog niets uitgevoerd)' }}</h3><dl>
        @foreach(($data['operation']==='reset_password'?['name'=>'Leerling','username'=>'AD-gebruikersnaam','upn'=>'AD-UPN','source'=>'Huidige locatie']:['name'=>'Leerling','username'=>'Gebruikersnaam','upn'=>'UPN','source'=>'Huidige locatie','target'=>'Doel-OU','group'=>'Klasgroep']) as $key=>$label)<div><dt>{{ $label }}</dt><dd style="overflow-wrap:anywhere">{{ $manual[$key]?:'—' }}</dd></div>@endforeach
        @if($data['operation']!=='reset_password')<div><dt>Oude rechtstreekse klasgroepen verwijderen</dt><dd>{{ implode('; ',$manual['remove'])?:'Geen' }}</dd></div>@endif</dl>
        @if($data['operation']==='reset_password')<p><strong>{{ !empty($manual['identity_linked'])?'Bestaande accountkoppeling':'Unieke overeenkomst gecontroleerd' }}</strong> · AD-naam: {{ $manual['ad_name']??'—' }}. Kies hieronder het gewenste nieuwe wachtwoord voor dit AD-account. Het oude wachtwoord werkt niet meer. Er worden geen accounts aangemaakt of klasgroepen aangepast. Bevestiging is vijf minuten geldig.</p>@else<p>Bevestigen voert een echte wijziging uit. Persoonlijke groepen blijven behouden. Bij een campusovergang wordt de klasgroep die exact overeenkomt met de oorspronkelijke klas-OU verwijderd. Andere groepen blijven behouden. Bevestiging is vijf minuten geldig.</p>@endif
        <form method="post" action="{{ route('beheer.ad.manual') }}" onsubmit="return confirm('Echte wijziging in Active Directory uitvoeren voor deze leerling?')">@csrf
        <input type="hidden" name="student_id" value="{{ $data['student_id'] }}"><input type="hidden" name="operation" value="{{ $data['operation'] }}">@if((int)$data['student_id']===0)@foreach(['first','last','username','class_id'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $data[$field] }}">@endforeach @endif<input type="hidden" name="token" value="{{ $manual['token'] }}"><input type="hidden" name="confirm" value="1">
        @if($data['operation']==='reset_password')
        @php($resetPolicy=$manual['password_policy']??null)
        <div class="ad-reset-form">
            @if($resetPolicy)
            <p class="ad-reset-policy"><strong>{{ ($resetPolicy['source']??'')==='account'?'Wachtwoordbeleid voor dit account':'Standaard AD-domeinbeleid' }}</strong><br>
                Minimaal {{ (int)$resetPolicy['minimum_length'] }} tekens · Complexiteit {{ $resetPolicy['complexity']?'verplicht':'niet verplicht' }}.
                AD controleert ook eventuele overige beleidsregels.
            </p>
            @endif
            <div class="library-field"><label for="ad-reset-mode">Nieuw wachtwoord</label>
                <select id="ad-reset-mode" name="password_mode"><option value="template" @disabled(!$passwordSet)>Gebruik ingesteld wachtwoordsjabloon</option><option value="custom" @selected(!$passwordSet)>Eigen wachtwoord instellen</option></select>
            </div>
            <div id="ad-reset-custom-fields" class="ad-reset-fields">
                <div class="library-field"><label for="ad-reset-password">Eigen wachtwoord</label><input id="ad-reset-password" name="password" type="password" autocomplete="new-password" minlength="{{ max(1,(int)($resetPolicy['minimum_length']??1)) }}" maxlength="128"></div>
                <div class="library-field"><label for="ad-reset-confirm">Herhaal wachtwoord</label><input id="ad-reset-confirm" name="password_confirmation" type="password" autocomplete="new-password" minlength="{{ max(1,(int)($resetPolicy['minimum_length']??1)) }}" maxlength="128"></div>
            </div>
            <p class="ad-field-help" style="margin:0">Gebruik bij voorkeur een langer, uniek wachtwoord. Het wordt niet bewaard of opnieuw getoond.</p>
        </div>
        @endif
        <div class="ad-actions"><button class="library-button library-button-primary">Bevestigen en uitvoeren</button></div></form></div>
        @elseif($manual['status']==='success')<p role="status">AD-wijziging uitgevoerd en gecontroleerd.</p>
        @else @if($data['operation']==='reset_password' && ($manual['reason']??'')==='password_length')<p role="alert">Het wachtwoord moet minimaal {{ (int)($manual['password_policy']['minimum_length']??1) }} tekens bevatten. Er is niets gewijzigd in AD. Start de wachtwoordtest opnieuw.</p>@elseif($data['operation']==='reset_password' && empty($data['confirm']) && ($manual['stage']??'')==='preflight')<p role="alert">Geen betrouwbare AD-wachtwoordreset voorbereid. Controleer de gebruikersnaam, naam en campus-OU. Bij een afwijkende of dubbele identiteit: gebruik Accountkoppelingen. Er is niets gewijzigd.</p>@else<p role="alert">Actie niet voltooid (fase: {{ $manual['stage']??'onbekend' }}). Mogelijk zijn deelwijzigingen uitgevoerd. Controleer AD en voer eerst opnieuw een test uit.</p>@endif @if(isset($manual['error_type']))<div class="ad-breakdown"><h3>Technische diagnose</h3><dl>@foreach(['error_type'=>'Fouttype','category'=>'Categorie','error_id'=>'PowerShell fout-ID','hresult'=>'HRESULT'] as $key=>$label)<div><dt>{{ $label }}</dt><dd style="overflow-wrap:anywhere">{{ $manual[$key]??'—' }}</dd></div>@endforeach</dl></div>@endif @endif
    @endif
    @endif
    </section></div>
    <div id="ad-panel-batch" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-batch">
    <section class="library-form-card"><h2>Bulksynchronisatie</h2>
    <p>Campusovergangen kunnen afzonderlijk in bulk, individueel of automatisch via Geplande taken. Kies maximaal 100 geschikte leerlingen per uitvoering. Alleen ontbrekende accounts aanmaken en klas-OU of klasgroep corrigeren. Geen blokkeringen, verwijderingen of wachtwoordresets bij bestaande accounts.</p>
    @if(!\Illuminate\Support\Facades\Schema::hasTable('ad_batch_history'))
    <p>Voer eerst de migratie voor AD-bulkhistoriek uit.</p>
    @elseif(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.batch') }}">@csrf
    <div class="ad-batch-toolbar">
        <div class="ad-batch-intro"><strong>Nieuwe synchronisatie voorbereiden</strong><p>Kies het maximum aantal leerlingen. Bij grotere aantallen kan de controle enkele minuten duren. Je bevestigt de wijzigingen pas daarna.</p></div>
        <div class="ad-batch-controls"><div class="library-field ad-batch-limit"><label for="ad-batch-limit">Aantal leerlingen</label><select id="ad-batch-limit" name="limit">@foreach([5,10,25,50,100] as $limit)<option value="{{ $limit }}" @selected((int)($batchLimit??session('ad_batch_limit.'.$adSchool,5))===$limit)>{{ $limit }} leerlingen</option>@endforeach</select></div><button type="submit" class="library-button library-button-primary">Leerlingen voorbereiden</button></div>
    </div></form>
    <form method="post" action="{{ route('beheer.ad.batch') }}">@csrf
        <input type="hidden" name="batch_type" value="transfer"><input type="hidden" name="limit" value="100">
        <div class="ad-batch-toolbar" style="margin-top:12px"><div class="ad-batch-intro"><strong>Campusovergangen Tichelrij → Speelhof</strong><p>Bereid uitsluitend campusovergangen voor. Bestaande accounts en wachtwoorden blijven behouden.</p></div><div class="ad-batch-controls"><button type="submit" class="library-button ad-secondary" @disabled($adSchool!==1)>Campusovergangen voorbereiden</button></div></div>
    </form>
    <div id="ad-live-progress" hidden role="status" aria-live="polite" class="ad-breakdown" style="margin:12px 0"><strong id="ad-progress-text">AD-controle starten…</strong><progress id="ad-progress-bar" style="display:block;width:100%;margin-top:8px"></progress><p>Laat dit venster open tot het resultaat verschijnt.</p></div>
    @if(isset($batch))
    @if(!$batchDone)
    <h3>{{ ($batchType??'standard')==='transfer'?'Voorgestelde campusovergangen':'Voorgestelde acties' }} — nog niets uitgevoerd</h3>
    <div class="ad-breakdown" style="margin:16px 0"><h3>Alle aandachtspunten per categorie</h3><p>Ook leerlingen buiten de gekozen batch staan hieronder.</p>
    @foreach($batchCategories as $category=>$rows)
    <details class="ad-advanced" style="margin:8px 0"><summary>{{ $category }} ({{ count($rows) }})</summary>
    @if($category==='Campusovergangen' && ($batchType??'standard')!=='transfer')<form method="post" action="{{ route('beheer.ad.batch') }}" style="margin:12px 0">@csrf<input type="hidden" name="batch_type" value="transfer"><input type="hidden" name="limit" value="100"><button type="submit" class="library-button ad-secondary" @disabled($adSchool!==1)>Campusovergangen voorbereiden</button></form>@endif
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Klas</th><th>Aandachtspunt</th></tr></thead><tbody>
    @foreach($rows as $row)<tr><td>{{ $row['name'] }}<br>{{ $row['username'] }}</td><td>{{ $row['class'] }}</td><td>{{ implode(' · ',$row['actions']) }}
    @foreach($row['candidates']??[] as $candidate)<div class="ad-breakdown"><strong>{{ $candidate['name'] }} · {{ $candidate['sam'] }}</strong><p>{{ $candidate['upn'] }}<br>AD-klas: <strong>{{ preg_match('/,OU=([^,]+),OU=[1-7]de,/i',$candidate['dn'],$adClass)?$adClass[1]:'Onbekend' }}</strong> · LVS-klas: <strong>{{ $row['class'] }}</strong></p><details class="ad-dn"><summary>Huidige OU</summary>{{ $candidate['dn'] }}</details>
    @if(in_array(\App\Services\AdStudentPreview::campusYear($candidate['dn'],$config['student_ou']),[1,2,3,4,5,6,7],true))
    <form method="post" action="{{ route('beheer.ad.link') }}" onsubmit="return event.submitter?.value==='exclude' || confirm('Bevestig dat dit dezelfde leerling is. Alleen de LVS-koppeling wordt opgeslagen.')">@csrf<input type="hidden" name="student_id" value="{{ $row['id'] }}"><input type="hidden" name="guid" value="{{ $candidate['guid'] }}"><div class="ad-identity-choices">
    <div class="ad-identity-choice"><h4>Andere leerling (naamgenoot)</h4><p><strong>{{ $candidate['sam'] }}</strong> blijft ongewijzigd in AD ({{ $adClass[1]??'huidige OU' }}).</p><p>Een nieuw account <strong>{{ $row['username'] }}</strong> in <strong>{{ $row['class'] }}</strong> kan daarna worden voorbereid, als alle controles slagen.</p><button class="library-button ad-secondary" name="decision" value="exclude" onclick="return confirm('Naamgenoot registreren? Het bestaande AD-account blijft ongewijzigd.')">Naamgenoot registreren</button></div>
    <div class="ad-identity-choice"><h4>Zelfde leerling</h4><p>Koppel <strong>{{ $row['username'] }}</strong> aan bestaand AD-account <strong>{{ $candidate['sam'] }}</strong>.</p><p>Bij een later goedgekeurde synchronisatie kan dit account naar <strong>{{ $row['class'] }}</strong> worden verplaatst. De bestaande gebruikersnaam en het wachtwoord blijven behouden. Campusovergangen vereisen afzonderlijke toestemming via Handmatig beheer of Geplande taken.</p><button class="library-button ad-secondary" name="decision" value="link">Bestaand account koppelen</button></div>
    </div><p class="ad-field-help">Beide keuzes registreren alleen een beslissing in LVS. Er wordt nu niets aangemaakt, verplaatst of gewijzigd in AD. Bij twijfel: kies nog niets.</p></form>
    @endif</div>@endforeach
    </td></tr>@endforeach
    </tbody></table></div></details>@endforeach</div>
    <p>{{ $eligibleCount }} mogelijke kandidaten · {{ $attempts }} gecontroleerd · {{ count($batch) }} van maximaal {{ $batchLimit }} voorbereid.</p>
    @if($batchDiagnostics)<details class="ad-advanced" open><summary>Afgewezen kandidaten ({{ count($batchDiagnostics) }})</summary><dl>@foreach($batchDiagnostics as $item)<div><dt>{{ $item['name'] }}</dt><dd style="overflow-wrap:anywhere">{{ $item['reason'] }}</dd></div>@endforeach</dl></details>@endif
    @if(count($batch)<$batchLimit && $nextOffset<$eligibleCount)<p class="ad-field-help">Niet alle kandidaten konden binnen het controlebudget worden voorbereid. Je kunt deze selectie uitvoeren of de volgende kandidaten controleren.</p>@endif
    @if($nextOffset<$eligibleCount)<form method="post" action="{{ route('beheer.ad.batch') }}">@csrf<input type="hidden" name="batch_type" value="{{ $batchType??'standard' }}"><input type="hidden" name="offset" value="{{ $nextOffset }}"><input type="hidden" name="limit" value="{{ $batchLimit }}"><button class="library-button ad-secondary">Volgende kandidaten controleren</button></form>@endif
    @if(!$batch)<p>{{ $eligibleCount===0?'Geen kandidaten binnen de toegestane acties.':'Geen van de gecontroleerde kandidaten is goedgekeurd.' }}</p>
    @else
    <form method="post" action="{{ route('beheer.ad.batch') }}" onsubmit="return confirm('Echte AD-wijzigingen uitvoeren voor de geselecteerde leerlingen?')">@csrf
    <input type="hidden" name="confirm" value="1"><input type="hidden" name="token" value="{{ $batchToken }}">
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Uitvoeren</th><th>Leerling</th><th>Actie</th><th>Doel en klasgroep</th><th>Oude groepen</th></tr></thead><tbody>
    @foreach($batch as $item)<tr><td><input type="checkbox" name="selected[]" value="{{ $item['id'] }}" checked aria-label="Leerling selecteren"></td><td>{{ $item['plan']['name'] }}<br>{{ $item['plan']['username'] }}</td><td>{{ $item['action_label']??(['create'=>'Account aanmaken','move'=>'AD-account corrigeren','password_options'=>'Wachtwoordopties corrigeren','transfer'=>'Campusovergang'][$item['operation']]??$item['operation']) }}</td><td>{{ $item['plan']['group'] ?: 'Geen klaswijziging' }}@if(!empty($item['plan']['password_options']))<p>Wijzigen bij aanmelding: {{ $item['plan']['change_password']?'Aan':'Uit' }} · Verloopt nooit: {{ $item['plan']['never_expires']?'Aan':'Uit' }}</p>@endif @if(!empty($item['plan']['organization']))<p>Organisatiegegevens na uitvoering: {{ collect($item['plan']['organization'])->map(fn($value,$key)=>(['title'=>'Functie','department'=>'Afdeling','company'=>'Bedrijf','description'=>'Beschrijving'][$key]??$key).': '.($value!==''?$value:'(leeg)'))->implode(' · ') }}</p>@endif<details class="ad-dn"><summary>OU-pad</summary>@if($item['operation']==='transfer')<p>Van: {{ $item['plan']['source'] }}</p>@endif Naar: {{ $item['plan']['target'] }}</details></td><td>{{ implode('; ',$item['plan']['remove'])?:'Geen' }}</td></tr>@endforeach
    </tbody></table></div><p>Bevestiging vijf minuten geldig. Stopt bij de eerste fout.</p><div class="ad-actions"><button class="library-button library-button-primary">{{ ($batchType??'standard')==='transfer'?'Geselecteerde campusovergangen uitvoeren':'Geselecteerde acties uitvoeren' }}</button></div></form>
    @endif
    @else
    <h3>Uitvoeringsresultaat</h3>
    <div class="ad-breakdown" style="margin:12px 0"><strong>{{ collect($batch)->where('result.status','success')->count() }} geslaagd</strong> · {{ collect($batch)->whereIn('result.status',['failed','unconfirmed'])->count() }} mislukt of niet bevestigd · {{ collect($batch)->where('result.status','skipped')->count() }} niet uitgevoerd</div>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Actie</th><th>Resultaat</th><th>Fase en diagnose</th></tr></thead><tbody>
    @foreach($batch as $item)
    @php($status=$item['result']['status'])
    <tr><td>{{ $item['plan']['name'] }}</td><td>{{ ['create'=>'Aanmaken','move'=>'AD-accountcorrectie','password_options'=>'Wachtwoordopties corrigeren','transfer'=>'Campusovergang'][$item['operation']]??$item['operation'] }}</td>
    <td><span class="ad-result-status ad-result-{{ $status }}">{{ ['success'=>'Geslaagd','failed'=>'Mislukt','unconfirmed'=>'Niet bevestigd','skipped'=>'Niet uitgevoerd'][$status]??$status }}</span></td>
    <td>{{ ['verify'=>'Gecontroleerd in AD','move'=>'Account verplaatsen','create'=>'Account aanmaken','password'=>'Wachtwoord instellen','account options'=>'Accountopties instellen','group'=>'Klasgroep toevoegen','add group'=>'Klasgroep toevoegen','remove old group'=>'Oude klasgroep verwijderen','preflight'=>'Voorcontrole','process'=>'PowerShell-uitvoering','exception'=>'Technische fout'][$item['result']['stage']??'']??($item['result']['stage']??'—') }}
    @if(in_array($status,['failed','unconfirmed'],true))
    <details open class="ad-dn"><summary>Technische diagnose</summary><dl>@foreach(['error_type'=>'Fouttype','category'=>'Categorie','error_id'=>'PowerShell fout-ID','hresult'=>'HRESULT'] as $key=>$label)@if(isset($item['result'][$key]))<dt>{{ $label }}</dt><dd style="overflow-wrap:anywhere">{{ $item['result'][$key] }}</dd>@endif @endforeach</dl><p>Oorspronkelijke locatie: {{ $item['plan']['source']?:'—' }}</p><p>Doel: {{ $item['plan']['target'] }}</p></details>
    @endif</td></tr>@endforeach
    </tbody></table></div><p>Voer opnieuw een testsynchronisatie uit. Bij fouten zijn deelwijzigingen mogelijk. Controleer het mislukte account voordat je de actie opnieuw uitvoert.</p>
    @endif
    @endif
    @endif
    </section></div>
    <div id="ad-panel-identities" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-identities">
    <section class="library-form-card"><h2>Accountkoppelingen en naamgenoten</h2><p>Opgeslagen beslissingen. Ongedaan maken wijzigt alleen LVS, niet Active Directory. Reeds uitgevoerde AD-verplaatsingen worden niet teruggedraaid.</p>
    @if(\Illuminate\Support\Facades\Schema::hasTable('ad_identity_exclusions') && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    @foreach(['link'=>'ad_student_links','exclusion'=>'ad_identity_exclusions'] as $kind=>$table)
    <h3>{{ $kind==='link'?'Gekoppelde accounts':'Bevestigde naamgenoten' }}</h3>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>AD ObjectGUID</th><th>Datum</th><th>Actie</th></tr></thead><tbody>
    @forelse(\Illuminate\Support\Facades\DB::table($table.' as a')->leftJoin('leerlingen as l',function($join){$join->on('l.id','=','a.student_id')->where('l.schoolid',\App\Services\SchoolContext::id());})->where('a.school_id',$adSchool)->where('a.domain',strtolower($config['domain']))->orderByDesc('a.id')->get(['a.*','l.voornaam','l.naam','l.gebruikersnaam']) as $entry)
    <tr><td>{{ trim($entry->voornaam.' '.$entry->naam) ?: 'Leerling #'.$entry->student_id }}<br>{{ $entry->gebruikersnaam }}</td><td style="overflow-wrap:anywhere">{{ $entry->object_guid }}</td><td>{{ $entry->created_at }}</td><td><form method="post" action="{{ route('beheer.ad.undoIdentity') }}" onsubmit="return confirm('Deze opgeslagen beslissing ongedaan maken?')">@csrf<input type="hidden" name="student_id" value="{{ $entry->student_id }}"><input type="hidden" name="guid" value="{{ $entry->object_guid }}"><input type="hidden" name="kind" value="{{ $kind }}"><button class="library-button ad-secondary">Ongedaan maken</button></form></td></tr>
    @empty<tr><td colspan="4">Nog geen beslissingen.</td></tr>@endforelse
    </tbody></table></div>
    @endforeach @endif
    </section></div>
    <div id="ad-panel-departures" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-departures" hidden>
    @if(\Illuminate\Support\Facades\Schema::hasTable('ad_departure_tracking'))
    <section class="library-form-card ad-departures">
    @php($departures=\Illuminate\Support\Facades\DB::table('ad_departure_tracking as d')->leftJoin('leerlingen as l',function($join){$join->on('d.student_id','=','l.id')->where('l.schoolid',\App\Services\SchoolContext::id());})->where('d.school_id',$adSchool)->orderBy('l.naam')->orderBy('l.voornaam')->orderBy('d.username')->limit(500)->get(['d.*','l.voornaam','l.naam']))
    @php($departureLabels=['pending'=>'In wachttijd','disabled'=>'Uitgeschakeld','archived'=>'Gearchiveerd','deleted'=>'Verwijderd','returned'=>'Teruggekeerd','reactivated'=>'Opnieuw actief','cancelled'=>'Niet langer uitgeschreven','review'=>'Te controleren','unconfirmed'=>'Niet bevestigd'])
    <style>
    .ad-departures .ad-header{align-items:center}
    .ad-departures .ad-metrics{margin:18px 0}
    .ad-departure-tools{display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap;margin:16px 0}
    .ad-departure-tools .library-field{flex:1;min-width:170px;margin:0}
    .ad-departure-tools .ad-departure-count{font-size:.85rem;color:#596b7d;padding:8px 0}
    .ad-departure-table td{vertical-align:middle}
    .ad-departure-table tr[hidden]{display:none!important}
    .ad-departure-table td:first-child strong{display:block}
    .ad-departure-sub{display:block;color:#596b7d;font-size:.8rem;margin-top:3px}
    .ad-departure-table td:last-child,.ad-departure-table th:last-child{text-align:right}
    .ad-departure-table .library-button{white-space:normal;line-height:1.3;font-size:.82rem;padding:8px 12px;min-height:34px}
    .ad-departure-table .ad-delete{border:1px solid #dcb4bc;background:#fff;color:#9e2538}
    .ad-departure-table .ad-delete:hover{background:#fdecef}
    .ad-result-pending,.ad-result-review{background:#fff3dc;color:#80520e}
    </style>
    <div class="ad-header"><div><h2>Uitgeschreven en terugkerende leerlingen</h2><p>Beheer de uitstroom en opvolging van gekoppelde AD-accounts.</p></div>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.departureRegister') }}">@csrf<button class="library-button ad-secondary">Inactieve leerlingen controleren en registreren</button></form>
    @endif</div>
    <p class="ad-field-help">Registreren wijzigt niets in AD. Archiveren blokkeert het account en verplaatst het naar de ingestelde archief-OU. Verwijderen is definitief. Terugkerende leerlingen kunnen via de geplande taak opnieuw geactiveerd worden indien die optie is ingeschakeld.</p>
    <div class="ad-metrics">
    <div class="ad-metric"><span>Te archiveren</span><strong>{{ $departures->whereIn('status',['pending','disabled'])->count() }}</strong></div>
    <div class="ad-metric ad-metric-good"><span>Gearchiveerd</span><strong>{{ $departures->where('status','archived')->count() }}</strong></div>
    <div class="ad-metric ad-metric-attention"><span>Opvolging vereist</span><strong>{{ $departures->whereIn('status',['returned','review','unconfirmed'])->count() }}</strong></div>
    <div class="ad-metric"><span>Verwijderd</span><strong>{{ $departures->where('status','deleted')->count() }}</strong></div>
    </div>
    @if(\Illuminate\Support\Facades\Schema::hasTable('ad_unknown_accounts'))
    <section class="ad-breakdown" style="margin:18px 0">
    <div class="ad-header"><div><h3>Onbekende AD-accounts</h3><p>Historische accounts zonder LVS-match. Uitsluitend handmatig beheer.</p></div>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.unknownAccounts') }}">@csrf<button class="library-button ad-secondary" name="operation" value="scan">Onbekende accounts controleren</button></form>
    @endif</div>
    @if(session()->has('ad_unknown_inventory'))
    @php($unknownRows=collect(session('ad_unknown_inventory.'.$adSchool,[])))
    <p class="ad-field-help">Laatste aanmelding is gebaseerd op lastLogonTimestamp en kan achterlopen. Geen datum betekent niet noodzakelijk dat nooit werd aangemeld. Een unieke inactieve naamovereenkomst binnen deze school kan handmatig worden gearchiveerd. Actieve leerlingen, andere campussen en conflicterende koppelingen blijven geblokkeerd.</p>
    <div class="ad-departure-tools"><div class="library-field"><label for="ad-unknown-filter">Status</label><select id="ad-unknown-filter"><option value="new">Nog te beoordelen</option><option value="all">Alle accounts</option><option value="keep">Behouden</option><option value="ignore">Genegeerd</option><option value="archived">Gearchiveerd</option><option value="unconfirmed">Niet bevestigd</option></select></div><div class="library-field"><label for="ad-unknown-search">Zoeken</label><input id="ad-unknown-search" type="search" placeholder="Naam of gebruikersnaam"></div></div>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form id="ad-unknown-form" method="post" action="{{ route('beheer.ad.unknownAccounts') }}">@csrf
    <div class="ad-departure-tools"><label><input type="checkbox" id="ad-unknown-all"> Zichtbare accounts selecteren (max. 25)</label><strong id="ad-unknown-count">0 geselecteerd</strong>
    @foreach(['archive'=>'Archiveren','keep'=>'Behouden','ignore'=>'Negeren','reset'=>'Beslissing wissen','delete'=>'Definitief verwijderen'] as $op=>$label)
    <button type="submit" class="library-button ad-secondary {{ $op==='delete'?'ad-delete':'' }}" name="operation" value="{{ $op }}" data-unknown-action disabled>{{ $label }}</button>
    @endforeach</div></form>
    @endif
    <div class="library-table-wrap"><table class="library-table ad-departure-table"><thead><tr><th>Selectie</th><th>Account</th><th>AD-gegevens</th><th>Activiteit</th><th>Beslissing / controle</th></tr></thead><tbody>
    @forelse($unknownRows as $u)
    <tr data-unknown-row data-status="{{ $u['status'] }}"><td>@if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')<input type="checkbox" form="ad-unknown-form" name="ids[]" value="{{ $u['guid'] }}" data-unknown-check data-allowed="{{ $u['allowed']?'1':'0' }}" data-status="{{ $u['status'] }}" aria-label="Selecteer {{ $u['sam'] }}">@endif</td>
    <td><strong>{{ $u['name'] }}</strong><span class="ad-departure-sub">{{ $u['sam'] }} · {{ $u['upn'] }}</span></td>
    <td>{{ $u['enabled']?'Actief':'Uitgeschakeld' }} · {{ $u['year']?'Leerjaar '.$u['year']:'Archief' }}<details class="ad-dn"><summary>OU-pad</summary>{{ $u['dn'] }}</details></td>
    <td>Aangemaakt: {{ is_string($u['created']??null) && $u['created']!==''?$u['created']:'Onbekend' }}<span class="ad-departure-sub">Laatste aanmelding: {{ is_string($u['last_logon']??null) && $u['last_logon']!==''?$u['last_logon']:'Onbekend' }}</span></td>
    <td><span class="ad-result-status">{{ ['new'=>'Te beoordelen','keep'=>'Behouden','ignore'=>'Genegeerd','archived'=>'Gearchiveerd','unconfirmed'=>'Niet bevestigd'][$u['status']]??$u['status'] }}</span>@if($u['reasons'])<p class="ad-field-help">{{ implode(' · ',$u['reasons']) }}</p>@endif @if($u['matches'])<p class="ad-field-help">{{ implode(' · ',$u['matches']) }}</p>@endif</td></tr>
    @empty<tr><td colspan="5">Geen onbekende accounts gevonden.</td></tr>@endforelse
    </tbody></table></div>
    <script>
    (()=>{const rows=[...document.querySelectorAll('[data-unknown-row]')],checks=[...document.querySelectorAll('[data-unknown-check]')],filter=document.getElementById('ad-unknown-filter'),search=document.getElementById('ad-unknown-search'),all=document.getElementById('ad-unknown-all'),form=document.getElementById('ad-unknown-form');if(!filter||!search)return;
    const picked=()=>checks.filter(c=>c.checked),can=(c,op)=>op==='delete'?c.dataset.status==='archived'&&c.dataset.allowed==='1':op==='archive'?['new','keep','ignore','unconfirmed'].includes(c.dataset.status)&&c.dataset.allowed==='1':op==='reset'?['new','keep','ignore','unconfirmed'].includes(c.dataset.status):['new','keep','ignore'].includes(c.dataset.status);
    const refresh=()=>{const sel=picked();checks.forEach(c=>c.disabled=c.closest('tr').hidden||(!c.checked&&sel.length>=25));if(!all)return;document.getElementById('ad-unknown-count').textContent=sel.length+' geselecteerd';document.querySelectorAll('[data-unknown-action]').forEach(b=>b.disabled=!sel.length||!sel.every(c=>can(c,b.value)));const visible=checks.filter(c=>!c.closest('tr').hidden);all.checked=visible.length>0&&visible.every(c=>c.checked);all.indeterminate=sel.length>0&&!all.checked;};
    const apply=()=>{rows.forEach(r=>{r.hidden=(filter.value!=='all'&&r.dataset.status!==filter.value)||!r.textContent.toLowerCase().includes(search.value.trim().toLowerCase());if(r.hidden){const c=r.querySelector('[data-unknown-check]');if(c)c.checked=false;}});refresh();};
    checks.forEach(c=>c.addEventListener('change',refresh));if(all)all.addEventListener('change',()=>{const selected=all.checked;checks.forEach(c=>c.checked=false);if(selected)checks.filter(c=>!c.closest('tr').hidden).slice(0,25).forEach(c=>c.checked=true);refresh();});
    if(form)form.addEventListener('submit',e=>{const op=e.submitter?.value,sel=picked();if(!sel.length||!sel.every(c=>can(c,op))||(op==='delete'&&!confirm('De geselecteerde onbekende AD-accounts definitief verwijderen?')))e.preventDefault();});
    filter.addEventListener('change',apply);search.addEventListener('input',apply);apply();})();
    </script>
    @else<p>Start een controle om de onbekende accounts op te halen.</p>@endif
    </section>
    @endif
    @if(session()->has('ad_departure_exceptions'))
    @php($exceptions=session('ad_departure_exceptions.'.$adSchool,[]))
    <details class="ad-advanced" @if(count($exceptions)) open @endif>
    <summary>Identiteit te bevestigen ({{ count($exceptions) }})</summary>
    <p>Vergelijk beide identiteiten. Alleen een unieke inactieve LVS-leerling zonder conflicten kan handmatig gekoppeld en gearchiveerd worden. Onbekende accounts worden hier niet verwerkt.</p>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>LVS (inactief)</th><th>Active Directory</th><th>Reden</th><th>Actie</th></tr></thead><tbody>
    @forelse($exceptions as $candidate)
    <tr><td><strong>{{ $candidate['lvs_name'] }}</strong><br>{{ $candidate['sam'] }}</td><td><strong>{{ $candidate['ad_name'] }}</strong><br>{{ $candidate['upn'] }}<details class="ad-dn"><summary>OU-pad</summary>{{ $candidate['dn'] }}</details></td><td>{{ implode(' · ',$candidate['reasons']) }}</td><td>
    @if($candidate['allowed'] && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.departureResolve') }}">@csrf<input type="hidden" name="student_id" value="{{ $candidate['id'] }}"><input type="hidden" name="guid" value="{{ $candidate['guid'] }}"><button type="submit" class="library-button ad-secondary">Koppelen en archiveren</button></form>
    @else<span class="ad-result-status ad-result-review">Conflict oplossen</span>@endif
    </td></tr>
    @empty<tr><td colspan="4">Geen uitzonderingen gevonden.</td></tr>@endforelse
    </tbody></table></div></details>
    @endif
    <div class="ad-departure-tools">
        <div class="library-field"><label for="ad-departure-search">Leerling zoeken</label><input id="ad-departure-search" type="search" placeholder="Naam of gebruikersnaam"></div>
        <div class="library-field"><label for="ad-departure-status">Status</label><select id="ad-departure-status"><option value="">Alle statussen</option>@foreach($departureLabels as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        <strong class="ad-departure-count" id="ad-departure-count">{{ $departures->count() }} resultaten</strong>
    </div>
    @php($canDeparture=app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    @if($canDeparture)
    <form id="ad-departure-bulk" method="post" action="{{ route('beheer.ad.departure') }}">@csrf</form>
    <div class="ad-departure-tools" aria-label="Bulkacties">
        <label><input id="ad-departure-all" type="checkbox"> Zichtbare geschikte leerlingen selecteren (max. 50)</label>
        <strong id="ad-departure-selected">0 geselecteerd</strong>
        <button form="ad-departure-bulk" type="submit" name="operation" value="archive" id="ad-departure-archive" class="library-button ad-secondary" disabled>Geselecteerde archiveren</button>
        <button form="ad-departure-bulk" type="submit" name="operation" value="delete" id="ad-departure-delete" class="library-button ad-delete" disabled>Geselecteerde definitief verwijderen</button>
    </div>
    @endif
    <div class="library-table-wrap"><table class="library-table ad-departure-table"><thead><tr>@if($canDeparture)<th scope="col">Selectie</th>@endif<th>Leerling</th><th>Status</th><th>Vastgesteld</th><th>Controles</th><th>Actie</th></tr></thead><tbody>
    @forelse($departures as $entry)
    <tr data-ad-departure-row data-status="{{ $entry->status }}">@if($canDeparture)<td>@if(in_array($entry->status,['pending','disabled','archived'],true))<input form="ad-departure-bulk" type="checkbox" name="ids[]" value="{{ $entry->id }}" data-departure-check data-operation="{{ $entry->status==='archived'?'delete':'archive' }}" aria-label="Selecteer {{ $entry->username }}">@endif</td>@endif<td><strong>{{ trim($entry->voornaam.' '.$entry->naam) ?: $entry->username }}</strong><span class="ad-departure-sub">{{ $entry->username }}</span></td>
    <td><span class="ad-result-status ad-result-{{ ['archived'=>'success','returned'=>'review','deleted'=>'skipped','disabled'=>'pending'][$entry->status]??$entry->status }}">{{ $departureLabels[$entry->status]??$entry->status }}</span></td>
    <td>{{ \Illuminate\Support\Carbon::parse($entry->first_seen)->format('d/m/Y') }}<span class="ad-departure-sub">Laatste: {{ \Illuminate\Support\Carbon::parse($entry->last_seen)->format('d/m/Y') }}</span></td>
    <td>{{ $entry->observations }}</td><td>
    @if(in_array($entry->status,['pending','disabled','archived'],true) && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    <form method="post" action="{{ route('beheer.ad.departure') }}">@csrf
    <input type="hidden" name="id" value="{{ $entry->id }}"><input type="hidden" name="operation" value="{{ $entry->status==='archived'?'delete':'archive' }}">
    <button type="submit" class="library-button ad-secondary {{ $entry->status==='archived'?'ad-delete':'' }}">{{ $entry->status==='archived'?'Definitief verwijderen':'Archiveren' }}</button></form>
    @else<span class="ad-departure-sub">—</span>@endif
    </td></tr>
    @empty<tr><td colspan="{{ $canDeparture?6:5 }}">Nog geen vaststellingen. Controleer en registreer eerst de inactieve leerlingen.</td></tr>@endforelse
    </tbody></table></div>
    <p id="ad-departure-empty" hidden>Geen resultaten voor deze selectie.</p>
    <p class="ad-field-help">Overzicht van maximaal 500 geregistreerde leerlingen.</p>
    <script>
    (()=>{const search=document.getElementById('ad-departure-search'),status=document.getElementById('ad-departure-status'),rows=[...document.querySelectorAll('[data-ad-departure-row]')];if(!search||!status)return;
    const checks=[...document.querySelectorAll('[data-departure-check]')],all=document.getElementById('ad-departure-all'),form=document.getElementById('ad-departure-bulk'),archive=document.getElementById('ad-departure-archive'),remove=document.getElementById('ad-departure-delete');
    const chosen=()=>checks.filter(c=>c.checked),visible=()=>checks.filter(c=>!c.closest('tr').hidden);
    const refresh=()=>{if(!all)return;const selected=chosen(),op=selected[0]?.dataset.operation;checks.forEach(c=>c.disabled=c.closest('tr').hidden||(!c.checked&&((op&&c.dataset.operation!==op)||selected.length>=50)));archive.disabled=!selected.length||op!=='archive';remove.disabled=!selected.length||op!=='delete';document.getElementById('ad-departure-selected').textContent=selected.length+' geselecteerd';const eligible=visible().filter(c=>!op||c.dataset.operation===op);all.checked=eligible.length>0&&eligible.every(c=>c.checked);all.indeterminate=selected.length>0&&!all.checked;};
    const filter=()=>{const q=search.value.trim().toLocaleLowerCase();let count=0;rows.forEach(row=>{const show=(!status.value||row.dataset.status===status.value)&&row.textContent.toLocaleLowerCase().includes(q);row.hidden=!show;if(show)count++;else {const c=row.querySelector('[data-departure-check]');if(c)c.checked=false;}});document.getElementById('ad-departure-count').textContent=count+' resultaten';document.getElementById('ad-departure-empty').hidden=count!==0||rows.length===0;refresh();};
    checks.forEach(c=>c.addEventListener('change',refresh));if(all)all.addEventListener('change',()=>{if(!all.checked){checks.forEach(c=>c.checked=false);}else{const candidates=visible(),op=chosen()[0]?.dataset.operation||(candidates.some(c=>c.dataset.operation==='archive')?'archive':'delete');checks.forEach(c=>c.checked=false);candidates.filter(c=>c.dataset.operation===op).slice(0,50).forEach(c=>c.checked=true);}refresh();});
    if(form)form.addEventListener('submit',e=>{const selected=chosen(),op=e.submitter?.value;if(!selected.length||selected.length>50||selected.some(c=>c.dataset.operation!==op)){e.preventDefault();return;}if(op==='delete'&&!window.confirm('De '+selected.length+' geselecteerde AD-accounts definitief verwijderen?'))e.preventDefault();});
    search.addEventListener('input',filter);status.addEventListener('change',filter);refresh();})();
    </script>
    </section>
    @else
    <section class="library-form-card"><h2>Uitstroom</h2><p>Voer eerst de migratie voor AD-uitstroom uit.</p></section>
    @endif
    </div>
    <div id="ad-panel-history" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-history" hidden>
    <section class="library-form-card"><h2>Synchronisatiehistoriek</h2><p>De laatste 500 geregistreerde bulkacties, inclusief nachtelijke synchronisaties. Individuele handmatige acties staan voorlopig in het Laravel-log.</p>
    @if(\Illuminate\Support\Facades\Schema::hasTable('ad_batch_history'))
    @php($entries=\Illuminate\Support\Facades\DB::table('ad_batch_history as h')->leftJoin('leerlingen as l',function($join){$join->on('h.student_id','=','l.id')->where('l.schoolid',\App\Services\SchoolContext::id());})->where('h.school_id',$adSchool)->orderByDesc('h.id')->limit(500)->get(['h.*','l.voornaam','l.naam','l.gebruikersnaam']))
    <div class="ad-batch-toolbar"><div class="library-field"><label for="ad-history-search">Leerling zoeken</label><input id="ad-history-search" type="search" placeholder="Naam of gebruikersnaam"></div><div class="library-field"><label for="ad-history-status">Status</label><select id="ad-history-status"><option value="">Alle statussen</option><option value="success">Geslaagd</option><option value="failed">Mislukt</option><option value="unconfirmed">Niet bevestigd</option><option value="started">Gestart</option></select></div><div class="library-field"><label for="ad-history-operation">Actie</label><select id="ad-history-operation"><option value="">Alle acties</option><option value="create">Aanmaken</option><option value="move">AD-accountcorrectie</option><option value="password_options">Wachtwoordopties</option><option value="transfer">Campusovergang</option><option value="archive">Uitstroom archiveren</option><option value="reactivate">Heractiveren</option><option value="delete">Definitief verwijderen</option><option value="disable">Blokkeren</option></select></div><div class="library-field"><label for="ad-history-source">Uitvoering</label><select id="ad-history-source"><option value="">Alle uitvoeringen</option><option value="night">Nachtelijk</option><option value="manual">Handmatige bulk</option></select></div><strong id="ad-history-count">{{ $entries->count() }} resultaten</strong></div>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Datum</th><th>Leerling</th><th>Uitvoerder</th><th>Actie</th><th>Status</th><th>Fase</th></tr></thead><tbody>
    @forelse($entries as $entry)
    <tr data-ad-history data-status="{{ $entry->status }}" data-operation="{{ $entry->operation }}" data-source="{{ (int)$entry->actor_id===0?'night':'manual' }}"><td>{{ $entry->created_at }}</td><td><strong>{{ trim($entry->voornaam.' '.$entry->naam) ?: 'Leerling #'.$entry->student_id }}</strong><br>{{ $entry->gebruikersnaam }}</td><td>{{ (int)$entry->actor_id===0?'Nachtelijke taak':'Medewerker #'.$entry->actor_id }}</td><td>{{ ['create'=>'Aanmaken','move'=>'Klasgroep corrigeren','password_options'=>'Wachtwoordopties','disable'=>'Blokkeren','archive'=>'Uitstroom archiveren','reactivate'=>'Heractiveren','delete'=>'Definitief verwijderen','transfer'=>'Campusovergang'][$entry->operation]??$entry->operation }}</td><td><span class="ad-result-status ad-result-{{ $entry->status }}">{{ ['success'=>'Geslaagd','failed'=>'Mislukt','unconfirmed'=>'Niet bevestigd','started'=>'Gestart'][$entry->status]??$entry->status }}</span></td><td>{{ $entry->stage==='verify'?'Gecontroleerd in AD':($entry->stage??'—') }}</td></tr>
    @empty<tr><td colspan="6">Nog geen bulkacties.</td></tr>@endforelse
    </tbody></table></div>@endif</section>
    </div>
    <script>
    (() => {
        const tabs = [...document.querySelectorAll('[data-ad-tab]')];
        const activate = (name, focus = false) => {
            if (!tabs.some(t => t.dataset.adTab === name)) name = 'overview';
            tabs.forEach(t => {
                const active = t.dataset.adTab === name;
                t.setAttribute('aria-selected', String(active));
                t.tabIndex = active ? 0 : -1;
                document.getElementById('ad-panel-' + t.dataset.adTab).hidden = !active;
                if (active && focus) t.focus();
            });
            const results = document.getElementById('ad-results');
            if (results) results.hidden = name !== 'overview';
        };
        tabs.forEach((t,i) => {
            t.addEventListener('click', () => { activate(t.dataset.adTab); history.replaceState(null,'','#ad-'+t.dataset.adTab); });
            t.addEventListener('keydown', e => {
                if (!['ArrowLeft','ArrowRight','Home','End'].includes(e.key)) return;
                e.preventDefault();
                const index = e.key==='Home'?0:e.key==='End'?tabs.length-1:(i+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
                activate(tabs[index].dataset.adTab,true);
                history.replaceState(null,'','#ad-'+tabs[index].dataset.adTab);
            });
        });
        const search=document.getElementById('ad-search'), filter=document.getElementById('ad-filter');
        const update=()=>{const rows=[...document.querySelectorAll('[data-ad-result]')];let count=0;rows.forEach(row=>{const show=row.textContent.toLowerCase().includes(search.value.toLowerCase()) && row.dataset.issues.toLowerCase().includes(filter.value.toLowerCase());row.hidden=!show;if(show)count++;});document.getElementById('ad-visible-count').textContent=count+' resultaten';};
        if(search&&filter){search.addEventListener('input',update);filter.addEventListener('change',update);update();}
        const resetMode=document.getElementById('ad-reset-mode'), resetFields=document.getElementById('ad-reset-custom-fields');
        if(resetMode && resetFields){
            const updateResetFields=()=>{const custom=resetMode.value==='custom';resetFields.hidden=!custom;resetFields.querySelectorAll('input').forEach(input=>{input.disabled=!custom;input.required=custom;if(!custom)input.value='';});};
            resetMode.addEventListener('change',updateResetFields);updateResetFields();
        }
        const historySearch=document.getElementById('ad-history-search'), historyStatus=document.getElementById('ad-history-status'), historyOperation=document.getElementById('ad-history-operation'), historySource=document.getElementById('ad-history-source');
        if(historySearch && historyStatus && historyOperation && historySource){
            const filterHistory=()=>{let count=0;document.querySelectorAll('[data-ad-history]').forEach(row=>{const show=row.textContent.toLowerCase().includes(historySearch.value.trim().toLowerCase()) && (!historyStatus.value || row.dataset.status===historyStatus.value) && (!historyOperation.value || row.dataset.operation===historyOperation.value) && (!historySource.value || row.dataset.source===historySource.value);row.hidden=!show;row.style.display=show?'':'none';if(show)count++;});document.getElementById('ad-history-count').textContent=count+' resultaten';};
            historySearch.addEventListener('input',filterHistory);[historyStatus,historyOperation,historySource].forEach(el=>el.addEventListener('change',filterHistory));
        }
        const progressBox=document.getElementById('ad-live-progress');
        @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->staffId(request()))
        @php($progressId=(string)\Illuminate\Support\Str::uuid())
        @php($progressUrl=\Illuminate\Support\Facades\URL::temporarySignedRoute('beheer.ad.batchProgress',now()->addMinutes(30),['id'=>$progressId,'school'=>$adSchool,'actor'=>app(\App\Services\LibraryAccess::class)->staffId(request())]))
        if(progressBox){
            document.querySelectorAll('#ad-panel-batch form').forEach(form=>{
                if(form.getAttribute('action')!==@json(route('beheer.ad.batch'))) return;
                form.addEventListener('submit',async e=>{
                    if(e.defaultPrevented) return;
                    e.preventDefault();
                    if(form.dataset.running) return;
                    form.dataset.running='1';
                    const id=@json($progressId), data=new FormData(form);
                    data.set('progress_id',id);
                    progressBox.hidden=false;
                    const bar=document.getElementById('ad-progress-bar'),label=document.getElementById('ad-progress-text');
                    let polling=false;
                    const poll=async()=>{if(polling)return;polling=true;try{
                        const res=await fetch(@json($progressUrl),{cache:'no-store',credentials:'omit',referrerPolicy:'no-referrer',headers:{Accept:'application/json'}});
                        if(!res.ok){label.textContent='Voortgang niet beschikbaar (HTTP '+res.status+'). De opdracht kan nog lopen.';bar.removeAttribute('value');return;}
                        const p=await res.json();
                        label.textContent=({waiting:'Wachten op server',inventory:'AD inventariseren',prepare:'Leerlingen voorbereiden',recheck:'Bevestigde plannen opnieuw controleren',apply:'AD-wijzigingen uitvoeren',finished:'Resultaat laden'})[p.phase]||'Bezig';
                        if(p.total>0){bar.max=p.total;bar.value=p.done;label.textContent+=' · '+p.done+' / '+p.total+' ('+Math.floor(100*p.done/p.total)+'%)';}else bar.removeAttribute('value');
                    }catch{label.textContent='Voortgang tijdelijk niet bereikbaar. De opdracht kan nog lopen.';bar.removeAttribute('value');}finally{polling=false;}};
                    const timer=setInterval(poll,2000);
                    poll();
                    form.querySelectorAll('button[type=submit],button:not([type])').forEach(b=>b.disabled=true);
                    try{
                        const response=await fetch(form.action,{method:'POST',body:data});
                        if(!response.ok) throw new Error('request');
                        const html=await response.text();
                        history.replaceState(null,'',@json(route('beheer.ad.index'))+'#ad-batch');
                        document.open();document.write(html);document.close();
                    }catch{label.textContent='Verbinding onderbroken. Controleer de historiek vóór je opnieuw start.';bar.removeAttribute('value');}
                    finally{clearInterval(timer);}
                });
            });
        }
        @endif
        const initial=@json(isset($structure)?'classes':(isset($batch)?'batch':(isset($manual)?'manual':session('ad_tab',request('ad_tab')==='classes'?'classes':''))));
        activate(initial || (location.hash.startsWith('#ad-')?location.hash.slice(4):'overview'));
        const manualResult=document.getElementById('ad-manual-result');
        if(initial==='manual' && manualResult) manualResult.scrollIntoView({block:'start'});
    })();
    </script>
    @endif
</main>
@endsection
