@extends('layouts.app')
@section('title','Co-accountbeheer')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Beheer','url'=>route('beheer.dashboard')],['label'=>'Co-accountbeheer','url'=>route('beheer.coaccounts.index')],['label'=>$student->voornaam.' '.$student->naam]]])
@endsection
@section('content')
<style>
.ca-list{display:flex;flex-direction:column;gap:14px}.ca-card{padding:18px 22px;margin:0}.ca-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;border-bottom:1px solid #e3eaf0;padding-bottom:12px;margin-bottom:12px}.ca-header h2{margin:0 0 4px;font-size:1.15rem}.ca-meta{color:#60748a;font-size:.86rem}.ca-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px 24px;margin:0}.ca-grid dt{font-size:.77rem;font-weight:600;color:#60748a}.ca-grid dd{margin:4px 0 0;overflow-wrap:anywhere}.ca-status{border-radius:5px;padding:4px 9px;font-size:.8rem;font-weight:700;background:#edf2f6;color:#41566b}.ca-active{background:#e5f4eb;color:#17633d}.ca-warn{color:#985b11}.ca-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:16px;padding-top:12px;border-top:1px solid #e3eaf0}.ca-actions details{width:100%}.ca-actions summary{cursor:pointer;font-weight:600}.ca-empty{padding:12px 18px}.ca-empty summary{cursor:pointer;font-weight:600}.ca-summary{display:flex;gap:20px;flex-wrap:wrap}.ca-summary strong{font-size:1.25rem;color:#173b60}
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
<section class="library-form-card"><div class="ca-summary"><span><strong>{{ count($active) }}/6</strong> actief</span><span><strong>{{ count(array_filter($active,fn($a)=>$a['verified'])) }}</strong> geverifieerde e-mailadressen</span><span><strong>{{ count(array_filter($active,fn($a)=>!$a['email'])) }}</strong> zonder e-mailadres</span></div><p class="library-help">Rechtstreeks opgehaald uit Smartschool. Wachtwoordreset en e-mailwijziging wachten nog op bevestiging van het API-contract.</p></section>
<div class="ca-list">
@foreach($visible as $account)
<section class="library-form-card ca-card">
<div class="ca-header"><div><div class="ca-meta">CO-ACCOUNT {{ $account['number'] }} @if($account['relation']) · {{ $account['relation'] }} @endif</div><h2>{{ $account['name'] ?: 'Geen naam ingevuld' }}</h2></div><span class="ca-status {{ $account['status']==='actief'?'ca-active':'' }}">{{ ucfirst($account['status'] ?: 'Onbekend') }}</span></div>
<dl class="ca-grid">
<div><dt>E-mailadres</dt><dd>{{ $account['email'] ?: 'Niet ingevuld' }}</dd><dd class="{{ $account['verified']?'':'ca-warn' }}">{{ $account['verified']?'✓ Geverifieerd':'Niet geverifieerd' }}</dd></div>
<div><dt>Telefoon / gsm</dt><dd>{{ $account['phone'] ?: '—' }} @if($account['mobile']) / {{ $account['mobile'] }} @endif</dd></div>
<div><dt>Laatste aanmelding</dt><dd>{{ $account['last_login'] ?: 'Niet beschikbaar' }}</dd></div>
<div><dt>Beveiliging</dt><dd>Authenticator: {{ $account['authenticator']?'Ja':'Nee / niet gemeld' }}</dd><dd>YubiKey: {{ $account['yubikey']?'Ja':'Nee / niet gemeld' }}</dd></div>
<div><dt>Wettelijk verantwoordelijke</dt><dd>{{ $account['legal']?'Ja':'Nee / niet gemeld' }}</dd></div>
</dl>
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
