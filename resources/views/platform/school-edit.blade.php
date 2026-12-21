@extends('layouts.app')
@section('title','Platformbeheer · Schoolinstellingen')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=1">
@endpush
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Platformbeheer','url'=>route('platform.schools.index')],['label'=>\App\Services\SchoolPortalSettings::displayName($settings->school_name??$record->schoolnaam,$settings->campus??null)]]])
@endsection
@section('content')
@php
    $primary = (int)$record->id===1;
    $activeTarget = (int)$record->id===\App\Services\SchoolContext::id();
    $live = \App\Services\SchoolRelease::permits((int)$record->id,'jobs');
    $messages = \App\Services\SchoolRelease::permits((int)$record->id,'messages');
    $demo = \App\Services\LocalSchoolDemo::enabled();
    $schoolName = \App\Services\SchoolPortalSettings::displayName($settings->school_name??$record->schoolnaam,$settings->campus??null);
    $selectedModules = (array)old('modules',old('platform_form')==='settings'?[]:$selected);
    $activeModules = count(array_intersect($selected,array_keys($modules)));
    if (!$primary) unset($tasks['ad_sync']);
    $reportReady = \Illuminate\Support\Facades\Schema::hasTable('nightly_report_settings');
    $report = \App\Services\NightlyReport::settings((int)$record->id);
    $activeTasks = collect($tasks)->where('enabled',true)->count();
    $central = \App\Services\CentralSchoolSession::enabled();
    $centralOrigin = $central?\App\Services\CentralSchoolSession::origin():null;
    $portalSlug = \App\Services\SchoolPortalSlug::forSchool((int)$record->id,$settings->portal_slug??null);
    $profile = \App\Services\SchoolConnections::saved((int)$record->id,'smartschool');
    $oauthReady = $central?\App\Services\CentralSchoolSession::oauthReady((int)$record->id):(!empty($settings->oauth_client_id) && !empty($settings->has_oauth_secret));
    $soapReady = ($primary && filled(config('services.smartschool.accesscode')) && filled(config('services.smartschool.wsdl'))) || $profile!==null || (!empty($settings->has_soap_secret) && !empty($settings->soap_path));
    $portalHost = $settings->portal_host??'';
    $portalLink = \App\Services\SchoolPortalLink::forSchool((int)$record->id,$record->schoolnaam,$portalHost);
    $future = ['bestellingen','edbi','onboarding','nascholingen'];
    $descriptions = [
        'lvs'=>'Leerlingendossiers, meldingen en opvolging.',
        'bibliotheek'=>'Catalogus, exemplaren en uitleenbeheer.',
        'ema'=>'Aanvragen, goedkeuring en planning van activiteiten.',
        'persoonlijke_bibliotheek'=>'Eigen uitleningen en aanvragen. Vereist Bibliotheek.',
        'leerling'=>'Persoonlijke toegang voor leerlingen, volgens hun rechten.',
        'coaccount'=>'Persoonlijke toegang voor ouders en voogden.',
        'logs'=>'Schoolgebonden aanmeld-, beheer- en verzendhistoriek.',
    ];
