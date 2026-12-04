@extends('layouts.app')
@section('title','Co-accountbeheer')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Beheer','url'=>route('beheer.dashboard')],['label'=>'Co-accountbeheer','url'=>route('beheer.coaccounts.index')],['label'=>$student->voornaam.' '.$student->naam]]])
@endsection
@section('content')
<style>
.ca-list{display:flex;flex-direction:column;gap:12px}.library-form-card.ca-card{padding:0;margin:0;overflow:hidden}.ca-header{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;background:#f4f8fa;border-bottom:1px solid #dfe7ed;padding:12px 18px}.ca-header h2{margin:0;font-size:1.05rem}.ca-meta{color:#60748a;font-size:.78rem}.ca-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 24px;margin:0;padding:14px 18px}.ca-grid dt{font-size:.77rem;font-weight:600;color:#60748a}.ca-grid dd{margin:2px 0 0;overflow-wrap:anywhere}.ca-status{border-radius:5px;padding:4px 9px;font-size:.8rem;font-weight:700;background:#edf2f6;color:#41566b}.ca-active{background:#e5f4eb;color:#17633d}.ca-warn{color:#985b11}.ca-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:10px 18px;border-top:1px solid #e3eaf0}.ca-actions details{width:100%}.ca-actions summary{cursor:pointer;font-weight:600}.ca-empty{padding:10px 18px}.ca-empty summary{cursor:pointer;font-weight:600}.ca-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:12px}.ca-summary>div{background:white;border:1px solid #dce5ed;border-radius:8px;padding:12px 16px}.ca-summary strong{display:block;font-size:1.5rem;color:#173b60}.ca-summary small{color:#60748a}.ca-identity{display:flex;gap:12px;align-items:center}.ca-avatar{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#e1eeee;color:#006c76;font-weight:700}.ca-security{font-size:.82rem;color:#60748a;padding:0 18px 12px}.ca-actions .library-help{margin:0}.ca-note{font-size:.85rem;color:#60748a;margin:0 0 12px}@media(max-width:600px){.ca-grid{grid-template-columns:1fr}.ca-summary{grid-template-columns:1fr}}
</style>
<main class="library-page">
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / SMARTSCHOOL</p><h1>Co-accounts · {{ $student->voornaam }} {{ $student->naam }}</h1><p>{{ $student->klasnaam }} · {{ $student->gebruikersnaam }}</p></div><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.show',$student->id) }}">Vernieuwen</a><a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.index') }}">Terug naar zoeken</a></div></div>
@if(session('success'))
<div class="library-message" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="library-errors" role="alert">{{ $errors->first() }}</div>
@endif
@if($error)
<div class="library-errors" role="alert">{{ $error }}</div>
@else
@if($adult || $contactWarning)
<div class="library-errors" role="alert">Automatische verzending geblokkeerd.
@if($adult)
Leerling is meerderjarig of leeftijd is onbekend.
@endif
@if($contactWarning)
Er zijn aanvullende dossier- of contactopmerkingen. Controleer de contactafspraken in Smartschool.
@endif
</div>
@endif
@php
$active=array_filter($accounts,fn($a)=>$a['status']==='actief');
$visible=array_filter($accounts,fn($a)=>$a['status']==='actief'||$a['name']||$a['email']);
$empty=array_filter($accounts,fn($a)=>!in_array($a,$visible,true));
@endphp
<div class="ca-summary"><div><strong>{{ count($active) }}/6</strong><small>Actieve co-accounts</small></div><div><strong>{{ count(array_filter($active,fn($a)=>$a['verified'])) }}</strong><small>Geverifieerde e-mails</small></div><div><strong>{{ count(array_filter($active,fn($a)=>!$a['email'])) }}</strong><small>Ontbrekende e-mails</small></div></div>
<p class="ca-note">Actuele gegevens uit Smartschool · Wachtwoordreset en e-mailwijziging nog niet vrijgegeven.
@if(app(\App\Services\LibraryAccess::class)->has(request(),'beheer.coaccounts.templates.manage'))
<a href="{{ route('beheer.coaccounts.template') }}">E-mailsjabloon beheren</a>
@endif
</p>
<div class="ca-list">
@foreach($visible as $account)
<section class="library-form-card ca-card">
<div class="ca-header"><div class="ca-identity"><span class="ca-avatar" aria-hidden="true">{{ $account['number'] }}</span><div><div class="ca-meta">CO-ACCOUNT {{ $account['number'] }} @if($account['relation']) · {{ $account['relation'] }} @endif</div><h2>{{ $account['name'] ?: 'Geen naam ingevuld' }}</h2></div></div><span class="ca-status {{ $account['status']==='actief'?'ca-active':'' }}">{{ ucfirst($account['status'] ?: 'Onbekend') }}</span></div>
<dl class="ca-grid">
<div><dt>E-mailadres</dt><dd>{{ $account['email'] ?: 'Niet ingevuld' }}</dd><dd class="{{ $account['verified']?'':'ca-warn' }}">{{ $account['verified']?'✓ Geverifieerd':'Niet geverifieerd' }}</dd></div>
<div><dt>Telefoon / gsm</dt><dd>{{ $account['phone'] ?: '—' }} @if($account['mobile']) / {{ $account['mobile'] }} @endif</dd></div>
<div><dt>Laatste aanmelding</dt><dd>{{ $account['last_login'] ?: 'Niet beschikbaar' }}</dd></div>
<div><dt>Wettelijk verantwoordelijke</dt><dd>{{ $account['legal']?'Ja':'Nee / niet gemeld' }}</dd></div>
</dl>
<div class="ca-security">Authenticator: {{ $account['authenticator']?'Ja':'Nee / niet gemeld' }} · YubiKey: {{ $account['yubikey']?'Ja':'Nee / niet gemeld' }}</div>
<div class="ca-actions">
@if($canSend && !$adult && !$contactWarning && $account['status']==='actief' && $account['verified'] && filter_var($account['email'],FILTER_VALIDATE_EMAIL))
<details><summary>Herstelinstructies mailen</summary>
<form method="post" action="{{ route('beheer.coaccounts.recovery',[$student->id,$account['number']]) }}" style="margin-top:12px">
@csrf
<p>Verstuur instructies naar <strong>{{ $account['email'] }}</strong>. Er wordt geen wachtwoord gewijzigd of meegestuurd.</p>
<label><input type="checkbox" name="confirm" value="1" required> Ik heb de ontvanger en de contactafspraken gecontroleerd.</label>
<p><button class="library-button library-button-primary" type="submit">Verstuur herstelinstructies</button></p>
</form>
</details>
@elseif($canSend)
<span class="library-help">Herstelmail niet beschikbaar voor dit account (contact- of verificatiecontrole).</span>
@endif
</div>
</section>
@endforeach
@if(count($empty))
<details class="library-form-card ca-empty"><summary>Niet-ingevulde / inactieve accountplaatsen ({{ count($empty) }})</summary>
@foreach($empty as $account)
<p>Co-account {{ $account['number'] }} — {{ $account['status'] ?: 'Onbekende status' }}</p>
@endforeach
</details>
@endif
</div>
@endif
@if($canHistory)
<section class="library-form-card" style="margin-top:16px"><h2>Historiek herstelinstructies</h2><p class="library-help">Laatste 30 verzendpogingen. Dit is geen bewijs van aflevering of een wachtwoordreset.</p><div class="library-table-wrap"><table class="library-table"><thead><tr><th>Datum</th><th>Co-account</th><th>Uitgevoerd door</th><th>Status</th></tr></thead><tbody>
@forelse($history as $item)
<tr><td>{{ $item->created_at }}</td><td>{{ $item->coaccount }}</td><td>{{ $item->sender }}</td><td>{{ ['sent'=>'Verstuurd','failed'=>'Niet bevestigd','pending'=>'In behandeling / onbekend'][$item->status]??$item->status }}</td></tr>
@empty
<tr><td colspan="4">Nog geen herstelmails geregistreerd.</td></tr>
@endforelse
</tbody></table></div></section>
@endif
</main>
@endsection
