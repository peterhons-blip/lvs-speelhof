<section class="library-form-card ema-card"><h2>Centrale vakgroepen</h2>
<p>Vakgroepen worden centraal beheerd en automatisch gebruikt door de EMA-module. Er is geen afzonderlijke EMA-vakgroepindeling meer.</p>
@if(\Illuminate\Support\Facades\Route::has('beheer.subject-groups.index') && app(\App\Services\LibraryAccess::class)->has(request(),'beheer.subject_groups.manage'))
<div class="ema-actions" style="margin:12px 0 16px"><a class="library-button library-button-primary" href="{{ route('beheer.subject-groups.index') }}">Vakgroepenbeheer openen</a></div>
@else
<p class="ema-help">Vraag een medewerker met het recht op vakgroepenbeheer om de indeling aan te passen.</p>
@endif
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Vakgroep</th><th>Vakken</th><th>Aantal</th></tr></thead><tbody>
@forelse($settings['groups'] as $name=>$subjects)
<tr><td><strong>{{ $name }}</strong></td><td>{{ implode(', ',$subjects)?:'Nog geen vakken gekoppeld' }}</td><td>{{ count($subjects) }}</td></tr>
@empty<tr><td colspan="3">Er zijn nog geen vakgroepen ingesteld.</td></tr>
@endforelse
</tbody></table></div>
<p class="ema-help">De centrale indeling geldt voor nieuwe indieningen. Bestaande aanvragen behouden hun vastgelegde goedkeuringsketen.</p>
</section>
