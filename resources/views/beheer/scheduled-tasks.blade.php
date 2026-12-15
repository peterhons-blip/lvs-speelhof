@extends('layouts.app')
@section('title', 'Geplande taken')
@section('breadcrumbs')
@include('partials.breadcrumbs', ['items' => [
    ['label' => 'Dashboard', 'url' => route('home')],
    ['label' => 'Beheer', 'url' => route('beheer.users.index')],
    ['label' => 'Geplande taken'],
]])
@endsection
@section('content')
<main class="library-page portal-users-page portal-student-sync-page">
    <div class="library-page-head">
        <div>
            <p class="portal-eyebrow">PORTAALBEHEER / AUTOMATISERING</p>
            <h1>Geplande taken</h1>
            <p>Alle geplande taken met hun type, uitvoering, status en geregistreerde resultaten.</p>
        </div>
    </div>
    <style>
    .night-settings{--night-border:#dce4ec;--night-muted:#596b7d;--night-accent:#c50046}
    .night-settings h2,.night-settings h3,.night-settings p{margin:0}
    .night-settings .night-intro{margin-top:6px;color:var(--night-muted);font-size:.9rem}
    .night-settings-grid{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:18px;margin-top:22px;align-items:start}
    .night-section{min-width:0;border:1px solid var(--night-border);border-radius:12px;padding:20px;background:#fff;margin:0}
    .night-section-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:18px}
    .night-section-head h3{font-size:1.04rem}.night-section-head p{font-size:.83rem;color:var(--night-muted);margin-top:5px}
    .night-tag{font-size:.72rem;font-weight:600;background:#eff3f7;color:#53657a;padding:5px 9px;border-radius:20px;white-space:nowrap}
    .night-tag.on{background:#e8f5ee;color:#176344}
    .night-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:16px 0}
    .night-settings .library-field{margin:0;min-width:0}
    .night-settings .library-field label{display:block;font-size:.81rem;font-weight:600;margin-bottom:6px}
    .night-settings input[type=time],.night-settings input[type=number],.night-settings textarea{width:100%;box-sizing:border-box}
    .night-settings input[type=checkbox],.night-settings input[type=radio]{accent-color:var(--night-accent);width:16px;height:16px;flex:0 0 16px;margin:3px 0 0}
    .night-option{display:flex;gap:11px;align-items:flex-start;padding:12px;border:1px solid var(--night-border);border-radius:8px;cursor:pointer;font-size:.87rem;line-height:1.45;min-width:0}
    .night-option:hover{border-color:#aab8c7}.night-option:has(input:checked){border-color:#d6a2b6;background:#fff8fa}
    .night-option strong{display:block;font-weight:600}.night-option small{display:block;color:var(--night-muted);font-size:.78rem;margin-top:3px}
    .night-options{display:grid;gap:8px}.night-modes{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:10px 0 16px}
    .night-subtitle{font-size:.85rem;font-weight:700;margin:18px 0 10px}
    .night-note{background:#f4f7fa;border-radius:8px;padding:12px;color:var(--night-muted);font-size:.8rem;line-height:1.5;margin:16px 0}
    .night-confirm{background:#fffaf0;border-color:#e4cda2}
    .night-save{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-top:1px solid var(--night-border);padding-top:16px;margin-top:20px}
    .night-test-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-top:18px}.night-test-card{border:1px solid var(--night-border);border-radius:10px;padding:16px;display:flex;flex-direction:column;gap:10px;align-items:flex-start}.night-test-card p{font-size:.82rem;color:var(--night-muted)}.night-test-card form{margin-top:auto}.night-test-card .library-button{margin:0}.night-test-metrics{display:flex;flex-wrap:wrap;gap:12px;font-size:.85rem}.night-test-metrics strong{display:block;font-size:1.15rem}@media(max-width:1050px){.night-test-grid{grid-template-columns:1fr}}
    .night-save p{font-size:.82rem;color:var(--night-muted)}
    @media(max-width:1050px){.night-settings-grid{grid-template-columns:1fr}}
    @media(max-width:560px){.night-fields,.night-modes{grid-template-columns:1fr}.night-section{padding:14px}.night-save .library-button{width:100%}}
    </style>
    @if($canConfigure && \Illuminate\Support\Facades\Schema::hasTable('nightly_report_settings'))
    <section class="library-form-card night-settings">
        <h2>Automatisering en rapportmail</h2>
        <p class="night-intro">Beheer de nachtelijke AD-synchronisatie en de rapportage op één plaats. Uitvoering uitsluitend in productie.</p>
        @if(session('success'))<div class="night-note" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="night-note" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('beheer.scheduled-tasks.save-nightly') }}">@csrf
        <div class="night-settings-grid">
            <section class="night-section" aria-labelledby="night-ad-heading">
                <div class="night-section-head"><div><h3 id="night-ad-heading">Active Directory</h3><p>Leerlingenaccounts en klasstructuren</p></div><span class="night-tag {{ $nightly['ad_enabled']?'on':'' }}">{{ $nightly['ad_enabled']?'Ingeschakeld':'Uitgeschakeld' }}</span></div>
                <label class="night-option"><input type="checkbox" name="ad_enabled" value="1" @checked($nightly['ad_enabled'])><span><strong>Nachtelijke synchronisatie inschakelen</strong><small>Dagelijks uitvoeren op het gekozen tijdstip.</small></span></label>
                <div class="night-fields">
                    <div class="library-field"><label for="night-ad-time">Tijdstip</label><input id="night-ad-time" type="time" name="ad_time" value="{{ $nightly['ad_time'] }}" required></div>
                    <div class="library-field"><label for="night-ad-limit">Max. acties per nacht (1–100)</label><input id="night-ad-limit" type="number" min="1" max="100" name="ad_limit" value="{{ $nightly['ad_limit'] }}" required></div>
                </div>
                <div class="night-subtitle">Uitvoeringsmodus</div>
                <div class="night-modes" role="group" aria-label="Uitvoeringsmodus">
                    <label class="night-option"><input type="radio" name="ad_apply" value="0" @checked(!$nightly['ad_apply'])><span><strong>Testmodus</strong><small>Alleen lezen en vergelijken.</small></span></label>
                    <label class="night-option"><input type="radio" name="ad_apply" value="1" @checked($nightly['ad_apply'])><span><strong>Echte synchronisatie</strong><small>Goedgekeurde acties uitvoeren.</small></span></label>
                </div>
                <div class="night-subtitle">Toegestane wijzigingen</div>
                <div class="night-options">
                    @foreach(['ad_create'=>['Nieuwe accounts','Ontbrekende leerlingenaccounts aanmaken.'],'ad_move'=>['Klascorrecties','Klas-OU en klasgroepen corrigeren.'],'ad_transfer'=>['Campusovergangen','Bestaande accounts van Tichelrij (1ste en 2de jaar) naar Speelhof (3de–7de jaar) verplaatsen. Geen wachtwoordreset.'],'ad_password_options'=>['Wachtwoordopties','Volgens de ingestelde accountopties, zonder wachtwoordreset.'],'ad_structure'=>['Klasstructuur','Ontbrekende standaard OU’s en groepen aanmaken; maximaal 10 onderdelen.']] as $key=>$option)
                    <label class="night-option"><input type="checkbox" name="{{ $key }}" value="1" @checked($nightly[$key])><span><strong>{{ $option[0] }}</strong><small>{{ $option[1] }}</small></span></label>
                    @endforeach
                </div>
                <div class="night-subtitle">Uitgeschreven leerlingen</div>
                <label class="night-option"><input type="checkbox" name="ad_departure_disable" value="1" @checked($nightly['ad_departure_disable'])><span><strong>Accounts automatisch blokkeren en archiveren</strong><small>Exacte, unieke inactieve identiteiten automatisch registreren en na de ingestelde wachttijd archiveren; maximaal vijf per nacht. Bij 0 dagen gebeurt dit tijdens de eerstvolgende geslaagde nachtelijke synchronisatie.</small></span></label>
                <label class="night-option"><input type="checkbox" name="ad_reactivate" value="1" @checked($nightly['ad_reactivate'])><span><strong>Terugkerende leerlingen opnieuw activeren</strong><small>Alleen eerder door LVS gearchiveerde, uniek gekoppelde accounts. Geen wachtwoordreset.</small></span></label>
                <div class="night-fields"><div class="library-field"><label for="ad-departure-days">Wachttijd (0–90 dagen)</label><input id="ad-departure-days" type="number" min="0" max="90" name="ad_departure_days" value="{{ $nightly['ad_departure_days'] }}" required></div></div>
                <div class="night-note">Schrijfmodus vereist een volledige, geslaagde Smartschool-leerlingensync van dezelfde dag. Rapportmail is optioneel. Stopt bij schrijffouten. Campusovergangen en blokkeringen alleen als afzonderlijk ingeschakeld. Geen verwijderingen.</div>
                <label class="night-option night-confirm"><input type="checkbox" name="ad_write_confirm" value="1"><span><strong>Schrijfmodus bevestigen</strong><small>Ik geef toestemming voor de geselecteerde echte AD-wijzigingen.</small></span></label>
            </section>
            <section class="night-section" aria-labelledby="night-mail-heading">
                <div class="night-section-head"><div><h3 id="night-mail-heading">Rapportage via e-mail</h3><p>Smartschool, AD en overige geplande taken</p></div><span class="night-tag {{ $nightly['mail_enabled']?'on':'' }}">{{ $nightly['mail_enabled']?'Ingeschakeld':'Uitgeschakeld' }}</span></div>
                <div class="night-options">
                    <label class="night-option"><input type="checkbox" name="mail_enabled" value="1" @checked($nightly['mail_enabled'])><span><strong>Dagelijks taakrapport</strong><small>Eén gecombineerd overzicht van alle geplande taken.</small></span></label>
                    <label class="night-option"><input type="checkbox" name="mail_each_sync" value="1" @checked($nightly['mail_each_sync'])><span><strong>Na iedere synchronisatie</strong><small>Afzonderlijke mail na elke geplande Smartschool- of AD-sync, wanneer rapportage is ingeschakeld.</small></span></label>
                </div>
                <div class="night-fields"><div class="library-field"><label for="night-mail-time">Tijdstip dagrapport</label><input id="night-mail-time" type="time" name="mail_time" value="{{ $nightly['mail_time'] }}" required></div></div>
                <div class="library-field"><label for="night-recipients">Ontvangers</label><textarea id="night-recipients" name="recipients" rows="4" placeholder="E-mailadressen, één per regel">{{ $nightly['recipients'] }}</textarea></div>
                <div class="night-note">Maximaal tien ontvangers, gescheiden door een komma of nieuwe regel. De rapporten bevatten statussen en samengevatte aantallen, geen wachtwoorden, ruwe logs of leerlinglijsten.</div>
            </section>
        </div>
        <div class="night-save"><p>Wijzigingen worden pas actief nadat je de instellingen opslaat.</p><button type="submit" class="library-button library-button-primary">Instellingen opslaan</button></div>
        </form>
        <div class="night-test-grid">
            <section class="night-test-card">
                <h3>AD nu testen</h3>
                <p>Vergelijk de actuele LVS-leerlingen met AD via de opgeslagen instellingen. Altijd alleen lezen, ook als de nachtelijke schrijfmodus actief is.</p>
                @if(session('night_ad_test'))
                    @php($testResult=session('night_ad_test'))
                    <div class="night-test-metrics"><span><strong>{{ $testResult['students'] }}</strong>Leerlingen</span><span><strong>{{ $testResult['accounts'] }}</strong>AD-accounts</span><span><strong>{{ $testResult['issues'] }}</strong>Aandachtspunten</span></div>
                    <p>{{ $testResult['time'] }} · Geen wijzigingen uitgevoerd.</p>
                @endif
                <form method="post" action="{{ route('beheer.scheduled-tasks.test') }}">@csrf<input type="hidden" name="test" value="ad"><button type="submit" class="library-button library-button-secondary">Testsynchronisatie nu uitvoeren</button></form>
            </section>
            <section class="night-test-card">
                <h3>Mailverbinding testen</h3>
                <p>Stuur een testbericht naar de opgeslagen ontvangers, zonder de automatische rapportage in te schakelen. Alleen beschikbaar in productie.</p>
                <form method="post" action="{{ route('beheer.scheduled-tasks.test') }}">@csrf<input type="hidden" name="test" value="mail"><button type="submit" class="library-button library-button-secondary" @disabled(!app()->environment('production'))>Testmail versturen</button></form>
            </section>
        </div>
    </section>
    @endif
    <section class="library-form-card portal-night-jobs">
        <div class="portal-users-table-heading">
            <div>
                <h2>Geplande taken</h2>
                <p>Alle geregistreerde Laravel-schedulertaken. Laatste uitvoering, status en logbestanden op één plaats.</p>
            </div>
            <a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.index') }}">Verversen</a>
        </div>
        @if(!$taskMonitoringEnabled)
            <div class="portal-sync-feedback">Nog geen uitvoeringshistoriek beschikbaar: de monitoringtabel ontbreekt. De geplande taken blijven hieronder zichtbaar.</div>
        @endif
            <div class="library-table-wrap">
                <table class="library-table portal-night-table">
                    <thead>
                    <tr><th>Taak en type</th><th>Planning</th><th>Laatste uitvoering</th><th>Status</th><th>Resultaat</th><th>Log</th></tr>
                    </thead>
                    <tbody>
                    @foreach($scheduledTasks as $taskKey => $task)
                        @php($last = $lastTaskRuns->get($taskKey))
                        @php($lastStatus = $last?->status ?? 'unknown')
                        @php($lastStatusText = ['running' => 'Bezig', 'completed' => 'Gelukt', 'warning' => 'Aandacht nodig', 'failed' => 'Mislukt', 'unknown' => 'Nog geen registratie'][$lastStatus] ?? 'Onbekend')
                        <tr>
                            <td>
                                <strong>{{ $task['title'] }}</strong>
                                <div class="portal-night-description">{{ $task['type'] }} · {{ $task['description'] }}</div>
                            </td>
                            <td class="portal-night-nowrap">{{ $task['time'] }}{{ $task['time']==='Uitgeschakeld'?'':' uur' }}</td>
                            <td class="portal-night-nowrap">{{ $last ? \Illuminate\Support\Carbon::parse($last->started_at)->timezone('Europe/Brussels')->format('d/m/Y H:i') : '—' }}</td>
                            <td><span class="portal-sync-status portal-sync-status-{{ $lastStatus }}">{{ $lastStatusText }}</span></td>
                            <td class="portal-sync-result">{{ $last?->summary ?: 'Nog geen gemonitorde uitvoering.' }}</td>
                            <td><a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.log', $taskKey) }}" target="_blank" rel="noopener noreferrer">Bekijk log</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="portal-night-footnote">Alle tijden zijn Belgische tijd. Een taak zonder registratie is niet automatisch mislukt: historische uitvoeringen van vóór deze wijziging zijn niet beschikbaar. ‘Gelukt’ betekent dat de opdracht zonder gemelde uitvoerfout eindigde; afzonderlijke Smartschool-acties kunnen aanvullende controle vereisen.</p>
    </section>

    @if($taskMonitoringEnabled && $taskHistory->isNotEmpty())
    <section class="library-form-card portal-night-jobs">
        <h2>Historiek nachtelijke taken</h2>
        <p class="portal-users-card-intro">De laatste {{ $taskHistory->count() }} geregistreerde uitvoeringen en hun samengevatte logs. Technische details zijn beschikbaar in de beveiligde serverlogs.</p>
        <div class="library-table-wrap">
            <table class="library-table portal-night-history">
                <thead><tr><th>Taak</th><th>Uitgevoerd</th><th>Duur</th><th>Status</th><th>Wat is er gebeurd?</th></tr></thead>
                <tbody>
                @foreach($taskHistory as $run)
                    @php($task = $scheduledTasks[$run->task_key] ?? null)
                    @php($started = \Illuminate\Support\Carbon::parse($run->started_at)->timezone('Europe/Brussels'))
                    @php($finished = $run->finished_at ? \Illuminate\Support\Carbon::parse($run->finished_at)->timezone('Europe/Brussels') : null)
                    <tr>
                        <td><strong>{{ $task['title'] ?? $run->task_key }} ({{ $task['type'] ?? 'Overig' }})</strong></td>
                        <td class="portal-night-nowrap">{{ $started->format('d/m/Y H:i') }}</td>
                        <td>{{ $finished ? $started->diffForHumans($finished, true) : '—' }}</td>
                        <td><span class="portal-sync-status portal-sync-status-{{ $run->status }}">{{ [
                            'completed' => 'Gelukt', 'warning' => 'Aandacht nodig',
                            'failed' => 'Mislukt', 'running' => 'Bezig'
                        ][$run->status] ?? $run->status }}</span></td>
                        <td class="portal-sync-result">{{ $run->summary ?: 'Wordt verwerkt.' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif
</main>
@endsection
