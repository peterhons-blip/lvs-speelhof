@php
    $choosingSchool = request()->routeIs('central.schools.index');
    $standalone = $choosingSchool || request()->routeIs('central.school.login');
    $schoolBrand = $choosingSchool
        ? ['name'=>'Schoolportalen','display_name'=>'Schoolportalen','campus'=>'','favicon_url'=>null,'mark_url'=>null]
        : ($loginBrand ?? app(\App\Services\SchoolPortalSettings::class)->branding());
    $managedId = request()->routeIs('platform.connections','platform.schools.edit') ? (int)request()->route('school') : 0;
    $otherCampus = $managedId && $managedId !== \App\Services\SchoolContext::id();
    $activeCampus = ($schoolBrand['campus'] ?? '') ?: $schoolBrand['display_name'];
    $managedName = $schoolBrand['display_name'];
    if ($otherCampus) {
        $managedSettings = \Illuminate\Support\Facades\DB::table('school_portal_settings')->where('school_id',$managedId)->first();
        $managedName = \App\Services\SchoolPortalSettings::displayName($managedSettings->school_name ?? ($record->schoolnaam ?? $name ?? ''), $managedSettings->campus ?? '') ?: 'School '.$managedId;
    }
    $ss_user = $standalone ? null : session('ss_user');
    $isExternal = in_array(data_get($ss_user,'principal_type'),['leerling','coaccount'],true);
    $bibliotheekActive = request()->routeIs('bibliotheek.*');
    $lvsActive = request()->routeIs('lvs.*') || request()->routeIs('leerlingen.*') || request()->routeIs('meldingen.*') || request()->routeIs('beheer.incident-release.*') || request()->routeIs('secretariat-visits.*');
