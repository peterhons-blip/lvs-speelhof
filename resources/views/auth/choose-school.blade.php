@extends('layouts.app')
@section('title','School kiezen')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'School kiezen']]])
@endsection
@section('content')
<main class="portal-school-directory" aria-labelledby="school-choice-title">
    <header class="portal-directory-header">
        <div class="portal-directory-heading">
            <p class="portal-eyebrow">SCHOOLPORTALEN</p>
            <h1 id="school-choice-title">Kies je school</h1>
            <p>{{ session('ss_user')?'Open een ander schoolportaal of keer terug naar je huidige school.':'Meld je aan bij de school waar je wilt werken.' }}</p>
        </div>
        @if(session('ss_user'))
            <a class="portal-directory-back" href="{{ route('home') }}">← Terug naar dashboard</a>
        @elseif($defaultSchool)
            <a class="portal-directory-back" href="{{ route('central.school.login',$defaultSchool->slug) }}">← Terug naar aanmelden</a>
        @endif
    </header>
    @if(session('error'))<div class="portal-alert" role="alert">{{ session('error') }}</div>@endif
    @if(\App\Services\LocalSchoolDemo::enabled())<p class="portal-central-note">Lokale testomgeving · uitsluitend fictieve accounts.</p>@endif
    <div class="portal-directory-section-head">
        <h2>Beschikbare scholen</h2>
        <span>{{ $schools->count() }} {{ $schools->count()===1?'school':'scholen' }}</span>
    </div>
    <div class="portal-directory-grid {{ $schools->count()===1?'is-single':'' }}">
        @forelse($schools as $school)
            <article class="portal-directory-card {{ $school->current?'is-current':'' }} {{ $preferred===$school->id?'is-preferred':'' }}">
                <div class="portal-directory-card-top">
                    <div class="portal-directory-logo">
                        @if($school->brand['logo_url'])
                            <img src="{{ $school->brand['logo_url'] }}" alt="">
                        @else
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6M9 11h.01M15 11h.01M12 5V2l4 2-4 2"/></svg>
                        @endif
                    </div>
                    <span class="portal-directory-status {{ $school->current?'is-active':($school->account?'is-verified':'is-guest') }}">
                        {{ $school->current?'Huidige school':($school->account?'Aangemeld':'Aanmelden') }}
                    </span>
                </div>
                <div class="portal-directory-school">
                    <h3>{{ $school->name }}</h3>
                    @if($school->brand['campus'] || $school->brand['city'])
                        <p>{{ implode(' · ',array_filter([$school->brand['campus'],$school->brand['city']])) }}</p>
                    @endif
                </div>
                @if($school->account)
                    <div class="portal-directory-account">
                        <span class="portal-directory-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($school->account,0,1)) }}</span>
                        <div><strong>{{ $school->account }}</strong><small>{{ $school->role }}</small></div>
                    </div>
                @else
                    <p class="portal-directory-description">Gebruik je Smartschool-account van deze school om het portaal te openen.</p>
                @endif
                <div class="portal-directory-actions">
                    @if($school->current)
                        <a class="library-button library-button-primary portal-directory-primary" href="{{ route('home') }}">Naar dashboard <span aria-hidden="true">→</span></a>
                    @elseif($school->account)
                        <form method="post" action="{{ route('central.schools.select',$school->id) }}">
                            @csrf
                            <button type="submit" class="library-button library-button-primary portal-directory-primary">Wissel naar deze school <span aria-hidden="true">→</span></button>
                        </form>
                    @else
                        <a class="library-button library-button-primary portal-directory-primary" href="{{ route('central.school.login',$school->slug) }}">Aanmelden via Smartschool <span aria-hidden="true">→</span></a>
                    @endif
                    @if($school->account)<a class="portal-central-link" href="{{ route('central.school.login',$school->slug) }}">Andere aanmelding</a>@endif
                </div>
            </article>
        @empty
            <div class="portal-directory-empty"><strong>Geen beschikbare schoolportalen</strong><p>Neem contact op met je schoolbeheerder.</p></div>
        @endforelse
    </div>
    <footer class="portal-directory-note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/></svg>
        <p>Je aanmelding en toegangsrechten worden per school gecontroleerd.</p>
    </footer>
</main>
@endsection
