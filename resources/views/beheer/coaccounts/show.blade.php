@extends('layouts.app')
@section('title','Smartschool-accounts')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Beheer','url'=>route('beheer.dashboard')],['label'=>'Leerlingenbeheer','url'=>app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.manage')?route('beheer.students.index'):route('beheer.coaccounts.index')],['label'=>$student->voornaam.' '.$student->naam]]])
@endsection
@section('content')
<style>
.ca-list{display:grid;gap:12px}.library-form-card.ca-card{padding:0;margin:0;overflow:hidden}.ca-header{display:flex;justify-content:space-between;align-items:center;gap:12px;background:#eef5f7;border-bottom:1px solid #dfe7ed;padding:10px 16px}.ca-header h2{margin:0;font-size:1.05rem}.ca-meta{color:#60748a;font-size:.78rem}.ca-identity{display:flex;gap:10px;align-items:center}.ca-avatar{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#dcebed;color:#006c76;font-weight:700}.ca-status{border-radius:5px;padding:4px 9px;font-size:.78rem;font-weight:700;background:#edf2f6;color:#41566b}.ca-active{background:#e5f4eb;color:#17633d}.ca-warn{color:#985b11}.ca-ok{color:#17633d}.ca-content{display:grid;grid-template-columns:1.35fr 1fr 1fr;gap:0;padding:14px 16px}.ca-group{min-width:0;padding:0 16px;border-left:1px solid #e3eaf0}.ca-group:first-child{padding-left:0;border-left:0}.ca-group h3{margin:0 0 8px;font-size:.73rem;letter-spacing:.04em;text-transform:uppercase;color:#173b60}.ca-group dl{margin:0}.ca-group dt{font-size:.77rem;color:#60748a;margin-top:8px}.ca-group dd{margin:2px 0;overflow-wrap:anywhere;font-size:.9rem}.ca-actions{background:#fafcfd;border-top:1px solid #e3eaf0;padding:10px 16px;display:flex;flex-wrap:wrap;align-items:center;gap:8px}.ca-actions details{flex-basis:100%}.ca-actions summary{cursor:pointer;font-weight:600}.ca-actions .library-help{margin:0}.ca-empty{padding:10px 16px}.ca-empty summary{cursor:pointer;font-weight:600}.ca-summary{display:flex;gap:0;flex-wrap:wrap;padding:12px 16px;border:1px solid #dce5ed;background:white;border-radius:8px;margin-bottom:12px}.ca-summary>div{flex:1;min-width:140px;padding:0 14px;border-left:1px solid #e3eaf0}.ca-summary>div:first-child{border:0;padding-left:0}.ca-summary strong{font-size:1.35rem;color:#173b60;margin-right:6px}.ca-summary small{color:#60748a}.ca-note{font-size:.82rem;color:#60748a;margin:0 0 12px}.ca-blocked{font-size:.83rem;color:#985b11;font-weight:600}.ca-history-empty{padding:8px 0;color:#60748a}.ca-toolbar{display:flex;gap:8px;flex-wrap:wrap}.ca-toolbar .library-button{font-size:.85rem}@media(max-width:850px){.ca-content{grid-template-columns:1fr 1fr}.ca-group:last-child{grid-column:1/-1;border-left:0;padding:12px 0 0;margin-top:10px;border-top:1px solid #e3eaf0}}@media(max-width:550px){.ca-content{grid-template-columns:1fr}.ca-group{border-left:0;padding:10px 0;border-bottom:1px solid #e3eaf0}.ca-group:last-child{border:0;margin:0}.ca-summary>div{border:0}}
.ca-free{padding:0!important;overflow:hidden;margin:0!important}.ca-free-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid #e3eaf0}.ca-free-head h2{margin:0;font-size:1rem}.ca-free-head small{color:#60748a}.ca-free-row{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 16px;border-bottom:1px solid #edf2f5}.ca-free-row:last-child{border-bottom:0}.ca-free-row .library-button{font-size:.8rem;padding:6px 10px}.ca-free-id{font-weight:600;font-size:.88rem}.ca-free-status{color:#60748a;font-size:.8rem;margin-left:12px}.library-form-card.ca-history{margin-top:12px;padding:16px}.ca-history h2{font-size:1rem;margin:0 0 8px}.ca-history p{margin:4px 0}
.ca-actions{align-items:flex-start;gap:8px}.ca-actions details.ca-action{flex:0 1 auto;min-width:0}.ca-action summary{list-style:none;display:inline-flex;align-items:center;gap:6px;min-height:34px;font-size:.82rem;padding:7px 12px}.ca-action summary::-webkit-details-marker{display:none}.ca-action summary::after{content:'▾';font-size:.7rem}.ca-actions details.ca-action[open]{flex-basis:100%}.ca-action[open] summary::after{content:'▴'}.ca-action form{background:white;border:1px solid #dfe7ed;border-radius:6px;padding:12px 14px;margin:10px 0 0!important;max-width:680px}.ca-action form p{margin:8px 0}.ca-action form label{display:block}.ca-action form button{margin-top:8px}.ca-free-head .library-button{white-space:nowrap}.ca-actions>.library-help{flex-basis:100%}
.ca-notice{margin:0 0 12px;padding:12px 16px;border:1px solid #e6d9ba;background:#fffaf0;color:#74501b;border-radius:8px;font-size:.86rem}.ca-notice strong{display:block;margin-bottom:4px}.ca-actions{display:block}.ca-action-buttons{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.ca-action-buttons button{width:auto!important;min-height:34px;font-size:.82rem;padding:7px 12px}.ca-panel{margin-top:10px;padding:14px;border:1px solid #dfe7ed;border-radius:8px;background:#fff;max-width:760px}.ca-panel[hidden]{display:none!important}.ca-panel form{margin:0!important}.ca-panel p{margin:0 0 10px}.ca-panel label{display:block;margin:8px 0}.ca-panel input[type=email]{display:block;width:100%;max-width:480px;box-sizing:border-box}.ca-panel .library-button{margin-top:10px}.ca-panel .ca-confirm{font-size:.87rem}.ca-actions .library-help{display:block;margin-top:8px}
</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / SMARTSCHOOL</p><h1>{{ $student->voornaam }} {{ $student->naam }}</h1><p>{{ $student->klasnaam }} · {{ $student->gebruikersnaam }}</p></div><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Vernieuwen</a><a class="library-button library-button-secondary" href="{{ app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.manage')?route('beheer.students.index'):route('beheer.coaccounts.index') }}">Terug naar leerlingen</a></div></div>
<nav aria-label="Leerlingdossier" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.manage'))<a class="library-button library-button-secondary" href="{{ route('beheer.students.show',$student->id) }}">Leerlinggegevens</a>@endif
<a class="library-button library-button-primary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Smartschool-accounts</a>
@if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.students.manage'))<a class="library-button library-button-secondary" href="{{ route('beheer.students.show',$student->id) }}#aanmeldbrieven">Aanmeldbrieven</a>@endif
</nav>
@if(session('success'))
<div class="library-message" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="library-errors" role="alert">{{ $errors->first() }}</div>
@endif
@if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.password.reset') && app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed())
<section class="library-form-card" id="hoofdaccount">
    <h2>Smartschool · Hoofdaccount</h2>
    <p class="library-help">Gebruikersnaam: <strong>{{ $student->gebruikersnaam }}</strong>. De co-accounts blijven ongewijzigd.</p>
    <details class="ca-action" @if($errors->has('action')) open @endif>
        <summary class="library-button library-button-secondary">Wachtwoord hoofdaccount wijzigen</summary>
        <form method="post" action="{{ route('beheer.coaccounts.main.reset',$student->id) }}">
            @csrf
            <p class="library-help">Het oude wachtwoord wordt ongeldig. De leerling moet het nieuwe wachtwoord wijzigen bij de volgende aanmelding. Er wordt geen e-mail verstuurd.</p>
            <div class="library-field"><label for="main-password">Nieuw tijdelijk wachtwoord</label><input id="main-password" type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"></div>
            <div class="library-field"><label for="main-password-confirm">Herhaal wachtwoord</label><input id="main-password-confirm" type="password" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password"></div>
            <label class="ca-confirm"><input type="checkbox" name="confirm" value="1" required> Ik bevestig de identiteit van de leerling en het wijzigen van het hoofdaccountwachtwoord.</label>
            <button type="submit" class="library-button library-button-primary">Wachtwoord instellen</button>
        </form>
    </details>
</section>
@endif
@if($error)
<div class="library-errors" role="alert">{{ $error }}</div>
@else
@if($adult || $contactWarning)
<div class="ca-notice" role="status">
<strong>Aandachtspunten bij dit dossier</strong>
@if($adult)
Leerling is meerderjarig of leeftijd is onbekend. Controleer het informatierecht en zo nodig de toestemming van de leerling.
@endif
@if($contactWarning)
Er zijn aanvullende dossier- of contactopmerkingen. Controleer de contactafspraken in Smartschool.
@endif
</div>
@endif
@php
$active=array_filter($accounts,fn($a)=>$a['status']==='actief');
$empty=array_filter($accounts,fn($a)=>\App\Http\Controllers\CoAccountController::isEmptySlot($a));
$visible=array_filter($accounts,fn($a)=>!\App\Http\Controllers\CoAccountController::isEmptySlot($a));
@endphp
<div class="ca-summary"><div><strong>{{ count($active) }}/6</strong><small>Actieve co-accounts</small></div><div><strong>{{ count(array_filter($active,fn($a)=>$a['verified'])) }}</strong><small>Geverifieerde e-mails</small></div><div><strong>{{ count(array_filter($active,fn($a)=>!$a['email'])) }}</strong><small>Ontbrekende e-mails</small></div></div>
<p class="ca-note">Actuele gegevens uit Smartschool · Wijzigingen worden rechtstreeks opgeslagen in Smartschool.
@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.templates.manage'))
<a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.template') }}">E-mailsjablonen beheren</a>
@endif
</p>
<div class="ca-list">
@foreach($visible as $account)
<section class="library-form-card ca-card">
<div class="ca-header"><div class="ca-identity"><span class="ca-avatar" aria-hidden="true">{{ $account['number'] }}</span><div><div class="ca-meta">CO-ACCOUNT {{ $account['number'] }} @if($account['relation']) · {{ $account['relation'] }} @endif</div><h2>{{ $account['name'] ?: 'Geen naam ingevuld' }}</h2></div></div><span class="ca-status {{ $account['status']==='actief'?'ca-active':'' }}">{{ ucfirst($account['status'] ?: 'Onbekend') }}</span></div>
<div class="ca-content">
<div class="ca-group"><h3>Contact</h3><dl><dt>E-mailadres</dt><dd>{{ $account['email'] ?: 'Niet ingevuld' }}</dd><dd class="{{ $account['verified']?'ca-ok':'ca-warn' }}">{{ $account['verified']?'✓ Geverifieerd':($account['email']?'Niet geverifieerd':'Ontbreekt') }}</dd><dt>Telefoon / gsm</dt><dd>{{ implode(' · ',array_filter([$account['phone'],$account['mobile']])) ?: '—' }}</dd></dl></div>
<div class="ca-group"><h3>Account</h3><dl><dt>Laatste aanmelding</dt><dd>{{ $account['last_login'] ?: 'Niet beschikbaar' }}</dd><dt>Wettelijk verantwoordelijke</dt><dd>{{ $account['legal']?'Ja':'Nee / niet gemeld' }}</dd></dl></div>
<div class="ca-group"><h3>Beveiliging</h3><dl><dt>Authenticator-app</dt><dd>{{ $account['authenticator']?'Ingesteld':'Niet gemeld' }}</dd><dt>YubiKey</dt><dd>{{ $account['yubikey']?'Ingesteld':'Niet gemeld' }}</dd></dl></div>
</div>
<div class="ca-actions">
@php
$caAccess=app(\App\Services\LibraryAccess::class);
$caEdit=$account['status']==='actief' && $caAccess->role(request())==='ict_coordinator' && $caAccess->has(request(),'beheer.coaccounts.email.edit');
$caReset=$account['status']==='actief' && $caAccess->role(request())==='ict_coordinator' && $caAccess->has(request(),'beheer.coaccounts.password.reset');
$caMail=$canSend && $account['status']==='actief' && filter_var($account['email'],FILTER_VALIDATE_EMAIL);
$caCc=\App\Services\SchoolContext::id()===1 && $caAccess->role(request())==='ict_coordinator' && $caAccess->username(request())==='peter.hons';
$caId='ca-'.$account['number'];
@endphp
<div class="ca-action-buttons">
@if($caEdit)
<button type="button" class="library-button library-button-secondary" data-ca-toggle="{{ $caId }}-email" aria-expanded="false" aria-controls="{{ $caId }}-email">✎ E-mailadres wijzigen</button>
@endif
@if($caReset)
<button type="button" class="library-button library-button-secondary" data-ca-toggle="{{ $caId }}-reset" aria-expanded="false" aria-controls="{{ $caId }}-reset">Wachtwoord resetten</button>
@endif
@if($caMail)
<button type="button" class="library-button library-button-primary" data-ca-toggle="{{ $caId }}-mail" aria-expanded="false" aria-controls="{{ $caId }}-mail">Herstelinstructies mailen</button>
@endif
</div>
@if($caEdit)
<div class="ca-panel" id="{{ $caId }}-email" hidden>
<form method="post" action="{{ route('beheer.coaccounts.email',[$student->id,$account['number']]) }}">
@csrf
<div class="library-field"><label>E-mailadres <input type="email" name="email" value="{{ $account['email'] }}" required maxlength="254"></label></div>
<label class="ca-confirm"><input type="checkbox" name="confirm" value="1" required> Ik heb de identiteit, het adres, het informatierecht en de contactafspraken gecontroleerd.</label>
<button class="library-button library-button-primary">Opslaan in Smartschool</button>
</form>
</div>
@endif
@if($caReset)
<div class="ca-panel" id="{{ $caId }}-reset" hidden>
<form method="post" action="{{ route('beheer.coaccounts.reset',[$student->id,$account['number']]) }}">
@csrf
<p><strong>Wachtwoord opnieuw instellen</strong></p>
<p class="library-help">Het vorige wachtwoord wordt ongeldig. De ouder ontvangt de gedeelde gebruikersnaam, het co-accountnummer en een tijdelijk wachtwoord per mail.</p>
<label class="ca-confirm"><input type="checkbox" name="confirm" value="1" required> Ik heb de identiteit, het informatierecht en de contactafspraken gecontroleerd en mag dit account resetten.</label>
@if($caMail)
<input type="hidden" name="notify" value="1">
<input type="hidden" name="recipient" value="{{ $account['email'] }}">
<p>Nieuwe aanmeldgegevens worden verstuurd naar <strong>{{ $account['email'] }}</strong>.</p>
@if(!$account['verified'])
<p class="ca-warn">E-mailadres niet geverifieerd. Controleer de eigenaar van dit adres zorgvuldig.</p>
@endif
@if($caCc)
<label><input type="checkbox" name="cc_ict" value="1"> CC naar peter.hons@atheneumsinttruiden.be (inclusief tijdelijk wachtwoord)</label>
@endif
<button class="library-button library-button-primary">Wachtwoord resetten en mailen</button>
@else
<p class="library-help">Vul eerst een geldig e-mailadres in. Een verzendrecht is vereist.</p>
@endif
</form>
</div>
@endif
@if($caMail)
<div class="ca-panel" id="{{ $caId }}-mail" hidden>
<form method="post" action="{{ route('beheer.coaccounts.recovery',[$student->id,$account['number']]) }}">
@csrf
<p>Verstuur instructies naar <strong>{{ $account['email'] }}</strong>. Er wordt geen wachtwoord gewijzigd.</p>
@if(!$account['verified'])
<p class="ca-warn">E-mailadres niet geverifieerd. Controleer het adres voor verzending.</p>
@endif
<label class="ca-confirm"><input type="checkbox" name="confirm" value="1" required> Ik heb de ontvanger, het informatierecht en de contactafspraken gecontroleerd en mag deze persoon contacteren.</label>
@if($caCc)
<label><input type="checkbox" name="cc_ict" value="1"> CC naar peter.hons@atheneumsinttruiden.be</label>
@endif
<button class="library-button library-button-primary" type="submit">Verstuur herstelinstructies</button>
</form>
</div>
@elseif($canSend)
<p class="library-help">{{ $account['status']==='actief'?'Geen geldig e-mailadres ingevuld.':'Co-account is niet actief.' }}</p>
@endif
</div>
</section>
@endforeach
@if(count($empty))
<section class="library-form-card ca-free">
<div class="ca-free-head"><div><h2>Vrije co-accounts ({{ count($empty) }})</h2><small>Beschikbare accountplaatsen in Smartschool</small></div>
@if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.create'))
<a class="library-button library-button-primary" href="{{ route('beheer.coaccounts.create',[$student->id,reset($empty)['number']]) }}">+ Co-account toevoegen</a>
@endif
</div>
@foreach($empty as $account)
<div class="ca-free-row"><div><span class="ca-free-id">Co-account {{ $account['number'] }}</span><span class="ca-free-status">Vrij</span></div>
@if(app(\App\Services\LibraryAccess::class)->role(request())==='ict_coordinator' && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.create'))
<a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.create',[$student->id,$account['number']]) }}">Toevoegen</a>
@endif
</div>
@endforeach
</section>
@endif
</div>
@endif
@if($canHistory)
<section class="library-form-card ca-history"><h2>Historiek Smartschool-accounts</h2><p class="library-help">Laatste 30 acties. Een bevestigde verzending is geen bewijs van aflevering.</p><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Datum</th><th>Account</th><th>Uitgevoerd door</th><th>Actie</th><th>Status</th></tr></thead><tbody>
@forelse($history as $item)
<tr><td>{{ $item->created_at }}</td><td>{{ (int)$item->coaccount===0?'Hoofdaccount':'Co-account '.$item->coaccount }}</td><td>{{ $item->sender }}</td><td>{{ $item->channel==='email'?($item->subject==='Smartschool – nieuwe aanmeldgegevens'?'Resetmail':'Herstelinstructies'):(['create'=>'Aanmaken','email'=>'E-mail wijzigen','reset'=>'Wachtwoordreset'][$item->subject]??'Beheer') }}</td><td>{{ ['sent'=>$item->channel==='email'?'Verstuurd':'Bevestigd','failed'=>'Niet bevestigd','pending'=>'In behandeling / onbekend'][$item->status]??$item->status }}</td></tr>
@empty
<tr><td colspan="5">Nog geen acties geregistreerd.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
</main>
<script>
if (location.hash==='#hoofdaccount') {
    const panel=document.querySelector('#hoofdaccount details');
    if(panel) panel.open=true;
}
document.querySelectorAll('.ca-actions').forEach(function(group){
    const buttons=group.querySelectorAll('[data-ca-toggle]');
    buttons.forEach(function(button){
        button.addEventListener('click',function(){
            const open=button.getAttribute('aria-expanded')==='true';
            buttons.forEach(function(other){
                other.setAttribute('aria-expanded','false');
                document.getElementById(other.dataset.caToggle).hidden=true;
            });
            if(!open){
                button.setAttribute('aria-expanded','true');
                document.getElementById(button.dataset.caToggle).hidden=false;
            }
        });
    });
});
</script>
@endsection
