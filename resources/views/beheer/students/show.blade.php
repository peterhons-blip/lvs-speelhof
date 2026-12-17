@extends('layouts.app')
@section('title', 'Leerlingenbeheer · Leerlingdetails')
@section('breadcrumbs')
@include('partials.breadcrumbs', ['items' => [
    ['label' => 'Dashboard', 'url' => route('home')],
    ['label' => 'Beheer', 'url' => route('beheer.users.index')],
    ['label' => 'Leerlingenbeheer', 'url' => route('beheer.students.index')],
    ['label' => trim(($student->voornaam ?? '').' '.($student->naam ?? ''))],
]])
@endsection
@section('content')
@php
    $letterAccess=app(\App\Services\LibraryAccess::class);
    $canSeeLetterStatus=$letterAccess->role(request())==='ict_coordinator' && $letterAccess->staffId(request())!==null && !session()->has('portal_preview');
    $letterStatus=$canSeeLetterStatus?\App\Services\StudentAccessLetters::status((int)$student->id):null;
@endphp
<main class="library-page portal-users-page">
    <div class="library-page-head">
        <div>
            <p class="portal-eyebrow">LEERLINGENBEHEER</p>
            <h1>{{ trim(($student->voornaam ?? '').' '.($student->naam ?? '')) }}</h1>
            <p>{{ $student->klasnaam ?: 'Geen klas' }} · {{ $student->gebruikersnaam }} · {{ (int)$student->active===1?'Actief':'Inactief' }}</p>
            @if($canSeeLetterStatus)
                <p><strong>Aanmeldbrief: {{ \App\Services\StudentAccessLetters::statusLabel($letterStatus->status??null) }}</strong>
                    @if(($letterStatus->status??null)==='mailed' && $letterStatus->actor_id===null) · Automatisch @endif
                    @if($letterStatus && (int)$letterStatus->confirmed_slots>0) · {{ $letterStatus->confirmed_slots }} wachtwoord(en) bevestigd @endif
                    @if((int)$student->active===1) · <a href="#aanmeldbrieven">Beheren</a> @endif
                </p>
            @endif
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="library-button library-button-secondary" href="{{ route('beheer.students.index') }}">Terug naar leerlingenbeheer</a>
        </div>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <nav aria-label="Leerlingdossier" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
        <a class="library-button library-button-primary" href="{{ route('beheer.students.show',$student->id) }}">Leerlinggegevens</a>
        @if((int)$student->active===1 && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.view'))
        <a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Smartschool-accounts</a>
        @endif
        @if((int)$student->active===1 && $canSeeLetterStatus)
        <a class="library-button library-button-secondary" href="#aanmeldbrieven">Aanmeldbrieven</a>
        @endif
        <a class="library-button library-button-secondary" href="#leerlingfoto">Foto</a>
        @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')<a class="library-button library-button-secondary" href="#portaalrechten">Portaalrechten</a>@endif
    </nav>
    <section class="library-form-card">
        <div class="portal-users-table-heading" style="flex-wrap:wrap;gap:12px;align-items:center">
            <h2 style="margin:0">Smartschoolgegevens</h2>
            @if((int)$student->active===1 && $canSeeLetterStatus && $letterAccess->has(request(),'beheer.coaccounts.view') && $letterAccess->has(request(),'beheer.coaccounts.password.reset') && app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed())
                <a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}#hoofdaccount">Wachtwoord wijzigen</a>
            @endif
        </div>

        @if(app(\App\Services\LibraryAccess::class)->has(request(),'lvs.view') && ($student->active || app(\App\Services\LibraryAccess::class)->has(request(),'lvs.history.view')))
        <p><a class="library-button library-button-secondary" href="{{ route('leerlingen.show',$student->id) }}">LVS-dossier openen</a></p>
        @endif
        <p class="portal-users-card-intro">Deze velden worden door de leerlingensynchronisatie beheerd en kunnen hier niet aangepast worden.</p>
        <dl class="lvs-details-grid">
            <div><dt>Smartschool-gebruikersnaam</dt><dd>{{ $student->gebruikersnaam ?: '—' }}</dd></div>
            <div><dt>Klas</dt><dd>{{ $student->klasnaam ?: '—' }}</dd></div>
            <div><dt>Status</dt><dd>{{ (int) $student->active === 1 ? 'Actief' : 'Inactief' }}</dd></div>
            <div><dt>Stamnummer</dt><dd>{{ $student->stamnummer ?? "—" }}</dd></div>
            <div><dt>Internnummer Informat</dt><dd>{{ $student->InformatInternNr ?? "—" }}</dd></div>
            <div><dt>School-ID</dt><dd>{{ $student->schoolid }}</dd></div>
            @if($hasScanCode)<div><dt>QR-scancode</dt><dd>{{ filled($student->scannable_code ?? null) ? 'Beschikbaar' : 'Niet beschikbaar' }}</dd></div>@endif
        </dl>
    </section>

    @include('beheer.students.access-letters')
    @if((int)$student->active===1 && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.ad.manage') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && !session()->has('portal_preview'))
    <section class="library-form-card">
        <div class="portal-users-table-heading"><div><h2>Active Directory</h2><p>Reset het wachtwoord van een bestaand AD-account. Een unieke overeenkomst wordt automatisch gevonden. Nieuwe accounts maak je uitsluitend aan via Active Directory.</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.ad.index') }}">AD-beheer</a></div>
        <div id="ad-password-status" data-url="{{ route('beheer.ad.passwordStatus',$student->id) }}">
            <dl class="lvs-details-grid" aria-live="polite">
                <div><dt>Wachtwoordstatus</dt><dd><strong data-ad-state>Wordt opgehaald…</strong></dd></div>
                <div><dt>Vervaldatum wachtwoord</dt><dd data-ad-expiry>—</dd></div>
                <div><dt>Wachtwoord laatst ingesteld</dt><dd data-ad-last-set>—</dd></div>
            </dl>
            <p class="library-help" data-ad-notice hidden></p>
            <button type="button" class="library-button library-button-secondary" data-ad-refresh>AD-status verversen</button>
        </div>
        <script>
        (() => {
            const panel = document.getElementById('ad-password-status');
            const state = panel.querySelector('[data-ad-state]');
            const expiry = panel.querySelector('[data-ad-expiry]');
            const lastSet = panel.querySelector('[data-ad-last-set]');
            const notice = panel.querySelector('[data-ad-notice]');
            const refresh = panel.querySelector('[data-ad-refresh]');
            const labels = {valid:'Geldig',expired:'Wachtwoord vervallen',never:'Verloopt nooit',must_change:'Wijziging vereist bij volgende aanmelding',unknown:'Niet beschikbaar',busy:'AD is momenteel bezig'};
            const format = value => {
                if (!value) return '—';
                const date = new Date(value);
                return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('nl-BE',{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Brussels'}).format(date);
            };
            async function loadStatus() {
                refresh.disabled = true;
                state.textContent = 'Wordt opgehaald…';
                state.style.color = '';
                expiry.textContent = lastSet.textContent = '—';
                notice.hidden = true;
                try {
                    const response = await fetch(panel.dataset.url,{headers:{Accept:'application/json'},cache:'no-store'});
                    if (!response.ok) throw new Error('AD-status');
                    const data = await response.json();
                    state.textContent = labels[data.state] || labels.unknown;
                    state.style.color = data.state === 'expired' ? '#b42318' : data.state === 'valid' || data.state === 'never' ? '#16734d' : '';
                    expiry.textContent = data.state === 'never' ? 'Geen vervaldatum' : format(data.expires_at);
                    lastSet.textContent = format(data.last_set_at);
                    if (data.enabled === false || data.state === 'unknown' || data.state === 'busy') {
                        notice.textContent = data.enabled === false ? 'AD-account is uitgeschakeld.' : data.state === 'busy' ? 'Probeer straks opnieuw.' : 'Geen betrouwbare AD-status ontvangen. Controleer de accountkoppeling of AD-verbinding.';
                        notice.hidden = false;
                    }
                } catch {
                    state.textContent = labels.unknown;
                    notice.textContent = 'AD-status kon niet worden opgehaald. Probeer straks opnieuw.';
                    notice.hidden = false;
                } finally {
                    refresh.disabled = false;
                }
            }
            refresh.addEventListener('click',loadStatus);
            loadStatus();
        })();
        </script>
        <form style="margin-top:12px" method="post" action="{{ route('beheer.ad.manual') }}">@csrf<input type="hidden" name="student_id" value="{{ $student->id }}"><button class="library-button library-button-primary" name="operation" value="reset_password">AD-wachtwoord instellen / resetten</button></form>
    </section>
    @endif
    <section class="library-form-card" id="leerlingfoto">
        <h2>Leerlingfoto</h2>
        <div class="student-photo-inline">
            @include('partials.student-photo',['studentId'=>$student->id,'large'=>true])
            @if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.edit'))
                @if(filled($student->InformatInternNr ?? null))
                <form method="post" enctype="multipart/form-data" action="{{ route('beheer.students.photo.upload',$student->id) }}">
                    @csrf
                    <div class="library-field"><label for="photo">Nieuwe foto</label><input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></div>
                    <button class="library-button library-button-primary" type="submit">Foto opslaan</button>
                    <p class="library-help">JPG, PNG of WebP, maximaal 5 MB. Vervangt de bestaande foto.</p>
                </form>
                @else
                <p>Synchroniseer eerst het Informat-internnummer.</p>
                @endif
            @endif
        </div>
    </section>
    <section class="library-form-card">
        <h2>Leerlinggegevens bewerken</h2>
        <p class="portal-users-card-intro">Voornaam, familienaam en geboortedatum kunnen door de volgende nachtelijke Smartschool-sync opnieuw worden overschreven. Het e-mailadres wordt bij bestaande leerlingen normaal behouden.</p>
        <form method="post" action="{{ route('beheer.students.update', $student->id) }}" class="portal-sync-form">
            @csrf
            @method('PUT')
            <div class="library-field"><label for="voornaam">Voornaam</label><input id="voornaam" name="voornaam" value="{{ old('voornaam', $student->voornaam) }}" maxlength="120" required></div>
            <div class="library-field"><label for="naam">Familienaam</label><input id="naam" name="naam" value="{{ old('naam', $student->naam) }}" maxlength="120" required></div>
            <div class="library-field"><label for="geboortedatum">Geboortedatum</label><input id="geboortedatum" type="date" name="geboortedatum" value="{{ old('geboortedatum', $student->geboortedatum ? substr((string) $student->geboortedatum, 0, 10) : '') }}"></div>
            <div class="library-field"><label for="email">E-mailadres</label><input id="email" type="email" name="email" maxlength="255" value="{{ old('email', $student->{'e-mailadres'} ?? '') }}"></div>
            <div><button class="library-button library-button-primary" type="submit">Wijzigingen opslaan</button></div>
        </form>
    </section>
    @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
    @php
        $rights=array_filter(config('portal_permissions.leerling.permissions',[]),fn($key)=>!str_starts_with($key,'leerling.library.help'),ARRAY_FILTER_USE_KEY);
        $overrides=\Illuminate\Support\Facades\DB::table('portal_student_permissions')->where('leerling_id',$student->id)->pluck('allowed','permission')->all();
        $inherited=\Illuminate\Support\Facades\DB::table('portal_role_permissions')->where('role','leerling')->pluck('permission')->all();
    @endphp
    <section class="library-form-card" id="portaalrechten">
        <h2>Individuele portaalrechten leerling</h2>
        <p>Individuele keuzes hebben voorrang op de leerlingrol. Rechten van co-accounts blijven ongewijzigd.</p>
        <form method="post" action="{{ route('beheer.students.portal-rights',$student->id) }}">@csrf
            <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Recht</th><th>Groepsrecht</th><th>Individuele keuze</th></tr></thead><tbody>
            @foreach($rights as $key=>$label)
            <tr><td>{{ $label }}</td><td>{{ in_array($key,$inherited,true)?'Toegestaan':'Niet toegestaan' }}</td><td><select name="rights[{{ $key }}]" aria-label="{{ $label }}"><option value="inherit" @selected(!array_key_exists($key,$overrides))>Volg groepsrecht</option><option value="allow" @selected(array_key_exists($key,$overrides)&&(bool)$overrides[$key])>Toestaan</option><option value="deny" @selected(array_key_exists($key,$overrides)&&!(bool)$overrides[$key])>Weigeren</option></select></td></tr>
            @endforeach
            </tbody></table></div>
            <h3>Bibliotheekmedewerker · volledige module</h3><p>Alleen individuele toestemmingen. Bibliotheek openen bepaalt of het beheermenu verschijnt.</p>
            <button type="button" class="library-button library-button-secondary" onclick="document.querySelectorAll('[data-bib-right]').forEach(s=>s.value='allow');this.form.elements['rights[leerling.dashboard.view]'].value='allow'">Alle bibliotheekrechten toestaan</button>
            <button type="button" class="library-button library-button-secondary" onclick="document.querySelectorAll('[data-bib-right]').forEach(s=>s.value='deny')">Alle bibliotheekrechten weigeren</button>
            <div class="library-table-wrap"><table class="library-table"><tbody>
            @foreach(config('portal_permissions.bibliotheek.permissions',[]) as $key=>$label)
            <tr><td>{{ $label }}</td><td><select data-bib-right name="rights[{{ $key }}]" aria-label="{{ $label }}"><option value="inherit" @selected(!array_key_exists($key,$overrides))>Niet toegekend</option><option value="allow" @selected(array_key_exists($key,$overrides)&&(bool)$overrides[$key])>Toestaan</option><option value="deny" @selected(array_key_exists($key,$overrides)&&!(bool)$overrides[$key])>Weigeren</option></select></td></tr>
            @endforeach
            </tbody></table></div><button class="library-button library-button-primary" type="submit">Portaalrechten opslaan</button>
        </form>
    </section>
    @endif
</main>
@endsection
