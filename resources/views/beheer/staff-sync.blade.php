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
            <p>Haal personeel uit Smartschool op. Subgroepen tellen automatisch mee.</p>
        </div>
        <a class="library-button library-button-secondary" href="{{ route('beheer.users.index') }}">Terug naar gebruikers</a>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <style>
        .portal-staff-sync-page .sync-active {width:100%;border-collapse:collapse;table-layout:fixed}
        .portal-staff-sync-page .sync-active :is(th,td) {text-align:left;padding:9px 6px;overflow-wrap:anywhere;border-bottom:1px solid #e1e9ef}
        .portal-staff-sync-page .sync-active th {color:#506478;font-size:.88rem}
        .portal-staff-sync-page .sync-active th:last-child {width:35%}
        .portal-staff-sync-page .sync-active span {display:inline-block;background:#edf4fa;color:#234965;border-radius:6px;padding:3px 8px;font-size:.9rem;max-width:100%;box-sizing:border-box}
        .portal-staff-sync-page .sync-edit {margin-top:14px}
        .portal-staff-sync-page .sync-edit > summary {cursor:pointer;font-weight:700;color:#194e76;padding:8px 0}
        .portal-staff-sync-page .sync-edit > summary:hover {text-decoration:underline}
        .portal-staff-sync-page .staff-source-row,.portal-staff-sync-page .sync-lookup {display:grid;grid-template-columns:minmax(0,1fr) minmax(155px,24%) auto;gap:10px;align-items:center;margin:10px 0}
        .portal-staff-sync-page .sync-lookup {grid-template-columns:minmax(0,1fr) auto}
        .portal-staff-sync-page .sync-edit :is(input,select) {width:100%;min-width:0;box-sizing:border-box;margin:0}
        .portal-staff-sync-page .sync-edit .library-button {width:auto;min-width:0;margin:0;white-space:normal}
        .portal-staff-sync-page .staff-source-row [data-remove-source] {color:#9e2442}
        .portal-staff-sync-page .sync-warning {border-left:3px solid #cf8b20;padding:9px 12px;background:#fff8e9;color:#704912;font-size:.9rem}
        @media(max-width:850px) {
            .portal-staff-sync-page .staff-source-row {grid-template-columns:minmax(0,1fr) auto;border-bottom:1px solid #d6e2ef;padding-bottom:12px}
            .portal-staff-sync-page .staff-source-row input {grid-column:1/-1}
            .portal-staff-sync-page .sync-lookup {grid-template-columns:1fr}
        }
        @media(max-width:520px) {
            .portal-staff-sync-page .staff-source-row {grid-template-columns:1fr}
            .portal-staff-sync-page .sync-active th:last-child {width:43%}
        }
    </style>
    <section class="library-form-card">
        <h2>Actieve personeelsgroepen</h2>
        <p>Deze groepen worden handmatig en elke nacht gebruikt. Bij meerdere rollen krijgt Administratie voorrang.</p>
        <table class="sync-active"><thead><tr><th>Smartschoolgroep</th><th>Standaardrol LVS</th></tr></thead><tbody>
        @foreach($activeGroups as $name=>$role)<tr><td>{{ $name }}</td><td><span>{{ ucfirst($role) }}</span></td></tr>@endforeach
        </tbody></table>
        @if($sourcesReady && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()))
            <details class="sync-edit" @if($errors->any() || old('groups') !== null) open @endif>
            <summary>Groepen en rollen wijzigen</summary>
            <div style="background:#f6f9fc;border:1px solid #d6e2ef;border-radius:10px;padding:14px;margin:12px 0">
                <button type="button" class="library-button library-button-secondary" id="staff-load-groups">Smartschoolgroepen ophalen</button>
                <span id="staff-directory-status" role="status" class="library-help"></span>
                <p class="library-help">De lijst bevat ook klassen. Kies alleen personeelsgroepen.</p>
                <label for="staff-directory-group">Groep bekijken</label>
                <div class="sync-lookup">
                    <input id="staff-directory-group" list="staff-group-options" placeholder="Zoek een groep op naam of code">
                    <button type="button" class="library-button library-button-secondary" id="staff-inspect-group">Personeelsleden bekijken</button>
                </div>
                <datalist id="staff-group-options"></datalist>
                <details id="staff-directory-result" hidden style="margin-top:12px"><summary id="staff-directory-summary"></summary><div style="max-height:320px;overflow:auto"><table class="library-table"><thead><tr><th>Naam</th><th>Gebruikersnaam</th><th>Basisrol</th></tr></thead><tbody id="staff-directory-members"></tbody></table></div></details>
            </div>
            <h3>{{ $pendingGroups ? 'Voorstel bewerken' : 'Nieuw voorstel' }}</h3>
            <p class="library-help">Vul per groep de exacte naam en de standaardrol in. Sla het voorstel op en controleer de preview vóór je het activeert.</p>
            <p class="sync-warning">Als je een groep verwijdert, kunnen personeelsaccounts bij de volgende synchronisatie geblokkeerd worden.</p>
            <form method="post" action="{{ route('beheer.staff-sync.settings') }}">
                @csrf
                <input type="hidden" name="action" value="stage">
                <div id="staff-source-rows">
                @foreach(old('groups',collect($pendingGroups??$activeGroups)->map(fn($role,$name)=>['name'=>$name,'role'=>$role])->values()->all()) as $i=>$item)
                    <div class="staff-source-row">
                        <input aria-label="Smartschoolgroep" list="staff-group-options" name="groups[{{ $i }}][name]" value="{{ $item['name'] }}" maxlength="200" required>
                        <select aria-label="Standaardrol" name="groups[{{ $i }}][role]"><option value="leerkracht" @selected($item['role']==='leerkracht')>Leerkracht</option><option value="administratie" @selected($item['role']==='administratie')>Administratie</option></select>
                        <button type="button" class="library-button library-button-secondary" data-remove-source>Verwijderen</button>
                    </div>
                @endforeach
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
                    <button type="button" id="staff-add-source" class="library-button library-button-secondary">+ Groep toevoegen</button>
                    <button type="submit" class="library-button library-button-primary">Voorstel opslaan</button>
                </div>
            </form>
            <template id="staff-source-template"><div class="staff-source-row">
                <input aria-label="Smartschoolgroep" list="staff-group-options" name="groups[__INDEX__][name]" maxlength="200" required placeholder="Exacte Smartschoolgroepsnaam">
                <select aria-label="Standaardrol" name="groups[__INDEX__][role]"><option value="leerkracht">Leerkracht</option><option value="administratie">Administratie</option></select>
                <button type="button" class="library-button library-button-secondary" data-remove-source>Verwijderen</button>
            </div></template>
            </details>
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
        <p class="portal-users-card-intro">Standaard krijg je een preview zonder wijzigingen.</p>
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
                    <span class="portal-role-help">De opdracht komt in de Smartschool-wachtrij.</span>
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
    const endpoint=@json(route('beheer.staff-sync.directory'));
    const status=document.getElementById('staff-directory-status');
    const options=document.getElementById('staff-group-options');
    const load=document.getElementById('staff-load-groups');
    const inspect=document.getElementById('staff-inspect-group');
    const result=document.getElementById('staff-directory-result');
    const members=document.getElementById('staff-directory-members');
    async function fetchDirectory(group) {
        const url=new URL(endpoint,window.location.href);
        if(group)url.searchParams.set('group',group);
        const response=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store'});
        const data=await response.json();
        if(!response.ok)throw new Error(data.message||'Smartschool-opvraag mislukt.');
        return data;
    }
    load.addEventListener('click',async()=>{
        load.disabled=true;status.textContent='Groepen ophalen…';
        try {
            const data=await fetchDirectory();
            options.replaceChildren();
            for(const group of data.groups){
                const option=document.createElement('option');
                option.value=group.code;option.label=group.name===group.code?group.name:group.name+' — '+group.code;
                options.append(option);
            }
            status.textContent=data.groups.length+' groepen en klassen beschikbaar. Typ een naam of code in een keuzeveld.';
        } catch(error){status.textContent=error.message;} finally{load.disabled=false;}
    });
    inspect.addEventListener('click',async()=>{
        const group=document.getElementById('staff-directory-group').value.trim();
        if(!group){status.textContent='Kies eerst een groep.';return;}
        inspect.disabled=true;result.hidden=true;members.replaceChildren();status.textContent='Groepsleden ophalen…';
        try {
            const data=await fetchDirectory(group);
            for(const member of data.members){
                const row=document.createElement('tr');
                for(const value of [member.name,member.username,member.role]){const cell=document.createElement('td');cell.textContent=value;row.append(cell);}
                members.append(row);
            }
            document.getElementById('staff-directory-summary').textContent=group+' — '+data.members.length+' niet-leerlingaccounts, '+data.students+' leerlingen (niet getoond), '+data.technical+' technische accounts (niet getoond)';
            result.hidden=false;result.open=true;
            status.textContent=data.students?'Let op: deze groep bevat leerlingen en is niet geschikt voor personeelssynchronisatie.':'Groepsgegevens opgehaald; geen accounts gewijzigd.';
        } catch(error){status.textContent=error.message;} finally{inspect.disabled=false;}
    });
    let index=Math.max(999,...Array.from(rows.querySelectorAll('input'),input=>Number(input.name.split('[')[1].split(']')[0])||0))+1;
    document.getElementById('staff-add-source').addEventListener('click',()=>{
        if(rows.children.length>=20){status.textContent='Je kunt maximaal 20 groepen toevoegen.';return;}
        rows.insertAdjacentHTML('beforeend',document.getElementById('staff-source-template').innerHTML.replaceAll('__INDEX__',String(index++)));
        rows.lastElementChild.querySelector('input').focus();
    });
    rows.addEventListener('click',event=>{const button=event.target.closest('[data-remove-source]');if(button)button.closest('.staff-source-row').remove();});
})();
</script>
@endpush
