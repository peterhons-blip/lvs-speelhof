@php
    $schoolChoices = \App\Services\CentralSchoolSession::choices(request());
@endphp
<details class="portal-preview-picker portal-school-picker">
    <summary class="portal-preview-trigger"><span class="portal-school-picker-title">{{ $schoolChoices->firstWhere('current',true)?->name??'Mijn school' }}</span><span aria-hidden="true">⌄</span></summary>
    <div class="portal-preview-menu">
        <p class="portal-school-menu-heading">School kiezen</p>
        <p class="portal-preview-hint">Je rechten worden per school gecontroleerd.</p>
        <div class="portal-preview-list">
            @foreach($schoolChoices as $choice)
                @if($choice->current)
                    <div class="portal-school-current"><strong>{{ $choice->name }}</strong><small>Huidige school · {{ $choice->role }}</small></div>
                @elseif($choice->account)
                    <form method="post" action="{{ route('central.schools.select',$choice->id) }}">
                        @csrf
                        <button type="submit"><strong>{{ $choice->name }}</strong><small>{{ $choice->role }} · Aangemeld</small></button>
                    </form>
                @else
                    <a class="portal-school-choice-link" href="{{ route('central.school.login',$choice->slug) }}"><strong>{{ $choice->name }}</strong><small>Aanmelden via Smartschool</small></a>
                @endif
            @endforeach
        </div>
        <a class="portal-school-menu-all" href="{{ route('central.schools.index') }}">Alle schoolportalen →</a>
    </div>
</details>
