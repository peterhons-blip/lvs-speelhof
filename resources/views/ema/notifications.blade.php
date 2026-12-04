@extends('layouts.app')
@section('title','EMA · Verzendhistoriek')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">EMA / COMMUNICATIE</p><h1>Smartschool-verzendhistoriek</h1><p>Geplande en verwerkte berichten per ontvanger. Een verzendbevestiging is geen leesbevestiging.</p></div><a class="library-button library-button-secondary" href="{{ route('ema.index') }}">Terug naar EMA</a></div>
@if(!$enabled)<div class="ema-notice">Automatische verzending staat uit. Actuele berichten blijven klaargezet tot de verzending is ingeschakeld.</div>@endif
<section class="library-form-card ema-card">
<form method="get" class="ema-actions"><div class="ema-field"><label for="status">Status</label><select id="status" name="status"><option value="">Alle statussen</option>@foreach(['pending'=>'Klaargezet','sending'=>'Bezig','sent'=>'Verstuurd','uncertain'=>'Verzending onzeker','skipped'=>'Overgeslagen'] as $value=>$label)<option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>@endforeach</select></div><button class="library-button library-button-primary" style="align-self:end">Filteren</button></form>
</section>
<section class="library-form-card ema-card"><h2>Berichten ({{ $rows->total() }})</h2>
<div class="library-table-wrap"><table class="library-table ema-table"><thead><tr><th>Aanvraag</th><th>Gebeurtenis</th><th>Ontvanger</th><th>Status</th><th>Verzendpoging</th><th>Actie</th></tr></thead><tbody>
@forelse($rows as $item)
<tr><td>{{ \App\Services\EmaNumbering::reference($item) }} · {{ $item->school_year }} · {{ $item->title }}</td><td>{{ \App\Services\EmaWorkflow::EVENTS[$item->event]??$item->event }}</td><td>{{ $item->username }}</td><td><span class="ema-status {{ $item->status }}">{{ ['pending'=>'Klaargezet','sending'=>'Bezig','sent'=>'Verstuurd','uncertain'=>'Onzeker','skipped'=>'Overgeslagen'][$item->status]??$item->status }}</span></td><td>{{ $item->sent_at??$item->attempted_at??'—' }}</td><td>
@if($item->status==='uncertain')<form method="post" action="{{ route('ema.notifications.retry',$item->id) }}">@csrf<label class="ema-small"><input type="checkbox" name="confirm" value="1" required> Mogelijke dubbele verzending gecontroleerd</label><button class="library-button library-button-secondary" type="submit">Opnieuw klaarzetten</button></form>@else — @endif
</td></tr>
@empty<tr><td colspan="6">Nog geen berichten binnen deze selectie.</td></tr>@endforelse
</tbody></table></div><div class="library-pagination">{{ $rows->links() }}</div>
<p class="ema-help">Onzekere verzendingen worden niet automatisch herhaald om dubbele Smartschool-berichten te voorkomen. Verouderde berichten worden overgeslagen.</p>
</section>
</main>
@endsection
