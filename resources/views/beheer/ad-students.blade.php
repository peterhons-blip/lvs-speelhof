@extends('layouts.app')
@section('title','Active Directory')
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAALBEHEER / LEERLINGEN</p><h1>Active Directory</h1><p>Vergelijk actieve LVS-leerlingen met de lokale Windows-directory.</p></div></div>
    @if(session('success'))<div class="library-message">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="library-form-card"><h2>Veilige proefversie — uitsluitend lezen</h2><p>Synchronisatiebereik: huidige school, ingestelde leerjaren. Geen AD-accounts aanmaken, verplaatsen, verwijderen of blokkeren. Geen wijzigingen aan groepen of wachtwoorden. De Windows-identiteit van de webserver wordt gebruikt; geen Domain Admin nodig.</p></section>
    @if(!$ready)<section class="library-form-card">Voer eerst de AD-instellingenmigratie uit.</section>@else
    <style>
    .ad-tabs{display:flex;flex-wrap:wrap;gap:6px;border-bottom:1px solid #cbd5e1;margin:20px 0;padding-bottom:8px}
    .ad-tabs button{font:inherit;font-weight:600;padding:10px 15px;border:1px solid transparent;border-radius:7px;background:transparent;color:inherit;cursor:pointer}
    .ad-tabs button[aria-selected="true"]{background:#e2e8f0;color:#1e293b;border-color:#cbd5e1}
    .ad-panel[hidden],#ad-results[hidden]{display:none!important}
    .ad-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:16px 0}
    .ad-metrics div{border:1px solid #cbd5e1;border-radius:8px;padding:14px}
    .ad-metrics strong{display:block;font-size:26px;margin-top:8px}
    .ad-panel select{max-width:100%;width:100%;padding:7px}
    </style>
    <nav class="ad-tabs" role="tablist" aria-label="Active Directory beheer">
    @foreach(['overview'=>'Overzicht','connection'=>'Verbinding','accounts'=>'Accountinstellingen','classes'=>'Klaskoppelingen','history'=>'Historiek'] as $tab=>$label)
    <button type="button" id="ad-tab-{{ $tab }}" role="tab" aria-controls="ad-panel-{{ $tab }}" aria-selected="{{ $tab==='overview'?'true':'false' }}" data-ad-tab="{{ $tab }}">{{ $label }}</button>
    @endforeach
    </nav>
    <div id="ad-panel-overview" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-overview">
    <section class="library-form-card"><h2>Overzicht</h2><p>Server: <strong>{{ $config['server'] }}</strong> · Leerjaren {{ implode(', ',$config['years']) }} · Uitsluitend lezen</p>
    @if($report===null)
    <p>Voer een preview uit om de actuele verschillen te bekijken.</p>
    @else
    <div class="ad-metrics">
    <div>Actieve LVS-leerlingen<strong>{{ count($report['rows']) }}</strong></div>
    <div>AD-accounts binnen schoolbereik<strong>{{ $report['ad_count'] }}</strong></div>
    <div>Zonder aandachtspunten<strong>{{ collect($report['rows'])->filter(fn($r)=>empty($r['actions']))->count() }}</strong></div>
    <div>binnen schoolbereik zonder LVS-match<strong>{{ $report['unmatched'] }}</strong></div>
    <div>Andere leerjaren (uitgesloten)<strong>{{ $report['tichelrij'] }}</strong></div>
    <div>Andere OU (uitgesloten)<strong>{{ $report['other_ou'] }}</strong></div>
    <div>Inactief in LVS (naam komt overeen)<strong>{{ $report['former'] }}</strong></div>
    <div>Onbekend in LVS (binnen schoolbereik)<strong>{{ $report['unknown'] }}</strong></div>
    </div>
    @endif
    <form method="post" action="{{ route('beheer.ad.preview') }}">@csrf<button class="library-button library-button-primary">Verbinding testen en preview uitvoeren</button></form></section>
    </div>
    <div id="ad-panel-connection" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-connection">
    <section class="library-form-card">
        <h2>Verbindingsinstellingen</h2>
        <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
            @foreach(['server'=>'Domain controller','domain'=>'AD-domein','student_ou'=>'Leerlingen-OU (volledige DN)','group_ou'=>'Groepen-OU (volledige DN)'] as $key=>$label)
            <div class="library-field"><label for="ad-{{ $key }}">{{ $label }}</label><input id="ad-{{ $key }}" name="{{ $key }}" value="{{ $config[$key] }}" required></div>
            @endforeach
            <fieldset style="margin:16px 0"><legend>Leerjaren binnen deze school</legend>
            @foreach(range(1,7) as $year)<label style="display:inline-block;margin:8px"><input type="checkbox" name="years[]" value="{{ $year }}" @checked(in_array($year,$config['years'],true))> {{ $year }}de</label>@endforeach
            </fieldset>
            <input type="hidden" name="upn_suffix" value="{{ $config['upn_suffix'] }}">
            @if($config['change_password'])<input type="hidden" name="change_password" value="1">@endif
            <details style="margin-top:16px"><summary>Geavanceerde klaskoppelingen (JSON)</summary><div class="library-field"><label for="ad-map">Afwijkende klaskoppelingen</label><textarea id="ad-map" name="class_map" rows="5">{{ json_encode((object)$config['class_map'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</textarea><p class="library-help">Standaard: klas 3 EL → OU=3 EL,OU=3de onder Leerlingen; klasgroep 3 EL onder Groepen. Afwijking: {"3 EL":{"ou":"volledige DN","group":"groepsnaam"}}.</p></div></details>
            <button type="submit" class="library-button library-button-primary">Instellingen opslaan</button>
        </form>
    </section>
    </div>
    <div id="ad-panel-accounts" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-accounts">
    <section class="library-form-card"><h2>Accountinstellingen</h2><p>Deze instellingen worden nog niet toegepast op Active Directory.</p>
    <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
    @foreach(['server','domain','student_ou','group_ou'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $config[$key] }}">@endforeach
    @foreach($config['years'] as $year)<input type="hidden" name="years[]" value="{{ $year }}">@endforeach
    <input type="hidden" name="class_map" value="{{ json_encode((object)$config['class_map']) }}">
    <div class="library-field"><label for="ad-upn">UPN-suffix</label><input id="ad-upn" name="upn_suffix" value="{{ $config['upn_suffix'] }}" required></div>
            <div class="library-field"><label for="ad-password">Initieel wachtwoord of wachtwoordsjabloon</label><input id="ad-password" name="initial_password" type="password" autocomplete="new-password" placeholder="{{ $passwordSet?'Ingesteld — leeg laten om te behouden':'Nog niet ingesteld' }}" maxlength="128"><p class="library-help">Wordt versleuteld bewaard, nooit getoond. Beschikbare variabelen:
            @foreach(\App\Services\AdPasswordTemplate::TOKENS as $token)<code>{{ $token }}</code> @endforeach
            . Aanbevolen: &lt;willekeurig&gt;. Een gebruikersnaam alleen is niet toegestaan. De uiteindelijke AD-wachtwoordpolicy wordt pas bij accountaanmaak gecontroleerd.</p></div>
            <label><input type="checkbox" name="change_password" value="1" @checked($config['change_password'])> Wachtwoord wijzigen bij eerste aanmelding (toekomstige optie)</label>

    <p>Gebruikersnaam: Smartschool-gebruikersnaam. Weergavenaam: Voornaam Familienaam. Mailattribuut: leeg. Bestaande wachtwoorden blijven ongewijzigd.</p>
    <button class="library-button library-button-primary">Accountinstellingen opslaan</button></form></section>
    </div>
    <div id="ad-panel-classes" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-classes">
    @if($report===null)
    <section class="library-form-card"><h2>Klaskoppelingen</h2><p>Haal de bestaande OU's en groepen op om de klaskoppelingen te beheren.</p>
    <form method="post" action="{{ route('beheer.ad.preview') }}">@csrf<input type="hidden" name="ad_tab" value="classes"><button class="library-button library-button-primary">OU's en groepen ophalen</button></form></section>
    @else
    @php($differences=collect($report['rows'])->filter(fn($row)=>count($row['actions'])>0))
    <section class="library-form-card"><h2>Klaskoppelingen</h2>
    <p>Laat beide velden op automatisch staan als klasnaam, OU en groep overeenkomen. Kies bij afwijkingen een bestaande OU en leerlingengroep. LK-groepen en leerjaargroepen zijn uitgesloten.</p>
    <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
    @foreach(['server','domain','student_ou','group_ou','upn_suffix'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $config[$key] }}">@endforeach
    @if($config['change_password'])<input type="hidden" name="change_password" value="1">@endif
    @foreach($config['years'] as $year)<input type="hidden" name="years[]" value="{{ $year }}">@endforeach
    <input type="hidden" name="class_map" value="{{ json_encode((object)$config['class_map']) }}">
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>LVS-klas</th><th>AD-klas-OU</th><th>AD-klasgroep</th></tr></thead><tbody>
    @foreach($report['classes'] as $i=>$class)
    @php($mapping=$config['class_map'][$class]??[])
    <tr><td>{{ $class }}<input type="hidden" name="mapping[{{ $i }}][class]" value="{{ $class }}"></td>
    <td><select name="mapping[{{ $i }}][ou]"><option value="">Automatisch</option>
    @foreach($report['ous'] as $ou)
    @if(preg_match('/^OU=[1-7][^,]+,OU=[1-7]de,/i',$ou))
    <option value="{{ $ou }}" @selected(strcasecmp($mapping['ou']??'',$ou)===0)>{{ $ou }}</option>
    @endif
    @endforeach
    @if(isset($mapping['ou']) && !in_array($mapping['ou'],$report['ous']))<option selected value="{{ $mapping['ou'] }}">Niet gevonden: {{ $mapping['ou'] }}</option>@endif
    </select></td>
    <td><select name="mapping[{{ $i }}][group]"><option value="">Automatisch</option>
    @foreach($report['class_groups'] as $group)<option value="{{ $group }}" @selected(strcasecmp($mapping['group']??'',$group)===0)>{{ $group }}</option>@endforeach
    @if(isset($mapping['group']) && !in_array($mapping['group'],$report['class_groups']))<option selected value="{{ $mapping['group'] }}">Niet gevonden: {{ $mapping['group'] }}</option>@endif
    </select></td></tr>
    @endforeach
    </tbody></table></div><button class="library-button library-button-primary">Klaskoppelingen opslaan</button></form></section>
    @endif
    </div>
    @if($report!==null)
    <section id="ad-results" class="library-form-card"><h2>Resultaat</h2>
    <p>{{ count($report['rows']) }} actieve LVS-leerlingen · {{ $report['ad_count'] }} AD-accounts binnen binnen schoolbereik · {{ $differences->count() }} met aandachtspunten · {{ $report['unmatched'] }} AD-accounts binnen schoolbereik zonder actieve LVS-match (geen actie). Andere leerjaren en overige OU's zijn uitgesloten.</p>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Gebruikersnaam</th><th>Klas</th><th>Doel-OU en groep</th><th>Controle</th></tr></thead><tbody>
    @foreach($differences as $row)<tr><td>{{ $row['name'] }}</td><td>{{ $row['username'] }}</td><td>{{ $row['class'] }}</td><td>{{ $row['target'] }}<br>{{ $row['group'] }}</td><td>{{ implode(' · ',$row['actions']) }}</td></tr>@endforeach
    </tbody></table></div></section>
    @endif
    <div id="ad-panel-history" class="ad-panel" role="tabpanel" aria-labelledby="ad-tab-history">
    <section class="library-form-card"><h2>Historiek</h2><p>Er worden nog geen synchronisaties uitgevoerd. Permanente historiek wordt toegevoegd bij de schrijfmodule; previews worden niet bewaard.</p></section>
    </div>
    <script>
    (() => {
        const tabs = [...document.querySelectorAll('[data-ad-tab]')];
        const activate = (name, focus = false) => {
            if (!tabs.some(t => t.dataset.adTab === name)) name = 'overview';
            tabs.forEach(t => {
                const active = t.dataset.adTab === name;
                t.setAttribute('aria-selected', String(active));
                t.tabIndex = active ? 0 : -1;
                document.getElementById('ad-panel-' + t.dataset.adTab).hidden = !active;
                if (active && focus) t.focus();
            });
            const results = document.getElementById('ad-results');
            if (results) results.hidden = name !== 'overview';
        };
        tabs.forEach((t,i) => {
            t.addEventListener('click', () => { activate(t.dataset.adTab); history.replaceState(null,'','#ad-'+t.dataset.adTab); });
            t.addEventListener('keydown', e => {
                if (!['ArrowLeft','ArrowRight','Home','End'].includes(e.key)) return;
                e.preventDefault();
                const index = e.key==='Home'?0:e.key==='End'?tabs.length-1:(i+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
                activate(tabs[index].dataset.adTab,true);
                history.replaceState(null,'','#ad-'+tabs[index].dataset.adTab);
            });
        });
        activate(@json(request('ad_tab')==='classes'?'classes':'overview') === 'classes' ? 'classes' : (location.hash.startsWith('#ad-')?location.hash.slice(4):'overview'));
    })();
    </script>
    @endif
</main>
@endsection
