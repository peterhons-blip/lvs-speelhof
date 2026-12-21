@extends('layouts.app')
@section('title','Platformbeheer · Platformbeheerders')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=3">
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer','url'=>route('platform.schools.index')],['label'=>'Platformbeheerders']]])
@endsection
@section('content')
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading"><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Platformbeheerders</h1><p>Beheer wie toegang heeft tot de instellingen van alle scholen en de gedeelde serverstatus.</p></div>
        <a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug naar scholen</a>
    </div>
    @if(session('success'))<div role="status" class="platform-notice">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="platform-notice is-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)
        <div class="platform-notice is-error">Platformbeheerders beheren is pas beschikbaar na de migratie. De bestaande serverrechten blijven werken.</div>
    @else
    <section class="platform-section">
        <h2>Beheerrechten</h2>
        <p>Een beschermd noodaccount wordt op de server beheerd. Je eigen rechten kun je hier niet intrekken.</p>
        <div class="library-table-wrap"><table class="library-table">
            <thead><tr><th>Personeelslid</th><th>Status</th><th>Gekoppelde campusaccounts</th><th>Actie</th></tr></thead>
            <tbody>
            @forelse($admins as $admin)
                @php($user=$admin['user'])
                <tr>
                    <td><strong>{{ $user ? trim($user->voornaam.' '.$user->name) : 'Medewerker #'.$admin['id'] }}</strong><br><small>{{ $user->smartschool_gebruikersnaam ?? 'Account niet gevonden' }}</small></td>
                    <td>{{ $admin['protected']?'Beschermd noodaccount':'Via portaal toegekend' }}<br><small>{{ $admin['active']?'Actief':'Niet geschikt of identiteit gewijzigd' }}</small></td>
                    <td>
                        @forelse($admin['links'] as $link)
                            <div>{{ $link->schoolnaam ?? 'School '.$link->school_id }} · {{ $link->smartschool_gebruikersnaam ?? 'Account niet gevonden' }}
                                <small>({{ $link->groupname ?? 'onbekende rol' }}{{ !$link->allowed_login || !$link->smartschool_active ? ', niet actief' : '' }})</small></div>
                        @empty<span class="platform-muted">Geen koppeling</span>@endforelse
                    </td>
                    <td>
                        @if(!$admin['protected'] && $admin['id']!==$actor)
                            <form method="post" action="{{ route('platform.admins.update') }}">
                                @csrf
                                <input type="hidden" name="operation" value="revoke">
                                <input type="hidden" name="staff_id" value="{{ $admin['id'] }}">
                                <label><input type="checkbox" name="confirmed" value="1" required> Intrekking bevestigen</label>
                                <button class="library-button library-button-secondary" type="submit">Rechten intrekken</button>
                            </form>
                        @else<span class="platform-muted">Beschermd</span>@endif
                    </td>
                </tr>
            @empty<tr><td colspan="4">Geen platformbeheerders gevonden.</td></tr>@endforelse
            </tbody>
        </table></div>
    </section>
    <section class="platform-section">
        <h2>Platformbeheerder toevoegen</h2>
        <p>Alleen actieve ICT-coördinatoren van de beheercampus komen in aanmerking. Gekoppelde ICT-accounts op andere campussen krijgen toegang zolang de koppeling geldig is.</p>
        @if($candidates->isEmpty())
            <p class="platform-muted">Geen andere geschikte ICT-coördinatoren.</p>
        @else
        <form method="post" action="{{ route('platform.admins.update') }}" class="platform-default-form">
            @csrf
            <input type="hidden" name="operation" value="grant">
            <div class="platform-field">
                <label for="platform-admin-selection">ICT-coördinator</label>
                <select id="platform-admin-selection" name="selection" required>
                    <option value="">Selecteer personeelslid</option>
                    @foreach($candidates as $candidate)
                        <option value="{{ $candidate['selection'] }}">{{ $candidate['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <label><input type="checkbox" name="confirmed" value="1" required> Ik geef deze persoon beheerrechten voor het volledige platform.</label>
            <button type="submit" class="library-button library-button-primary">Platformbeheerrechten toekennen</button>
        </form>
        @endif
    </section>
    <section class="platform-section">
        <h2>Historiek</h2>
        <div class="library-table-wrap"><table class="library-table">
            <thead><tr><th>Tijdstip</th><th>Actie</th><th>Personeelslid</th><th>Uitgevoerd door</th></tr></thead>
            <tbody>
                @forelse($history as $row)
                    <tr><td>{{ $row['at'] }}</td><td>{{ $row['event']==='platform_admin_granted'?'Toegekend':'Ingetrokken' }}</td><td>{{ $row['target'] }}</td><td>{{ $row['actor'] }}</td></tr>
                @empty<tr><td colspan="4">Nog geen wijzigingen geregistreerd.</td></tr>@endforelse
            </tbody>
        </table></div>
        <p class="platform-muted">Laatste 100 wijzigingen.</p>
    </section>
    @endif
</main>
@endsection
