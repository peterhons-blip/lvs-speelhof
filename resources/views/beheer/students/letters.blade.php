@extends('layouts.app')
@section('title','Leerlingenbeheer · Aanmeldbrieven')
@section('breadcrumbs')
@include('partials.breadcrumbs',['items'=>[['label'=>'Dashboard','url'=>route('home')],['label'=>'Leerlingenbeheer','url'=>route('beheer.students.index')],['label'=>'Aanmeldbrieven']]])
@endsection
@section('content')
<main class="library-page portal-users-page">
    <div class="library-page-head"><div><h1>Aanmeldbrieven</h1><p>Smartschool-wachtwoorden en afdrukbrieven van deze campus.</p></div><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="library-button library-button-secondary" href="{{ route('beheer.students.letters.preview') }}" target="_blank" rel="noopener">Voorbeeldbrieven bekijken</a><a class="library-button library-button-secondary" href="{{ route('beheer.students.index') }}">Leerlingen</a></div></div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)
        <div class="library-errors">De databankmigratie voor aanmeldbrieven ontbreekt.</div>
    @else
    <section class="library-form-card">
        <h2>Instellingen afdrukbrieven</h2>
        <p><strong>Briefsjabloon:</strong> {{ \App\Services\StudentAccessLetters::letterTemplate()==='tichelrij'?'Tichelrij · 3 afzonderlijke A4-brieven (leerling, co-account 1 en co-account 2)':'Speelhof-opmaak · 2 A4-brieven (leerling en beide co-accounts samen)' }}.</p>
        <form method="post" action="{{ route('beheer.students.letters.save') }}" class="portal-sync-form">@csrf
            <div class="library-field"><label for="recipient">Interne afdrukmailbox</label><input id="recipient" name="recipient" type="email" maxlength="254" value="{{ old('recipient',$settings['recipient']) }}"><small>Gebruik een afgeschermde mailbox. Per leerling wordt één e-mail verstuurd met de gekozen PDF-brieven, leerlinggegevens en een regel voor de laptoplijst.</small></div>
            <div class="library-field"><label for="signer">Ondertekening</label><input id="signer" name="signer" maxlength="75" required value="{{ old('signer',$settings['signer']) }}"></div>
            <div class="library-field"><label for="contact">Contactadres op brief</label><input id="contact" name="contact" type="email" maxlength="100" value="{{ old('contact',$settings['contact']) }}"></div>
            <div class="library-field"><label for="footer">Contactgegevens in voettekst</label><input id="footer" name="footer" maxlength="180" value="{{ old('footer',$settings['footer']) }}" placeholder="{{ \App\Services\StudentAccessLetters::letterTemplate()==='tichelrij'?'Leeg = standaard Tichelrij-voettekst':'Adres · postcode en gemeente · telefoon · e-mailadres' }}"></div>
            <label><input type="checkbox" name="track_new" value="1" @checked($settings['track_new'])> Nieuwe LVS-leerlingen registreren voor aanmeldbrieven</label>
            <label><input type="checkbox" name="auto_new" value="1" @checked($settings['auto_new'])> Nieuwe leerlingen automatisch drie tijdelijke wachtwoorden en aanmeldbrieven geven en mailen</label>
            <p class="library-help">Alleen nieuwe LVS-records na een geslaagde volledige uitgangssynchronisatie, maximaal 10 per sync; de rest blijft in de wachtlijst voor volgende volledige synchronisaties. Bekende leerlingen (ook elders of inactief), bestaande registraties, onvolledige imports en accounts die al aangemeld waren (of waarvan de aanmeldinformatie ontbreekt) blijven ter controle. Echt vrije co-accountplaatsen 1 en 2 worden met een wachtwoord ingesteld en geactiveerd. Bij twijfel over leeftijd of contactbeperkingen is handmatige controle nodig. Controleer dat de eerste wachtwoorden en co-accounttoegang voor nieuwe inschrijvingen via deze interne mailbox mogen worden afgehandeld. Een nieuw LVS-record is geen bewijs van een nieuw Smartschool-account.</p>
            <p class="library-help"><strong>Automatische verzending:</strong> {{ !$settings['auto_new']?'Uitgeschakeld':($autoReady?'Actief bij de volgende volledige synchronisatie':'Wacht op de eerste volledige uitgangssynchronisatie') }}.</p>
            <div><button class="library-button library-button-primary">Instellingen opslaan</button></div>
        </form>
    </section>
    <section class="library-form-card">
        <h2>Nieuwe inschrijvingen en historiek</h2>
        <p>Bestaande leerlingen zijn afgehandeld zonder nieuwe brief; dit is geen bevestiging van een historische verzending. Automatische verzendingen, wachtlijst en uitzonderingen staan hier. Bij een uitzondering controleer je de accounts op het leerlingdossier. Tijdelijke codes worden maximaal 14 dagen versleuteld bewaard. Download een brief opnieuw via het leerlingdossier zonder reset.</p>
        <div class="library-table-wrap"><table class="library-table"><thead><tr><th>Leerling</th><th>Klas</th><th>Status</th><th>Laatst bijgewerkt</th><th>Acties</th></tr></thead><tbody>
            @forelse($records as $record)
            <tr><td><strong>{{ $record->voornaam }} {{ $record->naam }}</strong><br>{{ $record->gebruikersnaam }}</td><td>{{ $record->klasnaam ?: '—' }}</td>
                <td>{{ \App\Services\StudentAccessLetters::statusLabel($record->status) }} @if($record->status==='mailed' && $record->actor_id===null) · Automatisch @endif @if($record->confirmed_slots) · {{ $record->confirmed_slots }} wachtwoord(en) bevestigd @endif</td>
                <td>{{ $record->updated_at }}</td><td><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="library-button library-button-secondary" href="{{ route('beheer.students.show',$record->student_id) }}#aanmeldbrieven">Open leerling</a>
                @if(in_array($record->status,['review','queued'],true))<form method="post" action="{{ route('beheer.students.letters.dismiss',$record->student_id) }}">@csrf<button class="library-button library-button-secondary">Geen nieuwe inschrijving</button></form>@endif</div></td></tr>
            @empty<tr><td colspan="5">Nog geen aanmeldbrieven geregistreerd.</td></tr>@endforelse
        </tbody></table></div>
        @include('partials.portal-pagination',['paginator'=>$records,'label'=>'Leerlingen'])
    </section>
    @endif
</main>
@endsection
