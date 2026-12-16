@extends('layouts.app')
@section('title','Active Directory')
@section('content')
<main class="library-page">
    <div class="library-page-head"><div><h1>Active Directory</h1><p>Eigen AD-profiel voor deze campus. Vergelijk leerlingen met AD zonder accounts te wijzigen.</p></div></div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)<p>Voer eerst de AD-migraties uit.</p>@else
    <section class="library-form-card">
        <h2>Verbindingsinstellingen</h2>
        <form method="post" action="{{ route('beheer.ad.campus.save') }}">@csrf
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                @foreach(['server'=>'AD-server','domain'=>'AD-domein','student_ou'=>'Leerlingen-OU','group_ou'=>'Groepen-OU','upn_suffix'=>'UPN-suffix'] as $key=>$label)
                    <div class="library-field"><label for="ad-{{ $key }}">{{ $label }}</label><input id="ad-{{ $key }}" name="{{ $key }}" value="{{ old($key,$config[$key]) }}" required></div>
                @endforeach
                <div class="library-field"><label for="ad-auth">Authenticatie</label><select name="auth_mode" id="ad-auth"><option value="windows" @selected($config['auth_mode']==='windows')>Windows-serviceidentiteit</option><option value="service" @selected($config['auth_mode']==='service')>Eigen serviceaccount</option></select></div>
                <div class="library-field"><label for="ad-user">Serviceaccount</label><input id="ad-user" name="service_username" value="{{ $config['service_username'] }}"></div>
                <div class="library-field"><label for="ad-password">Serviceaccountwachtwoord</label><input id="ad-password" type="password" name="service_password" autocomplete="new-password" placeholder="{{ $passwordSet?'Ingesteld — leeg laten om te behouden':'' }}"></div>
            </div>
            <p>Voor een andere AD-server of domein is een eigen serviceaccount met beperkte OU-rechten vereist.</p>
            <h3>Leerjaren binnen de leerlingen-OU</h3>
            <p>De vergelijking leest uitsluitend de geselecteerde jaar-OU’s (bijvoorbeeld OU=1de en OU=2de onder de leerlingen-OU).</p>
            <div style="display:flex;gap:14px;flex-wrap:wrap;margin:12px 0">@for($year=1;$year<=7;$year++)<label><input type="checkbox" name="years[]" value="{{ $year }}" @checked(in_array($year,$config['years'],true))> {{ $year }}de</label>@endfor</div>
            <button type="submit" class="library-button library-button-primary">Instellingen bewaren</button>
        </form>
    </section>
    <section class="library-form-card">
        <h2>Verbinding en vergelijking</h2>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <form method="post" action="{{ route('beheer.ad.campus.test') }}">@csrf<button class="library-button library-button-secondary" name="action" value="connection">Verbinding testen</button></form>
            <form method="post" action="{{ route('beheer.ad.campus.test') }}">@csrf<button class="library-button library-button-primary" name="action" value="preview">Leerlingen vergelijken</button></form>
        </div>
        <p>Accountaanmaak, verplaatsingen, blokkeringen en nachtelijke AD-schrijftaken blijven voor deze campus geblokkeerd totdat de afzonderlijke AD-scope is gecontroleerd.</p>
        @if($report!==null)
            <h3>{{ $report->count() }} leerlingen gecontroleerd</h3>
            <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Gebruikersnaam</th><th>Klas</th><th>AD-status</th></tr></thead><tbody>
            @foreach($report as $row)<tr><td>{{ $row['name'] }}</td><td>{{ $row['username'] }}</td><td>{{ $row['class'] }}</td><td>{{ $row['status'] }}</td></tr>@endforeach
            </tbody></table></div>
        @endif
    </section>
    @endif
</main>
@endsection
