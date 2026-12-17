@extends('layouts.app')
@section('title','Platformbeheer · Gezondheidscontrole')
@push('styles')
<style>
.ph-view .ph-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:12px}
.ph-view .ph-card,.ph-view .ph-school{background:white;border:1px solid #dce5e8;border-radius:14px;padding:18px;color:#102e47}
.ph-view .ph-line{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px}
.ph-view .ph-card small,.ph-view .ph-note,.ph-view time{display:block;color:#526679;font-size:14px;margin-top:6px}
.ph-view .ph-tag{font-size:13px;font-weight:700;line-height:1.4;padding:4px 10px;border-radius:14px;background:#eff3f6;color:#41566a}
.ph-view .ph-ok{color:#10614e;background:#def6ec}.ph-view .ph-bad{color:#982439;background:#fee8eb}.ph-view .ph-warn{background:#fff2d6;color:#80520b}
.ph-view .ph-school{margin-top:16px}.ph-view .ph-school h2{margin:0;font-size:19px}
.ph-view .ph-row{display:grid;grid-template-columns:65px minmax(0,1fr) auto 110px;gap:12px;align-items:center;border-top:1px solid #e4ecf1;padding:10px 0;font-size:15px}
.ph-view .ph-row time{text-align:right;margin:0}.ph-view .ph-school summary{cursor:pointer;padding:12px 0;color:#41566a}
.ph-view .ph-school header{margin-bottom:14px}
@media(max-width:720px){.ph-view .ph-row{grid-template-columns:1fr auto;gap:6px}.ph-view .ph-row>span:first-child{grid-row:2}.ph-view .ph-row time{grid-row:2;grid-column:2}.ph-view .ph-tag{max-width:145px}}
</style>
@endpush
@section('content')
<main class="library-page ph-view">
    <div class="library-page-head">
        <div><p class="portal-eyebrow">PLATFORMBEHEER</p><h1>Gezondheidscontrole</h1>
        <p>Gecontroleerd op {{ now('Europe/Brussels')->format('d/m/Y H:i:s') }} · Belgische tijd</p></div>
        <a class="library-button library-button-secondary" href="{{ route('platform.schools.index') }}">Scholen</a>
        <a class="library-button library-button-primary" href="{{ route('platform.schools.index',['health'=>1]) }}">Verversen</a>
    </div>
    @php
        $attention=fn($item)=>in_array($item['state'],['warn','bad'],true);
        $total=collect($shared)->filter($attention)->count()+collect($campuses)->sum(fn($c)=>collect($c['rows'])->filter($attention)->count());
    @endphp
    <div class="ph-line"><h2>Gedeelde server</h2>
        <span class="ph-tag {{ $total?'ph-warn':'' }}">{{ $total }} {{ $total===1?'aandachtspunt':'aandachtspunten' }} in totaal</span>
    </div>
    <div class="ph-grid">
        @foreach($shared as $item)
        <div class="ph-card"><div class="ph-line"><strong>{{ $item['label'] }}</strong><span class="ph-tag ph-{{ $item['state'] }}">{{ $item['status'] }}</span></div>
            @if($item['detail'])<small>{{ $item['detail'] }}</small>@endif
        </div>
        @endforeach
    </div>
    <p class="ph-note">Een lege wachtrij bevestigt niet dat de worker draait. De back-upstatus toont de laatste poging. Herstel wordt hier niet getest.</p>
    @foreach($campuses as $campus)
    @php
        $rows=collect($campus['rows']);
        $issues=$rows->filter($attention)->count();
        $off=$rows->where('status','Uit');
    @endphp
    <section class="ph-school">
        <header class="ph-line"><h2>{{ $campus['name'] }}</h2>
            <span class="ph-tag {{ $issues?'ph-warn':'' }}">{{ $issues }} {{ $issues===1?'aandachtspunt':'aandachtspunten' }}</span>
            <a href="{{ route('platform.schools.edit',$campus['id']) }}#taken">Planning bekijken</a>
        </header>
        @forelse($rows->where('status','!=','Uit') as $row)
            <div class="ph-row"><span>{{ $row['time'] }}</span><strong>{{ $row['label'] }}</strong>
                <span class="ph-tag ph-{{ $row['state'] }}">{{ $row['status'] }}</span><time title="Laatste start">{{ $row['detail'] ?: '—' }}</time>
            </div>
        @empty
            <p>Geen taken ingeschakeld.</p>
        @endforelse
        @if($off->isNotEmpty())
            <details><summary>Uitgeschakelde taken ({{ $off->count() }})</summary>{{ $off->pluck('label')->implode(' · ') }}</details>
        @endif
    </section>
    @endforeach
    <p class="ph-note">Links staat het geplande uur, rechts de laatste start. Een ontbrekende dagelijkse uitvoering krijgt 15 minuten speling. Voltooid betekent dat de taak klaar is. Controleer de bezorging van berichten afzonderlijk.</p>
</main>
@endsection