@endphp
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $schoolBrand['name']) · {{ $managedName }}</title>
    @if($schoolBrand['favicon_url'])<link rel="icon" type="{{ $schoolBrand['favicon_type'] }}" href="{{ $schoolBrand['favicon_url'] }}">@endif
    @if($schoolBrand['mark_url'])<link rel="apple-touch-icon" href="{{ $schoolBrand['mark_url'] }}">@endif
    <link rel="stylesheet" href="{{ asset('css/lvs.css') }}">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}?v=61">
    <link rel="stylesheet" href="{{ asset('css/lvs-modern.css') }}?v=6">
    <style>
        .portal-admin-nav-group{margin-top:10px;padding-top:5px;border-top:1px solid #dce5ec}
        .portal-admin-nav-label{padding:5px 10px 3px;color:#52677b;font-size:.68rem;font-weight:750;letter-spacing:.045em;text-transform:uppercase}
        .portal-dashboard-group{margin-top:20px}
        .portal-dashboard-group h3{margin:0 0 10px;font-size:1rem;color:#173b60}
        .portal-dashboard-group .portal-management-grid{margin-top:0}
        .portal-dashboard .portal-module,.portal-library .portal-library-feature,.portal-management-dashboard .portal-management-tile,.lvs-dashboard-page .lvs-dashboard-action,.external-card-grid .external-card{min-width:0;overflow-wrap:anywhere;transition:border-color .15s,box-shadow .15s}
        .portal-dashboard .portal-module:focus-visible,.portal-library .portal-library-feature:focus-visible,.portal-management-dashboard .portal-management-tile:focus-visible,.lvs-dashboard-page .lvs-dashboard-action:focus-visible,.external-card-grid .external-card:focus-visible{outline:2px solid #007f91;outline-offset:3px}
        .portal-dashboard .portal-module-footer{margin-top:auto}
        .portal-nav-action{margin:0}
        button.portal-nav-subitem{appearance:none;border:0;background:transparent;text-align:left;width:100%;font-family:inherit;cursor:pointer}
        button.portal-nav-subitem:hover,button.portal-nav-subitem:focus-visible{background:#EEF5F7;color:#0A4257}
    </style>
    @stack('styles')
</head>
<body class="portal-body">
@if($ss_user)
    <div class="app portal-app">
        <header class="portal-topbar">
            @if($otherCampus)
            <a class="portal-brand" href="{{ route('platform.schools.index') }}"><span class="portal-brand-title">Platformbeheer</span></a>
            @else
            <a class="portal-brand" href="{{ route('home') }}" aria-label="{{ $schoolBrand['name'] }}, naar dashboard">
                @if($schoolBrand['logo_url'])<img src="{{ $schoolBrand['logo_url'] }}" alt="{{ $schoolBrand['display_name'] }}" class="portal-brand-logo">@endif
                <span class="portal-brand-divider" aria-hidden="true"></span>
                <span class="portal-brand-platform">
                    @if($schoolBrand['mark_url'])<img class="portal-brand-mark" src="{{ $schoolBrand['mark_url'] }}" alt="" aria-hidden="true">@endif
                    <span class="portal-brand-title">{{ $schoolBrand['name'] }}</span>
                </span>
            </a>
            @endif
            <button type="button" class="portal-mobile-menu" aria-controls="portal-navigation" aria-expanded="false"><span aria-hidden="true">☰</span> Menu</button>
            <div class="portal-account">
                <span class="portal-account-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($ss_user['voornaam'] ?? 'G', 0, 1)) }}</span>
                <span class="portal-account-copy">
                    <strong>{{ trim(($ss_user['voornaam'] ?? '') . ' ' . ($ss_user['naam'] ?? '')) }}</strong>
                    <small>{{ $ss_user['groupname'] ?? 'Personeelslid' }}</small>
                </span>
                @if(\App\Services\CentralSchoolSession::enabled() && !$isExternal && !session('portal_preview'))
                    @include('partials.school-switcher')
                @endif
                @if(!session('portal_preview') && app(\App\Services\LibraryAccess::class)->role(request()) === 'ict_coordinator')
                    @include('partials.portal-preview-picker')
                @endif
                @if(!session('portal_preview') && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && \App\Services\SchoolContext::mayManagePlatform(app(\App\Services\LibraryAccess::class)->staffId(request())??0))
                    <a href="{{ route('platform.schools.index') }}" class="portal-logout portal-platform-link" @if(request()->routeIs('platform.*') && !request()->routeIs('platform.connections')) aria-current="page" @endif>Platformbeheer</a>
                @elseif(\App\Services\CentralSchoolSession::canReturnToPlatform(request()))
                    <form method="post" action="{{ route('central.schools.select',1) }}">
                        @csrf
                        <button type="submit" name="platform_management" value="1" class="portal-logout portal-platform-link" title="Ga naar Platformbeheer via je aangemelde Speelhof-account">Platformbeheer</button>
                    </form>
                @endif
                <a href="{{ route('logout') }}" class="portal-logout">Uitloggen</a>
            </div>
        </header>

        @if(session('portal_preview'))
        <div role="status" style="background:#fff1d5;border-bottom:1px solid #e5bf72;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;color:#604000">
            <div><strong>Testmodus: {{ $ss_user['voornaam'] ?? '' }} {{ $ss_user['naam'] ?? '' }}</strong> · {{ isset(session('portal_preview')['target_role']) ? 'Alleen-lezen / aanvragen simuleren' : 'Testmeldingen kunnen echt worden opgeslagen; geen automatische berichten' }} · {{ $ss_user['groupname'] ?? '' }}
                @if(session('preview_warning'))<div>{{ session('preview_warning') }}</div>@endif
            </div>
            <form method="post" action="{{ route('portal-preview.stop') }}">@csrf<button type="submit" class="library-button library-button-secondary">Terug naar ICT</button></form>
        </div>
        @endif
        <div class="portal-workspace">
            <aside id="portal-navigation" class="portal-sidebar" aria-label="Hoofdnavigatie">
                <div class="portal-mobile-nav-heading"><strong>Menu</strong><button type="button" class="portal-mobile-close" aria-label="Menu sluiten">×</button></div>
                @if($otherCampus)
                <span class="portal-sidebar-label">SCHOOL {{ $managedId }}</span>
                <nav class="portal-nav" aria-label="Schoolinstellingen">
                    <strong style="padding:10px 14px;overflow-wrap:anywhere">{{ $managedName }}</strong>
                    <a class="portal-nav-link {{ request()->routeIs('platform.schools.edit')?'is-current':'' }}" href="{{ route('platform.schools.edit',$managedId) }}">Instellingen</a>
                    @if(\Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                    @foreach(['smartschool'=>'Smartschool-instellingen','smtp'=>'E-mailinstellingen (SMTP)'] as $key=>$label)
                        <a class="portal-nav-link {{ request()->route('kind')===$key?'is-current':'' }}" href="{{ route('platform.connections',[$managedId,$key]) }}" @if(request()->route('kind')===$key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    @endif
                    <a class="portal-nav-link" href="{{ route('platform.schools.index') }}">Alle scholen</a>
                    <a class="portal-nav-link" href="{{ route('home') }}">← Terug naar {{ $activeCampus }}</a>
                </nav>
                @else
                <span class="portal-sidebar-label">WERKOMGEVING</span>
                <nav class="portal-nav" aria-label="Modules">
                    <a href="{{ route('home') }}" class="portal-nav-link {{ (request()->routeIs('home') || (request()->routeIs('external.dashboard') && request('section','dashboard')==='dashboard')) ? 'is-current' : '' }}" @if(request()->routeIs('home')) aria-current="page" @endif>
                        <span class="portal-nav-icon" aria-hidden="true">⌂</span> Dashboard
                    </a>
                    @if(Route::has('ema.index') && !$isExternal && !session('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request()) && app(\App\Services\LibraryAccess::class)->has(request(),'ema.view'))
                    <div class="portal-nav-module">
                        <a href="{{ route('ema.index') }}" class="portal-nav-link {{ request()->routeIs('ema.*')?'is-current':'' }}" @if(request()->routeIs('ema.*')) aria-expanded="true" @endif>
                            <span class="portal-nav-icon" aria-hidden="true">▦</span> EMA's
                        </a>
                        @if(request()->routeIs('ema.*'))
                        <nav class="portal-nav-submenu" aria-label="EMA-subnavigatie">
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.index','ema.show','ema.edit')?'is-active':'' }}" href="{{ route('ema.index') }}">Overzicht</a>
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.create'))
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.create')?'is-active':'' }}" href="{{ route('ema.create') }}">Nieuwe EMA</a>
                            <a class="portal-nav-subitem" href="{{ route('ema.index',['filter'=>'mine']) }}">Mijn aanvragen</a>
                            @endif
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.approve'))
                            <a class="portal-nav-subitem" href="{{ route('ema.index',['filter'=>'review']) }}">Te beoordelen</a>
                            @endif
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.calendar')?'is-active':'' }}" href="{{ route('ema.calendar') }}">Kalender</a>
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.plan'))
                            <a class="portal-nav-subitem" href="{{ route('ema.index',['filter'=>'approved']) }}">In te plannen</a>
                            <a class="portal-nav-subitem" href="{{ route('ema.index',['filter'=>'planning']) }}">Inplanning bezig</a>
                            @endif
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.settings.manage'))
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.settings*')?'is-active':'' }}" href="{{ route('ema.settings') }}">Workflow &amp; ontvangers</a>
                            @endif
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.templates.manage'))
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.templates*')?'is-active':'' }}" href="{{ route('ema.templates') }}">Berichtsjablonen</a>
                            @endif
                            @if(app(\App\Services\LibraryAccess::class)->has(request(),'ema.notifications.manage'))
                            <a class="portal-nav-subitem {{ request()->routeIs('ema.notifications*')?'is-active':'' }}" href="{{ route('ema.notifications') }}">Verzendhistoriek</a>
                            @endif
                        </nav>
                        @endif
                    </div>
                    @endif
                    @if($isExternal)
                        @include('external.partials.navigation')
                    @elseif(app(\App\Services\LibraryAccess::class)->has(request(),'persoonlijke_bibliotheek.view'))
                        @include('external.partials.staff-library-navigation')
                    @endif
                    @if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.view'))
                    <div class="portal-nav-module">
                        <a href="{{ route('bibliotheek.index') }}" class="portal-nav-link {{ $bibliotheekActive ? 'is-current' : '' }}" @if($bibliotheekActive) aria-expanded="true" @endif>
                            <span class="portal-nav-icon" aria-hidden="true">▤</span> Bibliotheekbeheer
                        </a>
                        @if($bibliotheekActive)
                            <nav class="portal-nav-submenu" aria-label="Bibliotheek-subnavigatie">
                                <a href="{{ route('bibliotheek.index') }}" class="portal-nav-subitem {{ request()->routeIs('bibliotheek.index') ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.index')) aria-current="page" @endif>Overzicht</a>
                                @if((Route::has('bibliotheek.books.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.books.view')) || (Route::has('bibliotheek.books.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.books.create')) || (Route::has('bibliotheek.books.import.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.manage')) || (Route::has('bibliotheek.books.import.history') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.history')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Catalogus</div>
                                @if(Route::has('bibliotheek.books.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.books.view'))
                                <a href="{{ route('bibliotheek.books.index',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.index','bibliotheek.books.show','bibliotheek.books.edit','bibliotheek.books.copies.*')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.index','bibliotheek.books.show','bibliotheek.books.edit','bibliotheek.books.copies.*')) aria-current="page" @endif>Boekencatalogus</a>
                                @endif
                                @if(Route::has('bibliotheek.books.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.books.create'))
                                <a href="{{ route('bibliotheek.books.create',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.create')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.create')) aria-current="page" @endif>Boek toevoegen</a>
                                @endif
                                @if(Route::has('bibliotheek.books.import.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.manage'))
                                <a href="{{ route('bibliotheek.books.import.create',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.import.create')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.import.create')) aria-current="page" @endif>ISBN-lijst importeren</a>
                                @endif
                                @if(Route::has('bibliotheek.books.import.history') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.import.history'))
                                <a href="{{ route('bibliotheek.books.import.history',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.import.history','bibliotheek.books.import.show')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.import.history','bibliotheek.books.import.show')) aria-current="page" @endif>Importhistoriek</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.books.qr-labels') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.qr.view')) || (Route::has('bibliotheek.books.export') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.stock.export')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">QR & etiketten</div>
                                @if(Route::has('bibliotheek.books.qr-labels') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.qr.view'))
                                <a href="{{ route('bibliotheek.books.qr-labels',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.qr-labels')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.qr-labels')) aria-current="page" @endif>QR-codes en etiketten</a>
                                @endif
                                @if(Route::has('bibliotheek.books.export') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.stock.export'))
                                <a href="{{ route('bibliotheek.books.export',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.books.export*')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.books.export*')) aria-current="page" @endif>Boekenlijsten exporteren</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.loans.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.create')) || (Route::has('bibliotheek.loans.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.view')) || (Route::has('bibliotheek.requests.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.requests.manage')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Uitlenen</div>
                                @if(Route::has('bibliotheek.loans.create') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.create'))
                                <a href="{{ route('bibliotheek.loans.create',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.create')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.create')) aria-current="page" @endif>Boek uitlenen</a>
                                @endif
                                @if(Route::has('bibliotheek.loans.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.view'))
                                <a href="{{ route('bibliotheek.loans.index',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.index') && !in_array(request('filter','all'),['overdue','departed'],true)) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.index') && !in_array(request('filter','all'),['overdue','departed'],true)) aria-current="page" @endif>Uitleningen</a>
                                @endif
                                @if(Route::has('bibliotheek.requests.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.requests.manage'))
                                <a href="{{ route('bibliotheek.requests.index',['type'=>'reserve']) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.requests.index') && request('type','reserve')==='reserve') ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.requests.index') && request('type','reserve')==='reserve') aria-current="page" @endif>Reserveringen</a>
                                @endif
                                @if(Route::has('bibliotheek.requests.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.requests.manage'))
                                <a href="{{ route('bibliotheek.requests.index',['type'=>'renew']) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.requests.index') && request('type','reserve')==='renew') ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.requests.index') && request('type','reserve')==='renew') aria-current="page" @endif>Verlengingsaanvragen</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.loans.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.view')) || (Route::has('bibliotheek.loans.escalations.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.escalations.view')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Opvolging</div>
                                @if(Route::has('bibliotheek.loans.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.view'))
                                <a href="{{ route('bibliotheek.loans.index',['filter'=>'overdue']) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.index') && request('filter','all')==='overdue') ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.index') && request('filter','all')==='overdue') aria-current="page" @endif>Achterstallige uitleningen</a>
                                @endif
                                @if(Route::has('bibliotheek.loans.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.loans.view'))
                                <a href="{{ route('bibliotheek.loans.index',['filter'=>'departed']) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.index') && request('filter','all')==='departed') ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.index') && request('filter','all')==='departed') aria-current="page" @endif>Uitgeschreven leerlingen</a>
                                @endif
                                @if(Route::has('bibliotheek.loans.escalations.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.escalations.view'))
                                <a href="{{ route('bibliotheek.loans.escalations.index',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.escalations.*')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.escalations.*')) aria-current="page" @endif>Opvolging niet-ingeleverde boeken</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.messages.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.messages.manage')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Communicatie</div>
                                @if(Route::has('bibliotheek.messages.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.messages.manage'))
                                <a href="{{ route('bibliotheek.messages.index',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.messages.*')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.messages.*')) aria-current="page" @endif>Smartschool-berichten</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.reports.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.reports.view')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Inzichten</div>
                                @if(Route::has('bibliotheek.reports.index') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.reports.view'))
                                <a href="{{ route('bibliotheek.reports.index',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.reports.*')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.reports.*')) aria-current="page" @endif>Rapportages</a>
                                @endif
                                @endif
                                @if((Route::has('bibliotheek.loans.settings') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.settings.manage')))
                                <div class="portal-nav-category" style="font-size:.73rem;font-weight:800;letter-spacing:.035em;text-transform:uppercase;color:#173b60;border-top:1px solid #dce5ec;margin:10px 0 2px;padding:7px 12px 2px;line-height:1.3">Instellingen</div>
                                @if(Route::has('bibliotheek.loans.settings') && app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.settings.manage'))
                                <a href="{{ route('bibliotheek.loans.settings',[]) }}" class="portal-nav-subitem {{ (request()->routeIs('bibliotheek.loans.settings')) ? 'is-active' : '' }}" @if(request()->routeIs('bibliotheek.loans.settings')) aria-current="page" @endif>Uitleeninstellingen</a>
                                @endif
                                @endif
                            </nav>
                        @endif
                    </div>
                    @endif
                    @if($isExternal)
                        @include('external.partials.profile-navigation')
                    @endif
                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.dashboard.view'))
                    <div class="portal-nav-module">
                        <a href="{{ route('lvs.dashboard') }}" class="portal-nav-link {{ $lvsActive ? 'is-current' : '' }}" @if($lvsActive) aria-expanded="true" @endif>
                            <span class="portal-nav-icon" aria-hidden="true">◎</span> LVS
                        </a>
                        @if($lvsActive)
                            <nav class="portal-nav-submenu" aria-label="LVS-subnavigatie">
                                <a href="{{ route('lvs.dashboard') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.dashboard') ? 'is-active' : '' }}" @if(request()->routeIs('lvs.dashboard')) aria-current="page" @endif>Dashboard</a>
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.view'))
                                <a href="{{ route('leerlingen.index') }}" class="portal-nav-subitem {{ request()->routeIs('leerlingen.index') || request()->routeIs('leerlingen.show') ? 'is-active' : '' }}">Leerlingen zoeken</a>
                                @if(app(\App\Services\LibraryAccess::class)->has(request(),'lvs.my_classes.view'))
                                <a href="{{ route('lvs.my-classes.index') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.my-classes.*') ? 'is-active' : '' }}">Mijn klassen</a>
                                @endif
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.meldingen.view'))
                                <a href="{{ route('meldingen.index') }}" class="portal-nav-subitem {{ request()->routeIs('meldingen.index') ? 'is-active' : '' }}">Alle meldingen</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(),'lvs.taxonomy.manage'))
                                <a href="{{ route('beheer.incident-release.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.incident-release.*') ? 'is-active' : '' }}">Categorieën en meldingssoorten</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.settings.manage'))
                                <a href="{{ route('lvs.settings.index') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.settings.*') ? 'is-active' : '' }}">Instellingen</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.reports.view'))
                                <a href="{{ route('lvs.reports.index') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.reports.*') ? 'is-active' : '' }}">Klassenraadoverzicht</a>
                                @endif

                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.meldingen.create'))
                                <a href="{{ route('meldingen.select-student') }}" class="portal-nav-subitem {{ request()->routeIs('meldingen.select-student') || request()->routeIs('meldingen.create') ? 'is-active' : '' }}">Nieuwe melding</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator')
                                <a href="{{ route('lvs.visibility.index') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.visibility.*')?'is-active':'' }}">Zichtbaarheid meldingen</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.followups.view'))
                                <a href="{{ route('lvs.followups.index') }}" class="portal-nav-subitem {{ request()->routeIs('lvs.followups.*') ? 'is-active' : '' }}">Opvolging</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(),'lvs.secretariat_visits.manage'))
                                <a href="{{ route('secretariat-visits.index') }}" class="portal-nav-subitem {{ request()->routeIs('secretariat-visits.*') ? 'is-active' : '' }}">Secretariaatsbezoeken (18+)</a>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(), 'lvs.view'))
                                <a href="{{ route('leerlingen.verjaardagen') }}" class="portal-nav-subitem {{ request()->routeIs('leerlingen.verjaardagen') ? 'is-active' : '' }}">Verjaardagen</a>
                                @endif
                            </nav>
                        @endif
                    </div>
                    @endif
                    @if(app(\App\Services\LibraryAccess::class)->isManager(request()))
                    <div class="portal-nav-module">
                        <a href="{{ route('beheer.dashboard') }}" class="portal-nav-link {{ request()->routeIs('beheer.*','platform.connections') ? 'is-current' : '' }}" @if(request()->routeIs('beheer.*','platform.connections')) aria-expanded="true" @endif><span class="portal-nav-icon" aria-hidden="true">⚙</span> Beheer</a>
                        @if(request()->routeIs('beheer.*','platform.connections'))
                        <nav class="portal-nav-submenu" aria-label="Portaalbeheer">
                                <a href="{{ route('beheer.dashboard') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.dashboard') ? 'is-active' : '' }}">Overzicht</a>
                                @if((app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.classes.manage')) || (app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.students.manage')) || (Route::has('beheer.coaccounts.index') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.view')))
                                <div role="group" aria-label="Leerlingen en klassen" class="portal-admin-nav-group">
                                    <div class="portal-admin-nav-label">Leerlingen en klassen</div>
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.classes.manage'))
                                    <a href="{{ route('beheer.classes.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.classes.*') ? 'is-active' : '' }}">Klassenbeheer</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.students.manage'))
                                    <a href="{{ route('beheer.students.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.students.*','beheer.coaccounts.*') ? 'is-active' : '' }}">Leerlingenbeheer</a>
                                    @endif
                                    @if(!app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.manage') && Route::has('beheer.coaccounts.index') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.view'))
                                    <a href="{{ route('beheer.coaccounts.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.coaccounts.*') ? 'is-active' : '' }}">Leerlingenbeheer</a>
                                    @endif
                                </div>
                                @endif
                                @if((app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.staff.manage')) || (Route::has('beheer.subject-groups.index') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage')) || (app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.permissions.manage')))
                                <div role="group" aria-label="Personeel en rechten" class="portal-admin-nav-group">
                                    <div class="portal-admin-nav-label">Personeel en rechten</div>
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.staff.manage'))
                                    <a href="{{ route('beheer.users.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.users.*') ? 'is-active' : '' }}">Personeelsbeheer</a>
                                    @endif
                                    @if(Route::has('beheer.subject-groups.index') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->staffId(request())!==null && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage'))
                                    <a href="{{ route('beheer.subject-groups.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.subject-groups.*')?'is-active':'' }}">Vakgroepenbeheer</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.permissions.manage'))
                                    <a href="{{ route('beheer.permissions.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.permissions.*') ? 'is-active' : '' }}">Rollen en rechten</a>
                                    @endif
                                </div>
                                @endif
                                @if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.student_sync.manage') || app(\App\Services\LibraryAccess::class)->has(request(),'beheer.staff_sync.manage') || (Route::has('beheer.ad.index') && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()) && (\App\Services\SchoolContext::id()===1 || app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.ad.manage')))
                                <div role="group" aria-label="Synchronisatie en accounts" class="portal-admin-nav-group">
                                    <div class="portal-admin-nav-label">Synchronisatie en accounts</div>
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.student_sync.manage'))
                                    <a href="{{ route('beheer.smartschool-sync.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.smartschool-sync.*') ? 'is-active' : '' }}">Leerlingensynchronisatie</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.staff_sync.manage'))
                                    <a href="{{ route('beheer.staff-sync.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.staff-sync.*') ? 'is-active' : '' }}">Personeelssynchronisatie</a>
                                    @endif
                                    @if(Route::has('beheer.ad.index') && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()) && (\App\Services\SchoolContext::id()===1 || app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator') && !session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.ad.manage'))
                                    <a href="{{ route('beheer.ad.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.ad.*')?'is-active':'' }}">Active Directory</a>
                                    @endif
                                </div>
                                @endif
                                @if((app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.birthdays.manage')) || (app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.smartschool_test.send')) || (app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.sent_items.view') && (!\App\Http\Controllers\PortalLogsController::canOpen(request(),app(\App\Services\LibraryAccess::class)) || !app(\App\Services\LibraryAccess::class)->has(request(),'logs.email.view') || !app(\App\Services\LibraryAccess::class)->has(request(),'logs.smartschool.view'))))
                                <div role="group" aria-label="Communicatie" class="portal-admin-nav-group">
                                    <div class="portal-admin-nav-label">Communicatie</div>
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.birthdays.manage'))
                                    <a href="{{ route('beheer.birthdays.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.birthdays.*') ? 'is-active' : '' }}" @if(request()->routeIs('beheer.birthdays.*')) aria-current="page" @endif>Verjaardagsberichten</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.smartschool_test.send') && (!\App\Services\SchoolContext::mayManagePlatform(app(\App\Services\LibraryAccess::class)->staffId(request())??0) || !\Illuminate\Support\Facades\Schema::hasTable('school_connections') || request()->routeIs('beheer.smartschool-test.*')))
                                    <a href="{{ route('beheer.smartschool-test.create') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.smartschool-test.*') ? 'is-active' : '' }}">Smartschool-testbericht</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.sent_items.view') && (!\App\Http\Controllers\PortalLogsController::canOpen(request(),app(\App\Services\LibraryAccess::class)) || !app(\App\Services\LibraryAccess::class)->has(request(),'logs.email.view') || !app(\App\Services\LibraryAccess::class)->has(request(),'logs.smartschool.view')))
                                    <a href="{{ route('beheer.sent-items.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.sent-items.*') ? 'is-active' : '' }}" @if(request()->routeIs('beheer.sent-items.*')) aria-current="page" @endif>Verzonden items</a>
                                    @endif
                                </div>
                                @endif
                                @if((app(\App\Services\LibraryAccess::class)->role(request()) === 'ict_coordinator' && !session()->has('portal_preview')) || (app(\App\Services\LibraryAccess::class)->role(request()) === 'ict_coordinator' && !session()->has('portal_preview') && \Illuminate\Support\Facades\Route::has('beheer.backups.index')) || (app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.scheduled_tasks.view')) || app(\App\Services\LibraryAccess::class)->has(request(),'beheer.permissions.manage'))
                                <div role="group" aria-label="School en systeem" class="portal-admin-nav-group">
                                    <div class="portal-admin-nav-label">School en systeem</div>
                                    @php($canViewServerStatus = \App\Services\SchoolContext::mayViewServerStatus(request(),app(\App\Services\LibraryAccess::class)))
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.permissions.manage'))
                                    <a href="{{ route('beheer.school-calendar.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.school-calendar.*') ? 'is-active' : '' }}">Schoolkalender</a>
                                    @endif
                                    @if($canViewServerStatus)
                                    <a href="{{ route('beheer.performance.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.performance.*') ? 'is-active' : '' }}">Systeemprestaties</a>
                                    @endif
                                    @if($canViewServerStatus && \Illuminate\Support\Facades\Route::has('beheer.backups.index'))
                                    <a href="{{ route('beheer.backups.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.backups.*') ? 'is-active' : '' }}">Back-ups</a>
                                    @endif
                                    @if(app(\App\Services\LibraryAccess::class)->has(request(), 'beheer.scheduled_tasks.view'))
                                    <a href="{{ route('beheer.scheduled-tasks.index') }}" class="portal-nav-subitem {{ request()->routeIs('beheer.scheduled-tasks.*') ? 'is-active' : '' }}">Geplande taken</a>
                                    @endif
                                    @if(!session()->has('portal_preview') && app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && \App\Services\SchoolContext::mayManagePlatform(app(\App\Services\LibraryAccess::class)->staffId(request())??0) && \Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                                        @php($connectionSchool = request()->routeIs('platform.connections') ? (int)request()->route('school') : \App\Services\SchoolContext::id())
                                        @foreach(['smartschool'=>'Smartschool-instellingen','smtp'=>'E-mailinstellingen (SMTP)'] as $connectionKind=>$connectionLabel)
                                            @php($connectionActive = request()->routeIs('platform.connections') && request()->route('kind')===$connectionKind)
                                            <a href="{{ route('platform.connections',[$connectionSchool,$connectionKind]) }}" class="portal-nav-subitem {{ $connectionActive ? 'is-active' : '' }}" @if($connectionActive) aria-current="page" @endif>{{ $connectionLabel }}</a>
                                        @endforeach
                                    @elseif(\App\Services\CentralSchoolSession::canReturnToPlatform(request()) && \Illuminate\Support\Facades\Schema::hasTable('school_connections'))
                                        @foreach(['smartschool'=>'Smartschool-instellingen','smtp'=>'E-mailinstellingen (SMTP)'] as $connectionKind=>$connectionLabel)
                                            <form method="post" action="{{ route('central.schools.select',1) }}" class="portal-nav-action">
                                                @csrf<input type="hidden" name="platform_management" value="1">
                                                <button type="submit" name="platform_destination" value="{{ $connectionKind }}" class="portal-nav-subitem">{{ $connectionLabel }}</button>
                                            </form>
                                        @endforeach
                                    @endif
                                </div>
                                @endif
                            </nav>
                        @endif
                    </div>
                    @endif
                    @if(\Illuminate\Support\Facades\Route::has('logs.index') && \App\Http\Controllers\PortalLogsController::canOpen(request(), app(\App\Services\LibraryAccess::class)))
                    <div class="portal-nav-module">
                        <a href="{{ route('logs.index') }}" class="portal-nav-link {{ request()->routeIs('logs.*') ? 'is-current' : '' }}"><span class="portal-nav-icon" aria-hidden="true">☷</span> Logs</a>
                        @if(request()->routeIs('logs.*'))
                        <nav class="portal-nav-submenu" aria-label="Logs">
                            <a href="{{ route('logs.index') }}" class="portal-nav-subitem {{ request()->routeIs('logs.index') ? 'is-active' : '' }}">Overzicht</a>
                            @foreach(\App\Http\Controllers\PortalLogsController::visibleSections(request(), app(\App\Services\LibraryAccess::class)) as $key=>$label)
                            <a href="{{ route('logs.show',['section'=>$key]) }}" class="portal-nav-subitem {{ request()->route('section') === $key ? 'is-active' : '' }}">{{ $label }}</a>
                            @endforeach
                        </nav>
                        @endif
                    </div>
                    @endif
                    @unless($isExternal)
                    <span class="portal-sidebar-label portal-sidebar-label-secondary">BINNENKORT</span>
                    <span class="portal-nav-link is-disabled" aria-disabled="true"><span class="portal-nav-icon" aria-hidden="true">▣</span> Aanvraag bestelling <span class="portal-nav-lock" aria-hidden="true">⌁</span></span>
                    <span class="portal-nav-link is-disabled" aria-disabled="true"><span class="portal-nav-icon" aria-hidden="true">◈</span> EDBI-instrument <span class="portal-nav-lock" aria-hidden="true">⌁</span></span>
                    <span class="portal-nav-link is-disabled" aria-disabled="true"><span class="portal-nav-icon" aria-hidden="true">⊕</span> Onboarding personeel <span class="portal-nav-lock" aria-hidden="true">⌁</span></span>
                    <span class="portal-nav-link is-disabled" aria-disabled="true"><span class="portal-nav-icon" aria-hidden="true">◇</span> Nascholingen <span class="portal-nav-lock" aria-hidden="true">⌁</span></span>
                    @endunless
                </nav>
                @endif
                <div class="portal-sidebar-foot">{{ $schoolBrand['display_name'] }}</div>
            </aside>
            <div class="portal-mobile-backdrop" hidden></div>
            <div class="portal-content">
                @if($otherCampus)
                    <div role="status" style="padding:14px 18px;margin:12px 0;background:#e4f5f2;color:#124c49;border-left:4px solid #087c72;border-radius:6px">
                        <strong>Je beheert {{ $managedName }} · School {{ $managedId }}</strong><br>
                        Je blijft aangemeld bij {{ $activeCampus }}. Wijzigingen gelden alleen voor {{ $managedName }}.
                    </div>
                @endif
                <div class="portal-page-breadcrumb">
                    @hasSection('breadcrumbs')
                        @yield('breadcrumbs')
                    @else
                        @include('partials.breadcrumbs', ['items' => [
                            ['label' => 'Dashboard'],
                        ]])
                    @endif
                </div>
                @yield('content')
            </div>
        </div>
    </div>
@else
    <div class="app portal-public">
        @yield('content')
    </div>
@endif

{{-- Elke pagina laadt alleen de eigen scripts, na de HTML-inhoud. --}}
@if($ss_user)<script src="{{ asset('js/portal-mobile-nav.js') }}?v=1" defer></script>@endif
@stack('scripts')
</body>
</html>
