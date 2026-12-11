@extends('layouts.app')
@section('title', 'Personeel synchroniseren')
@section('breadcrumbs')
@include('partials.breadcrumbs', ['items' => [
    ['label' => 'Dashboard', 'url' => route('home')],
    ['label' => 'Beheer', 'url' => route('beheer.users.index')],
    ['label' => 'Personeel synchroniseren'],
]])
@endsection
@section('content')
<main class="library-page portal-users-page portal-staff-sync-page">
    <div class="library-page-head">
        <div>
            <p class="portal-eyebrow">PORTAALBEHEER / SMARTSCHOOL</p>
            <h1>Personeel synchroniseren</h1>
            <p>Haal leerkrachten en administratieve personeelsleden inclusief subgroepen rechtstreeks uit Smartschool op.</p>
        </div>
        <a class="library-button library-button-secondary" href="{{ route('beheer.users.index') }}">Terug naar gebruikers</a>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="library-form-card">
        <h2>Smartschool-brongroepen</h2>
        <p>Actieve instellingen voor de nachtelijke synchronisatie.</p>
        <table class="library-table"><thead><tr><th>Smartschoolgroep</th><th>Standaardrol LVS</th></tr></thead><tbody>
        @foreach($activeGroups as $name=>$role)<tr><td>{{ $name }}</td><td>{{ ucfirst($role) }}</td></tr>@endforeach
        </tbody></table>
        @if($sourcesReady && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()))
            <h3 style="margin-top:20px">Instellingen wijzigen</h3>
            <p class="library-help">Voer de exacte Smartschoolgroepsnamen in. Alle subgroepen worden mee opgehaald. Gebruik uitsluitend personeelsgroepen. Bewaar eerst een voorstel, test het en activeer het pas na controle. Bij verwijdering van een bron kunnen accounts geblokkeerd worden.</p>
            <form method="post" action="{{ route('beheer.staff-sync.settings') }}">
                @csrf
                <input type="hidden" name="action" value="stage">
                <div id="staff-source-rows">
                @foreach(old('groups',collect($pendingGroups??$activeGroups)->map(fn($role,$name)=>['name'=>$name,'role'=>$role])->values()->all()) as $i=>$item)
                    <div class="staff-source-row" style="display:flex;gap:8px;align-items:center;margin:8px 0;flex-wrap:wrap">
                        <input aria-label="Smartschoolgroep" name="groups[{{ $i }}][name]" value="{{ $item['name'] }}" maxlength="200" required style="flex:1;min-width:220px">
                        <select aria-label="Standaardrol" name="groups[{{ $i }}][role]"><option value="leerkracht" @selected($item['role']==='leerkracht')>Leerkracht</option><option value="administratie" @selected($item['role']==='administratie')>Administratie</option></select>
                        <button type="button" class="library-button library-button-secondary" data-remove-source>Verwijderen</button>
                    </div>
                @endforeach
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
                    <button type="button" id="staff-add-source" class="library-button library-button-secondary">+ Smartschoolgroep toevoegen</button>
                    <button type="submit" class="library-button library-button-primary">Voorstel opslaan</button>
                </div>
            </form>
            <template id="staff-source-template"><div class="staff-source-row" style="display:flex;gap:8px;align-items:center;margin:8px 0;flex-wrap:wrap">
                <input aria-label="Smartschoolgroep" name="groups[__INDEX__][name]" maxlength="200" required style="flex:1;min-width:220px" placeholder="Exacte Smartschoolgroepsnaam">
                <select aria-label="Standaardrol" name="groups[__INDEX__][role]"><option value="leerkracht">Leerkracht</option><option value="administratie">Administratie</option></select>
                <button type="button" class="library-button library-button-secondary" data-remove-source>Verwijderen</button>
            </div></template>
            @if($pendingGroups)
                <div style="margin-top:20px;border-top:1px solid #d6e2ef;padding-top:16px">
                    <h3>Opgeslagen voorstel (nog niet actief)</h3>
                    <ul>@foreach($pendingGroups as $name=>$role)<li>{{ $name }} — {{ ucfirst($role) }}</li>@endforeach</ul>
                    <form method="post" action="{{ route('beheer.staff-sync.settings') }}">@csrf<input type="hidden" name="action" value="preview"><button class="library-button library-button-secondary" type="submit">Veilige preview van voorstel</button></form>
                    @if($previewReady)
                        <p style="white-space:pre-wrap">{{ $sourceRow->preview_result }}</p>
                        <form method="post" action="{{ route('beheer.staff-sync.settings') }}">@csrf<input type="hidden" name="action" value="activate">
                            <label class="portal-sync-option"><input type="checkbox" name="confirm_activation" value="1" required><span>Ik heb de preview gecontroleerd en wil deze groepen gebruiken voor volgende synchronisaties.</span></label>
                            <button type="submit" class="library-button library-button-primary">Instellingen activeren</button>
                        </form>
                    @else <p class="library-help">Nog geen geslaagde preview van dit voorstel. Ververs na uitvoering.</p> @endif
                </div>
            @endif
        @elseif(!$sourcesReady)
            <p class="library-help">Voer de migratie voor instelbare personeelsgroepen uit.</p>
        @endif
    </section>
    <section class="library-form-card">
        <h2>Synchronisatie starten</h2>
        <p class="portal-users-card-intro">De actieve groepen worden recursief ingelezen. Bij dubbele groepslidmaatschappen krijgt Administratie voorrang.</p>
        <p>Handmatig toegekende speciale rollen worden behouden. Accounts die eerder via deze sync werden opgehaald maar niet meer in Smartschool staan, worden na een volledig geslaagde synchronisatie geblokkeerd en verborgen in de gewone gebruikerslijst. Er wordt niets verwijderd.</p>
        @if(!$ready)
            <div class="portal-sync-feedback">De synchronisatie is nog niet geïnstalleerd. Voer de migratie voor personeelssynchronisatie uit.</div>
        @else
            <form method="post" action="{{ route('beheer.staff-sync.start') }}" class="portal-sync-form">
                @csrf
                <label class="portal-sync-option">
                    <input type="checkbox" name="apply_changes" value="1">
                    <span><strong>Wijzigingen werkelijk uitvoeren</strong><small>Niet aanvinken = uitsluitend veilige preview. Aangevinkt = accounts aanmaken/bijwerken en verdwenen gesynchroniseerde accounts blokkeren.</small></span>
                </label>
                <label class="portal-sync-option">
                    <input type="checkbox" name="confirm_sync" value="1" required>
                    <span>Ik bevestig dat ik de personeelssynchronisatie wil starten.</span>
                </label>
                <div class="portal-role-actions">
                    <span class="portal-role-help">De Smartschool-wachtrijworker moet actief zijn.</span>
                    <button type="submit" class="library-button library-button-primary" @disabled($runs->contains(fn ($run) => in_array($run->status, ['waiting', 'running'], true)))>Synchronisatie aanvragen</button>
                </div>
            </form>
        @endif
    </section>
    <section class="library-form-card">
        <div class="portal-users-table-heading">
            <div><h2>Laatste synchronisaties</h2><p>Ververs om de actuele status te bekijken.</p></div>
            <a class="library-button library-button-secondary" href="{{ route('beheer.staff-sync.index') }}">Verversen</a>
        </div>
        <div class="library-table-wrap">
            <table class="library-table">
                <thead><tr><th>Gestart door</th><th>Aangevraagd</th><th>Modus</th><th>Status</th><th>Resultaat</th></tr></thead>
                <tbody>
                @forelse($runs as $run)
                    <tr>
                        <td>{{ $run->requested_by }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($run->created_at)->timezone('Europe/Brussels')->format('d/m/Y H:i') }}</td>
                        <td>{{ $run->apply_changes ? 'Wijzigen' : 'Preview' }}</td>
                        <td><span class="portal-sync-status portal-sync-status-{{ $run->status }}">{{ ['waiting' => 'In wachtrij', 'running' => 'Bezig', 'completed' => 'Voltooid', 'failed' => 'Mislukt'][$run->status] ?? $run->status }}</span></td>
                        <td class="portal-sync-result" style="white-space:pre-wrap">{{ $run->summary ?: 'Nog geen resultaat.' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Nog geen synchronisaties uitgevoerd.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const rows=document.getElementById('staff-source-rows');
    if(!rows)return;
    let index=1000;
    document.getElementById('staff-add-source').addEventListener('click',()=>{
        if(rows.children.length>=20)return;
        rows.insertAdjacentHTML('beforeend',document.getElementById('staff-source-template').innerHTML.replaceAll('__INDEX__',String(index++)));
        rows.lastElementChild.querySelector('input').focus();
    });
    rows.addEventListener('click',event=>{const button=event.target.closest('[data-remove-source]');if(button)button.closest('.staff-source-row').remove();});
})();
</script>
@endpush
