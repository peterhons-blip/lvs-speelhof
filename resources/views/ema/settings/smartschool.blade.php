<section class="library-form-card ema-card">
<h2>Smartschool-verzending</h2>
<label class="ema-send-toggle" for="ema-enabled">
<input type="checkbox" id="ema-enabled" name="enabled" value="1" @checked(old('section')==='smartschool'?old('enabled',0):($settings['enabled']?1:0))>
<span class="ema-send-copy"><strong>Automatische Smartschool-berichten</strong><span>Verstuur actuele berichten automatisch zodra de instellingen zijn opgeslagen. Wanneer uitgeschakeld worden berichten alleen klaargezet.</span></span>
<span class="ema-send-state" aria-hidden="true"><span class="ema-send-on">Ingeschakeld</span><span class="ema-send-off">Uitgeschakeld</span></span>
</label>
<p class="ema-send-hint">Opgeslagen status: <strong>{{ $settings['enabled']?'Ingeschakeld':'Uitgeschakeld' }}</strong>. Klik op Smartschool-verzending opslaan om de wijziging toe te passen.</p>
</section>
