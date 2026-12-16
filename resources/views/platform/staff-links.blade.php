@extends('layouts.app')
@section('title','Personeelsaccounts koppelen')
@push('styles')
<style>
.link-panel{background:white;border:1px solid #dce5e8;border-radius:16px;padding:24px;margin:18px 0}
.link-panel h2{margin-top:0;font-size:1.2rem}
.link-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(320px,100%),1fr));gap:18px;margin:20px 0}
.link-grid select{display:block;width:100%;margin-top:8px;padding:12px;border:1px solid #b8cbd0;border-radius:9px}
.link-confirm{display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between}
.link-row{border-top:1px solid #dce5e8;padding:16px 0}
</style>
@endpush
@section('content')
<main class="library-page">
    <a href="{{ route('platform.schools.index') }}">← Terug naar scholen</a>
    <h1>Personeelsaccounts koppelen</h1>
    <p>Na één aanmelding kan een medewerker wisselen tussen de gekoppelde scholen. Elke school behoudt haar eigen rechten en vrijgavestatus.</p>
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <form method="post" class="link-panel" action="{{ route('platform.schools.accounts') }}">
        @csrf
        <h2>Nieuwe koppeling</h2>
        <p>Controleer de identiteit bij beide campussen. Dezelfde gebruikersnaam kan bij twee verschillende personen horen. Een koppeling geeft toegang in beide richtingen, ook tot lokale beheerdersrechten.</p>
        <div class="link-grid">
        @foreach($schools as $id=>$name)
            <label><strong>{{ $name }}</strong>
                <select name="accounts[{{ $id }}]">
                    <option value="">Geen account geselecteerd</option>
                    @foreach($available->get($id,[]) as $user)
                        @php($hash=\App\Services\StaffSchoolLinks::fingerprint($user))
                        @if($hash)
                            <option value="{{ $user->id }}:{{ $hash }}">{{ $user->name }} {{ $user->voornaam }} · {{ $user->smartschool_gebruikersnaam }} · {{ $user->groupname }} (#{{ $user->id }})</option>
                        @endif
                    @endforeach
                </select>
            </label>
        @endforeach
        </div>
        <p>Ontbreekt een account? Controleer de personeelsimport, de aanmeldrechten en de bestaande koppelingen.</p>
        <div class="link-confirm">
            <label><input type="checkbox" required name="confirmed" value="1"> Ik heb gecontroleerd dat deze accounts van dezelfde persoon zijn.</label>
            <button type="submit" class="library-button library-button-primary">Accounts koppelen</button>
        </div>
    </form>
    <section class="link-panel">
        <h2>Bestaande koppelingen ({{ $links->groupBy('person_uuid')->count() }})</h2>
        @forelse($links->groupBy('person_uuid') as $uuid=>$group)
            <div class="link-row">
            @foreach($group as $row)
                @php($member=$staff->get($row->user_id))
                <p><strong>{{ $schools[$row->school_id]??'School #'.$row->school_id }}</strong> ·
                @if($member && $member->schoolid==$row->school_id && \App\Services\StaffSchoolLinks::fingerprint($member)===$row->fingerprint)
                    {{ $member->voornaam }} {{ $member->name }} · {{ $member->smartschool_gebruikersnaam }} · {{ $member->groupname }}
                @else
                    Account #{{ $row->user_id }} gewijzigd of niet beschikbaar
                @endif
                </p>
            @endforeach
            <details><summary>Koppeling verwijderen</summary>
                <form method="post" class="link-confirm" action="{{ route('platform.schools.accounts') }}">
                    @csrf
                    <input type="hidden" name="remove" value="{{ $uuid }}">
                    <label><input type="checkbox" name="confirmed" value="1" required> Wisselen stopzetten voor deze accounts. De accounts blijven bestaan.</label>
                    <button class="library-button library-button-secondary" type="submit">Verwijderen</button>
                </form>
            </details>
            </div>
        @empty
            <p>Er zijn nog geen accounts gekoppeld.</p>
        @endforelse
    </section>
</main>
@endsection
