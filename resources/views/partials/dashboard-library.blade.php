@if(app(\App\Services\LibraryAccess::class)->has(request(),'persoonlijke_bibliotheek.view'))
<a class="portal-module portal-module-active" href="{{ route('personal-library.index') }}">
    <span class="portal-module-icon" aria-hidden="true">▤</span>
    <strong>Mijn bibliotheek</strong>
    <span>Zoek boeken en volg je eigen uitleningen, reserveringen en aanvragen op.</span>
    @if(!empty($personalLibrary))
        <div class="portal-module-stats" aria-label="Mijn bibliotheek in cijfers">
            @foreach($personalLibrary as $label=>$number)
                <div class="portal-module-stat"><span>{{ $label }}</span><strong>{{ number_format($number,0,',','.') }}</strong></div>
            @endforeach
        </div>
    @endif
    @foreach(($personalActions??[]) as $message)
        <span class="portal-module-hint">{{ $message }}</span>
    @endforeach
    <span class="portal-module-footer">Open mijn bibliotheek <span aria-hidden="true">→</span></span>
</a>
@endif
@if(app(\App\Services\LibraryAccess::class)->has(request(),'bibliotheek.view'))
<section class="portal-module portal-module-active">
    <span class="portal-module-icon" aria-hidden="true">▤</span>
    <strong>Bibliotheekbeheer</strong>
    <span>Catalogus, registratie, uitleningen en opvolging.</span>
    @if(!empty($bibliotheek))
        <div class="portal-module-stats" aria-label="Bibliotheekstatistieken">
            @foreach($bibliotheek as $label=>$number)
                <div class="portal-module-stat"><span>{{ $label }}</span><strong>{{ number_format($number,0,',','.') }}</strong></div>
            @endforeach
        </div>
    @endif
    @if(!empty($managementActions))
        <div style="width:100%;display:grid;gap:6px" aria-label="Bibliotheekacties">
            <span style="font-size:.76rem;font-weight:700;color:#617489">Opvolging</span>
            @foreach($managementActions as $action)
                <a href="{{ $action['url'] }}" class="portal-module-alert {{ $action['count']>0?(!empty($action['danger'])?'portal-module-alert-danger':'portal-module-alert-warning'):'' }}" style="display:flex;align-items:center;justify-content:space-between;gap:8px;text-decoration:none;{{ $action['count']===0?'border:1px solid #E5EDF1;color:#617489':'' }}">
                    <span>{{ $action['label'] }}</span><strong style="font-size:inherit;white-space:nowrap">{{ number_format($action['count'],0,',','.') }} →</strong>
                </a>
            @endforeach
        </div>
    @endif
    <a class="portal-module-footer" href="{{ route('bibliotheek.index') }}">Open bibliotheekbeheer <span aria-hidden="true">→</span></a>
</section>
@endif
