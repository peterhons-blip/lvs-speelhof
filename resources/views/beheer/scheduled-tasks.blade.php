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
            <p>Controleer per dag wat automatisch ingepland is en welke resultaten geregistreerd zijn.</p>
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
    .night-overview{--night-muted:#596b7d;--night-border:#dce4ec}
    .night-controls{display:flex;flex-wrap:wrap;gap:8px;align-items:end;margin:16px 0}
    .night-controls .library-field{margin:0}.night-controls label{display:block;font-size:.8rem;font-weight:600;margin-bottom:4px}
    .night-controls input[type=date]{min-height:38px;box-sizing:border-box}
    .night-controls .library-button{margin:0}
    .night-metrics{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin:18px 0}
    .night-metric{border:1px solid var(--night-border);border-top:3px solid #8797a8;border-radius:10px;padding:14px;background:#fff;min-width:0}
    .night-metric strong{display:block;font-size:1.75rem;line-height:1.2;font-variant-numeric:tabular-nums}
    .night-metric span{display:block;font-size:.85rem;color:var(--night-muted);margin-top:5px}
    .night-metric.ok{border-top-color:#238159}.night-metric.alert{border-top-color:#b84b38}.night-metric.wait{border-top-color:#4b88b4}
    .night-alert{padding:12px 15px;border:1px solid #edcda9;background:#fff7ec;color:#81501b;border-radius:8px;margin:14px 0;font-size:.86rem;line-height:1.55}
    .night-alert strong{display:block}
    .night-day-table{min-width:760px}.night-day-table th,.night-day-table td{vertical-align:top;line-height:1.5}
    .night-day-table td:first-child{width:7%;font-weight:700;font-variant-numeric:tabular-nums}
    .night-day-table .night-task-name{min-width:170px}.night-day-table .night-task-name small,.night-run-detail{display:block;color:var(--night-muted);font-size:.8rem;margin-top:3px}
    .night-day-table .night-run-time{white-space:nowrap;min-width:102px;font-variant-numeric:tabular-nums}
    .night-day-table .night-result{min-width:210px;overflow-wrap:anywhere}
    .night-day-table .night-result .library-button{display:inline-flex;margin:5px 0 0;padding:4px 10px;font-size:.75rem}
    .night-day-table tr.night-missing td:first-child{border-left:3px solid #b84b38;padding-left:9px}
    .portal-sync-status-missing,.portal-sync-status-unfinished{background:#fff0f0;color:#a23343}
    .portal-sync-status-starting,.portal-sync-status-upcoming{background:#e6f4ff;color:#27638e}
    .portal-sync-status-disabled{background:#f1f4f6;color:#596b7d}
    .night-details{margin-top:18px}.night-details>summary{cursor:pointer;font-size:1.04rem;font-weight:700;padding:4px 0}
    .night-details>summary small{display:inline-block;margin-left:12px;color:#596b7d;font-size:.78rem;font-weight:400}
    .night-details[open]>summary{margin-bottom:14px}
    .night-recurring{display:flex;gap:12px;justify-content:space-between;align-items:flex-start;padding:12px 0 0;margin-top:12px;border-top:1px solid var(--night-border)}
    .night-recurring strong{font-size:.9rem}.night-recurring p{font-size:.8rem;color:var(--night-muted);margin:4px 0 0}
    @media(max-width:720px){.night-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.night-details>summary small{display:block;margin-left:0}.night-controls{align-items:flex-end}}
    .night-preview{margin:0}.night-preview button{white-space:nowrap;margin:0;font-size:.8rem;padding:7px 12px}.night-preview-ok{background:#e8f5ee;color:#176344;border-radius:8px;margin:12px 0;padding:14px}.night-preview-ok strong{display:block}
    .run-now{margin-top:8px;font-size:.81rem}.run-now summary{cursor:pointer;font-weight:700;color:#9c1749;white-space:nowrap}.run-now form{min-width:195px;max-width:250px;padding:10px;background:#fff7ec;border-radius:8px}.run-now label{display:block;line-height:1.45;margin-bottom:8px}.night-health{display:flex;flex-wrap:wrap;gap:8px 24px;align-items:center;font-size:.87rem}
    </style>
    <section class="library-form-card night-overview">
        <div class="portal-users-table-heading">
            <div>
                <h2>{{ $selectedDate === $todayDate ? 'Vannacht en vandaag' : 'Dagoverzicht' }} · {{ \Illuminate\Support\Carbon::parse($selectedDate)->format('d/m/Y') }}</h2>
                <p>Dagelijkse taken in volgorde van hun geplande starttijd.</p>
            </div>
            <a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.index', ['date'=>$selectedDate]) }}">Verversen</a>
        </div>

        @if($health)
            <div class="night-health {{ $health['healthy'] ? 'night-preview-ok' : 'night-alert' }}">
                <span>Scheduler (gedeeld) · <b>{{ $health['healthy'] ? 'Actief' : ($health['last'] ? 'Meer dan 5 minuten stil' : 'Nog geen signaal') }}</b></span>
                <span>Laatste controle · {{ $health['last'] ?? '—' }}</span>
                <span>Onafhankelijke bewaking · {{ $health['watching'] ? $health['watch'] : 'Geen recent signaal' }}</span>
                @if($health['alerted'])<span>Waarschuwing aangeboden aan mailtransport</span>@endif
            </div>
        @endif
        @if(session('run_notice'))<div class="night-preview-ok" role="status">{{ session('run_notice') }}</div>@endif
        @if($errors->any())<div class="night-alert" role="alert">{{ $errors->first() }}</div>@endif
        @if(isset($retrySteps['student_sync']))
            <div class="night-alert"><strong>AD wacht op controle van de lege klassen.</strong> Kies bij Leerlingensynchronisatie ‘Opnieuw synchroniseren’. Na een volledige, geslaagde import kun je AD hier opnieuw starten.</div>
        @elseif(isset($retrySteps['ad_sync']))
            <div class="night-preview-ok">Leerlingensynchronisatie gecontroleerd. Kies bij Active Directory ‘AD opnieuw starten’.</div>
        @endif
        @if($canRun)<p class="portal-night-footnote">Nu uitvoeren is beschikbaar voor gemiste taken van vandaag vanaf vijf minuten na de geplande start. Controleer eerst of de actie nog niet via een andere weg is uitgevoerd.</p>@endif
        <form class="night-controls" method="get" action="{{ route('beheer.scheduled-tasks.index') }}">
            <div class="library-field">
                <label for="night-date">Uitvoeringsdatum</label>
                <input type="date" id="night-date" name="date" value="{{ $selectedDate }}" max="{{ $todayDate }}" required>
            </div>
            <button type="submit" class="library-button library-button-secondary">Bekijk dag</button>
            @if($selectedDate !== $todayDate)
                <a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.index') }}">Vandaag</a>
            @endif
        </form>

        @if($canConfigure)
            <p class="portal-night-footnote">Elke test gebruikt de actuele gegevens en opgeslagen instellingen, ook bij een vroegere datum. Er worden geen berichten verstuurd of accounts gewijzigd. Tests tellen niet mee als geplande uitvoering.</p>
            @if(session('task_preview'))
                @php($preview = session('task_preview'))
                <div class="{{ $preview['ok'] ? 'night-preview-ok' : 'night-alert' }}" role="status"><strong>Test · {{ $preview['label'] }}</strong> {{ $preview['message'] }}</div>
            @endif
            @if(session('night_ad_test'))
                <div class="night-preview-ok" role="status"><strong>AD-test</strong> {{ session('night_ad_test.students') }} leerlingen, {{ session('night_ad_test.accounts') }} accounts, {{ session('night_ad_test.issues') }} aandachtspunten. Geen wijzigingen uitgevoerd.</div>
            @endif
            @if($errors->has('test'))<div class="night-alert" role="alert">{{ $errors->first('test') }}</div>@endif
        @endif
        <div class="night-metrics">
            <div class="night-metric ok"><strong>{{ $counts['completed'] }}</strong><span>Gelukt</span></div>
            <div class="night-metric alert"><strong>{{ $counts['attention'] }}</strong><span>Fout of aandacht nodig</span></div>
            <div class="night-metric alert"><strong>{{ $counts['missing'] }}</strong><span>Geen registratie</span></div>
            <div class="night-metric wait"><strong>{{ $counts['upcoming'] }}</strong><span>Gepland of gestart</span></div>
            <div class="night-metric"><strong>{{ $counts['disabled'] }}</strong><span>Niet ingepland</span></div>
        </div>

        @if(!$taskMonitoringEnabled)
            <div class="night-alert" role="status"><strong>Uitvoeringshistoriek niet beschikbaar</strong>De monitoringtabel ontbreekt. De planning is zichtbaar, maar uitvoeringen kunnen niet worden bevestigd.</div>
        @elseif($missingCount > 0)
            <div class="night-alert" role="status">
                <strong>{{ $missingCount }} {{ $missingCount === 1 ? 'voorziene taak zonder registratie' : 'voorziene taken zonder registratie' }}</strong>
                @if($taskHistory->isEmpty()) Geen enkele taakuitvoering geregistreerd op deze datum. @endif
                Controleer de Laravel-scheduler en Windows Taakplanner. Zonder registratie weten we niet of de taak daadwerkelijk is gestart.
            </div>
        @endif
        @if($selectedDate !== $todayDate)
            <p class="portal-night-footnote">De tijden en ingeschakelde taken zijn gebaseerd op de huidige instellingen. Eerdere wijzigingen in de planning zijn niet bekend.</p>
        @endif

        <div class="library-table-wrap">
            <table class="library-table night-day-table">
                <thead><tr><th>Gepland</th><th>Taak</th><th>Status</th><th>Uitvoering</th><th>Resultaat</th>@if($canConfigure)<th>Acties</th>@endif</tr></thead>
                <tbody>
                @foreach($scheduledTasks as $taskKey => $task)
                    @php($run = $task['run'])
                    <tr class="{{ $task['status']==='missing'?'night-missing':'' }}">
                        <td>{{ $task['time'] ?: '—' }} @if(!$task['active'])<small class="night-run-detail">Niet actief</small>@endif</td>
                        <td class="night-task-name"><strong>{{ $task['title'] }}</strong><small>{{ $task['type'] }}</small></td>
                        <td><span class="portal-sync-status portal-sync-status-{{ $task['status'] }}">{{ $statusLabels[$task['status']] }}</span></td>
                        <td class="night-run-time">
                            @if($run)
                                <strong>{{ $run->started_local->format('H:i:s') }}</strong>
                                @if($run->finished_local)<span class="night-run-detail">Einde {{ $run->finished_local->isSameDay($run->started_local) ? $run->finished_local->format('H:i:s') : $run->finished_local->format('d/m H:i:s') }}</span><span class="night-run-detail">{{ $run->started_local->locale('nl')->diffForHumans($run->finished_local, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true, 2) }}</span>@endif
                                @if($task['attempts']>1)<span class="night-run-detail">{{ $task['attempts'] }} uitvoeringen</span>@endif
                            @else
                                —
                            @endif
                        </td>
                        <td class="night-result">
                            @if($run)
                                {{ $run->summary ?: ($task['status']==='running' || $task['status']==='unfinished' ? 'Gestart, nog geen eindresultaat geregistreerd.' : 'Geen samenvatting geregistreerd.') }}
                            @else
                                {{ ['missing'=>'Geen start of resultaat geregistreerd op deze datum.','upcoming'=>'Wacht op het geplande tijdstip.','starting'=>'Gepland tijdstip bereikt; wacht op registratie.','disabled'=>'Niet actief volgens de huidige planning.','unknown'=>'Uitvoering niet te controleren.'][$task['status']] ?? 'Geen resultaat geregistreerd.' }}
                            @endif
                            @if($canViewLogs)
                                <div><a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.log', $taskKey) }}" target="_blank" rel="noopener noreferrer">Technisch log</a></div>
                            @endif
                        </td>
                        @if($canConfigure)<td>@if(\App\Services\SchoolContext::id()===1 || in_array($taskKey,['ad_sync','nightly_report'],true))<form method="post" class="night-preview" action="{{ route('beheer.scheduled-tasks.test') }}" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Test loopt…'">
                            @csrf
                            <input type="hidden" name="test" value="{{ $taskKey === 'ad_sync' ? 'ad' : $taskKey }}">
                            <button type="submit" class="library-button library-button-secondary" aria-label="Test {{ $task['title'] }}">{{ $taskKey === 'nightly_report' ? 'Instellingen testen' : 'Testen' }}</button>
                        </form>@else — @endif
                        @if($canRun && ($task['status']==='missing' || isset($retrySteps[$taskKey])))
                            <details class="run-now"><summary>{{ isset($retrySteps[$taskKey]) ? ($taskKey==='student_sync' ? 'Opnieuw synchroniseren' : 'AD opnieuw starten') : 'Nu uitvoeren' }}</summary>
                            <form method="post" action="{{ route('beheer.scheduled-tasks.run') }}" onsubmit="this.querySelector('button').disabled=true">
                                @csrf
                                @if(isset($retrySteps[$taskKey]))
                                    <input type="hidden" name="retry_id" value="{{ $retrySteps[$taskKey] }}">
                                    <label><input type="checkbox" name="confirm_retry" value="1" required> Ik heb de historiek gecontroleerd en bevestig dat er geen AD-wijzigingen zijn uitgevoerd.</label>
                                @endif
                                <input type="hidden" name="task" value="{{ $taskKey }}">
                                <input type="hidden" name="day" value="{{ $todayDate }}">
                                <label><input type="checkbox" name="confirm" value="1" required> Ik bevestig de uitvoering van {{ $task['title'] }}. Dit kan berichten versturen of accounts en gegevens wijzigen.</label>
                                <button type="submit" class="library-button library-button-primary">Uitvoering bevestigen</button>
                            </form>
                        </details>
                        @endif
                        </td>@endif
                    </tr>
                @endforeach
                <tr>
                    <td>Elke minuut</td>
                    <td class="night-task-name"><strong>EMA Smartschool-wachtrij</strong><small>Doorlopende taak</small></td>
                    <td><span class="portal-sync-status portal-sync-status-{{ $emaActive?'upcoming':'disabled' }}">{{ $emaActive?'Ingepland':'Niet ingepland' }}</span></td>
                    <td>—</td>
                    <td class="night-result">{{ $emaActive?'Wordt elke minuut gecontroleerd; geen afzonderlijke dagregistratie.':'Niet actief volgens de huidige planning.' }}</td>
                    @if($canConfigure)<td>
            @if($canConfigure)<form method="post" class="night-preview" action="{{ route('beheer.scheduled-tasks.test') }}" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Test loopt…'">
                            @csrf
                            <input type="hidden" name="test" value="ema_outbox">
                            <button type="submit" class="library-button library-button-secondary" aria-label="Test EMA-wachtrij">Testen</button>
                        </form>@endif
            @if($emaReady)<details class="run-now"><summary>Nu uitvoeren</summary>
                            <form method="post" action="{{ route('beheer.scheduled-tasks.run') }}" onsubmit="this.querySelector('button').disabled=true">
                                @csrf
                                <input type="hidden" name="task" value="ema_outbox">
                                <input type="hidden" name="day" value="{{ $todayDate }}">
                                <label><input type="checkbox" name="confirm" value="1" required> Ik bevestig de uitvoering van de EMA-wachtrij. Dit kan berichten versturen of accounts en gegevens wijzigen.</label>
                                <button type="submit" class="library-button library-button-primary">Uitvoering bevestigen</button>
                            </form>
                        </details>@endif

                    </td>@endif
                </tr>
                </tbody>
            </table>
        </div>
        <p class="portal-night-footnote">Belgische tijd. Per taak zie je de laatste geregistreerde uitvoering van de gekozen dag (ook een eventuele handmatige uitvoering). Na vijf minuten zonder registratie verschijnt ‘Geen registratie’. Een start zonder eindstatus ouder dan één uur vraagt controle. ‘Gelukt’ betekent dat de opdracht zonder gemelde fout eindigde; dit garandeert geen ontvangst van e-mail of Smartschool-berichten. Technische logs zijn niet beperkt tot de gekozen dag.</p>
    </section>

    @if($canConfigure && \Illuminate\Support\Facades\Schema::hasTable('nightly_report_settings'))
    <section class="library-form-card night-settings">
        <h2>Instellingen voor AD en rapportmail</h2>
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
                    @foreach(['ad_create'=>['Nieuwe accounts','Ontbrekende leerlingenaccounts aanmaken.'],'ad_move'=>['Klascorrecties','Klas-OU en klasgroepen corrigeren.'],'ad_transfer'=>['Campusovergangen','Bestaande accounts van Tichelrij (1ste en 2de jaar) naar Speelhof (3de–7de jaar) verplaatsen. Voor archiefaccounts moet ook ‘Terugkerende leerlingen opnieuw activeren’ aanstaan. Geen wachtwoordreset.'],'ad_password_options'=>['Wachtwoordopties','Volgens de ingestelde accountopties, zonder wachtwoordreset.'],'ad_structure'=>['Klasstructuur','Ontbrekende standaard OU’s en groepen aanmaken; maximaal 10 onderdelen.']] as $key=>$option)
                    <label class="night-option"><input type="checkbox" name="{{ $key }}" value="1" @disabled($key==='ad_transfer' && \App\Services\SchoolContext::id()!==1) @checked($nightly[$key])><span><strong>{{ $option[0] }}</strong><small>{{ $option[1] }}</small></span></label>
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
    @if($taskMonitoringEnabled)
    <details class="library-form-card night-details">
        <summary>Alle geregistreerde uitvoeringen <small>{{ $taskHistory->count() }} op deze dag · chronologisch</small></summary>
        @if($taskHistory->isEmpty())
            <p class="portal-users-card-intro">Geen uitvoeringen geregistreerd op deze datum.</p>
        @else
        <div class="library-table-wrap">
            <table class="library-table portal-night-history">
                <thead><tr><th>Start</th><th>Taak</th><th>Einde</th><th>Status</th><th>Resultaat</th></tr></thead>
                <tbody>
                @foreach($taskHistory as $run)
                    <tr>
                        <td class="portal-night-nowrap">{{ $run->started_local->format('H:i:s') }}</td>
                        <td><strong>{{ $scheduledTasks[$run->task_key]['title'] ?? $run->task_key }}</strong></td>
                        <td class="portal-night-nowrap">{{ $run->finished_local?->format('d/m H:i:s') ?? '—' }}</td>
                        <td><span class="portal-sync-status portal-sync-status-{{ $run->display_status }}">{{ $statusLabels[$run->display_status] }}</span></td>
                        <td class="portal-sync-result">{{ $run->summary ?: 'Geen samenvatting geregistreerd.' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </details>
    @endif

    <details class="library-form-card night-details">
        <summary>Wat doet elke taak?</summary>
        <div class="library-table-wrap">
            <table class="library-table">
                <thead><tr><th>Tijdstip</th><th>Taak</th><th>Omschrijving</th></tr></thead>
                <tbody>
                @foreach($scheduledTasks as $task)
                    <tr><td class="portal-night-nowrap">{{ $task['time'] ?: '—' }}</td><td><strong>{{ $task['title'] }}</strong></td><td>{{ $task['description'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>

</main>
@endsection
