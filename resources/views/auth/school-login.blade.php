@extends('layouts.app')
@section('title','Aanmelden · '.$school->name)
@section('content')
<main class="portal-central-page portal-school-login-page">
    <a class="portal-central-link" href="{{ route('central.schools.index') }}">← Alle schoolportalen</a>
    <section class="portal-central-card portal-school-login-card">
        @if($school->id===1)
            <img class="portal-login-logo" src="{{ asset(config('portal_tenancy.logo')) }}" alt="{{ $school->name }}">
        @elseif(\App\Services\SchoolBrand::hasLogo($school->id))
            <img class="portal-login-logo" src="{{ route('central.school.logo',$school->slug) }}" alt="{{ $school->name }}">
        @endif
        <p class="portal-eyebrow">AANMELDEN BIJ</p><h1>{{ $school->name }}</h1>
        <p>Gebruik het Smartschool-account waarmee je toegang hebt tot deze school.</p>
        @if($external)
            <p class="portal-central-note">Meld je eerst af bij je huidige leerling- of ouderaccount.</p>
            <a class="library-button library-button-primary" href="{{ route('logout') }}">Uitloggen</a>
        @else
            @if($account)
                <p class="portal-central-account">Aangemeld als {{ trim(($account['voornaam']??'').' '.($account['naam']??'')) }} · {{ $account['groupname'] }}</p>
                <form method="post" action="{{ route('central.schools.select',$school->id) }}">@csrf<button type="submit" class="library-button library-button-primary">Naar schoolportaal</button></form>
            @endif
            <form method="post" action="{{ route('central.schools.select',$school->id) }}">
                @csrf
                <input type="hidden" name="reauth" value="1">
                @if(\App\Services\LocalSchoolDemo::enabled())
                    <p class="portal-central-note">Lokale testaanmelding</p>
                    <div class="portal-demo-buttons"><button name="as" value="colleague" class="library-button library-button-primary">Testcollega</button><button name="as" value="ict" class="library-button library-button-secondary">ICT-coördinator</button><button name="as" value="teacher" class="library-button library-button-secondary">Leerkracht</button></div>
                @else
                    <button class="portal-login-cta" type="submit"><span class="portal-smartschool-mark" aria-hidden="true">S</span>{{ $account?'Opnieuw aanmelden via Smartschool':'Aanmelden via Smartschool' }}<span aria-hidden="true">→</span></button>
                @endif
            </form>
        @endif
    </section>
</main>
@endsection
