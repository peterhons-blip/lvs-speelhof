@extends('layouts.app')
@section('title','Personeelsgroepen beheren')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/platform.css') }}?v=1">
<style>
.source-row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) auto;gap:12px;align-items:end;margin:12px 0}
.source-row .platform-field{margin:0}.source-row button{min-height:42px}
.source-table{width:100%;border-collapse:collapse}.source-table td,.source-table th{text-align:left;padding:12px;border-bottom:1px solid #dfe7ea;overflow-wrap:anywhere}
.source-result{white-space:pre-wrap;overflow-wrap:anywhere;background:#eef8f3;border-radius:12px;padding:14px}
@media(max-width:700px){.source-row{grid-template-columns:1fr}}
</style>
@endpush
@section('content')
<main class="library-page platform-page">
    <a href="{{ route('platform.schools.edit',$school) }}#synchronisaties">← Terug naar schoolinstellingen</a>
    <div class="library-page-head">
        <div class="platform-heading"><p class="portal-eyebrow">{{ $name }}</p><h1>Personeelsgroepen beheren</h1>
            <p>Deze bronnen bepalen welke personeelsaccounts van de gekozen school worden opgehaald, ook voor de ICT-beheerders.</p></div>
    </div>
    @if(session('success'))<p role="status" class="platform-notice">{{ session('success') }}</p>@endif
    @if($errors->any())<p role="alert" class="platform-notice is-error">{{ $errors->first() }}</p>@endif
    <section class="platform-section">
        <h2>Actieve groepen</h2>
        <table class="source-table"><thead><tr><th>Smartschool-groep of code</th><th>Standaardrol</th></tr></thead><tbody>
            @foreach($active as $group=>$role)<tr><td>{{ $group }}</td><td>{{ ucfirst($role) }}</td></tr>@endforeach
        </tbody></table>
        <p class="platform-muted">Alle subgroepen worden mee opgehaald. Bij verwijdering van een bron kunnen accounts bij een volgende synchronisatie geblokkeerd worden.</p>
    </section>
    <section class="platform-section">
        <h2>{{ $pending?'Voorgestelde instelling':'Instellingen wijzigen' }}</h2>
        <p>Kies uitsluitend groepen met personeel. Bestaande bijzondere rollen zoals ICT-coördinator blijven bij synchronisatie behouden.</p>
        @if($host && $path)
        <button type="button" class="library-button library-button-secondary" id="staff-directory">Smartschoolgroepen ophalen</button>
        <p id="staff-directory-status" role="status" aria-live="polite"></p>
        @endif
        <datalist id="staff-directory-options"></datalist>
        <form method="post" action="{{ route('platform.schools.staff-groups',$school) }}">
            @csrf
            <input type="hidden" name="action" value="stage">
            <div id="staff-source-rows">
                @foreach(old('groups',collect($pending??$active)->map(fn($role,$name)=>['name'=>(string)$name,'role'=>$role])->values()->all()) as $i=>$row)
                <div class="source-row">
                    <div class="platform-field"><label>Smartschool-groep of code<input name="groups[{{ $i }}][name]" maxlength="200" list="staff-directory-options" value="{{ $row['name'] }}" required></label></div>
                    <div class="platform-field"><label>Standaardrol<select name="groups[{{ $i }}][role]">
                        <option value="leerkracht" @selected($row['role']==='leerkracht')>Leerkracht</option>
                        <option value="administratie" @selected($row['role']==='administratie')>Administratie</option>
                    </select></label></div>
                    <button type="button" class="library-button library-button-secondary source-remove">Verwijderen</button>
                </div>
                @endforeach
            </div>
            <template id="staff-source-template">
                <div class="source-row">
                    <div class="platform-field"><label>Smartschool-groep of code<input data-field="name" maxlength="200" list="staff-directory-options" required></label></div>
                    <div class="platform-field"><label>Standaardrol<select data-field="role"><option value="leerkracht">Leerkracht</option><option value="administratie">Administratie</option></select></label></div>
                    <button type="button" class="library-button library-button-secondary source-remove">Verwijderen</button>
                </div>
            </template>
            <div class="platform-row-actions">
                <button type="button" class="library-button library-button-secondary" id="staff-source-add">+ Smartschoolgroep toevoegen</button>
                <button type="submit" class="library-button library-button-primary">Voorstel opslaan</button>
            </div>
        </form>
    </section>
    @if($pending)
    <section class="platform-section">
        <h2>Voorstel testen en activeren</h2>
        <p>De test leest elke voorgestelde groep recursief uit Smartschool en controleert de minimumaantallen. Er worden geen gebruikers gewijzigd.</p>
        <form method="post" action="{{ route('platform.schools.staff-groups',$school) }}">
            @csrf
            <button type="submit" name="action" value="preview" class="library-button library-button-secondary">Voorstel testen</button>
        </form>
        @if($state?->preview_hash===\App\Services\StaffSyncSources::hash($pending))
            <p class="source-result">{{ $state->preview_result }}</p>
            <form method="post" action="{{ route('platform.schools.staff-groups',$school) }}">
                @csrf
                <input type="hidden" name="hash" value="{{ \App\Services\StaffSyncSources::hash($pending) }}">
                <p><label><input type="checkbox" name="confirm" required value="1"> Ik heb de groepen gecontroleerd en wil ze voor deze campus activeren.</label></p>
                <button type="submit" name="action" value="activate" class="library-button library-button-primary">Groepen activeren</button>
            </form>
        @endif
    </section>
    @endif
    <a class="library-button library-button-secondary" href="{{ route('platform.schools.edit',$school) }}#ict">Naar ICT-beheerders</a>
</main>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const rows=document.getElementById('staff-source-rows');let next=rows.children.length;
    rows.addEventListener('click',e=>{if(e.target.classList.contains('source-remove')) e.target.closest('.source-row').remove();});
    document.getElementById('staff-source-add').addEventListener('click',()=>{
        const node=document.getElementById('staff-source-template').content.cloneNode(true);
        node.querySelectorAll('[data-field]').forEach(x=>x.name='groups['+next+']['+x.dataset.field+']');
        next++;rows.append(node);rows.lastElementChild.querySelector('input').focus();
    });
    const button=document.getElementById('staff-directory');
    if(button)button.addEventListener('click',async()=>{
        const status=document.getElementById('staff-directory-status');
        button.disabled=true;status.textContent='Smartschool wordt gecontroleerd...';
        try{
            const response=await fetch(@json(route('platform.schools.discover',$school)),{method:'POST',credentials:'same-origin',headers:{
                'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('input[name="_token"]').value
            },body:JSON.stringify({host:@json($host),path:@json($path)})});
            const data=await response.json();if(!response.ok)throw Error(data.message||'Opvraag mislukt.');
            const list=document.getElementById('staff-directory-options');list.replaceChildren();
            const classes=new Set(data.classes.map(x=>String(x.code)));
            data.groups.filter(g=>!classes.has(String(g.code))).forEach(g=>list.append(new Option(g.name,String(g.code))));
            status.textContent='Groepen opgehaald. Kies een personeelsgroep in het invoerveld.';
        }catch(e){status.textContent=e.message;}finally{button.disabled=false;}
    });
});
</script>
@endsection
