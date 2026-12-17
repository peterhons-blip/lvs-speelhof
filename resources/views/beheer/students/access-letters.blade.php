@php
$letterAccess=app(\App\Services\LibraryAccess::class);
@endphp
@if((int)$student->active===1 && $letterAccess->role(request())==='ict_coordinator' && $letterAccess->staffId(request())!==null && !session()->has('portal_preview'))
<section class="library-form-card" id="aanmeldbrieven">
    <div class="portal-users-table-heading"><div><h2>Smartschool · Aanmeldbrieven</h2><p>Stel tijdelijke wachtwoorden in en maak printklare A4-brieven.</p></div><a class="library-button library-button-secondary" href="{{ route('beheer.students.letters') }}">Instellingen en historiek</a></div>
    @if(\Illuminate\Support\Facades\Schema::hasTable('student_access_letters'))
        @php($letterStatus=\App\Services\StudentAccessLetters::status($student->id))
        @if($letterStatus)
        <p class="library-help">Laatste status: {{ ['existing'=>'Bestaand · geen nieuwe brief nodig','queued'=>'In wachtlijst','review'=>'Nieuwe import · te controleren','skipped'=>'Overgeslagen','started'=>'Gestart · controle vereist','unconfirmed'=>'Niet volledig bevestigd','mailed'=>'Verzonden','downloaded'=>'PDF gegenereerd'][$letterStatus->status]??$letterStatus->status }} · {{ $letterStatus->updated_at }}</p>
        @endif
        @if(\App\Services\StudentAccessLetterCodes::available((int)$student->id,$letterStatus) && (($letterStatus->scope==='student') || $letterAccess->has(request(),'beheer.coaccounts.password.reset')))
        <form method="post" action="{{ route('beheer.students.letters.reprint',$student->id) }}" class="portal-sync-form">@csrf
            <p class="library-help">Tijdelijke codes worden 14 dagen versleuteld bewaard. Opnieuw afdrukken wijzigt geen wachtwoord. Na een wijziging rechtstreeks in Smartschool kunnen de bewaarde codes verouderd zijn.</p>
            @if($letterStatus->scope!=='student')
            <label><input required type="checkbox" name="contact_confirm" value="1"> Ik heb de rechten van beide ouders/voogden en eventuele contactbeperkingen opnieuw gecontroleerd.</label>
            @endif
            <div><button class="library-button library-button-secondary">Aanmeldbrief opnieuw downloaden (zonder reset)</button></div>
        </form>
        @endif
        <form method="post" action="{{ route('beheer.students.letters.issue',$student->id) }}" class="portal-sync-form" onsubmit="return confirm('De geselecteerde Smartschool-wachtwoorden worden echt vervangen. Doorgaan?')">@csrf
            <div class="library-field"><label for="letter-scope">Aanmeldbrief</label><select required name="scope" id="letter-scope"><option value="student">Leerling</option>@if($letterAccess->has(request(),'beheer.coaccounts.password.reset'))<option value="parents">Co-account 1 en 2</option><option value="all">Leerling én beide co-accounts</option>@endif</select></div>
            <div class="library-field"><label for="letter-delivery">Aflevering</label><select required name="deliver" id="letter-delivery"><option value="pdf">PDF downloaden</option>@if(\App\Services\StudentAccessLetters::settings()['recipient'])<option value="mail">Mail naar ingestelde afdrukmailbox</option>@endif</select></div>
            <label><input required type="checkbox" name="confirm" value="1"> Ik bevestig de wachtwoordreset. De oude wachtwoorden werken niet meer.</label>
            @if($letterAccess->has(request(),'beheer.coaccounts.password.reset'))
                <label id="letter-contact-confirm" hidden><input type="checkbox" name="contact_confirm" value="1"> Ik heb de rechten van beide ouders/voogden, leeftijd en eventuele contactbeperkingen gecontroleerd.</label>
                <script>document.getElementById('letter-scope').addEventListener('change',function(){const el=document.getElementById('letter-contact-confirm');el.hidden=this.value==='student';el.querySelector('input').required=!el.hidden;});</script>
            @endif
            <div><button class="library-button library-button-primary">Wachtwoord instellen en brief genereren</button></div>
        </form>
    @else
        <p>De databankmigratie voor aanmeldbrieven moet eerst worden uitgevoerd.</p>
    @endif
</section>
@endif
