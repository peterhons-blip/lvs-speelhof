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
<a class="portal-module portal-module-active" href="{{ route('bibliotheek.index') }}">
    <span class="portal-module-icon" aria-hidden="true">▤</span>
    <strong>Bibliotheekbeheer</strong>
    <span>Catalogus, registratie, uitleningen en rapportages.</span>
    @if(!empty($bibliotheek))
        <div class="portal-module-stats" aria-label="Bibliotheekstatistieken">
            @foreach($bibliotheek as $label=>$number)
                <div class="portal-module-stat"><span>{{ $label }}</span><strong>{{ number_format($number,0,',','.') }}</strong></div>
            @endforeach
        </div>
    @endif
    <span class="portal-module-footer">Open bibliotheekbeheer <span aria-hidden="true">→</span></span>
</a>
@endif
