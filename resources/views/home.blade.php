@extends('layouts.app')

@section('title', session('ss_user') ? 'Dashboard' : 'Aanmelden')

@section('content')
    @php
        $schoolBrand = app(\App\Services\SchoolPortalSettings::class)->branding();
    @endphp
    @if(session('error'))
        <div class="portal-alert" role="alert">
            <strong>Aanmelden niet gelukt</strong>
            <p>{{ session('error') }}</p>
        </div>
    @endif

    @if(!session('ss_user'))
        <main class="portal-login" aria-labelledby="login-title">
            <section class="portal-login-panel">
                @if($schoolBrand['logo_url'])<img class="portal-login-logo" src="{{ $schoolBrand['logo_url'] }}" alt="{{ $schoolBrand['display_name'] }}">@endif
                <div class="portal-accent-line" aria-hidden="true"></div>
                <p class="portal-eyebrow">{{ mb_strtoupper($schoolBrand['campus']?:$schoolBrand['school_name']) }}</p>
                <h1 id="login-title">{{ $schoolBrand['name'] }}</h1>
                <p class="portal-login-lead">Eén centrale plek voor leerlingenbegeleiding, aanvragen en schooladministratie.</p>
                @if(\App\Services\CentralSchoolSession::enabled())
                    <a class="portal-login-cta" href="{{ route('central.schools.index') }}">Kies je school <span aria-hidden="true">→</span></a>
                    <p class="portal-login-help">Meld je aan met je eigen Smartschool-account. Heb je toegang tot meerdere scholen, dan kun je die na aanmelding kiezen.</p>
                @elseif(\App\Services\LocalSchoolDemo::enabled())
                    <a class="portal-login-cta" href="{{ url('/fake-login') }}">Aanmelden als testcollega <span aria-hidden="true">→</span></a>
                    <p class="portal-login-help">Lokale testomgeving met fictieve accounts. <a href="{{ url('/fake-login?as=ict') }}">Testen als ICT-coördinator</a></p>
                @else
                    <a class="portal-login-cta" href="{{ route('login') }}">
                        <span class="portal-smartschool-mark" aria-hidden="true">S</span>
                        Aanmelden via Smartschool
                        <span aria-hidden="true">→</span>
                    </a>
                    <p class="portal-login-help">Meld je aan met je Smartschool-account van {{ $schoolBrand['display_name'] }}.</p>
                @endif
            </section>
            @include('partials.login-art')
        </main>
        <footer class="portal-public-footer">{{ $schoolBrand['display_name'] }}</footer>
    @else
        <main class="portal-dashboard" aria-labelledby="dashboard-title">
            <div class="portal-dashboard-intro">
                <div>
                    <p class="portal-eyebrow">MIJN WERKOMGEVING</p>
                    <h1 id="dashboard-title">Welkom, {{ session('ss_user.voornaam', 'collega') }}!</h1>
                    <p>{{ $schoolBrand['display_name'] }} · Open een toepassing om aan de slag te gaan.</p>
                </div>
                @if($schoolBrand['mark_url']||$schoolBrand['logo_url'])
                <div class="portal-dashboard-brand" aria-hidden="true">
                    @if($schoolBrand['mark_url']||$schoolBrand['logo_url'])<img src="{{ $schoolBrand['logo_url']?:$schoolBrand['mark_url'] }}" alt="" class="portal-dashboard-brand-image">@endif
                </div>
                @endif
            </div>

            <section class="portal-dashboard-section" aria-labelledby="dashboard-applications-title">
            <h2 class="portal-section-title" id="dashboard-applications-title">Toepassingen</h2>
            <div class="portal-module-grid portal-module-grid-active">
                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.dashboard.view'))
                <a class="portal-module portal-module-active" href="{{ route('lvs.dashboard') }}">
                    <span class="portal-module-icon" aria-hidden="true">◎</span>
                    <strong>LVS</strong>
                    <span>Leerlingen opvolgen, meldingen registreren en leerlinginformatie raadplegen.</span>
                    <div class="portal-module-stats" aria-label="LVS-statistieken">
                        <div class="portal-module-stat"><span>Actieve leerlingen</span><strong>{{ isset($lvs['leerlingen']) ? number_format($lvs['leerlingen'], 0, ',', '.') : '—' }}</strong></div>
                        <div class="portal-module-stat"><span>Meldingen totaal</span><strong>{{ isset($lvs['meldingen']) ? number_format($lvs['meldingen'], 0, ',', '.') : '—' }}</strong></div>
                        <div class="portal-module-stat"><span>Meldingen deze maand</span><strong>{{ isset($lvs['meldingen_maand']) ? number_format($lvs['meldingen_maand'], 0, ',', '.') : '—' }}</strong></div>
                        <div class="portal-module-stat"><span>Vandaag jarig</span><strong>{{ isset($lvs['jarig_vandaag']) ? number_format($lvs['jarig_vandaag'], 0, ',', '.') : '—' }}</strong></div>
                    </div>
                    <span class="portal-module-footer">Open de toepassing <span aria-hidden="true">→</span></span>
                </a>
                @endif
                @include('partials.dashboard-library')
                @if(Route::has('ema.index') && !session('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request()) && app(\App\Services\LibraryAccess::class)->has(request(),'ema.view'))
                <a class="portal-module portal-module-active portal-module-ema" href="{{ route('ema.index') }}">
                    <span class="portal-module-icon" aria-hidden="true">▦</span>
                    <strong>EMA's</strong>
                    <span>Extra-murosactiviteiten aanvragen, goedkeuren, inplannen en opvolgen.</span>
                    @if(!empty($ema))
                    <div class="portal-module-stats" aria-label="EMA-statistieken">
                        @foreach($ema as $label=>$number)
                        <div class="portal-module-stat"><span>{{ $label }}</span><strong>{{ number_format($number,0,',','.') }}</strong></div>
                        @endforeach
                    </div>
                    @endif
                    <span class="portal-module-footer">Open de toepassing <span aria-hidden="true">→</span></span>
                </a>
                @endif
            </div>

            </section>

            @if(app(\App\Services\LibraryAccess::class)->isManager(request()))
            <section class="portal-dashboard-section" aria-labelledby="dashboard-management-title">
            <h2 class="portal-section-title" id="dashboard-management-title">Beheer en opvolging</h2>
            <div class="portal-module-grid portal-module-grid-management">
                <a class="portal-module portal-module-active" href="{{ route('beheer.dashboard') }}">
                    <span class="portal-module-icon" aria-hidden="true">⚙</span><strong>Beheer</strong><span>Schoolgegevens, instellingen, accounts en synchronisaties.</span>
                    <span class="portal-module-footer">Open beheer <span aria-hidden="true">→</span></span>
                </a>
                @if(\Illuminate\Support\Facades\Route::has('logs.index') && \App\Http\Controllers\PortalLogsController::canOpen(request(),app(\App\Services\LibraryAccess::class)))
                <a class="portal-module portal-module-active" href="{{ route('logs.index') }}">
                    <span class="portal-module-icon" aria-hidden="true">☷</span><strong>Logs</strong><span>Uitvoeringen, verzendingen en activiteiten opvolgen.</span>
                    <span class="portal-module-footer">Open logs <span aria-hidden="true">→</span></span>
                </a>
                @endif
            </div>
            </section>
            @endif
            <section class="portal-dashboard-section" aria-labelledby="dashboard-upcoming-title">
            <h2 class="portal-section-title portal-future-title" id="dashboard-upcoming-title">Binnenkort beschikbaar</h2>
            <div class="portal-module-grid portal-module-grid-future">
                <div class="portal-module portal-module-disabled" aria-disabled="true">
                    <span class="portal-module-icon" aria-hidden="true">▣</span><span class="portal-module-status">Binnenkort</span>
                    <strong>Aanvraag bestelling</strong>
                    <span>Bestellingen aanvragen, laten goedkeuren en opvolgen.</span>
                </div>
                <div class="portal-module portal-module-disabled" aria-disabled="true">
                    <span class="portal-module-icon" aria-hidden="true">◈</span><span class="portal-module-status">Binnenkort</span>
                    <strong>EDBI-instrument</strong>
                    <span>Toekomstige module voor het EDBI-instrument.</span>
                </div>

                <div class="portal-module portal-module-disabled" aria-disabled="true">
                    <span class="portal-module-icon" aria-hidden="true">⊕</span><span class="portal-module-status">Binnenkort</span>
                    <strong>Onboarding personeel</strong>
                    <span>Nieuwe personeelsleden registreren en hun opstart begeleiden.</span>
                </div>
                <div class="portal-module portal-module-disabled" aria-disabled="true">
                    <span class="portal-module-icon" aria-hidden="true">◇</span><span class="portal-module-status">Binnenkort</span>
                    <strong>Nascholingen</strong>
                    <span>Nascholingen aanvragen, opvolgen en beheren.</span>
                </div>
            </div>
            </section>

        </main>
    @endif
@endsection
