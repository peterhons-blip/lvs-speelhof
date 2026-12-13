@extends('layouts.app')
@section('title','Active Directory')
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><p class="portal-eyebrow">PORTAALBEHEER / LEERLINGEN</p><h1>Active Directory</h1><p>Vergelijk actieve LVS-leerlingen met de lokale Windows-directory.</p></div></div>
    @if(session('success'))<div class="library-message">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="library-form-card"><h2>Veilige proefversie — uitsluitend lezen</h2><p>Geen AD-accounts aanmaken, verplaatsen, verwijderen of blokkeren. Geen wijzigingen aan groepen of wachtwoorden. De Windows-identiteit van de webserver wordt gebruikt; geen Domain Admin nodig.</p></section>
    @if(!$ready)<section class="library-form-card">Voer eerst de AD-instellingenmigratie uit.</section>@else
    <section class="library-form-card">
        <h2>Verbinding en accountinstellingen</h2>
        <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
            @foreach(['server'=>'Domain controller','domain'=>'AD-domein','student_ou'=>'Leerlingen-OU (volledige DN)','group_ou'=>'Groepen-OU (volledige DN)','upn_suffix'=>'UPN-suffix (voor latere accountaanmaak)'] as $key=>$label)
            <div class="library-field"><label for="ad-{{ $key }}">{{ $label }}</label><input id="ad-{{ $key }}" name="{{ $key }}" value="{{ $config[$key] }}" required></div>
            @endforeach
            <div class="library-field"><label for="ad-password">Initieel wachtwoord (voor toekomstige accountaanmaak)</label><input id="ad-password" name="initial_password" type="password" autocomplete="new-password" placeholder="{{ $passwordSet?'Ingesteld — leeg laten om te behouden':'Nog niet ingesteld' }}" minlength="12"><p class="library-help">Wordt versleuteld bewaard, nooit getoond. Gebruik bij voorkeur unieke tijdelijke wachtwoorden zodra accountaanmaak beschikbaar is.</p></div>
            <label><input type="checkbox" name="change_password" value="1" @checked($config['change_password'])> Wachtwoord wijzigen bij eerste aanmelding (toekomstige optie)</label>
            <details style="margin-top:16px"><summary>Geavanceerde klaskoppelingen (JSON)</summary><div class="library-field"><label for="ad-map">Afwijkende klaskoppelingen</label><textarea id="ad-map" name="class_map" rows="5">{{ json_encode((object)$config['class_map'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</textarea><p class="library-help">Standaard: klas 3 EL → OU=3 EL,OU=3de onder Leerlingen; klasgroep 3 EL onder Groepen. Afwijking: {"3 EL":{"ou":"volledige DN","group":"groepsnaam"}}.</p></div></details>
            <button type="submit" class="library-button library-button-primary">Instellingen opslaan</button>
        </form>
    </section>
    <section class="library-form-card"><h2>Verbinding en vergelijking</h2><p>Controleert de AD-inventaris en vergelijkt op Smartschool-gebruikersnaam. Accounts buiten de leerlingen-OU worden niet gematcht. Geen gegevens in AD gewijzigd.</p>
    <form method="post" action="{{ route('beheer.ad.preview') }}">@csrf<button class="library-button library-button-primary">Verbinding testen en preview uitvoeren</button></form></section>
    @if($report!==null)
    @php($differences=collect($report['rows'])->filter(fn($row)=>count($row['actions'])>0))
    <section class="library-form-card"><h2>Klaskoppelingen</h2>
    <p>Laat beide velden op automatisch staan als klasnaam, OU en groep overeenkomen. Kies bij afwijkingen een bestaande OU en leerlingengroep. LK-groepen en leerjaargroepen zijn uitgesloten.</p>
    <form method="post" action="{{ route('beheer.ad.save') }}">@csrf
    @foreach(['server','domain','student_ou','group_ou','upn_suffix'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $config[$key] }}">@endforeach
    @if($config['change_password'])<input type="hidden" name="change_password" value="1">@endif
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
    <section class="library-form-card"><h2>Resultaat</h2>
    <p>{{ count($report['rows']) }} actieve LVS-leerlingen · {{ $report['ad_count'] }} AD-accounts binnen leerlingen-OU · {{ $differences->count() }} met aandachtspunten · {{ $report['unmatched'] }} AD-accounts zonder actieve LVS-match (mogelijk andere campus; geen actie).</p>
    <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Gebruikersnaam</th><th>Klas</th><th>Doel-OU en groep</th><th>Controle</th></tr></thead><tbody>
    @foreach($differences as $row)<tr><td>{{ $row['name'] }}</td><td>{{ $row['username'] }}</td><td>{{ $row['class'] }}</td><td>{{ $row['target'] }}<br>{{ $row['group'] }}</td><td>{{ implode(' · ',$row['actions']) }}</td></tr>@endforeach
    </tbody></table></div></section>
    @endif
    @endif
</main>
@endsection
