<div data-library-result-fragment>
    <p class="library-help" style="margin:0 0 12px"><strong>{{ number_format($books->total(),0,',','.') }}</strong> gevonden titels</p>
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
