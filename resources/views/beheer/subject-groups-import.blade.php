@extends('layouts.app')
@section('title','Vakgroepen · Excel-import')
@section('content')
<main class="library-page ema-page">
@include('ema.partials.messages')
<div class="library-page-head"><div><p class="portal-eyebrow">BEHEER / VAKGROEPEN</p><h1>Excel-import controleren</h1><p>Bron: samenstelling {{ $roster['year'] }}. Controleer de voorgestelde koppelingen met het actuele personeel.</p></div><a href="{{ route('beheer.subject-groups.index') }}" class="library-button library-button-secondary">Terug</a></div>
<div class="ema-notice"><strong>Controleer voor het opslaan</strong><p>Alleen unieke overeenkomsten op voorletter en achternaam met een actief account worden voorgesteld. Bij meerdere of geen overeenkomsten kies je zelf een account. Niet gekoppelde namen blijven ter controle bewaard. Vetgedrukte namen in de bron worden niet automatisch verantwoordelijke. De import verwijdert geen huidige groepsleden.</p></div>
<form method="post" action="{{ route('beheer.subject-groups.import.apply') }}">
@csrf
<input type="hidden" name="token" value="{{ $token }}">
@php $index=0;$activeStaff=$staff->filter(fn($p)=>\App\Services\SchoolSubjectGroups::active($p)); @endphp
@foreach($roster['groups'] as $name=>$group)
<section class="library-form-card ema-card"><h2>{{ $name }} <span class="ema-help">· {{ count($group['people']) }} vermeldingen · {{ $group['room']?:'—' }} · {{ \App\Services\SchoolSubjectGroups::RESPONSIBLE_ROLES[$group['responsible_role']]??'—' }}</span></h2>
<div class="library-table-wrap"><table class="library-table"><thead><tr><th>Naam in Excel</th><th>Controle</th><th>Koppelen aan personeelslid</th></tr></thead><tbody>
@foreach($group['people'] as $person)
@php
$matches=\App\Services\SubjectGroupRoster::candidates($person['name'],$staff);
$automatic=\App\Services\SubjectGroupRoster::automaticMatch($person['name'],$staff);
@endphp
<tr><td>@if($person['bold'])<strong>{{ $person['name'] }}</strong> @else {{ $person['name'] }} @endif</td><td>
@if($automatic)<span class="ema-status approved">Unieke actieve match</span>
@elseif(count($matches)>1)<span class="ema-status rejected">Meerdere matches</span>
@elseif(count($matches)===1)<span class="ema-status review">Inactief account</span>
@else<span class="ema-status review">Geen exacte match</span>
@endif
</td><td>
<select name="matches[{{ $index }}]" aria-label="Personeelskoppeling voor {{ $person['name'] }}">
<option value="0" @selected((int)old('matches.'.$index,$automatic??0)===0)>Niet koppelen / later controleren</option>
@if($automatic)
@php $matched=$staff->get($automatic); @endphp
<option value="{{ $automatic }}" @selected((int)old('matches.'.$index,$automatic)===$automatic)>{{ \App\Services\EmaWorkflow::name($matched) }} ({{ $matched->username }})</option>
@else
@foreach($activeStaff as $candidate)
<option value="{{ $candidate->id }}" @selected((int)old('matches.'.$index,0)===(int)$candidate->id)>{{ \App\Services\EmaWorkflow::name($candidate) }} ({{ $candidate->username }}){{ in_array((int)$candidate->id,$matches,true)?' · mogelijke match':'' }}</option>
@endforeach
@endif
</select>
</td></tr>
@php $index++; @endphp
@endforeach
</tbody></table></div></section>
@endforeach
<section class="library-form-card ema-card"><label class="ema-small"><input type="checkbox" name="confirm" value="1" required> Ik heb de voorgestelde koppelingen gecontroleerd en wil ze toevoegen aan het actuele vakgroepenbeheer.</label><div class="ema-actions" style="margin-top:12px"><button class="library-button library-button-primary">Gecontroleerde import uitvoeren</button><a class="library-button library-button-secondary" href="{{ route('beheer.subject-groups.index') }}">Annuleren</a></div></section>
</form>
</main>
@endsection
