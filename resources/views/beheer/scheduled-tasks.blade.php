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
    @if($canConfigure && \Illuminate\Support\Facades\Schema::hasTable('nightly_report_settings'))
    <section class="library-form-card">
    <h2>Automatisering en rapportmail</h2>
    <p>Alleen productie voert de nieuwe taken uit. Standaard testmodus; echte wijzigingen alleen na expliciete activering.</p>
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <form method="post" action="{{ route('beheer.scheduled-tasks.save-nightly') }}">@csrf
    <fieldset style="border:1px solid #dbe3eb;border-radius:10px;padding:16px;margin:16px 0"><legend>Active Directory</legend>
    <label><input type="checkbox" name="ad_enabled" value="1" @checked($nightly['ad_enabled'])> Nachtelijke AD-synchronisatie inschakelen</label>
    <div class="library-field"><label for="night-ad-time">Tijdstip</label><input id="night-ad-time" type="time" name="ad_time" value="{{ $nightly['ad_time'] }}" required></div>
    <div style="border-top:1px solid #dbe3eb;padding-top:12px;margin-top:12px">
    <h3>Uitvoeringsmodus</h3>
    <label style="display:block"><input type="radio" name="ad_apply" value="0" @checked(!$nightly['ad_apply'])> Testmodus (alleen lezen)</label>
    <label style="display:block"><input type="radio" name="ad_apply" value="1" @checked($nightly['ad_apply'])> Echte synchronisatie</label>
    <div class="library-field"><label for="night-ad-limit">Maximum aantal acties per nacht (1–100)</label><input id="night-ad-limit" type="number" min="1" max="100" name="ad_limit" value="{{ $nightly['ad_limit'] }}" required></div>
    @foreach(['ad_create'=>'Nieuwe leerlingenaccounts aanmaken','ad_move'=>'Klas-OU en klasgroepen corrigeren','ad_password_options'=>'Wachtwoordopties corrigeren indien ingeschakeld bij Accountinstellingen','ad_structure'=>'Ontbrekende standaard klasstructuren aanmaken (maximaal 10 onderdelen)'] as $key=>$label)
    <label style="display:block;margin:8px 0"><input type="checkbox" name="{{ $key }}" value="1" @checked($nightly[$key])> {{ $label }}</label>
    @endforeach
    <p>Schrijfmodus vereist een geslaagde, volledige Smartschool-leerlingensync van dezelfde dag. Stopt bij schrijffouten. Campusovergangen, blokkeringen en verwijderingen blijven uitgesloten.</p>
    <label style="display:block"><input type="checkbox" name="ad_write_confirm" value="1"> Ik bevestig dat de geselecteerde nachtelijke acties echte AD-wijzigingen mogen uitvoeren.</label>
    </div></fieldset>
    <fieldset style="border:1px solid #dbe3eb;border-radius:10px;padding:16px;margin:16px 0"><legend>Rapportage via e-mail</legend>
    <label><input type="checkbox" name="mail_enabled" value="1" @checked($nightly['mail_enabled'])> Dagelijks overzicht mailen</label>
    <div class="library-field"><label for="night-mail-time">Tijdstip dagrapport</label><input id="night-mail-time" type="time" name="mail_time" value="{{ $nightly['mail_time'] }}" required></div>
    <div class="library-field"><label for="night-recipients">Ontvangers (gescheiden door komma of nieuwe regel)</label><textarea id="night-recipients" name="recipients" rows="3">{{ $nightly['recipients'] }}</textarea></div>
    <label><input type="checkbox" name="mail_each_sync" value="1" @checked($nightly['mail_each_sync'])> Ook na elke geplande Smartschool- of AD-synchronisatie een afzonderlijke mail</label>
    <p>Alleen status en samengevatte aantallen; geen wachtwoorden, ruwe logs of leerlinglijsten.</p></fieldset>
    <button class="library-button library-button-primary">Instellingen opslaan</button></form></section>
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
