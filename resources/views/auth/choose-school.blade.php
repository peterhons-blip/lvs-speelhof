@extends('layouts.app')
@section('title','School kiezen')
@section('content')
<main class="portal-central-page">
    <header class="portal-central-head"><p class="portal-eyebrow">SCHOOLPORTALEN</p><h1>Kies je school</h1><p>Open de school waar je wilt werken. Je meldt je de eerste keer aan met het Smartschool-account van die school.</p></header>
    @if(session('error'))<div class="portal-alert" role="alert">{{ session('error') }}</div>@endif
    @if(\App\Services\LocalSchoolDemo::enabled())<p class="portal-central-note">Lokale testomgeving · uitsluitend fictieve accounts.</p>@endif
    <div class="portal-central-grid">
        @forelse($schools as $school)
            <article class="portal-central-card @if($school->current) is-current @endif @if($preferred===$school->id) is-preferred @endif">
                <div class="portal-central-card-head"><span class="portal-central-icon" aria-hidden="true">▦</span><div><h2>{{ $school->name }}</h2><p>{{ $school->current?'Huidige school':($school->account?'Aangemeld':'Aanmelding vereist') }}</p></div></div>
                @if($school->account)<p class="portal-central-account">{{ $school->account }} · {{ $school->role }}</p>@endif
                @if($school->account)
                    <form method="post" action="{{ route('central.schools.select',$school->id) }}">@csrf<button type="submit" class="library-button library-button-primary">{{ $school->current?'Naar dashboard':'Wissel naar deze school' }}</button></form>
                    <a class="portal-central-link" href="{{ route('central.school.login',$school->slug) }}">Andere aanmelding</a>
                @else
                    <a class="library-button library-button-primary" href="{{ route('central.school.login',$school->slug) }}">Aanmelden</a>
                @endif
            </article>
        @empty
            <p class="portal-central-note">Er zijn momenteel geen schoolportalen beschikbaar.</p>
        @endforelse
    </div>
    <a class="portal-central-link" href="{{ route('home') }}">Terug naar startpagina</a>
</main>
@endsection
