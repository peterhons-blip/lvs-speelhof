@extends('layouts.app')
@section('title', 'Leerlingenbeheer')
@section('breadcrumbs')
@include('partials.breadcrumbs', ['items' => [
    ['label' => 'Dashboard', 'url' => route('home')],
    ['label' => 'Beheer', 'url' => route('beheer.users.index')],
    ['label' => 'Leerlingenbeheer'],
]])
@endsection
@push('scripts')
<script src="{{ asset('js/management-live.js') }}?v=3" defer></script>
@endpush
@push('styles')
<style>
.student-directory .library-page-head{align-items:center;margin-bottom:20px;gap:12px 20px}
.student-directory .library-page-head h1{margin:0 0 5px}
.student-directory .directory-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:flex-end}
.student-directory .library-button{min-height:38px;padding:8px 13px;font-size:.82rem;white-space:nowrap}
.student-directory .directory-card{padding:0;overflow:hidden}
.student-directory .directory-tabs{display:flex;align-items:stretch;gap:4px;padding:0 18px;border-bottom:1px solid var(--portal-border);overflow-x:auto;background:#fff}
.student-directory .directory-tab{display:flex;align-items:center;gap:8px;white-space:nowrap;text-decoration:none;color:var(--portal-slate);font-weight:650;font-size:.88rem;padding:15px 12px 13px;border-bottom:3px solid transparent;transition:background .15s,color .15s}
.student-directory .directory-tab:visited{color:var(--portal-slate)}
.student-directory .directory-tab:hover{color:var(--portal-navy);background:#f7fafb}
.student-directory .directory-tab.is-current{color:var(--portal-navy);border-bottom-color:var(--portal-magenta)}
.student-directory .directory-count{font-variant-numeric:tabular-nums;background:#eff3f6;color:#526b80;padding:2px 8px;border-radius:20px;font-size:.76rem;line-height:1.55}
.student-directory .is-current .directory-count{background:var(--portal-aqua-soft);color:#205768}
.student-directory .directory-filters{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px;padding:15px 22px}
.student-directory .directory-search{flex:1 1 270px;min-width:0}
.student-directory .directory-class{flex:0 1 195px;min-width:140px}
.student-directory .library-field label{font-size:.77rem;margin-bottom:5px}
.student-directory .directory-filters input[type=search],.student-directory .directory-filters select,.student-directory .directory-bulk select{min-height:38px;height:38px;padding:7px 11px;font-size:.86rem}
.student-directory .directory-bulk{display:flex;align-items:center;flex-wrap:wrap;gap:9px 14px;padding:10px 22px;background:#f6f9fa;border-top:1px solid var(--portal-border);border-bottom:1px solid var(--portal-border);font-size:.82rem}
.student-directory .directory-bulk-count{color:#486276;white-space:nowrap;font-weight:650}
.student-directory .directory-bulk-form{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0}
.student-directory .directory-bulk-form select{width:auto;max-width:100%}
.student-directory .directory-bulk-form button:disabled{background:#e8eef2;color:#708395;border-color:#e0e7eb;cursor:not-allowed;opacity:1}
.student-directory .directory-rights{margin-left:auto;max-width:100%;min-width:0}
.student-directory .directory-rights[open]{margin-left:0;flex:1 0 100%}
.student-directory .directory-rights summary{cursor:pointer;color:var(--portal-navy);font-weight:650;font-size:.82rem;padding:8px 0}
.student-directory .directory-rights-panel{padding:12px 16px 16px;border:1px solid var(--portal-border);border-radius:8px;background:white;margin-top:8px}
.student-directory .directory-rights-panel p{margin:0 0 12px;color:var(--portal-slate);font-size:.82rem}
.student-directory .directory-table{min-width:760px;table-layout:auto}
.student-directory .directory-table th{background:#fff;font-size:.7rem;letter-spacing:.025em;white-space:nowrap;padding:11px 12px}
.student-directory .directory-table td{padding:8px 12px;vertical-align:middle;font-size:.83rem}
.student-directory .directory-table th:first-child,.student-directory .directory-table td:first-child{padding-left:22px}
.student-directory .directory-table th:last-child,.student-directory .directory-table td:last-child{padding-right:22px}
.student-directory .directory-table tbody tr:hover{background:#f5fafb}
.student-directory .directory-select{width:39px}
.student-directory .directory-table input[type=checkbox]{width:15px;height:15px;accent-color:var(--portal-magenta);cursor:pointer}
.student-directory .directory-table .student-photo-inline{gap:10px;min-width:165px}
.student-directory .directory-table .student-photo{width:32px;height:40px;border-radius:6px;padding:1px;box-shadow:none}
.student-directory .directory-name,.student-directory .directory-open{color:var(--portal-navy);text-decoration:none;font-weight:700}
.student-directory .directory-name:visited,.student-directory .directory-open:visited{color:var(--portal-navy)}
.student-directory .directory-name:hover,.student-directory .directory-open:hover{text-decoration:underline;color:var(--portal-magenta)}
.student-directory .directory-account{color:#486276;overflow-wrap:anywhere;min-width:130px}
.student-directory .directory-numeric{font-variant-numeric:tabular-nums;color:#486276;white-space:nowrap}
.student-directory .directory-status{display:inline-flex;align-items:center;gap:6px;font-size:.76rem;font-weight:650;padding:4px 8px;border-radius:6px;white-space:nowrap;background:#edf1f4;color:#586b7a}
.student-directory .directory-status::before{content:'';width:6px;height:6px;background:currentColor;border-radius:50%;flex:none}
.student-directory .directory-status.is-active{background:#e6f4eb;color:#216744}
.student-directory .directory-open{display:inline-flex;align-items:center;gap:6px;font-size:.81rem;white-space:nowrap}
.student-directory .directory-empty{text-align:center;padding:35px 20px!important;color:var(--portal-slate)}
.student-directory .directory-footer{margin:0;padding:13px 22px;background:#fff}
.student-directory .directory-footer .portal-pagination-summary{font-size:.8rem}
.student-directory [data-live-management][aria-busy=true] [data-management-results]{opacity:.6;transition:opacity .15s;pointer-events:none}
.student-directory .directory-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.student-directory a:focus-visible,.student-directory summary:focus-visible{outline:2px solid #3096a3;outline-offset:3px}
@media(max-width:850px){.student-directory .directory-actions{justify-content:flex-start}.student-directory .directory-filters,.student-directory .directory-bulk,.student-directory .directory-footer{padding-left:14px;padding-right:14px}.student-directory .directory-tabs{padding:0 10px}.student-directory .directory-table th:first-child,.student-directory .directory-table td:first-child{padding-left:14px}}
@media(max-width:500px){.student-directory .directory-actions .library-button{white-space:normal}.student-directory .directory-class{flex:1 1 140px}.student-directory .directory-tab{padding:12px 8px 10px;font-size:.8rem}.student-directory .directory-bulk-form{width:100%}.student-directory .directory-rights{margin-left:0}.student-directory .directory-search{flex-basis:100%}}
</style>
@endpush
@section('content')
@php
    $access=app(\App\Services\LibraryAccess::class);
    $canStatus=$access->has(request(),'beheer.students.status');
    $canRights=$access->role(request())==='ict_coordinator';
    $canSelect=$canStatus || $canRights;
    $currentSort=request('sort','klas');
    if(!in_array($currentSort,['leerling','klas','account','status','stamnummer','internnummer'],true)) $currentSort='klas';
    $currentDirection=strtolower((string) request('richting','asc'))==='desc'?'desc':'asc';
@endphp
<main class="library-page portal-users-page student-directory">
    <div class="library-page-head">
        <div>
            <h1>Leerlingenbeheer</h1>
            <p>Leerlingdossiers, accounts en administratie.</p>
        </div>
        <div class="directory-actions">
            @if($canRights && !session()->has('portal_preview'))
                <a class="library-button library-button-primary" href="{{ route('beheer.students.letters') }}">Aanmeldbrieven</a>
            @endif
            @if($access->has(request(),'beheer.students.edit'))
                <a class="library-button library-button-secondary" href="{{ route('beheer.students.photos') }}">Foto's importeren</a>
            @endif
            @if($access->has(request(),'beheer.coaccounts.templates.manage') && !session()->has('portal_preview'))
                <a class="library-button library-button-secondary" href="{{ route('beheer.coaccounts.template') }}">E-mailsjablonen</a>
            @endif
        </div>
    </div>
    @if(session('success'))<div class="library-message" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="library-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="library-form-card directory-card" data-live-management aria-label="Leerlingenoverzicht">
        <nav class="directory-tabs" aria-label="Filter op leerlingstatus">
            @foreach(['active'=>['Actief',(int)$counts->active],'inactive'=>['Inactief',(int)$counts->total-(int)$counts->active],'all'=>['Alle leerlingen',(int)$counts->total]] as $key=>$stat)
                <a class="directory-tab {{ $statusFilter===$key?'is-current':'' }}" data-directory-status="{{ $key }}" @if($statusFilter===$key) aria-current="page" @endif href="{{ route('beheer.students.index',array_merge(request()->except(['status','toon_inactief','page']),['status'=>$key])) }}">
                    {{ $stat[0] }} <span class="directory-count">{{ $stat[1] }}</span>
                </a>
            @endforeach
        </nav>
        <form method="get" action="{{ route('beheer.students.index') }}" class="directory-filters">
            <input type="hidden" name="status" value="{{ $statusFilter }}">
            <input type="hidden" name="sort" value="{{ $currentSort }}">
            <input type="hidden" name="richting" value="{{ $currentDirection }}">
            <div class="library-field directory-search">
                <label for="leerlingenbeheer-zoek">Zoek leerling</label>
                <input id="leerlingenbeheer-zoek" data-live-search type="search" name="zoek" maxlength="100" value="{{ $search }}" placeholder="Naam, gebruikersnaam of leerlingnummer…">
            </div>
            <div class="library-field directory-class">
                <label for="student-class">Klas</label>
                <select id="student-class" name="klas"><option value="">Alle klassen</option>
                    @foreach($classes as $class)
                        <option value="{{ $class->id }}" @selected($classId===(int)$class->id)>{{ $class->klasnaam }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="library-button library-button-secondary">Zoeken</button>
            <a class="library-button library-button-secondary" href="{{ route('beheer.students.index', ['status'=>$statusFilter]) }}">Wissen</a>
        </form>
        @if($canSelect)
        <div class="directory-bulk">
            <span class="directory-bulk-count" data-selected-count aria-live="polite">0 geselecteerd (deze pagina)</span>
            @if($canStatus)
            <form method="post" action="{{ route('beheer.students.bulk') }}" id="students-bulk-form" data-bulk-form data-bulk-warning="De volgende Smartschool-synchronisatie kan de actieve status opnieuw instellen." class="directory-bulk-form">
                @csrf
                <label class="directory-sr-only" for="students-active">Status wijzigen</label>
                <select id="students-active" data-bulk-action name="active" required>
                    <option value="">Status wijzigen…</option>
                    <option value="1">Als actief markeren</option>
                    <option value="0">Als inactief markeren</option>
                </select>
                <button class="library-button library-button-secondary" data-bulk-submit type="submit">Toepassen</button>
            </form>
            @endif
            @if($canRights)
            <details class="directory-rights">
                <summary>Portaalrechten wijzigen</summary>
                <div class="directory-rights-panel">
                    <p>Selecteer leerlingen in de tabel. Kies alleen de rechten die je wilt wijzigen.</p>
            <form method="post" action="{{ route('beheer.students.bulk-rights') }}" id="student-rights-form">
                @csrf
                @foreach(['leerling'=>'Persoonlijk portaal','bibliotheek'=>'Bibliotheekbeheer (individueel)'] as $module=>$label)
                <details style="margin:12px 0" @if($module==='leerling') open @endif>
                    <summary style="cursor:pointer;font-weight:600">{{ $label }}</summary>
                    @if($module==='bibliotheek')
                    <p>Activeer ook het persoonlijke dashboard. Bibliotheek openen bepaalt of het beheermenu verschijnt.</p>
                    <button type="button" class="library-button library-button-secondary" id="bulk-all-bib">Alle bibliotheekrechten toestaan</button>
                    <button type="button" class="library-button library-button-secondary" id="bulk-no-bib">Alle bibliotheekrechten weigeren</button>
                    @endif
                    <div class="library-table-wrap"><table class="library-table"><tbody>
                    @foreach(config('portal_permissions.'.$module.'.permissions',[]) as $key=>$title)
                    @continue($key==='leerling.library.help')
                    <tr><td>{{ $title }}</td><td><select name="rights[{{ $key }}]" data-module="{{ $module }}" aria-label="{{ $title }}">
                    <option value="unchanged">Ongewijzigd</option><option value="allow">Toestaan</option><option value="deny">Weigeren</option><option value="inherit">Individuele keuze wissen</option>
                    </select></td></tr>
                    @endforeach
                    </tbody></table></div>
                </details>
                @endforeach
                <button class="library-button library-button-primary" type="submit">Rechten toepassen op selectie</button>
            </form>

                </div>
            </details>
            @endif
        </div>
        @endif
        @if($canRights)
        <script>
        (() => {
            const form=document.getElementById('student-rights-form');
            const master=form.querySelector('[name="rights[leerling.library.help]"]');
            const dash=form.querySelector('[name="rights[leerling.dashboard.view]"]');
            const setBib=value=>{
                form.querySelectorAll('[data-module="bibliotheek"]').forEach(s=>s.value=value);
                if(master) master.value=value;
                if(dash && value==='allow') dash.value='allow';
            };
            document.getElementById('bulk-all-bib').addEventListener('click',()=>setBib('allow'));
            document.getElementById('bulk-no-bib').addEventListener('click',()=>setBib('deny'));
            form.addEventListener('submit',e=>{
                const boxes=[...document.querySelectorAll('[data-bulk-id]:checked')];
                if(!boxes.length || ![...form.querySelectorAll('select')].some(s=>s.value!=='unchanged')){
                    e.preventDefault();alert('Selecteer leerlingen en minstens één recht.');return;
                }
                if(!confirm('Individuele rechten wijzigen voor '+boxes.length+' geselecteerde leerlingen?')){e.preventDefault();return;}
                form.querySelectorAll('input[name="ids[]"]').forEach(x=>x.remove());
                boxes.forEach(box=>{const input=document.createElement('input');input.type='hidden';input.name='ids[]';input.value=box.value;form.append(input);});
            });
        })();
        </script>

        @endif
        <div data-management-results>
            <div class="library-table-wrap">
                <table class="library-table directory-table">
                    <thead>
                        <tr>
                            @if($canSelect)<th class="directory-select"><input type="checkbox" data-select-all aria-label="Selecteer alle leerlingen op deze pagina"></th>@endif
                            @foreach(['leerling'=>'Leerling','klas'=>'Klas','account'=>'Smartschool','status'=>'Status','stamnummer'=>'Stamnummer','internnummer'=>'Internnummer'] as $column=>$label)
                                <th scope="col" @if($currentSort===$column) aria-sort="{{ $currentDirection==='asc'?'ascending':'descending' }}" @endif>
                                    <a class="portal-column-sort" href="{{ route('beheer.students.index',array_merge(request()->except(['sort','richting','page']),['sort'=>$column,'richting'=>$currentSort===$column && $currentDirection==='asc'?'desc':'asc'])) }}" @if($currentSort===$column) aria-label="{{ $label }}, gesorteerd {{ $currentDirection==='asc'?'oplopend':'aflopend' }}; klik om om te keren" @endif>{{ $label }} <span aria-hidden="true">{{ $currentSort===$column?($currentDirection==='asc'?'▲':'▼'):'↕' }}</span></a>
                                </th>
                            @endforeach
                            <th scope="col"><span class="directory-sr-only">Dossier</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($students as $student)
                        <tr>
                            @if($canSelect)<td><input type="checkbox" data-bulk-id @if($canStatus) form="students-bulk-form" @endif name="ids[]" value="{{ $student->id }}" aria-label="Selecteer {{ $student->voornaam }} {{ $student->naam }}"></td>@endif
                            <td><div class="student-photo-inline">@include('partials.student-photo',['studentId'=>$student->id])<a class="directory-name" href="{{ route('beheer.students.show',$student->id) }}">{{ trim(($student->naam ?? '').' '.($student->voornaam ?? '')) }}</a></div></td>
                            <td>{{ $student->klasnaam ?: '—' }}</td>
                            <td class="directory-account">{{ $student->gebruikersnaam ?: '—' }}</td>
                            <td><span class="directory-status {{ (int)$student->active===1?'is-active':'' }}">{{ (int)$student->active===1?'Actief':'Inactief' }}</span></td>
                            <td class="directory-numeric">{{ $student->stamnummer ?: '—' }}</td>
                            <td class="directory-numeric">{{ $student->InformatInternNr ?: '—' }}</td>
                            <td><a class="directory-open" href="{{ route('beheer.students.show',$student->id) }}" aria-label="Open dossier van {{ $student->voornaam }} {{ $student->naam }}">Dossier <span aria-hidden="true">→</span></a></td>
                        </tr>
                        @empty
                        <tr><td class="directory-empty" colspan="{{ $canSelect?8:7 }}">Geen leerlingen gevonden.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <nav class="portal-users-pagination directory-footer" aria-label="Pagina's met leerlingen">
                <span class="portal-pagination-summary"><span>{{ $students->total() }} leerlingen</span> · {{ $students->firstItem() ?? 0 }}–{{ $students->lastItem() ?? 0 }} weergegeven</span>
                @if($students->hasPages())
                <div class="portal-pagination-controls">
                    @if($students->onFirstPage())<span class="portal-page-link is-disabled">‹ Vorige</span>
                    @else<a class="portal-page-link" href="{{ $students->previousPageUrl() }}">‹ Vorige</a>@endif
                    @if($students->hasMorePages())<a class="portal-page-link" href="{{ $students->nextPageUrl() }}">Volgende ›</a>
                    @else<span class="portal-page-link is-disabled">Volgende ›</span>@endif
                </div>
                @endif
            </nav>
        </div>
    </section>
</main>
<script>
document.querySelectorAll('[data-directory-status]').forEach(link => link.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button!==0) return;
    const url=new URL(window.location.href);
    const search=document.getElementById('leerlingenbeheer-zoek').value.trim();
    const klas=document.getElementById('student-class').value;
    if(search) url.searchParams.set('zoek',search); else url.searchParams.delete('zoek');
    if(klas) url.searchParams.set('klas',klas); else url.searchParams.delete('klas');
    url.searchParams.set('status',link.dataset.directoryStatus);
    url.searchParams.delete('toon_inactief');
    url.searchParams.delete('page');
    event.preventDefault();
    window.location.assign(url.href);
}));
</script>
@endsection
