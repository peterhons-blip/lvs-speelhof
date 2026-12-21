@extends('layouts.app')
@section('title','Platformbeheer · Scholen')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=3">
<style>
.campus-card{background:white;border:1px solid #dce5e8;border-radius:16px;box-shadow:0 3px 10px #12334a06;overflow:hidden;color:#102e47;scroll-margin-top:110px}
.campus-card header,.campus-actions,.campus-tools{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.campus-card header{padding:21px 24px 12px;justify-content:space-between}
.campus-card h2{font-size:18px;margin:0 0 5px;line-height:1.35}
.campus-card small,.campus-hint{color:#516779;font-size:13px;line-height:1.55}
.campus-pill{font-weight:700;font-size:13px;border-radius:20px;padding:7px 14px;background:#fff2d6;color:#80520b}
.campus-pill.active{color:#10614e;background:#def6ec}.campus-pill.ict,.campus-pill.test{background:#e2edff;color:#214e92}.campus-pill.blocked{background:#fee8eb;color:#982439}
.campus-actions{padding:8px 24px 17px}.campus-actions .library-button{min-height:38px}
.campus-url{display:block;overflow-wrap:anywhere;padding:0 24px 14px;font-size:13px;color:#516779}
.campus-card details{background:#f6fafb;border-top:1px solid #e1eaec;padding:14px 24px}
.campus-card summary{cursor:pointer;font-weight:650;font-size:14px}
.campus-checks{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:10px;margin:16px 0;font-size:14px}
.campus-checks span{color:#80520b}.campus-checks .done{color:#10614e}
.campus-tools{margin:14px 0}.campus-tools select{background:white;color:inherit;padding:10px;border:1px solid #bacbd1;border-radius:9px}
.campus-report{background:#e2f1ff;padding:14px;border-radius:10px;line-height:1.6}
@media(max-width:600px){.campus-actions .library-button{width:100%}.campus-card header,.campus-card details,.campus-actions,.campus-url{padding-inline:15px}}
</style>
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer'],['label'=>'Scholen']]])
@endsection
@section('content')
@php
    $demo = \App\Services\LocalSchoolDemo::enabled();
    $available = $portalLinks->filter()->count();
    $central = \App\Services\CentralSchoolSession::enabled();
@endphp
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading"><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Scholen</h1><p>Beheer schoolportalen, afzonderlijke koppelingen en schoolinstellingen.</p></div>
        @unless($demo)
            <a class="library-button library-button-secondary" href="{{ route('platform.admins.index') }}">Platformbeheerders</a>
            <a class="library-button library-button-secondary" href="{{ route('platform.schools.index',['health'=>1]) }}">Gezondheidscontrole</a>
        @endunless
        @if($ready && \App\Services\StaffSchoolLinks::ready())
            <a class="library-button library-button-secondary" href="{{ route('platform.schools.accounts') }}">Personeelsaccounts koppelen</a>
        @endif
        @if($ready)<a class="library-button library-button-primary" href="{{ route('platform.schools.create') }}">+ Nieuwe school</a>@endif
    </div>
    @if(session('success'))<div role="status" class="platform-notice">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="platform-notice is-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)<div class="platform-notice is-error">De schoolconfiguratietabellen zijn nog niet geïnstalleerd.</div>@endif
    <div class="platform-overview">
        <div class="platform-metric"><span>Geregistreerde scholen</span><strong>{{ $schools->count() }}</strong></div>
        <div class="platform-metric"><span>Beschikbare portalen</span><strong>{{ $available }}</strong></div>
        <div class="platform-metric"><span>Nog niet beschikbaar</span><strong>{{ $schools->count()-$available }}</strong></div>
    </div>
    @if($central)
    <section class="platform-section platform-default-login">
        <div class="platform-section-head">
            <span class="platform-section-number" aria-hidden="true">⌂</span>
            <div><h2>Standaard aanmeldpagina</h2><p>Bepaal wat bezoekers zien op het algemene startadres. Dit verandert geen schoolrechten of bestaande sessies.</p></div>
        </div>
        @if($loginReady)
            <form method="post" action="{{ route('platform.schools.default') }}" class="platform-default-form">
                @csrf
                <div class="platform-field">
                    <label for="default-school-id">Startadres openen met</label>
                    <select id="default-school-id" name="default_school_id" required>
                        <option value="0" @selected((int)old('default_school_id',$defaultSchool?->id??0)===0)>Algemene schoolkeuzepagina</option>
                        @foreach($loginChoices as $choice)
                            <option value="{{ $choice->id }}" @selected((int)old('default_school_id',$defaultSchool?->id??0)===$choice->id)>{{ $choice->name }}</option>
                        @endforeach
                    </select>
                    <small>Alleen beschikbare schoolportalen kunnen als standaard worden ingesteld.</small>
                </div>
                <button class="library-button library-button-primary" type="submit">Opslaan</button>
            </form>
            <div class="platform-default-preview">
                <span>Huidige startpagina</span>
                <strong>{{ $defaultSchool?->name ?? 'Algemene schoolkeuzepagina' }}</strong>
                <a class="portal-central-link" href="{{ $defaultSchool?route('central.school.login',$defaultSchool->slug):route('central.schools.index') }}">Bekijk aanmeldpagina →</a>
            </div>
        @else
            <p class="platform-muted">Voer eerst de migratie voor de platforminstellingen uit. De bestaande startpagina blijft actief.</p>
        @endif
    </section>
    @endif
    <div class="platform-school-list">
        @forelse($schools as $school)
            @php
                $link = $portalLinks->get($school->id);
                $schoolHost = (int)$school->id===1?parse_url(config('app.url'),PHP_URL_HOST):($configured->get($school->id)->portal_host??null);
                if ($central) $schoolHost = \App\Services\CentralSchoolSession::origin().'/s/'.\App\Services\SchoolPortalSlug::forSchool((int)$school->id,$configured->get($school->id)->portal_slug??null).'/login';
            @endphp
            @php
                $id=(int)$school->id;
                $stage=\App\Services\SchoolReadiness::state($id);
                $primary=$id===1;
                $editable=$ready && !$demo && ($primary ? $central : $configured->has($id));
                $policy=\App\Services\SchoolRelease::policy($id);
                $canRelease=\App\Services\SchoolRelease::ready();
                $checks=$editable?\App\Services\SchoolReadiness::checks($id):[];
                $report=session('stage_report');
            @endphp
            <article class="campus-card" id="school-{{ $id }}">
                <header>
                    <div><h2>{{ \App\Services\SchoolPortalSettings::displayName($configured->get($id)?->school_name??$school->schoolnaam,$configured->get($id)?->campus??($id===1?config('portal_tenancy.campus'):null)) }}</h2>
                    <small>School-ID {{ $id }} &nbsp;·&nbsp; Instellingsnummer {{ $school->instellingsnummer }}
                    @if($central && $defaultSchool?->id===$id) · <strong>Standaardschool</strong>@endif
                    </small></div>
                    <span class="campus-pill {{ $stage }}">{{ $demo?'Lokale testomgeving':\App\Services\SchoolReadiness::STATES[$stage] }}</span>
                </header>
                @if($schoolHost)<span class="campus-url">{{ $link?'Aanmeldadres':'Voorzien aanmeldadres (gesloten)' }} · {{ $schoolHost }}</span>@endif
                <div class="campus-actions">
                    @if($link && $central && $id!==\App\Services\SchoolContext::id() && \App\Services\CentralSchoolSession::account(request(),$id))
                        <form method="post" action="{{ route('central.schools.select',$id) }}">
                            @csrf
                            <input type="hidden" name="linked_switch" value="1">
                            <button type="submit" class="library-button library-button-secondary">Portaal openen</button>
                        </form>
                    @elseif($link)<a class="library-button library-button-secondary" href="{{ $link }}" @unless($central) target="_blank" rel="noopener noreferrer" @endunless>Portaal openen</a>@endif
                    @if($ready && ((int)$school->id>1 || ($central && $link)))<a class="library-button library-button-primary" href="{{ route('platform.schools.edit',$school->id) }}">School beheren</a>
                @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$school->id,'smartschool']) }}">Smartschool-instellingen</a>
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$school->id,'smtp']) }}">E-mailinstellingen (SMTP)</a>
                @endif
                @endif
                </div>
                @if($editable)
                <details @if($stage==='test' || ($report[0]??null)===$id) open @endif>
                    <summary>Schoolstatus en controles &nbsp;·&nbsp; {{ count(array_filter($checks)) }} van {{ count($checks) }} ingesteld</summary>
                    <div class="campus-checks">
                        @foreach($checks as $item=>$ok)
                            <span class="{{ $ok?'done':'' }}">{{ $ok?'✓':'○' }} {{ $item }}</span>
                        @endforeach
                    </div>
                    @if(\Illuminate\Support\Facades\Schema::hasTable('campus_admin_grants'))
                    <a href="{{ route('platform.schools.edit',$id) }}#ict">ICT-beheerders beheren →</a>
                    @endif
                    <p class="campus-hint">De vinkjes tonen wat is ingesteld. Test de verbindingen afzonderlijk via Smartschool en SMTP.</p>
                    <form class="campus-tools" method="post" action="{{ route('platform.schools.stage',$id) }}">
                        @csrf
                        <label for="stage-{{ $id }}">Schoolstatus</label>
                        <select id="stage-{{ $id }}" name="stage">
                            @foreach(\App\Services\SchoolReadiness::STATES as $key=>$label)
                            @continue($primary && $key!=='active')
                            <option value="{{ $key }}" @selected($stage===$key) @disabled(!$canRelease && in_array($key,['active','ict'],true))>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if($canRelease)
                        <div style="flex:1 0 100%;display:grid;gap:10px">
                            <label><input type="checkbox" name="sync_enabled" value="1" @checked($policy?->sync_enabled ?? $primary)> Synchronisaties toestaan</label>
                            <label><input type="checkbox" name="jobs_enabled" value="1" @checked($policy?->jobs_enabled ?? $primary)> Ingeschakelde taken automatisch uitvoeren</label>
                            <label><input type="checkbox" name="messages_enabled" value="1" @checked($policy?->messages_enabled ?? $primary)> E-mail, Smartschool-berichten en co-accountwijzigingen toestaan</label>
                            @if($primary)
                            <p class="campus-hint">De beheercampus blijft actief zodat Platformbeheer bereikbaar blijft. De drie opties gelden alleen voor deze campus.</p>
                            @else
                            <p class="campus-hint"><strong>Alleen ICT</strong> laat campusbeheerders aanmelden en op verzoek synchroniseren. Automatische taken en berichten blijven uit. <strong>Actief</strong> geeft toegang volgens de ingestelde gebruikersrechten. Voorbereiding, testfase en blokkeren sluiten het portaal en zetten alle drie de opties uit.</p>
                            @endif
                            <label><input type="checkbox" name="confirm_release" value="1"> Ik bevestig het openen of wijzigen van de toegang voor <strong>{{ $configured->get($id)?->campus ?: $school->schoolnaam }}</strong> (school {{ $id }}).</label>
                        </div>
                        @else
                        <p>Vrijgave vereist de centrale aanmelding en de migratie voor schoolstatussen.</p>
                        @endif
                        <button class="library-button library-button-primary" @disabled($primary && !$canRelease)>Status bewaren</button>
                    </form>
                    @if($stage==='test')
                        <form class="campus-tools" method="post" action="{{ route('platform.schools.stage',$id) }}">
                            @csrf
                            <button class="library-button library-button-secondary" name="stage" value="preview">Personeel en leerlingen tellen via SOAP</button>
                        </form>
                        @if(($report[0]??null)===$id)<p class="campus-report" role="status">{{ $report[1] }}</p>@endif
                    @endif
                </details>
                @endif
            </article>
        @empty
            <div class="platform-section"><p>Er zijn nog geen scholen geregistreerd.</p></div>
        @endforelse
    </div>
    <div class="platform-info">
        <p><strong>Toegang per school.</strong> {{ $central?'Alle scholen delen één domein. Iedere school heeft haar eigen aanmeldlink; wisselen gebeurt via de actieve sessie.':'Een portaal opent in een nieuw tabblad.' }} Je meldt je aan met het account en de rechten van die school. Platformbeheer verleent geen automatische toegang tot andere schoolportalen.</p>
        <p>{{ $demo?'Lokale testomgeving: uitsluitend de twee fictieve schoolportalen zijn toegankelijk. Externe koppelingen en geplande taken zijn geblokkeerd.':'Je beheert de toegang en automatische taken per campus via Schoolstatus en controles.' }}</p>
    </div>
</main>
@endsection
