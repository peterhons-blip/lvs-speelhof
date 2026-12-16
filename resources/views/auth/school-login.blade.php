@extends('layouts.app')
@section('title','Aanmelden · '.$loginBrand['name'])
@section('content')
    @if(session('error'))
        <div class="portal-alert" role="alert">
            <strong>Aanmelden niet gelukt</strong>
            <p>{{ session('error') }}</p>
        </div>
    @endif
    <main class="portal-login" aria-labelledby="login-title">
        <section class="portal-login-panel">
            @if($loginBrand['logo_url'])
                <img class="portal-login-logo" src="{{ $loginBrand['logo_url'] }}" alt="{{ $loginBrand['display_name'] }}">
            @endif
            <div class="portal-accent-line" aria-hidden="true"></div>
            <p class="portal-eyebrow">{{ mb_strtoupper($loginBrand['campus']?:$loginBrand['school_name']) }}</p>
            <h1 id="login-title">{{ $loginBrand['name'] }}</h1>
            <p class="portal-login-lead">Eén centrale plek voor leerlingenbegeleiding, aanvragen en schooladministratie.</p>
            @if($external)
                <p class="portal-login-help">Meld je eerst af bij je huidige leerling- of ouderaccount.</p>
                <a class="portal-login-cta" href="{{ route('logout') }}">Uitloggen <span aria-hidden="true">→</span></a>
            @else
                @if($account)
                    <p class="portal-central-account">Aangemeld als {{ trim(($account['voornaam']??'').' '.($account['naam']??'')) }} · {{ $account['groupname'] }}</p>
                    <form class="portal-school-login-form" method="post" action="{{ route('central.schools.select',$school->id) }}">
                        @csrf
                        <button type="submit" class="portal-login-cta">Naar schoolportaal <span aria-hidden="true">→</span></button>
                    </form>
                @endif
                <form class="portal-school-login-form" method="post" action="{{ route('central.schools.select',$school->id) }}">
                    @csrf
                    <input type="hidden" name="reauth" value="1">
                    @if(\App\Services\LocalSchoolDemo::enabled())
                        <p class="portal-central-note">Lokale testaanmelding</p>
                        <div class="portal-demo-buttons"><button name="as" value="colleague" class="library-button library-button-primary">Testcollega</button><button name="as" value="ict" class="library-button library-button-secondary">ICT-coördinator</button><button name="as" value="teacher" class="library-button library-button-secondary">Leerkracht</button></div>
                    @else
                        <button class="portal-login-cta" type="submit">
                            <span class="portal-smartschool-mark" aria-hidden="true">S</span>
                            {{ $account?'Opnieuw aanmelden via Smartschool':'Aanmelden via Smartschool' }}
                            <span aria-hidden="true">→</span>
                        </button>
                    @endif
                </form>
                <p class="portal-login-help">Meld je aan met je Smartschool-account van {{ $loginBrand['display_name'] }}.</p>
                <div style="display:flex;flex-wrap:wrap;gap:8px 20px;align-items:baseline">
                    <a class="portal-central-link portal-other-school-link" href="{{ route('central.schools.index') }}">Andere school kiezen</a>
                    @if(session('ss_user'))
                        <a class="portal-central-link portal-other-school-link" href="{{ route('home') }}">← Terug naar mijn dashboard</a>
                    @endif
                </div>
            @endif
        </section>
        @include('partials.login-art')
    </main>
    <footer class="portal-public-footer">{{ $loginBrand['display_name'] }}</footer>
@endsection
