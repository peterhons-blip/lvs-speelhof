@php
    $schoolChoices = \App\Services\CentralSchoolSession::choices(request())->filter(fn($item)=>$item->current || $item->role);
    $activeName=$schoolChoices->firstWhere('current',true)?->name??'Mijn school';
    $label=preg_replace('/^.+\s(Campus\s+.+)$/iu','$1',$activeName);
@endphp
@if($schoolChoices->count()>1)
<details class="portal-preview-picker portal-school-picker">
    <summary class="portal-preview-trigger"><span class="portal-school-picker-title">{{ $label }}</span><span aria-hidden="true">⌄</span></summary>
    <div class="portal-preview-menu">
        <p class="portal-school-menu-heading">School kiezen</p>
        <p class="portal-preview-hint">Je rechten worden per school gecontroleerd.</p>
        <div class="portal-preview-list">
            @foreach($schoolChoices as $choice)
                @if($choice->current)
                    <div class="portal-school-current"><strong>{{ $choice->name }}</strong><small>Huidige school · {{ $choice->role }}</small></div>
                @else
                    <form method="post" action="{{ route('central.schools.select',$choice->id) }}">
                        @csrf
                        <input type="hidden" name="linked_switch" value="1">
                        <button type="submit"><strong>{{ $choice->name }}</strong><small>{{ $choice->role }} · Wisselen</small></button>
                    </form>
                @endif
            @endforeach
        </div>
    </div>
</details>
@endif