@endphp
<main class="library-page platform-page">
    <div class="library-page-head">
        <div class="platform-heading">
            <p class="portal-eyebrow">PLATFORMBEHEER / SCHOLEN</p>
            <h1>{{ $schoolName }}</h1>
            <div class="platform-status-line">
                <span class="platform-status {{ $portalLink?'':'is-pending' }}">{{ $portalLink?($demo?'Lokale testomgeving':\App\Services\SchoolReadiness::STATES[\App\Services\SchoolReadiness::state((int)$record->id)]):\App\Services\SchoolReadiness::STATES[\App\Services\SchoolReadiness::state((int)$record->id)].' · niet vrijgegeven' }}</span>
                <span class="platform-muted">School-ID {{ $record->id }} · Instellingsnummer {{ $record->instellingsnummer }}</span>
            </div>
        </div>
        <div class="platform-row-actions">
            @if($portalLink)<a class="library-button library-button-secondary" href="{{ $portalLink }}" @unless($central) target="_blank" rel="noopener noreferrer" @endunless>Portaal openen</a>@endif
            <a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Terug naar scholen</a>
        </div>
    </div>

    @if(session('success'))<div role="status" class="platform-notice">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div role="alert" class="platform-notice is-error"><strong>Controleer de volgende instellingen.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="platform-overview">
        <div class="platform-metric"><span>Smartschool-configuratie</span><strong>{{ $oauthReady&&$soapReady?'Ingevuld':'Nog niet volledig' }}</strong><span>OAuth: {{ $oauthReady?'ingevuld':'ontbreekt' }} · SOAP: {{ $soapReady?'ingevuld':'ontbreekt' }}</span></div>
        <div class="platform-metric"><span>Geselecteerde modules</span><strong>{{ $activeModules }} van {{ count($modules) }}</strong><span>Toegang blijft afhankelijk van vrijgave en rechten.</span></div>
        <div class="platform-metric"><span>Ingeplande taken</span><strong>{{ $activeTasks }} van {{ count($tasks) }}</strong><span>Uitvoering momenteel {{ $demo?'uitgeschakeld in testmodus':($live?'vrijgegeven':'geblokkeerd tot vrijgave') }}.</span></div>
    </div>
    <nav class="platform-jump" aria-label="Schoolinstellingen">
        <a href="#identiteit">Schoolidentiteit</a><a href="#smartschool">Smartschool</a>
        @if($syncReady)<a href="#synchronisaties">Synchronisaties</a>@endif
        <a href="#modules">Modules</a>
        @if(isset($admins))<a href="#ict">ICT-beheerders</a>@endif
        @if($tasksReady)<a href="#taken">Geplande taken</a>@endif
        @if($reportReady)<a href="#rapportage">Rapportage</a>@endif
        @if($settings)<a href="#schoollogo">Schoollogo</a>@endif
    </nav>

    <form method="post" action="{{ route('platform.schools.update',$record->id) }}" autocomplete="off">
        @csrf
        <input type="hidden" name="platform_form" value="settings">
        <section id="identiteit" class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">01</span><div><h2>Schoolidentiteit</h2><p>Naam, vestigingsplaats en het eigen adres van het schoolportaal.</p></div></div>
            <div class="platform-grid">
                @foreach(array_merge(['school_name'=>['Schoolnaam',$record->schoolnaam,180],'portal_name'=>['Portaalnaam','Schoolportaal',120],'campus'=>['Campus','',120],'city'=>['Gemeente','',120]],$central?[]:['portal_host'=>['Portaalhost (zonder https://)','',253]]) as $key=>$field)
                    <div class="platform-field {{ $key==='portal_host'?'is-wide':'' }}">
                        <label for="{{ $key }}">{{ $field[0] }}</label>
                        <input id="{{ $key }}" name="{{ $key }}" value="{{ old($key,$settings->$key??$field[1]) }}" maxlength="{{ $field[2] }}" @if($key!=='campus') required @endif @if($key==='portal_host') class="platform-mono" placeholder="school.voorbeeld.be" autocapitalize="off" spellcheck="false" @endif>
                        @if($key==='portal_host')<small>De webserver, DNS, het SSL-certificaat en de toegestane hostmapping worden afzonderlijk door ICT ingesteld.</small>@endif
                    </div>
                @endforeach
                @if($central)
                    <div class="platform-field is-wide">
                        <label for="portal_slug">Unieke schoolcode</label>
                        <input id="portal_slug" @readonly($primary) name="portal_slug" value="{{ old('portal_slug',$portalSlug) }}" class="platform-mono" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" required autocapitalize="off" spellcheck="false">
                        <small>{{ $primary?'De bestaande aanmeldlink blijft behouden.':'Gebruik kleine letters, cijfers en koppeltekens. Een wijziging verandert de vaste aanmeldlink.' }}</small>
                    </div>
                    <div class="platform-field is-wide">
                        <label for="school-login-url">Aanmeldlink (opgeslagen schoolcode)</label>
                        <input id="school-login-url" class="platform-mono" value="{{ $centralOrigin.'/s/'.$portalSlug.'/login' }}" readonly>
                        <small>{{ $portalLink?'Deel deze link met personeel, leerlingen en ouders.':'De link wordt bruikbaar zodra deze school is vrijgegeven.' }} Er is geen extra subdomein nodig.</small>
                    </div>
                @endif
            </div>
        </section>

        <section id="smartschool" class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">02</span><div><h2>Smartschool-koppeling</h2><p>OAuth dient voor aanmelden. SOAP haalt groepen en klassen op en verzorgt synchronisaties en berichten.</p></div></div>
            @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$record->id,'smartschool']) }}">Smartschool-instellingen</a>
                    <a class="library-button library-button-secondary" href="{{ route('platform.connections',[$record->id,'smtp']) }}">E-mailinstellingen (SMTP)</a>
                @endif
            <div class="platform-field"><label for="smartschool_host">Smartschool-host</label>
            <input id="smartschool_host" name="smartschool_host" value="{{ $settings->smartschool_host??'' }}" required @readonly($primary || $profile!==null)></div>
            <input type="hidden" id="soap_path" name="soap_path" value="{{ $profile ? substr($profile['sync_wsdl']??$profile['wsdl'],strlen($profile['url'])) : ($settings->soap_path??'/Webservices/V3?wsdl') }}">
            <input type="hidden" id="soap_accesscode" value="">
            <input type="hidden" name="smartschool_sender" value="{{ $settings->smartschool_sender??'' }}">
            <p>Callback-URL voor Smartschool <code>{{ ($central?$centralOrigin:'https://'.$portalHost).'/auth/smartschool/callback' }}</code></p>
            <div class="platform-info"><p><strong>Beveiliging en teststatus</strong></p><p>Geheime waarden worden versleuteld opgeslagen en nooit opnieuw getoond. Wijzig de Smartschool-host alleen wanneer je zeker bent dat dit het juiste platform is.</p><p>Een ingevulde OAuth- of SOAP-configuratie betekent nog niet dat de koppeling getest of door Smartschool vrijgegeven is. @unless($messages) Externe berichten zijn uitgeschakeld. @endunless</p></div>
        </section>

        @if($syncReady)
        <section id="synchronisaties" class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">03</span><div><h2>Synchronisatiebronnen</h2><p>Kies welke Smartschool-personeelsgroepen en officiële leerlingklassen bij deze campus horen. De synchronisatie gebruikt deze selectie als afbakening.</p></div></div>
            <div class="platform-info">
                <p><strong>Stap 1 · Haal de actuele structuur op</strong></p>
                <p>Bewaar eerst de SOAP-accesscode bij Smartschool-instellingen. Haal daarna de beschikbare groepen en klassen op.</p>
                <div class="platform-row-actions"><button type="button" class="library-button library-button-secondary" id="ss-discover">Groepen en klassen ophalen uit Smartschool</button><span id="ss-discover-status" role="status" aria-live="polite"></span></div>
                @if($primary)
                <p><label><input type="checkbox" id="ss-automatic" name="all_classes" value="1" @checked(!filled(old('student_class_codes',$sync->student_class_codes)))> Automatisch alle officiële klassen opnemen, ook nieuwe klassen.</label></p>
                <small>Een handmatige selectie vervangt deze automatische keuze. Bij automatisch ophalen blijft het veld met klascodes leeg.</small>
                @endif
                @if($central && !$demo && \App\Services\StaffSyncSources::ready() && filled($sync->teacher_group??null) && filled($sync->administration_group??null))
                    <div class="platform-info">
                        <strong>Alle personeelsgroepen voor deze campus</strong>
                        <p>Voeg extra groepen toe, bijvoorbeeld voor ICT-medewerkers van een andere campus. De ICT-keuzelijst en de personeelssynchronisatie gebruiken dezelfde actieve groepen.</p>
                        <a class="library-button library-button-secondary" href="{{ route('platform.schools.staff-groups',$record->id) }}">Personeelsgroepen beheren</a>
                    </div>
                @endif
                <p id="ss-current-groups" class="platform-muted">Leerkrachten · {{ old('teacher_group',$sync->teacher_group??'') ?: 'Geen groep gekozen' }}<br>Administratie · {{ old('administration_group',$sync->administration_group??'') ?: 'Geen groep gekozen' }}</p>
                <div id="ss-directory" hidden>
                    <div class="platform-grid">
                        <div class="platform-field"><label for="ss-teachers">Leerkrachtengroep kiezen</label><select id="ss-teachers"></select><small>Kies de Smartschool-groep waarin de leerkrachten van deze campus zitten. De keuze wordt als groepscode opgeslagen.</small></div>
                        <div class="platform-field"><label for="ss-admin">Administratiegroep kiezen</label><select id="ss-admin"></select><small>Kies de afzonderlijke groep voor administratie en ondersteunend personeel. Kies niet dezelfde groep als bij leerkrachten.</small></div>
                    </div>
                </div>
                <details style="margin:14px 0" @if($errors->hasAny(['teacher_group','administration_group'])) open @endif>
                    <summary style="cursor:pointer;font-weight:600">Geavanceerde instellingen · groepscodes handmatig aanpassen</summary>
                    <p>Gebruik dit alleen als je de groep niet in de lijst vindt. Vul de exacte Smartschool-code in.</p>
                    <div class="platform-grid">
                    <div class="platform-field"><label for="teacher_group">Groep leerkrachten (Smartschool-code)</label><input id="teacher_group" name="teacher_group" maxlength="200" value="{{ old('teacher_group',$sync->teacher_group??'') }}"></div>
                    <div class="platform-field"><label for="administration_group">Groep administratie (Smartschool-code)</label><input id="administration_group" name="administration_group" maxlength="200" value="{{ old('administration_group',$sync->administration_group??'') }}"></div>
                </div>
                </details>
                <div id="ss-classes" hidden>
                    <h3>Officiële leerlingklassen</h3>
                    <p class="platform-muted">Vink alleen de officiële klassen aan die bij deze campus horen. Alleen deze klascodes worden gebruikt bij de leerlingenimport.</p>
                    <div class="platform-row-actions"><label><input id="ss-all-classes" type="checkbox"> Alle officiële klassen selecteren</label><span id="ss-class-count"></span></div>
                    <div id="ss-class-list" class="platform-choice-grid" style="max-height:360px;overflow:auto;margin-top:12px"></div>
                    <p class="platform-muted">De groepscodes worden automatisch overgenomen. Controleer de selectie en klik daarna op <strong>Schoolinstellingen bewaren</strong>.</p>
                </div>
            </div>
            <script>
            document.addEventListener('DOMContentLoaded',()=>{const btn=document.getElementById('ss-discover'),status=document.getElementById('ss-discover-status'),panel=document.getElementById('ss-directory'),teacher=document.getElementById('teacher_group'),admin=document.getElementById('administration_group'),codes=document.getElementById('student_class_codes'),list=document.getElementById('ss-class-list'),all=document.getElementById('ss-all-classes');
            const summary=document.getElementById('ss-current-groups');
            for(const input of [teacher,admin]) input.addEventListener('input',()=>{
                summary.textContent='Leerkrachten · '+(teacher.value||'Geen groep gekozen')+' | Administratie · '+(admin.value||'Geen groep gekozen');
            });
            const automatic=document.getElementById('ss-automatic');
            const fields=()=>[...list.querySelectorAll('input[type=checkbox]')];
            const refresh=(initial=false)=>{const checks=fields(),selected=checks.filter(c=>c.checked);
                if(initial!==true && automatic) automatic.checked=false;
                if(initial!==true) codes.value=selected.map(c=>c.value).join('\n');all.checked=checks.length>0&&selected.length===checks.length;all.indeterminate=selected.length>0&&!all.checked;document.getElementById('ss-class-count').textContent=selected.length+' / '+checks.length+' geselecteerd';};
            if(automatic){
                automatic.addEventListener('change',()=>{
                    if(automatic.checked){codes.value='';fields().forEach(c=>c.checked=true);refresh(true);}
                    else if(fields().length) refresh();
                });
            }
            codes.addEventListener('input',()=>{
                if(automatic) automatic.checked=false;
                const keys=new Set(codes.value.split(/[\n,;]+/).map(x=>x.trim()));
                fields().forEach(c=>c.checked=keys.has(c.value));
                refresh(true);
            });
            all.addEventListener('change',()=>{fields().forEach(c=>c.checked=all.checked);refresh();});
            btn.addEventListener('click',async()=>{btn.disabled=true;status.textContent='Smartschool wordt gecontroleerd...';
                try{const response=await fetch(@json(route('platform.schools.discover',$record->id)),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('input[name="_token"]').value},body:JSON.stringify({host:document.getElementById('smartschool_host').value.trim(),path:document.getElementById('soap_path').value.trim(),accesscode:document.getElementById('soap_accesscode').value||null})});const data=await response.json();if(!response.ok)throw Error(data.message||'Opvraag mislukt.');
                    const populate=(id,target)=>{
                        const select=document.getElementById(id);
                        select.replaceChildren(new Option('Kies een groep',''));
                        data.groups.forEach(g=>select.add(new Option(g.name+' ('+g.code+')',g.code)));
                        const syncSelection=()=>{
                            select.querySelector('[data-custom]')?.remove();
                            let value=target.value.trim();
                            const names=data.groups.filter(g=>g.name===value);
                            if(names.length===1 && !data.groups.some(g=>String(g.code)===value)) value=names[0].code;
                            if(value && !data.groups.some(g=>String(g.code)===value)){
                                const custom=new Option(value+' (niet in de lijst)',value);
                                custom.dataset.custom='1';
                                select.add(custom);
                            }
                            select.value=value;
                        };
                        syncSelection();
                        target.oninput=syncSelection;
                        select.onchange=()=>{target.value=select.value;syncSelection();};
                    };
                    populate('ss-teachers',teacher);
                    populate('ss-admin',admin);
                    document.getElementById('ss-current-groups').hidden=true;
                    document.getElementById('ss-classes').hidden=false;
                    const current=new Set(codes.value.split(/[\n,;]+/).map(x=>x.trim()).filter(Boolean));list.replaceChildren();data.classes.forEach(c=>{const label=document.createElement('label');label.className='platform-choice';const check=document.createElement('input');check.type='checkbox';check.value=c.code;check.checked=automatic?.checked || current.has(c.code);check.addEventListener('change',refresh);const text=document.createElement('span'),strong=document.createElement('strong'),small=document.createElement('small');strong.textContent=c.name;small.textContent=c.code;text.append(strong,small);label.append(check,text);list.append(label);});panel.hidden=false;const absent=[...current].filter(code=>!data.classes.some(c=>c.code===code));if(absent.length){document.getElementById('ss-class-count').textContent='Bestaande codes niet allemaal teruggevonden; controleer selectie.';}else refresh(true);status.textContent=data.groups.length+' groepen en '+data.classes.length+' officiële klassen gevonden.';
                }catch(e){status.textContent=e.message||'Verbinding mislukt.';}finally{btn.disabled=false;}
            });});
            </script>
            <div class="platform-subsection">
                <h3>Veiligheidsdrempels</h3><p>Dit zijn minimumaantallen voor de personeelsimport. Als Smartschool minder unieke personeelsaccounts teruggeeft dan ingesteld, wordt de synchronisatie afgebroken vóór er gegevens worden gewijzigd. Stel realistische ondergrenzen in, geen exacte personeelsaantallen.</p>
                <div class="platform-grid is-three">
                    @foreach(['min_teachers'=>'Minimum leerkrachten','min_administration'=>'Minimum administratie','min_total'=>'Minimum unieke accounts'] as $key=>$label)
                    <div class="platform-field"><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" type="number" min="1" max="{{ $key==='min_total'?200000:100000 }}" name="{{ $key }}" value="{{ old($key,$sync->$key??'') }}"></div>
                    @endforeach
                </div>
            </div>
            <div class="platform-subsection">
                <h3>Leerlingen en technische accounts</h3><p>De geselecteerde officiële klascodes bepalen welke klassen de leerlingensynchronisatie verwerkt. Niet-geselecteerde klassen van andere campussen worden buiten deze school gehouden.</p>
                <div class="platform-grid">
                    <div class="platform-field"><label for="student_class_codes">Geselecteerde officiële klascodes</label><textarea id="student_class_codes" name="student_class_codes" rows="6" maxlength="30000">{{ old('student_class_codes',$sync->student_class_codes??'') }}</textarea><small>Eén Smartschool-code per regel. Elke ingestelde code moet bij de volgende controle exact en eenduidig in Smartschool teruggevonden worden. Anders stopt de synchronisatie veilig.</small></div>
                    <div class="platform-field"><label for="service_accounts">Technische accounts uitsluiten</label><textarea id="service_accounts" name="service_accounts" rows="6" maxlength="3000">{{ old('service_accounts',$sync->service_accounts??"ict\nlvs\nbib\nbeleid") }}</textarea><small>Eén Smartschool-gebruikersnaam per regel. Deze technische accounts worden overgeslagen en niet als personeelslid aangemaakt of bijgewerkt.</small></div>
                    <div class="platform-field is-wide"><label for="student_email_domain">E-maildomein leerlingen (optioneel)</label><input id="student_email_domain" name="student_email_domain" maxlength="253" value="{{ old('student_email_domain',$sync->student_email_domain??'') }}" placeholder="school.be"><small>Vul dit alleen in als leerlingmailadressen tot één vast domein moeten behoren. Leeg laten gebruikt het geldige e-mailadres dat Smartschool aanlevert.</small></div>
                </div>
            </div>
            <div class="platform-info">
                @if($primary)
                <p><strong>Actieve school · wijzigingen aan synchronisaties</strong></p>
                <p>Nieuwe personeelsgroepen moet je eerst testen en activeren via Personeelssynchronisatie. Drempels en de klasselectie gelden vanaf de volgende synchronisatie.</p>
                @if(count($activeGroups)>2)
                    <p>Er zijn meerdere groepen per rol. Beheer ze via Personeelssynchronisatie.</p>
                @endif
                <p><label><input type="checkbox" name="apply_sync" value="1"> Ook de synchronisatie-instellingen bewaren. Ik heb de selectie gecontroleerd.</label></p>
                @if($activeTarget)
                <div class="platform-row-actions">
                    <a class="library-button library-button-secondary" href="{{ route('beheer.staff-sync.index') }}">Personeelssynchronisatie</a>
                    <a class="library-button library-button-secondary" href="{{ route('beheer.smartschool-sync.index') }}">Leerlingensynchronisatie</a>
                </div>
                @else
                <p>Wissel via de campuskeuze naar deze school om het lokale synchronisatiebeheer te openen.</p>
                @endif
                @else
                <p><strong>Stap 2 · Bewaar en controleer de selectie</strong></p>
                <p>Bewaar de geselecteerde groepen, klascodes en veiligheidsdrempels. Voer daarna eerst een testsynchronisatie uit en controleer de aantallen. De schoolstatus bepaalt of synchronisaties mogen starten.</p>
                @endif
            </div>
        </section>
        @endif

        <section id="modules" class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">04</span><div><h2>Modules</h2><p>Selecteer de toepassingen voor deze school. De selectie is geen automatische vrijgave van het schoolportaal.</p></div></div>
            <div class="platform-choice-grid">
                @foreach($modules as $key=>$label)
                    @continue(in_array($key,$future,true))
                    <label class="platform-choice"><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key,$selectedModules,true))><span><strong>{{ $label }}</strong><small>{{ $descriptions[$key]??'Schoolgebonden toepassing.' }}</small></span></label>
                @endforeach
            </div>
            <div class="platform-subsection">
                <h3>Toekomstige toepassingen</h3><p>Voorkeuren kunnen worden vastgelegd; deze toepassingen zijn nog niet beschikbaar.</p>
                <div class="platform-choice-grid">
                    @foreach($modules as $key=>$label)
                        @continue(!in_array($key,$future,true))
                        <label class="platform-choice"><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key,$selectedModules,true))><span><strong>{{ $label }}</strong><small>Binnenkort beschikbaar</small></span></label>
                    @endforeach
                </div>
            </div>
        </section>
        <div class="platform-save-bar">
            <div class="platform-actions"><span class="platform-muted">{{ $primary?'Schoolidentiteit en modules worden bewaard. Vink wijzigingen aan synchronisaties apart aan.':'Bewaar schoolidentiteit, synchronisaties en modules samen.' }}</span><button type="submit" class="library-button library-button-primary">Schoolinstellingen bewaren</button></div>
        </div>
    </form>

    @if(isset($admins))
    <section class="platform-section" id="ict" style="scroll-margin-top:110px">
        <div class="platform-section-head">
            <span class="platform-section-number" aria-hidden="true">05</span>
            <div><h2>ICT-beheerders</h2><p>Beheer de ICT-rechten voor {{ $schoolName }}. Andere campussen blijven ongewijzigd.</p></div>
        </div>
        @if(session('ict_ok'))<p role="status" class="platform-notice">{{ session('ict_ok') }}</p>@endif
        @if(session('ict_error'))<p role="alert" class="platform-notice is-error">{{ session('ict_error') }}</p>@endif
        @forelse($admins as $person)
            <div class="platform-info">
                <strong>{{ $person->voornaam }} {{ $person->name }}</strong> · {{ $person->smartschool_gebruikersnaam }}
                · {{ $person->allowed_login && $person->smartschool_active?'Actief':'Geen aanmeldtoegang' }}
                @if($person->grant_id)
                <details><summary style="cursor:pointer">Koppeling verwijderen</summary>
                    <form method="post" action="{{ route('platform.schools.ict',$record->id) }}">
                        @csrf
                        <input type="hidden" name="grant" value="{{ $person->grant_id }}">
                        <label><input type="checkbox" name="confirm" value="1" required> Herstel de vorige rol van {{ $person->voornaam }} {{ $person->name }}. Een nieuw aangemaakt account verliest ook de aanmeldtoegang.</label>
                        <button class="library-button library-button-secondary" name="action" value="remove">Koppeling verwijderen</button>
                    </form>
                </details>
                @else <small>Reeds bestaande rol via personeelsbeheer.</small> @endif
            </div>
        @empty
            <p class="platform-muted">Nog geen ICT-beheerder gekoppeld. Kies een personeelslid uit Smartschool.</p>
        @endforelse
        @if(\App\Services\SchoolReadiness::state((int)$record->id)==='blocked')
            <p>Deblokkeer eerst deze school om een beheerder toe te voegen.</p>
        @else
        <p class="platform-muted">De lijst gebruikt de actieve personeelsgroepen van deze campus.</p>
        <form id="campus-ict-form" method="post" action="{{ route('platform.schools.ict',$record->id) }}">
            @csrf
            <button type="button" class="library-button library-button-primary" id="ict-fetch">Personeel ophalen uit Smartschool</button>
            <p role="status" id="ict-feedback"></p>
            <div id="ict-options" hidden>
                <div class="platform-field"><label for="ict-selection">Personeelslid</label><select required name="selection" id="ict-selection"></select></div>
                <p><label><input type="checkbox" name="confirm" value="1" required> Ik geef dit personeelslid de rol ICT-coördinator en aanmeldrechten voor {{ $schoolName }}. Een ontbrekend account wordt aangemaakt.</label></p>
                <button class="library-button library-button-primary" name="action" value="add">ICT-beheerder koppelen</button>
            </div>
        </form>
        <script>
        (()=>{
            const form=document.getElementById('campus-ict-form'),button=document.getElementById('ict-fetch'),
                message=document.getElementById('ict-feedback'),panel=document.getElementById('ict-options'),select=document.getElementById('ict-selection');
            select.onchange=()=>form.elements.namedItem('confirm').checked=false;
            button.onclick=async()=>{
                button.disabled=true;panel.hidden=true;form.reset();message.textContent='Personeel ophalen…';
                try {
                    const response=await fetch(form.getAttribute('action'),{method:'POST',headers:{Accept:'application/json'},body:new URLSearchParams({_token:form.elements.namedItem('_token').value,action:'list'})});
                    if(!response.ok) throw new Error();
                    const entries=Object.entries(await response.json());
                    select.replaceChildren(new Option('Kies een personeelslid',''));
                    for(const [key,name] of entries) select.add(new Option(name,key));
                    panel.hidden=!entries.length;
                    message.textContent=entries.length+' personeelsleden gevonden.';
                } catch { message.textContent='Ophalen mislukt. Controleer de SOAP-rechten, beide personeelsgroepen en de opgeslagen klassen.'; }
                finally {button.disabled=false;}
            };
        })();
        </script>
        @endif
    </section>
    @endif

    @if($tasksReady)
    <section id="taken" class="platform-section">
        <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">{{ isset($admins)?'06':'05' }}</span><div><h2>Geplande taken</h2><p>Stel per taak het gewenste tijdstip voor deze school in (Europe/Brussels).</p></div></div>
        @if($primary)
        <div class="platform-info"><p>De planning geldt voor deze campus. Beheer Active Directory via de uitvoeringsopties en de rapportmail onder Rapportage.</p>
            @if($activeTarget)
            <div class="platform-row-actions">
                <a class="library-button library-button-secondary" href="{{ route('beheer.scheduled-tasks.index') }}">Geplande taken en historiek</a>
                <a class="library-button library-button-secondary" href="{{ route('beheer.birthdays.index') }}">Verjaardagen en 18-jarigen</a>
            </div>
            @else
            <p>Wissel via de campuskeuze naar deze school om de lokale taakinstellingen en historiek te openen.</p>
            @endif
        </div>
        @else
        <div class="platform-info"><p>Automatische taken zijn {{ $live?'ingeschakeld':'uitgeschakeld' }}. Synchronisaties en berichten volgen hun eigen toestemming in de schoolstatus. De rapportmail stel je afzonderlijk in onder Rapportage.</p></div>
        @endif
        <form method="post" action="{{ route('platform.schools.tasks.update',$record->id) }}">
            @csrf
            <div class="platform-task-grid">
                @foreach(collect($tasks)->sortBy(fn($item)=>$item['time']??'99:99') as $key=>$task)
                @continue(!$primary && $key==='ad_sync')
                @if($key==='nightly_report')
                    <div class="platform-task"><strong>{{ $task['label'] }}</strong><span>{{ $task['time'] }} · {{ $task['enabled']?'Aan':'Uit' }}</span>
                        @if($reportReady)<a href="#rapportage">Rapportage instellen</a>@endif</div>
                    @continue
                @endif
                @if($primary && $key==='ad_sync')
                    <div class="platform-task"><strong>{{ $task['label'] }}</strong><span>{{ $task['time'] }} · {{ $task['enabled']?'Aan':'Uit' }}</span>
                        @if($activeTarget)<a href="{{ route('beheer.scheduled-tasks.index') }}">Instellingen wijzigen</a>@else<span>Wissel eerst naar deze school</span>@endif</div>
                    @continue
                @endif
                <div class="platform-task">
                    <label class="platform-task-toggle"><input type="checkbox" name="tasks[{{ $key }}][enabled]" value="1" @checked($task['enabled'])><strong>{{ $task['label'] }}</strong></label>
                    @if($task['time']!==null)
                        <div class="platform-task-time"><label for="task-time-{{ $key }}">Dagelijks om</label><input id="task-time-{{ $key }}" type="time" name="tasks[{{ $key }}][time]" value="{{ old('tasks.'.$key.'.time',$task['time']) }}" required></div>
                    @else
                        <input type="hidden" name="tasks[{{ $key }}][time]" value=""><span class="platform-muted">Elke minuut.</span>
                    @endif
                </div>
                @endforeach
            </div>
            <div class="platform-actions"><span class="platform-muted">De taakplanning wordt afzonderlijk bewaard.</span><button type="submit" class="library-button library-button-primary">Planning bewaren</button></div>
        </form>
    </section>
    @endif

    @if($reportReady)
    <section id="rapportage" class="platform-section">
        <h2>Rapportage via e-mail</h2>
        <p>Afzonderlijke taakrapporten voor {{ $schoolName }}. Automatische verzending vereist vrijgave van geplande taken en externe berichten en een werkende SMTP-verbinding.</p>
        <form method="post" action="{{ route('platform.schools.report',$record->id) }}">
            @csrf<input type="hidden" name="action" value="save">
            <div class="platform-grid">
                <label class="platform-choice"><input type="checkbox" name="mail_enabled" value="1" @checked($report['mail_enabled'])><span><strong>Dagelijks taakrapport</strong><small>Gecombineerd overzicht van deze campus.</small></span></label>
                <label class="platform-choice"><input type="checkbox" name="mail_each_sync" value="1" @checked($report['mail_each_sync'])><span><strong>Na iedere geplande synchronisatie</strong><small>Extra rapporten wanneer dagelijkse rapportage actief is.</small></span></label>
                <div class="platform-field"><label for="report-time">Tijdstip dagrapport</label><input id="report-time" name="mail_time" type="time" value="{{ old('mail_time',$report['mail_time']) }}" required></div>
                <div class="platform-field is-wide"><label for="report-recipients">Ontvangers</label><textarea id="report-recipients" name="recipients" rows="3" maxlength="2000" placeholder="E-mailadres per regel">{{ old('recipients',str_replace(',',"\n",$report['recipients']??'')) }}</textarea><small>Maximaal tien ontvangers; geen leerlinglijsten of ruwe logs in de rapportage.</small></div>
            </div>
            <div class="platform-actions"><button type="submit" class="library-button library-button-primary">Rapportage bewaren</button></div>
        </form>
        <div class="platform-info">
            @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))<a href="{{ route('platform.connections',[$record->id,'smtp']) }}">E-mailinstellingen (SMTP) van deze campus</a>@endif
            <form method="post" action="{{ route('platform.schools.report',$record->id) }}">
                @csrf<input type="hidden" name="action" value="test">
                <p><label><input type="checkbox" name="confirm_send" value="1" required> Verstuur een testmail via de opgeslagen SMTP-instellingen naar de opgeslagen ontvangers.</label></p>
                <button type="submit" class="library-button library-button-secondary" @disabled(!$messages || !app()->environment('production') || !filled($report['recipients']))>Testmail versturen</button>
            </form>
        </div>
    </section>
    @endif

    @if($settings)
    <section id="schoollogo" class="platform-section">
        <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">{{ isset($admins)?'07':'06' }}</span><div><h2>Schoollogo</h2><p>Het logo wordt getoond in het eigen schoolportaal en op de aanmeldpagina.</p></div></div>
        <div class="platform-logo-grid">
            <div class="platform-logo-preview">
                @if(\App\Services\SchoolBrand::hasLogo((int)$record->id))<img src="{{ route('platform.schools.logo',$record->id) }}" alt="Huidig schoollogo">@elseif($primary && !empty($brandLogo))<img src="{{ $brandLogo }}" alt="Huidig schoollogo">@else<span>Nog geen schoollogo ingesteld</span>@endif
            </div>
            <form method="post" enctype="multipart/form-data" action="{{ route('platform.schools.logo.upload',$record->id) }}">
                @csrf
                <div class="platform-field"><label for="school-logo-upload">Nieuw logo</label><input id="school-logo-upload" type="file" name="logo" accept="image/png" required><small>PNG-bestand · maximaal 2 MB · maximaal 2000 × 2000 pixels.</small></div>
                <div class="platform-actions"><span class="platform-muted">Een nieuw logo vervangt het bestaande.</span><button type="submit" class="library-button library-button-primary">Logo opslaan</button></div>
            </form>
        </div>
    </section>
    @endif
</main>
@endsection
