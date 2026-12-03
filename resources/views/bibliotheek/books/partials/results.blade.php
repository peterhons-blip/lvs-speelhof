<div data-library-result-fragment>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:0 0 16px" aria-label="Resultaten van de catalogusfilters">
    @foreach(['Gevonden titels'=>$books->total(),'Fysieke exemplaren'=>$catalogCounts['copies'],'Beschikbaar'=>$catalogCounts['available'],'Beschadigd'=>$catalogCounts['damaged']] as $label=>$count)
    <div style="background:#fff;border:1px solid #dce5ec;border-radius:10px;padding:12px 15px"><span class="library-help">{{ $label }}</span><strong style="display:block;font-size:1.6rem;color:{{ $label==='Beschadigd' && $count ? '#b42318':'#12365b' }}">{{ number_format($count,0,',','.') }}</strong></div>
    @endforeach
    </div>
    <div class="library-list">
        @forelse($books as $book)
            <a class="library-list-item" href="{{ route('bibliotheek.books.show', $book) }}">
                <div class="library-cover">
                    @if($book->cover_url)
                        <img src="{{ $book->cover_url }}" alt="Omslag van {{ $book->title }}" loading="lazy" referrerpolicy="no-referrer">
                    @else <span aria-hidden="true">▤</span> @endif
                </div>
                <div class="library-list-info">
                    <strong>{{ $book->title }}</strong>
                    @if($book->authors)<span>{{ $book->authors }}</span>@endif
                    <small>{{ $book->category ?: 'Geen genre' }} · {{ $book->copies->pluck('shelf_location')->filter()->unique()->implode(' / ') ?: 'Geen locatie' }}</small>
                    <small>ISBN: {{ $book->isbn ?: 'Niet ingevuld' }}</small>
                    @if($book->damaged_copies_count)<small style="color:#b42318;font-weight:700">{{ $book->damaged_copies_count }} beschadigd(e) exemplaar/exemplaren</small>@endif
                </div>
                <div class="library-stock"><strong>{{ $book->available_copies_count }} / {{ $book->copies_count }}</strong><small>beschikbaar</small></div>
                <span class="library-arrow" aria-hidden="true">→</span>
            </a>
        @empty
            <div class="library-empty">
                <strong>Geen boeken gevonden</strong>
                <p>Pas je zoekterm of filters aan, of voeg een nieuw boek toe.</p>
            </div>
        @endforelse
    </div>
    @include('partials.portal-pagination',['paginator'=>$books,'label'=>'Titels'])
</div>
