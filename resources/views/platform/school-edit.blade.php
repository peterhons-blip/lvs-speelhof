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
    $demo = \App\Services\LocalSchoolDemo::enabled();
    $schoolName = \App\Services\SchoolPortalSettings::displayName($settings->school_name??$record->schoolnaam,$settings->campus??null);
    $selectedModules = (array)old('modules',old('platform_form')==='settings'?[]:$selected);
    $activeModules = count(array_intersect($selected,array_keys($modules)));
    $activeTasks = collect($tasks)->where('enabled',true)->count();
    $central = \App\Services\CentralSchoolSession::enabled();
    $centralOrigin = $central?\App\Services\CentralSchoolSession::origin():null;
    $portalSlug = \App\Services\SchoolPortalSlug::forSchool((int)$record->id,$settings->portal_slug??null);
    $oauthReady = $central?\App\Services\CentralSchoolSession::oauthReady():(!empty($settings->oauth_client_id) && !empty($settings->has_oauth_secret));
    $soapReady = !empty($settings->has_soap_secret) && !empty($settings->soap_path);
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
                <span class="platform-status {{ $portalLink?'':'is-pending' }}">{{ $portalLink?($demo?'Lokale testomgeving':'Beschikbaar'):'Voorbereiding · niet vrijgegeven' }}</span>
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
        <div class="platform-metric"><span>Ingeplande taken</span><strong>{{ $activeTasks }} van {{ count($tasks) }}</strong><span>Uitvoering momenteel {{ $demo?'uitgeschakeld in testmodus':'geblokkeerd tot vrijgave' }}.</span></div>
    </div>
    <nav class="platform-jump" aria-label="Schoolinstellingen">
        <a href="#identiteit">Schoolidentiteit</a><a href="#smartschool">Smartschool</a>
        @if($syncReady)<a href="#synchronisaties">Synchronisaties</a>@endif
        <a href="#modules">Modules</a>
        @if($tasksReady)<a href="#taken">Geplande taken</a>@endif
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
                        <input id="portal_slug" name="portal_slug" value="{{ old('portal_slug',$portalSlug) }}" class="platform-mono" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" required autocapitalize="off" spellcheck="false">
                        <small>Gebruik kleine letters, cijfers en koppeltekens. Een wijziging verandert de vaste aanmeldlink.</small>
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
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">02</span><div><h2>Smartschool-koppeling</h2><p>{{ $central?'OAuth wordt centraal geconfigureerd. SOAP en het Smartschool-platform worden per school ingesteld.':'OAuth dient voor aanmelden. SOAP dient voor synchronisaties en berichten. Beide koppelingen worden per school ingesteld.' }}</p></div></div>
            <div class="platform-field">
                <label for="smartschool_host">Smartschool-host</label>
                <input id="smartschool_host" class="platform-mono" name="smartschool_host" required maxlength="253" value="{{ old('smartschool_host',$settings->smartschool_host??'') }}" placeholder="school.smartschool.be" autocapitalize="off" spellcheck="false">
                <small>Gebruik de exacte hostnaam van het Smartschool-platform, zonder https:// of een pad.</small>
            </div>
            <div class="platform-subsection">
                <h3>Aanmelden via Smartschool (OAuth)</h3>
                @if($central)
                    <p><strong>OAuth wordt uitsluitend gebruikt om gebruikers aan te melden.</strong> Na de aanmelding haalt Atheneum Portaal via de scope <code>userinfo</code> de basisidentiteit op en controleert het of de gebruiker bij deze campus hoort.</p>
                    <div class="platform-readonly-grid">
                        <div><dt>Client ID en Client Secret</dt><dd>Centraal op de server ingesteld</dd></div>
                        <div><dt>Gebruikte scope</dt><dd><code>userinfo</code></dd></div>
                        <div><dt>State-controle</dt><dd>Door Atheneum Portaal afgehandeld</dd></div>
                        <div><dt>Platformtoelating</dt><dd>Per Smartschoolplatform door Smartschool te bevestigen</dd></div>
                    </div>
                    <div class="platform-info"><p><strong>Gedeelde OAuth-configuratie</strong></p><p>Je hoeft hier geen Client ID of Client Secret in te vullen. Alle campussen gebruiken dezelfde centrale OAuth-client. Smartschool moet ook de host hierboven voor deze client toelaten.</p><p><strong>Vaste callback-URL</strong><br><code>{{ $centralOrigin.'/auth/smartschool/callback' }}</code></p><p>De callback is voor alle campussen dezelfde. De aanmelding wordt gestart bij het Smartschoolplatform dat bij deze school is ingesteld.</p></div>
                @else
                <p>Gebruik de applicatiegegevens van deze school.</p>
                <div class="platform-grid">
                    <div class="platform-field"><label for="oauth_client_id">Client-ID</label><input id="oauth_client_id" name="oauth_client_id" maxlength="200" value="{{ old('oauth_client_id',$settings->oauth_client_id??'') }}" autocomplete="off"></div>
                    <div class="platform-field"><label for="oauth_client_secret">Client secret</label><input id="oauth_client_secret" type="password" name="oauth_client_secret" maxlength="2000" autocomplete="new-password"><small>{{ !empty($settings->has_oauth_secret)?'Ingesteld; leeg laten om te behouden.':'Niet ingesteld.' }}</small></div>
                </div>
                <div class="platform-info"><p><strong>Callback-URL voor Smartschool</strong></p><code>{{ $portalHost?'https://'.$portalHost.'/auth/smartschool/callback':'https://<portaalhost>/auth/smartschool/callback' }}</code><p>Gebruik de opgeslagen portaalhost; na een adreswijziging moet ook de callbackregistratie bijgewerkt worden.</p></div>
                @endif
            </div>
            <div class="platform-subsection">
                <h3>Webservices (SOAP)</h3>
                <p><strong>SOAP verzorgt de gegevensuitwisseling met deze campus.</strong> We gebruiken dit voor het ophalen van leerlingen, personeelsleden, groepen en klassen en voor de bestaande Smartschool-webservicefuncties.</p>
                <div class="platform-info">
                    <p><strong>Waar vind je de SOAP-accesscode?</strong></p>
                    <p>Maak in de Smartschoolomgeving van deze campus een eigen profiel aan via <strong>Beheer → Webservices</strong>. Stel daar de nodige webservicemethodes in en kopieer de gegenereerde accesscode naar dit veld. Gebruik niet de accesscode van een andere campus.</p>
                    <p>De SOAP-accesscode is iets anders dan de OAuth Client ID en Client Secret. De accesscode wordt per campus ingesteld en versleuteld opgeslagen.</p>
                </div>
                <div class="platform-grid">
                    <div class="platform-field"><label for="soap_accesscode">SOAP-accesscode van deze campus</label><input id="soap_accesscode" type="password" name="soap_accesscode" maxlength="2000" autocomplete="new-password"><small>{{ !empty($settings->has_soap_secret)?'Accesscode is opgeslagen. Laat leeg om de bestaande code te behouden.':'Nog geen accesscode opgeslagen.' }} De code wordt niet opnieuw getoond.</small></div>
                    <div class="platform-field"><label for="soap_path">WSDL-pad</label><input id="soap_path" name="soap_path" class="platform-mono" value="{{ old('soap_path',$settings->soap_path??'/Webservices/V3?wsdl') }}" maxlength="200"><small>Meestal <code>/Webservices/V3?wsdl</code>. De volledige URL wordt samengesteld uit de Smartschool-host hierboven en dit pad.</small></div>
                    <div class="platform-field"><label for="smartschool_sender">Standaardverzender (optioneel)</label><input id="smartschool_sender" name="smartschool_sender" maxlength="120" value="{{ old('smartschool_sender',$settings->smartschool_sender??'') }}"><small>Smartschool-gebruikersnaam die als afzender wordt gebruikt wanneer deze campus later SOAP-berichten mag versturen.</small></div>
                </div>
            </div>
            <div class="platform-info"><p><strong>Beveiliging en teststatus</strong></p><p>Geheime waarden worden versleuteld opgeslagen en nooit opnieuw getoond. Wijzig de Smartschool-host alleen wanneer je zeker bent dat dit het juiste platform is.</p><p>Een ingevulde OAuth- of SOAP-configuratie betekent nog niet dat de koppeling getest of door Smartschool vrijgegeven is. Externe berichten voor deze tweede school blijven voorlopig geblokkeerd.</p></div>
        </section>

        @if($syncReady)
        <section id="synchronisaties" class="platform-section">
            <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">03</span><div><h2>Synchronisatiebronnen</h2><p>Kies welke Smartschool-personeelsgroepen en officiële leerlingklassen bij deze campus horen. De synchronisatie gebruikt deze selectie als afbakening.</p></div></div>
            <div class="platform-info">
                <p><strong>Stap 1 · Haal de actuele structuur op</strong></p>
                <p>Bewaar eerst de Smartschool-host via <strong>Schoolinstellingen bewaren</strong>. Vul daarna de SOAP-accesscode in (of gebruik de reeds opgeslagen code) en haal de groepen en officiële klassen op. Dit is een alleen-lezen controle: er worden geen leerlingen of personeelsleden geïmporteerd.</p>
                <div class="platform-row-actions"><button type="button" class="library-button library-button-secondary" id="ss-discover">Groepen en klassen ophalen uit Smartschool</button><span id="ss-discover-status" role="status" aria-live="polite"></span></div>
                <div id="ss-directory" hidden>
                    <div class="platform-grid">
                        <div class="platform-field"><label for="ss-teachers">Leerkrachtengroep kiezen</label><select id="ss-teachers"></select><small>Kies de Smartschool-groep waarin de leerkrachten van deze campus zitten. De keuze wordt als groepscode opgeslagen.</small></div>
                        <div class="platform-field"><label for="ss-admin">Administratiegroep kiezen</label><select id="ss-admin"></select><small>Kies de afzonderlijke groep voor administratie en ondersteunend personeel. Kies niet dezelfde groep als bij leerkrachten.</small></div>
                    </div>
                    <h3>Officiële leerlingklassen</h3>
                    <p class="platform-muted">Vink alleen de officiële klassen aan die bij deze campus horen. Voor Tichelrij selecteer je dus de klassen van het 1ste en 2de jaar. Alleen deze klascodes worden gebruikt bij de leerlingenimport.</p>
                    <div class="platform-row-actions"><label><input id="ss-all-classes" type="checkbox"> Alle officiële klassen selecteren</label><span id="ss-class-count"></span></div>
                    <div id="ss-class-list" class="platform-choice-grid" style="max-height:360px;overflow:auto;margin-top:12px"></div>
                    <p class="platform-muted">De gekozen personeelsgroepen en klascodes worden in de velden hieronder ingevuld. Controleer de selectie en klik daarna op <strong>Schoolinstellingen bewaren</strong>.</p>
                </div>
            </div>
            <script>
            document.addEventListener('DOMContentLoaded',()=>{const btn=document.getElementById('ss-discover'),status=document.getElementById('ss-discover-status'),panel=document.getElementById('ss-directory'),teacher=document.getElementById('teacher_group'),admin=document.getElementById('administration_group'),codes=document.getElementById('student_class_codes'),list=document.getElementById('ss-class-list'),all=document.getElementById('ss-all-classes');
            const fields=()=>[...list.querySelectorAll('input[type=checkbox]')];
            const refresh=()=>{const checks=fields(),selected=checks.filter(c=>c.checked);codes.value=selected.map(c=>c.value).join('\n');all.checked=checks.length>0&&selected.length===checks.length;all.indeterminate=selected.length>0&&!all.checked;document.getElementById('ss-class-count').textContent=selected.length+' / '+checks.length+' geselecteerd';};
            all.addEventListener('change',()=>{fields().forEach(c=>c.checked=all.checked);refresh();});
            btn.addEventListener('click',async()=>{btn.disabled=true;status.textContent='Smartschool wordt gecontroleerd...';panel.hidden=true;
                try{const response=await fetch(@json(route('platform.schools.discover',$record->id)),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('input[name="_token"]').value},body:JSON.stringify({host:document.getElementById('smartschool_host').value.trim(),path:document.getElementById('soap_path').value.trim(),accesscode:document.getElementById('soap_accesscode').value||null})});const data=await response.json();if(!response.ok)throw Error(data.message||'Opvraag mislukt.');
                    const populate=(id,target)=>{const select=document.getElementById(id);select.replaceChildren(new Option('Kies een groep',''));data.groups.forEach(g=>select.add(new Option(g.name+' ('+g.code+')',g.code)));const matched=data.groups.find(g=>g.code===target.value||g.name===target.value);select.value=matched?.code||'';if(matched)target.value=matched.code;select.onchange=()=>{if(select.value)target.value=select.value;};};populate('ss-teachers',teacher);populate('ss-admin',admin);
                    const current=new Set(codes.value.split(/[\n,;]+/).map(x=>x.trim()).filter(Boolean));list.replaceChildren();data.classes.forEach(c=>{const label=document.createElement('label');label.className='platform-choice';const check=document.createElement('input');check.type='checkbox';check.value=c.code;check.checked=current.has(c.code);check.addEventListener('change',refresh);const text=document.createElement('span'),strong=document.createElement('strong'),small=document.createElement('small');strong.textContent=c.name;small.textContent=c.code;text.append(strong,small);label.append(check,text);list.append(label);});panel.hidden=false;const absent=[...current].filter(code=>!data.classes.some(c=>c.code===code));if(absent.length){document.getElementById('ss-class-count').textContent='Bestaande codes niet allemaal teruggevonden; controleer selectie.';}else refresh();status.textContent=data.groups.length+' groepen en '+data.classes.length+' officiële klassen gevonden.';
                }catch(e){status.textContent=e.message||'Verbinding mislukt.';}finally{btn.disabled=false;}
            });});
            </script>
            <div class="platform-subsection">
                <h3>Geselecteerde personeelsgroepen</h3>
                <p>Je kunt de groepscodes ook handmatig aanpassen. Gebruik de exacte codes uit Smartschool; de namen zijn alleen ter herkenning.</p>
                <div class="platform-grid">
                    <div class="platform-field"><label for="teacher_group">Groep leerkrachten (Smartschool-code)</label><input id="teacher_group" name="teacher_group" maxlength="200" value="{{ old('teacher_group',$sync->teacher_group??'') }}"></div>
                    <div class="platform-field"><label for="administration_group">Groep administratie (Smartschool-code)</label><input id="administration_group" name="administration_group" maxlength="200" value="{{ old('administration_group',$sync->administration_group??'') }}"></div>
                </div>
            </div>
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
                <p><strong>Stap 2 · Bewaar en test vóór vrijgave</strong></p>
                <p>Bewaar de geselecteerde groepen, klascodes en veiligheidsdrempels. Voer daarna eerst een testsynchronisatie uit en controleer de aantallen. De geplande taken voeren niets uit zolang de school niet technisch is vrijgegeven.</p>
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
            <div class="platform-actions"><span class="platform-muted">Bewaar schoolidentiteit, koppelingen, synchronisaties en modules samen.</span><button type="submit" class="library-button library-button-primary">Schoolinstellingen bewaren</button></div>
        </div>
    </form>

    @if($tasksReady)
    <section id="taken" class="platform-section">
        <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">05</span><div><h2>Geplande taken</h2><p>Stel per taak het gewenste tijdstip voor deze school in (Europe/Brussels).</p></div></div>
        <div class="platform-info"><p>De planning is schoolspecifiek. Een tijdstip instellen of een taak aanvinken geeft nog geen toestemming om uit te voeren: de automatische uitvoering blijft geblokkeerd tot de school afzonderlijk is getest en vrijgegeven.</p></div>
        <form method="post" action="{{ route('platform.schools.tasks.update',$record->id) }}">
            @csrf
            <div class="platform-task-grid">
                @foreach($tasks as $key=>$task)
                <div class="platform-task">
                    <label class="platform-task-toggle"><input type="checkbox" name="tasks[{{ $key }}][enabled]" value="1" @checked($task['enabled'])><strong>{{ $task['label'] }}</strong></label>
                    @if($task['time']!==null)
                        <div class="platform-task-time"><label for="task-time-{{ $key }}">Dagelijks om</label><input id="task-time-{{ $key }}" type="time" name="tasks[{{ $key }}][time]" value="{{ old('tasks.'.$key.'.time',$task['time']) }}" required></div>
                    @else
                        <input type="hidden" name="tasks[{{ $key }}][time]" value=""><span class="platform-muted">Elke minuut, uitsluitend na vrijgave.</span>
                    @endif
                </div>
                @endforeach
            </div>
            <div class="platform-actions"><span class="platform-muted">De taakplanning wordt afzonderlijk bewaard.</span><button type="submit" class="library-button library-button-primary">Planning bewaren</button></div>
        </form>
    </section>
    @endif

    @if($settings)
    <section id="schoollogo" class="platform-section">
        <div class="platform-section-head"><span class="platform-section-number" aria-hidden="true">06</span><div><h2>Schoollogo</h2><p>Het logo wordt getoond in het eigen schoolportaal en op de aanmeldpagina.</p></div></div>
        <div class="platform-logo-grid">
            <div class="platform-logo-preview">
                @if(\App\Services\SchoolBrand::hasLogo((int)$record->id))<img src="{{ route('platform.schools.logo',$record->id) }}" alt="Huidig schoollogo">@else<span>Nog geen schoollogo ingesteld</span>@endif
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
